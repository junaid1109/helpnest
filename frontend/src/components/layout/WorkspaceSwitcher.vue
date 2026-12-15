<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const current = computed(() => route.params.workspace as string)

function switchTo(event: Event) {
  const slug = (event.target as HTMLSelectElement).value

  if (slug === '__new') {
    router.push({ name: 'workspaces.create' })
    return
  }

  router.push({ name: 'dashboard', params: { workspace: slug } })
}
</script>

<template>
  <label class="block">
    <span class="sr-only">Workspace</span>
    <select
      :value="current"
      class="w-full rounded-lg border border-white/10 bg-white/10 px-3 py-2 text-sm text-white outline-none focus:ring-2 focus:ring-white/30"
      @change="switchTo"
    >
      <option v-for="ws in auth.workspaces" :key="ws.id" :value="ws.slug" class="text-slate-900">
        {{ ws.name }}
      </option>
      <option value="__new" class="text-slate-900">+ New workspace</option>
    </select>
  </label>
</template>
