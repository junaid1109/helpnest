<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import NotificationBell from '@/components/layout/NotificationBell.vue'
import WorkspaceSwitcher from '@/components/layout/WorkspaceSwitcher.vue'
import { useAuthStore } from '@/stores/auth'
import { useNotificationStore } from '@/stores/notifications'

const auth = useAuthStore()
const notifications = useNotificationStore()
const route = useRoute()
const router = useRouter()

const slug = computed(() => route.params.workspace as string)

const navigation = computed(() => [
  { label: 'Dashboard', to: { name: 'dashboard', params: { workspace: slug.value } } },
  { label: 'Tickets', to: { name: 'tickets', params: { workspace: slug.value } } },
  { label: 'Tags', to: { name: 'tags', params: { workspace: slug.value } } },
  { label: 'Team', to: { name: 'members', params: { workspace: slug.value } } },
  { label: 'Settings', to: { name: 'settings', params: { workspace: slug.value } } },
])

const initials = computed(() =>
  (auth.user?.name ?? '?')
    .split(' ')
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase(),
)

async function logout() {
  notifications.$reset()
  await auth.logout().catch(() => undefined)
  await router.replace({ name: 'login' })
}
</script>

<template>
  <div class="flex min-h-screen">
    <aside class="flex w-64 shrink-0 flex-col gap-6 bg-slate-900 p-4 text-slate-300">
      <div class="flex items-center gap-2 px-2 text-lg font-semibold text-white">
        <span class="grid size-8 place-items-center rounded-lg bg-brand-600">H</span>
        <span class="flex-1">HelpNest</span>
        <NotificationBell />
      </div>

      <WorkspaceSwitcher />

      <nav class="flex flex-1 flex-col gap-1">
        <RouterLink
          v-for="item in navigation"
          :key="item.label"
          :to="item.to"
          class="rounded-lg px-3 py-2 text-sm font-medium transition hover:bg-white/5 hover:text-white"
          active-class="bg-white/10 text-white"
        >
          {{ item.label }}
        </RouterLink>
      </nav>

      <div class="flex items-center gap-3 rounded-lg bg-white/5 p-3">
        <span class="grid size-9 place-items-center rounded-full bg-brand-500 text-sm text-white">
          {{ initials }}
        </span>
        <RouterLink
          :to="{ name: 'profile', params: { workspace: slug } }"
          class="min-w-0 flex-1 hover:text-white"
          title="Your profile"
        >
          <p class="truncate text-sm font-medium text-white">{{ auth.user?.name }}</p>
          <p class="truncate text-xs">{{ auth.user?.email }}</p>
        </RouterLink>
        <button class="text-xs hover:text-white" type="button" @click="logout">Log out</button>
      </div>
    </aside>

    <main class="flex-1 overflow-y-auto">
      <RouterView />
    </main>
  </div>
</template>
