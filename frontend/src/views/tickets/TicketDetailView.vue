<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import ConversationThread from '@/components/tickets/ConversationThread.vue'
import MessageComposer from '@/components/tickets/MessageComposer.vue'
import PresenceBanner from '@/components/tickets/PresenceBanner.vue'
import TagList from '@/components/tickets/TagList.vue'
import SlaBadge from '@/components/tickets/SlaBadge.vue'
import TicketBadge from '@/components/tickets/TicketBadge.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { useHotkeys } from '@/composables/useHotkeys'
import { useNow } from '@/composables/useNow'
import { useTicketPresence } from '@/composables/useTicketPresence'
import { errorMessage } from '@/lib/http'
import { priorityLabels, statusLabels } from '@/lib/ticketViews'
import { ticketService } from '@/services/tickets'
import { useAuthStore } from '@/stores/auth'
import type { Ticket, TicketMessage, TicketPriority, TicketStatus } from '@/types/api'

const route = useRoute()
const now = useNow()

function when(date: string) {
  return new Date(date).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}
const auth = useAuthStore()
const { slug } = useCurrentWorkspace()

const number = computed(() => Number(route.params.number))
const ticket = ref<Ticket | null>(null)
const messages = ref<TicketMessage[]>([])
const loading = ref(true)
const loadError = ref('')
const actionError = ref('')
const busy = ref(false)
const router = useRouter()
const composer = ref<InstanceType<typeof MessageComposer> | null>(null)
const composing = ref(false)
const { viewers } = useTicketPresence(slug, number, composing)

async function load() {
  loading.value = true
  loadError.value = ''

  try {
    const [found, conversation] = await Promise.all([
      ticketService.get(slug.value, number.value),
      ticketService.messages(slug.value, number.value),
    ])
    ticket.value = found
    messages.value = conversation
  } catch (e) {
    loadError.value = errorMessage(e)
  } finally {
    loading.value = false
  }

  // Arriving with ?reply=1 (the inbox "r" shortcut) puts the cursor in the reply box.
  if (ticket.value && route.query.reply) {
    await nextTick()
    composer.value?.focusReply()
  }
}

watch(() => [slug.value, number.value], load, { immediate: true })

