<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()

const form = reactive({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  workspace_name: '',
})
const errors = ref<Record<string, string>>({})
const failure = ref('')
const submitting = ref(false)

async function submit() {
  submitting.value = true
  errors.value = {}
  failure.value = ''

  try {
    const workspace = await auth.register(form)
    await router.replace({ name: 'dashboard', params: { workspace: workspace.slug } })
  } catch (error) {
    errors.value = validationErrors(error)
    if (Object.keys(errors.value).length === 0) {
      failure.value = errorMessage(error)
    }
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <AuthLayout title="Start your free workspace" subtitle="Set up your support team in a minute.">
    <form class="space-y-4" novalidate @submit.prevent="submit">
      <BaseInput v-model="form.name" label="Your name" autocomplete="name" :error="errors.name" />
      <BaseInput
        v-model="form.email"
        label="Work email"
        type="email"
        autocomplete="email"
        :error="errors.email"
      />
      <BaseInput
        v-model="form.workspace_name"
        label="Company or team name"
        placeholder="Acme Support"
        :error="errors.workspace_name"
      />
      <BaseInput
        v-model="form.password"
        label="Password"
        type="password"
        autocomplete="new-password"
        :error="errors.password"
      />
      <BaseInput
        v-model="form.password_confirmation"
        label="Confirm password"
        type="password"
        autocomplete="new-password"
      />
      <p v-if="failure" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
        {{ failure }}
      </p>
      <BaseButton type="submit" block :loading="submitting">Create workspace</BaseButton>
    </form>
    <p class="text-center text-sm text-slate-500">
      Already have an account?
      <RouterLink :to="{ name: 'login' }" class="font-medium text-brand-600 hover:underline">
        Sign in
      </RouterLink>
    </p>
  </AuthLayout>
</template>
