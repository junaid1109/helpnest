<script setup lang="ts">
import { computed, reactive, ref } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { profileService } from '@/services/profile'
import type { User } from '@/types/api'

const props = defineProps<{ user: User }>()
const emit = defineEmits<{ saved: [user: User] }>()

const form = reactive({ name: props.user.name, email: props.user.email, current_password: '' })
const errors = ref<Record<string, string>>({})
const status = ref('')
const saving = ref(false)

const emailChanged = computed(
  () => form.email.trim().toLowerCase() !== props.user.email.toLowerCase(),
)

async function save() {
  saving.value = true
  errors.value = {}
  status.value = ''

  try {
    const user = await profileService.update({
      name: form.name,
      email: form.email,
      ...(emailChanged.value ? { current_password: form.current_password } : {}),
    })
    form.email = user.email
    form.current_password = ''
    status.value = user.email_verified_at
      ? 'Profile saved.'
      : 'Profile saved. Please verify your new email address.'
    emit('saved', user)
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
    <h2 class="text-sm font-semibold text-slate-900">Personal details</h2>
    <BaseInput v-model="form.name" label="Name" autocomplete="name" :error="errors.name" />
    <BaseInput
      v-model="form.email"
      label="Email"
      type="email"
      autocomplete="email"
      :error="errors.email"
    />
    <BaseInput
      v-if="emailChanged"
      v-model="form.current_password"
      label="Current password"
      type="password"
      autocomplete="current-password"
      :error="errors.current_password"
      data-test="current-password"
    />
    <div class="flex items-center gap-3">
      <BaseButton type="submit" :loading="saving">Save profile</BaseButton>
      <p v-if="status" class="text-sm text-slate-500" data-test="status">{{ status }}</p>
    </div>
  </form>
</template>