async function act(change: () => Promise<Ticket>) {
  busy.value = true
  actionError.value = ''

  try {
    ticket.value = { ...ticket.value!, ...(await change()) }
  } catch (e) {
    actionError.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

function changeStatus(event: Event) {
  const status = (event.target as HTMLSelectElement).value as TicketStatus
  if (status && status !== ticket.value?.status) {
    void act(() => ticketService.setStatus(slug.value, number.value, status))
  }
}

useHotkeys({
  r: () => composer.value?.focusReply(),
  u: () => router.push({ name: 'tickets', params: { workspace: slug.value } }),
})

function changePriority(event: Event) {
  const priority = (event.target as HTMLSelectElement).value as TicketPriority
  if (priority !== ticket.value?.priority) {
    void act(() => ticketService.update(slug.value, number.value, { priority }))
  }
}

const assignedToMe = computed(() => ticket.value?.assignee?.id === auth.user?.id)

function toggleMine() {
  void act(() => ticketService.assign(slug.value, number.value, assignedToMe.value ? null : 'me'))
}

function onSent(message: TicketMessage) {
  messages.value = [...messages.value, message]

  if (message.type === 'reply') {
    // A first reply sets the response time on the server, so refresh the ticket quietly.
    void ticketService.get(slug.value, number.value).then((fresh) => (ticket.value = fresh))
  }
}
</script>

<template>
  <div v-if="loading" class="p-8 text-sm text-slate-500">Loading ticket…</div>

  <div v-else-if="loadError" class="space-y-3 p-8" data-test="load-error">
    <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ loadError }}</p>
    <RouterLink :to="{ name: 'tickets', params: { workspace: slug } }" class="text-sm underline">
      Back to tickets
    </RouterLink>
  </div>

  <template v-else-if="ticket">
    <header class="border-b border-slate-200 bg-white px-8 py-6">
      <RouterLink
        :to="{ name: 'tickets', params: { workspace: slug } }"
        class="text-xs text-slate-500 hover:text-slate-800"
      >
        ← Tickets
      </RouterLink>
      <h1 class="mt-2 text-xl font-semibold text-slate-900" data-test="subject">
        <span class="mr-2 text-slate-400">{{ ticket.reference }}</span>{{ ticket.subject }}
      </h1>
      <div class="mt-2 flex gap-2">
        <TicketBadge kind="status" :value="ticket.status" />
        <TicketBadge kind="priority" :value="ticket.priority" />
        <SlaBadge :ticket="ticket" :now="now" />
        <TagList :tags="ticket.tags ?? []" />
      </div>
    </header>

    <div class="grid gap-6 p-8 lg:grid-cols-[1fr_18rem]">
      <section class="space-y-6">
        <PresenceBanner :viewers="viewers" />
        <ConversationThread :messages="messages" :workspace="slug" :number="ticket.number" />
        <MessageComposer
          ref="composer"
          :workspace="slug"
          :number="ticket.number"
          :replies-locked="ticket.status === 'closed'"
          @sent="onSent"
          @composing="composing = $event"
        />
      </section>

      <aside class="space-y-4 text-sm">
        <p v-if="actionError" class="rounded-lg bg-red-50 px-3 py-2 text-red-700">
          {{ actionError }}
        </p>

        <dl class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
          <div>
            <dt class="text-xs text-slate-500">Customer</dt>
            <dd class="font-medium text-slate-900" data-test="customer">
              <RouterLink
                v-if="ticket.customer"
                :to="{
                  name: 'customers.show',
                  params: { workspace: slug, id: ticket.customer.id },
                }"
                class="hover:text-brand-700 hover:underline"
              >
                {{ ticket.customer.name }}
              </RouterLink>
              <template v-else>Unknown</template>
            </dd>
            <dd v-if="ticket.customer" class="text-slate-500">{{ ticket.customer.email }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500"><label for="priority-change">Priority</label></dt>
            <dd>
              <select
                id="priority-change"
                :value="ticket.priority"
                :disabled="busy"
                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5"
                data-test="priority-change"
                @change="changePriority"
              >
                <option v-for="(label, value) in priorityLabels" :key="value" :value="value">
                  {{ label }}
                </option>
              </select>
            </dd>
          </div>
          <div v-if="ticket.sla" data-test="sla-details">
            <dt class="text-xs text-slate-500">SLA</dt>
            <dd class="mt-1 space-y-1">
              <p :class="{ 'text-red-700': ticket.sla.first_response_breached }">
                First reply
                <span v-if="ticket.first_responded_at"
                  >sent {{ when(ticket.first_responded_at) }}</span
                >
                <span v-else-if="ticket.sla.first_response_due_at">
                  due {{ when(ticket.sla.first_response_due_at) }}
                </span>
                <span v-else>has no target</span>
                <span v-if="ticket.sla.first_response_breached"> (missed)</span>
              </p>
              <p :class="{ 'text-red-700': ticket.sla.resolution_breached }">
                Resolution
                <span v-if="ticket.sla.resolution_due_at">
                  due {{ when(ticket.sla.resolution_due_at) }}
                </span>
                <span v-else>has no target</span>
                <span v-if="ticket.sla.resolution_breached"> (missed)</span>
                <span
                  v-else-if="ticket.sla.paused && ticket.status !== 'closed'"
                  class="text-slate-500"
                >
                  (clock stopped)
                </span>
              </p>
            </dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Assignee</dt>
            <dd class="flex items-center justify-between gap-2">
              <span data-test="assignee">{{ ticket.assignee?.name ?? 'Unassigned' }}</span>
              <button
                type="button"
                class="text-xs text-brand-700 hover:underline disabled:opacity-50"
                :disabled="busy"
                data-test="toggle-mine"
                @click="toggleMine"
              >
                {{ assignedToMe ? 'Unassign me' : 'Assign to me' }}
              </button>
            </dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">
              <label for="status-change">Status</label>
            </dt>
            <dd>
              <select
                id="status-change"
                :value="ticket.status"
                :disabled="busy || ticket.next_statuses.length === 0"
                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5"
                data-test="status-change"
                @change="changeStatus"
              >
                <option :value="ticket.status">{{ statusLabels[ticket.status] }}</option>
                <option v-for="next in ticket.next_statuses" :key="next" :value="next">
                  {{ statusLabels[next] }}
                </option>
              </select>
            </dd>
          </div>
        </dl>
      </aside>
    </div>
  </template>
</template>
