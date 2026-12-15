<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const form = reactive({ email: '', password: '' })
const errors = ref<Record<string, string>>({})
const failure = ref('')
const submitting = ref(false)

async function submit() {
  submitting.value = true
  errors.value = {}
  failure.value = ''

  try {
    await auth.login(form)
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    await router.replace(redirect)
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
  <AuthLayout title="Welcome back" subtitle="Sign in to your HelpNest workspace.">
    <form class="space-y-4" novalidate @submit.prevent="submit">
      <BaseInput
        v-model="form.email"
        label="Email"
        type="email"
        autocomplete="email"
        :error="errors.email"
        required
      />
      <BaseInput
        v-model="form.password"
        label="Password"
        type="password"
        autocomplete="current-password"
        :error="errors.password"
        required
      />
      <p v-if="failure" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
        {{ failure }}
      </p>
      <BaseButton type="submit" block :loading="submitting">Sign in</BaseButton>
    </form>
    <p class="text-center text-sm text-slate-500">
      New to HelpNest?
      <RouterLink :to="{ name: 'register' }" class="font-medium text-brand-600 hover:underline">
        Create an account
      </RouterLink>
    </p>
  </AuthLayout>
</template>
