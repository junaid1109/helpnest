<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import BulkActionBar from '@/components/tickets/BulkActionBar.vue'
import ShortcutHelp from '@/components/tickets/ShortcutHelp.vue'
import TagList from '@/components/tickets/TagList.vue'
import SlaBadge from '@/components/tickets/SlaBadge.vue'
import TicketBadge from '@/components/tickets/TicketBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { useHotkeys } from '@/composables/useHotkeys'
import { useNow } from '@/composables/useNow'
import { errorMessage } from '@/lib/http'
import {
  apiQuery,
  type InboxState,
  priorityLabels,
  routeQuery,
  savedViews,
  sortLabels,
  stateFromRoute,
  statusLabels,
} from '@/lib/ticketViews'
import { tagService } from '@/services/tags'
import { type BulkResult, ticketService } from '@/services/tickets'
import type { Paginated, Tag, Ticket } from '@/types/api'

const route = useRoute()
const now = useNow()
const router = useRouter()
const { slug } = useCurrentWorkspace()

const state = computed(() => stateFromRoute(route.query))
const result = ref<Paginated<Ticket> | null>(null)
const loading = ref(false)
const error = ref('')
const search = ref(state.value.q)
const selected = ref<number[]>([])
const tags = ref<Tag[]>([])
const highlighted = ref(0)
const showHelp = ref(false)
const searchInput = ref<HTMLInputElement | null>(null)

async function loadTags() {
  // The filter still works by URL if tags cannot be listed, so a failure here stays quiet.
  tags.value = await tagService.list(slug.value).catch(() => [])
}
const notice = ref('')

let latest = 0

async function load() {
  const request = ++latest
  loading.value = true
  error.value = ''

  try {
    const page = await ticketService.list(slug.value, apiQuery(state.value))
    // Ignore answers to filters the user has already moved away from.
    if (request === latest) {
      result.value = page
      highlighted.value = Math.min(highlighted.value, Math.max(page.data.length - 1, 0))
      // Keep only selections that are still on screen.
      const visible = new Set(page.data.map((ticket) => ticket.number))
      selected.value = selected.value.filter((number) => visible.has(number))
    }
  } catch (e) {
    if (request === latest) error.value = errorMessage(e)
  } finally {
    if (request === latest) loading.value = false
  }
}

function update(changes: Partial<InboxState>) {
  notice.value = ''
  const next = { ...state.value, page: 1, ...changes }
  router.push({ query: routeQuery(next) })
}

const pageNumbers = computed(() => (result.value?.data ?? []).map((ticket) => ticket.number))
const allSelected = computed(
  () => pageNumbers.value.length > 0 && pageNumbers.value.every((n) => selected.value.includes(n)),
)

function toggleAll() {
  selected.value = allSelected.value ? [] : [...pageNumbers.value]
}

