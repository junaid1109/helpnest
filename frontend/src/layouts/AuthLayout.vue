<script setup lang="ts">
defineProps<{ title: string; subtitle?: string }>()
</script>

<template>
  <div class="flex min-h-screen">
    <aside
      class="hidden w-2/5 flex-col justify-between bg-gradient-to-br from-brand-600 to-indigo-800 p-12 text-white lg:flex"
    >
      <div class="flex items-center gap-2 text-lg font-semibold">
        <span class="grid size-8 place-items-center rounded-lg bg-white/15">H</span>
        HelpNest
      </div>
      <div class="space-y-4">
        <h2 class="text-3xl font-semibold leading-tight">
          Every customer conversation, in one calm inbox.
        </h2>
        <p class="text-brand-100">
          Shared inbox, SLAs, canned replies and reporting for support teams that care.
        </p>
      </div>
      <p class="text-sm text-brand-100">© {{ new Date().getFullYear() }} HelpNest</p>
    </aside>

    <main class="flex flex-1 items-center justify-center p-6">
      <div class="w-full max-w-sm space-y-6">
        <div class="space-y-1">
          <h1 class="text-2xl font-bold text-slate-900">{{ title }}</h1>
          <p v-if="subtitle" class="text-sm text-slate-500">{{ subtitle }}</p>
        </div>
        <slot />
      </div>
    </main>
  </div>
</template>
