<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { errorMessage } from '@/lib/http'
import { profileService, type NotificationPreferences } from '@/services/profile'

const preferences = ref<NotificationPreferences | null>(null)
const saving = ref<string | null>(null)
const error = ref('')

onMounted(async () => {
  try {
    preferences.value = await profileService.notificationPreferences()
  } catch (e) {
    error.value = errorMessage(e)
  }
})

/** Each switch saves on its own, so there is no Save button to forget. */
async function toggle(kind: string, email: boolean) {
  saving.value = kind
  error.value = ''
  const previous = preferences.value![kind]!.email
  preferences.value![kind]!.email = email
  try {
    preferences.value = await profileService.updateNotificationPreferences({ [kind]: { email } })
  } catch (e) {
    preferences.value![kind]!.email = previous
    error.value = errorMessage(e)
  } finally {
    saving.value = null
  }
}
</script>

<template>
  <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
    <div>
      <h2 class="text-sm font-semibold text-slate-900">Email notifications</h2>
      <p class="text-sm text-slate-500">
        The bell always shows everything. Choose what also reaches your inbox.
      </p>
    </div>

    <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" data-test="error">
      {{ error }}
    </p>

    <ul v-if="preferences" class="divide-y divide-slate-100">
      <li
        v-for="(choice, kind) in preferences"
        :key="kind"
        class="flex items-center justify-between gap-4 py-3"
      >
        <label :for="`email-${kind}`" class="text-sm text-slate-700">{{ choice.label }}</label>
        <input
          :id="`email-${kind}`"
          type="checkbox"
          class="size-4 accent-brand-600"
          :checked="choice.email"
          :disabled="saving === kind"
          :data-test="`email-${kind}`"
          @change="toggle(String(kind), ($event.target as HTMLInputElement).checked)"
        />
      </li>
    </ul>
    <p v-else-if="!error" class="text-sm text-slate-500">Loading…</p>
  </section>
</template>
