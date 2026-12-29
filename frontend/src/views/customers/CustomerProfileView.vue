<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import TicketBadge from '@/components/tickets/TicketBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { errorMessage, validationErrors } from '@/lib/http'
import { customerService } from '@/services/customers'
import { ticketService } from '@/services/tickets'
import type { Customer, Paginated, Ticket } from '@/types/api'

const route = useRoute()
const { slug } = useCurrentWorkspace()

const id = computed(() => Number(route.params.id))
const customer = ref<Customer | null>(null)
const history = ref<Paginated<Ticket> | null>(null)
const page = ref(1)
const loadError = ref('')
const editing = ref(false)
const saving = ref(false)
const errors = ref<Record<string, string>>({})
const form = reactive({ name: '', email: '', phone: '', company: '', timezone: '' })

const timezones = Intl.supportedValuesOf('timeZone')

async function loadHistory() {
  history.value = await ticketService.list(slug.value, {
    customer: id.value,
    sort: 'newest',
    page: page.value,
    per_page: 10,
  })
}

async function load() {
  loadError.value = ''
  page.value = 1
  try {
    const [found] = await Promise.all([customerService.get(slug.value, id.value), loadHistory()])
    customer.value = found
  } catch (e) {
    loadError.value = errorMessage(e)
  }
}

watch(() => [slug.value, id.value], load, { immediate: true })
watch(page, () => void loadHistory())

function startEditing() {
  const current = customer.value!
  Object.assign(form, {
    name: current.name,
    email: current.email,
    phone: current.phone ?? '',
    company: current.company ?? '',
    timezone: current.timezone ?? '',
  })
  errors.value = {}
  editing.value = true
}

async function save() {
  saving.value = true
  errors.value = {}
  try {
    customer.value = await customerService.update(slug.value, id.value, {
      name: form.name,
      email: form.email,
      phone: form.phone || null,
      company: form.company || null,
      timezone: form.timezone || null,
    })
    editing.value = false
  } catch (e) {
    errors.value = validationErrors(e)
    if (Object.keys(errors.value).length === 0) errors.value = { name: errorMessage(e) }
  } finally {
    saving.value = false
  }
}

function localTime(timezone: string) {
  return new Date().toLocaleTimeString(undefined, { timeZone: timezone, timeStyle: 'short' })
}

function when(date: string) {
  return new Date(date).toLocaleDateString(undefined, { dateStyle: 'medium' })
}
</script>

<template>
  <div v-if="loadError" class="space-y-3 p-8" data-test="load-error">
    <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ loadError }}</p>
    <RouterLink :to="{ name: 'tickets', params: { workspace: slug } }" class="text-sm underline">
      Back to tickets
    </RouterLink>
  </div>

  <div v-else-if="!customer" class="p-8 text-sm text-slate-500">Loading customer…</div>

  <template v-else>
    <header class="border-b border-slate-200 bg-white px-8 py-6">
      <h1 class="text-xl font-semibold text-slate-900" data-test="name">{{ customer.name }}</h1>
      <p class="mt-1 text-sm text-slate-500">
        {{ customer.email }}<span v-if="customer.company"> · {{ customer.company }}</span>
      </p>
    </header>

    <div class="grid gap-6 p-8 lg:grid-cols-[18rem_1fr]">
      <aside class="space-y-4 text-sm">
        <dl class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-4">
          <div>
            <dt class="text-xs text-slate-500">Tickets</dt>
            <dd class="text-lg font-semibold" data-test="tickets-count">
              {{ customer.tickets_count ?? 0 }}
            </dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Open</dt>
            <dd class="text-lg font-semibold" data-test="open-count">
              {{ customer.open_tickets_count ?? 0 }}
            </dd>
          </div>
          <div class="col-span-2">
            <dt class="text-xs text-slate-500">Last in touch</dt>
            <dd>{{ customer.last_contacted_at ? when(customer.last_contacted_at) : 'Not yet' }}</dd>
          </div>
          <div v-if="customer.phone" class="col-span-2">
            <dt class="text-xs text-slate-500">Phone</dt>
            <dd>{{ customer.phone }}</dd>
          </div>
          <div v-if="customer.timezone" class="col-span-2">
            <dt class="text-xs text-slate-500">Local time</dt>
            <dd data-test="local-time">
              {{ localTime(customer.timezone) }} ({{ customer.timezone }})
            </dd>
          </div>
        </dl>

        <BaseButton
          v-if="!editing"
          variant="secondary"
          block
          data-test="edit"
          @click="startEditing"
        >
          Edit details
        </BaseButton>

        <form
          v-else
          class="space-y-3 rounded-xl border border-slate-200 bg-white p-4"
          novalidate
          data-test="edit-form"
          @submit.prevent="save"
        >
          <BaseInput v-model="form.name" label="Name" :error="errors.name" />
          <BaseInput v-model="form.email" label="Email" type="email" :error="errors.email" />
          <BaseInput v-model="form.phone" label="Phone" :error="errors.phone" />
          <BaseInput v-model="form.company" label="Company" :error="errors.company" />
          <label class="block space-y-1">
            <span class="text-sm font-medium text-slate-700">Time zone</span>
            <select
              v-model="form.timezone"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
            >
              <option value="">Not set</option>
              <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
            </select>
          </label>
          <div class="flex gap-2">
            <BaseButton type="submit" :loading="saving">Save</BaseButton>
            <BaseButton variant="ghost" @click="editing = false">Cancel</BaseButton>
          </div>
        </form>
      </aside>

      <section class="space-y-3">
        <h2 class="text-sm font-semibold text-slate-900">Ticket history</h2>
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
          <li
            v-for="ticket in history?.data ?? []"
            :key="ticket.id"
            class="flex flex-wrap items-center gap-3 px-4 py-3 text-sm"
            data-test="history-row"
          >
            <RouterLink
              :to="{ name: 'tickets.show', params: { workspace: slug, number: ticket.number } }"
              class="min-w-0 flex-1 truncate font-medium text-slate-900 hover:text-brand-700"
            >
              <span class="mr-2 text-slate-400">{{ ticket.reference }}</span>{{ ticket.subject }}
            </RouterLink>
            <TicketBadge kind="status" :value="ticket.status" />
            <span class="text-xs text-slate-500">{{ when(ticket.created_at) }}</span>
          </li>
          <li
            v-if="history && history.data.length === 0"
            class="px-4 py-6 text-sm text-slate-500"
            data-test="no-history"
          >
            No tickets from this customer yet.
          </li>
        </ul>
        <div v-if="history && history.meta.last_page > 1" class="flex justify-end gap-2">
          <BaseButton variant="secondary" :disabled="page <= 1" @click="page--">Newer</BaseButton>
          <BaseButton
            variant="secondary"
            :disabled="page >= history.meta.last_page"
            data-test="older"
            @click="page++"
          >
            Older
          </BaseButton>
        </div>
      </section>
    </div>
  </template>
</template>