function bulkDone(outcome: BulkResult) {
  const parts = [`${outcome.updated.length} updated`]
  if (outcome.skipped.length) {
    parts.push(
      `${outcome.skipped.length} skipped (${outcome.skipped
        .map((item) => `#${item.number}: ${item.reason}`)
        .join(' ')})`,
    )
  }
  notice.value = parts.join(', ')
  selected.value = []
  void load()
}

function move(step: number) {
  const count = result.value?.data.length ?? 0
  if (count === 0) return
  highlighted.value = Math.min(Math.max(highlighted.value + step, 0), count - 1)
  document
    .querySelector(`[data-row-index="${highlighted.value}"]`)
    ?.scrollIntoView?.({ block: 'nearest' })
}

function open(reply = false) {
  const ticket = result.value?.data[highlighted.value]
  if (!ticket) return
  router.push({
    name: 'tickets.show',
    params: { workspace: slug.value, number: ticket.number },
    query: reply ? { reply: '1' } : {},
  })
}

function toggleHighlighted() {
  const ticket = result.value?.data[highlighted.value]
  if (!ticket) return
  selected.value = selected.value.includes(ticket.number)
    ? selected.value.filter((n) => n !== ticket.number)
    : [...selected.value, ticket.number]
}

useHotkeys({
  j: () => move(1),
  ArrowDown: () => move(1),
  k: () => move(-1),
  ArrowUp: () => move(-1),
  Enter: () => open(),
  o: () => open(),
  r: () => open(true),
  x: toggleHighlighted,
  '/': () => searchInput.value?.focus(),
  '?': () => (showHelp.value = !showHelp.value),
  Escape: () => (showHelp.value = false),
})

function submitSearch() {
  update({ q: search.value.trim() })
}

watch(() => [slug.value, route.query], load, { immediate: true, deep: true })
watch(slug, loadTags, { immediate: true })
watch(
  () => state.value.q,
  (q) => (search.value = q),
)

const meta = computed(() => result.value?.meta)

function since(date: string) {
  const minutes = Math.round((Date.now() - new Date(date).getTime()) / 60_000)
  if (minutes < 60) return `${Math.max(minutes, 1)}m ago`
  const hours = Math.round(minutes / 60)
  if (hours < 24) return `${hours}h ago`
  return `${Math.round(hours / 24)}d ago`
}
</script>

<template>
  <PageHeader title="Tickets" description="Every customer conversation in this workspace." />

  <section class="space-y-4 p-8">
    <nav class="flex flex-wrap gap-1 border-b border-slate-200" aria-label="Saved views">
      <button
        v-for="view in savedViews"
        :key="view.id"
        type="button"
        class="-mb-px border-b-2 px-3 py-2 text-sm font-medium"
        :class="
          state.view === view.id
            ? 'border-brand-600 text-brand-700'
            : 'border-transparent text-slate-500 hover:text-slate-800'
        "
        :aria-current="state.view === view.id ? 'page' : undefined"
        :data-test="`view-${view.id}`"
        @click="update({ view: view.id })"
      >
        {{ view.label }}
      </button>
    </nav>

    <div class="flex flex-wrap items-center gap-3">
      <form class="flex min-w-64 flex-1 gap-2" @submit.prevent="submitSearch">
        <label for="ticket-search" class="sr-only">Search tickets</label>
        <input
          id="ticket-search"
          ref="searchInput"
          v-model="search"
          type="search"
          placeholder="Search subjects, messages, customers or #number"
          class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
          data-test="search"
        />
      </form>
      <label class="sr-only" for="status-filter">Status</label>
      <select
        id="status-filter"
        :value="state.status"
        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        data-test="status-filter"
        @change="
          update({ status: ($event.target as HTMLSelectElement).value as InboxState['status'] })
        "
      >
        <option value="">Any status</option>
        <option v-for="(label, value) in statusLabels" :key="value" :value="value">
          {{ label }}
        </option>
      </select>
      <label class="sr-only" for="tag-filter">Tag</label>
      <select
        id="tag-filter"
        :value="state.tag"
        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        data-test="tag-filter"
        @change="update({ tag: ($event.target as HTMLSelectElement).value })"
      >
        <option value="">Any tag</option>
        <option v-for="tag in tags" :key="tag.id" :value="tag.name">{{ tag.name }}</option>
        <option v-if="state.tag && !tags.some((tag) => tag.name === state.tag)" :value="state.tag">
          {{ state.tag }}
        </option>
      </select>
      <label class="sr-only" for="priority-filter">Priority</label>
      <select
        id="priority-filter"
        :value="state.priority"
        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        data-test="priority-filter"
        @change="
          update({ priority: ($event.target as HTMLSelectElement).value as InboxState['priority'] })
        "
      >
        <option value="">Any priority</option>
        <option v-for="(label, value) in priorityLabels" :key="value" :value="value">
          {{ label }}
        </option>
      </select>
      <label class="sr-only" for="sort-order">Sort</label>
      <select
        id="sort-order"
        :value="state.sort"
        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        data-test="sort"
        @change="update({ sort: ($event.target as HTMLSelectElement).value as InboxState['sort'] })"
      >
        <option v-for="(label, value) in sortLabels" :key="value" :value="value">
          {{ label }}
        </option>
      </select>
    </div>

    <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
    <p
      v-if="notice"
      class="rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-700"
      data-test="notice"
    >
      {{ notice }}
    </p>

    <BulkActionBar
      v-if="selected.length"
      :workspace="slug"
      :numbers="selected"
      @done="bulkDone"
      @clear="selected = []"
    />

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="w-10 px-4 py-3">
              <input
                type="checkbox"
                :checked="allSelected"
                :disabled="pageNumbers.length === 0"
                aria-label="Select all tickets on this page"
                data-test="select-all"
                @change="toggleAll"
              />
            </th>
            <th class="px-4 py-3 font-medium">Ticket</th>
            <th class="px-4 py-3 font-medium">Customer</th>
            <th class="px-4 py-3 font-medium">Status</th>
            <th class="px-4 py-3 font-medium">Priority</th>
            <th class="px-4 py-3 font-medium">SLA</th>
            <th class="px-4 py-3 font-medium">Assignee</th>
            <th class="px-4 py-3 font-medium">Updated</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100" :class="{ 'opacity-60': loading }">
          <tr
            v-for="(ticket, index) in result?.data ?? []"
            :key="ticket.id"
            :data-row-index="index"
            :aria-current="index === highlighted ? 'true' : undefined"
            :class="
              index === highlighted ? 'bg-brand-50/60 shadow-[inset_3px_0_0] shadow-brand-500' : ''
            "
            data-test="ticket-row"
            @click="highlighted = index"
          >
            <td class="px-4 py-3">
              <input
                v-model="selected"
                type="checkbox"
                :value="ticket.number"
                :aria-label="`Select ticket ${ticket.reference}`"
                data-test="select-ticket"
              />
            </td>
            <td class="px-4 py-3">
              <span class="mr-2 text-slate-400">{{ ticket.reference }}</span>
              <RouterLink
                :to="{ name: 'tickets.show', params: { workspace: slug, number: ticket.number } }"
                class="font-medium text-slate-900 hover:text-brand-700 hover:underline"
              >
                {{ ticket.subject }}
              </RouterLink>
              <TagList :tags="ticket.tags ?? []" class="mt-1" />
            </td>
            <td class="px-4 py-3 text-slate-600">{{ ticket.customer?.name ?? 'Unknown' }}</td>
            <td class="px-4 py-3"><TicketBadge kind="status" :value="ticket.status" /></td>
            <td class="px-4 py-3"><TicketBadge kind="priority" :value="ticket.priority" /></td>
            <td class="px-4 py-3"><SlaBadge :ticket="ticket" :now="now" /></td>
            <td class="px-4 py-3 text-slate-600">{{ ticket.assignee?.name ?? 'Unassigned' }}</td>
            <td class="px-4 py-3 text-slate-500">{{ since(ticket.updated_at) }}</td>
          </tr>
          <tr v-if="!loading && result && result.data.length === 0">
            <td colspan="8" class="px-4 py-12 text-center text-slate-500" data-test="empty">
              No tickets match this view.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <p class="text-xs text-slate-400">
      Press
      <kbd class="rounded border border-slate-300 px-1 font-mono">?</kbd>
      for keyboard shortcuts.
    </p>

    <ShortcutHelp v-if="showHelp" @close="showHelp = false" />

    <footer
      v-if="meta && meta.total > 0"
      class="flex items-center justify-between text-sm text-slate-500"
    >
      <p data-test="range">{{ meta.from }}–{{ meta.to }} of {{ meta.total }}</p>
      <div class="flex gap-2">
        <BaseButton
          variant="secondary"
          :disabled="meta.current_page <= 1"
          data-test="prev"
          @click="update({ page: meta.current_page - 1 })"
        >
          Previous
        </BaseButton>
        <BaseButton
          variant="secondary"
          :disabled="meta.current_page >= meta.last_page"
          data-test="next"
          @click="update({ page: meta.current_page + 1 })"
        >
          Next
        </BaseButton>
      </div>
    </footer>
  </section>
</template>
