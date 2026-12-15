<script setup lang="ts">
import { computed } from 'vue'

import PageHeader from '@/components/ui/PageHeader.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { workspace } = useCurrentWorkspace()

const firstName = computed(() => auth.user?.name.split(' ')[0] ?? '')

const checklist = computed(() => [
  { label: 'Create your workspace', done: true },
  { label: 'Invite your team', done: (workspace.value?.members_count ?? 1) > 1 },
  { label: 'Connect a support email', done: false },
  { label: 'Answer your first ticket', done: false },
])
</script>

<template>
  <PageHeader
    :title="`Good to see you, ${firstName}`"
    :description="`Here is what is happening in ${workspace?.name ?? 'your workspace'}.`"
  />

  <section class="grid gap-4 p-8 sm:grid-cols-2 xl:grid-cols-4">
    <article
      v-for="stat in [
        { label: 'Open tickets', value: 0 },
        { label: 'Waiting on customer', value: 0 },
        { label: 'Breaching SLA', value: 0 },
        { label: 'Solved this week', value: 0 },
      ]"
      :key="stat.label"
      class="rounded-xl border border-slate-200 bg-white p-5"
    >
      <p class="text-sm text-slate-500">{{ stat.label }}</p>
      <p class="mt-2 text-3xl font-semibold text-slate-900">{{ stat.value }}</p>
    </article>
  </section>

  <section class="px-8 pb-8">
    <div class="rounded-xl border border-slate-200 bg-white p-6">
      <h2 class="font-semibold text-slate-900">Getting started</h2>
      <ul class="mt-4 space-y-3">
        <li v-for="item in checklist" :key="item.label" class="flex items-center gap-3 text-sm">
          <span
            class="grid size-5 place-items-center rounded-full border text-xs"
            :class="item.done ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-slate-300'"
          >
            <template v-if="item.done">✓</template>
          </span>
          <span :class="item.done ? 'text-slate-400 line-through' : 'text-slate-700'">
            {{ item.label }}
          </span>
        </li>
      </ul>
    </div>
  </section>
</template>
