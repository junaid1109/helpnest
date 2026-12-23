<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import TicketBadge from '@/components/tickets/TicketBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { errorMessage } from '@/lib/http'
import {
  apiQuery,
  type InboxState,
  priorityLabels,
  routeQuery,
  savedViews,
  stateFromRoute,
  statusLabels,
} from '@/lib/ticketViews'
import { ticketService } from '@/services/tickets'
import type { Paginated, Ticket } from '@/types/api'

const route = useRoute()
const router = useRouter()
const { slug } = useCurrentWorkspace()

const state = computed(() => stateFromRoute(route.query))
const result = ref<Paginated<Ticket> | null>(null)
const loading = ref(false)
const error = ref('')
const search = ref(state.value.q)

let latest = 0

async function load() {
  const request = ++latest
  loading.value = true
  error.value = ''

  try {
    const page = await ticketService.list(slug.value, apiQuery(state.value))
    // Ignore answers to filters the user has already moved away from.
    if (request === latest) result.value = page
  } catch (e) {
    if (request === latest) error.value = errorMessage(e)
  } finally {
    if (request === latest) loading.value = false
  }
}

function update(changes: Partial<InboxState>) {
  const next = { ...state.value, page: 1, ...changes }
  router.push({ query: routeQuery(next) })
}

function submitSearch() {
  update({ q: search.value.trim() })
}

watch(() => [slug.value, route.query], load, { immediate: true, deep: true })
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
          v-model="search"
          type="search"
          placeholder="Search by subject or #number"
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
    </div>

    <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="px-4 py-3 font-medium">Ticket</th>
            <th class="px-4 py-3 font-medium">Customer</th>
            <th class="px-4 py-3 font-medium">Status</th>
            <th class="px-4 py-3 font-medium">Priority</th>
            <th class="px-4 py-3 font-medium">Assignee</th>
            <th class="px-4 py-3 font-medium">Updated</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100" :class="{ 'opacity-60': loading }">
          <tr v-for="ticket in result?.data ?? []" :key="ticket.id" data-test="ticket-row">
            <td class="px-4 py-3">
              <span class="mr-2 text-slate-400">{{ ticket.reference }}</span>
              <RouterLink
                :to="{ name: 'tickets.show', params: { workspace: slug, number: ticket.number } }"
                class="font-medium text-slate-900 hover:text-brand-700 hover:underline"
              >
                {{ ticket.subject }}
              </RouterLink>
            </td>
            <td class="px-4 py-3 text-slate-600">{{ ticket.customer?.name ?? 'Unknown' }}</td>
            <td class="px-4 py-3"><TicketBadge kind="status" :value="ticket.status" /></td>
            <td class="px-4 py-3"><TicketBadge kind="priority" :value="ticket.priority" /></td>
            <td class="px-4 py-3 text-slate-600">{{ ticket.assignee?.name ?? 'Unassigned' }}</td>
            <td class="px-4 py-3 text-slate-500">{{ since(ticket.updated_at) }}</td>
          </tr>
          <tr v-if="!loading && result && result.data.length === 0">
            <td colspan="6" class="px-4 py-12 text-center text-slate-500" data-test="empty">
              No tickets match this view.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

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
