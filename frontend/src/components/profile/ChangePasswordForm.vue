<script setup lang="ts">
import { reactive, ref } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { profileService } from '@/services/profile'

const form = reactive({ current_password: '', password: '', password_confirmation: '' })
const errors = ref<Record<string, string>>({})
const status = ref('')
const saving = ref(false)

async function save() {
  saving.value = true
  errors.value = {}
  status.value = ''

  try {
    const result = await profileService.changePassword({ ...form })
    Object.assign(form, { current_password: '', password: '', password_confirmation: '' })
    status.value =
      result.other_sessions_revoked > 0
        ? `Password updated. You were signed out on ${result.other_sessions_revoked} other device(s).`
        : 'Password updated.'
  } catch (error) {
    errors.value = validationErrors(error)
    if (Object.keys(errors.value).length === 0) {
      status.value = errorMessage(error)
    }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <form
    class="space-y-5 rounded-xl border border-slate-200 bg-white p-6"
    novalidate
    @submit.prevent="save"
  >
    <div class="space-y-1">
      <h2 class="text-sm font-semibold text-slate-900">Password</h2>
      <p class="text-sm text-slate-500">Changing it signs you out on your other devices.</p>
    </div>
    <BaseInput
      v-model="form.current_password"
      label="Current password"
      type="password"
      autocomplete="current-password"
      :error="errors.current_password"
    />
    <BaseInput
      v-model="form.password"
      label="New password"
      type="password"
      autocomplete="new-password"
      :error="errors.password"
    />
    <BaseInput
      v-model="form.password_confirmation"
      label="Confirm new password"
      type="password"
      autocomplete="new-password"
    />
    <div class="flex items-center gap-3">
      <BaseButton type="submit" :loading="saving">Update password</BaseButton>
      <p v-if="status" class="text-sm text-slate-500" data-test="status">{{ status }}</p>
    </div>
  </form>
</template>
