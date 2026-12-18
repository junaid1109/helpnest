<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { invitationService } from '@/services/invitations'
import { useAuthStore } from '@/stores/auth'
import type { InvitationPreview, Workspace } from '@/types/api'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const token = computed(() => String(route.params.token))
const invitation = ref<InvitationPreview | null>(null)
const loading = ref(true)
const loadError = ref('')
const failure = ref('')
const submitting = ref(false)
const errors = ref<Record<string, string>>({})
const form = reactive({ name: '', password: '', password_confirmation: '' })

const signedInAsInvitee = computed(
  () => auth.user?.email.toLowerCase() === invitation.value?.email.toLowerCase(),
)

onMounted(async () => {
  try {
    invitation.value = await invitationService.preview(token.value)
  } catch (error) {
    loadError.value = errorMessage(error)
  } finally {
    loading.value = false
  }
})

async function joined(workspace: Workspace) {
  auth.upsertWorkspace(workspace)
  await router.replace({ name: 'dashboard', params: { workspace: workspace.slug } })
}

async function accept() {
  submitting.value = true
  failure.value = ''

  try {
    await joined(await invitationService.accept(token.value))
  } catch (error) {
    failure.value = errorMessage(error)
  } finally {
    submitting.value = false
  }
}

async function register() {
  submitting.value = true
  failure.value = ''
  errors.value = {}

  try {
    const result = await invitationService.register(token.value, form)
    await auth.signInWithToken(result.token)
    await joined(result.workspace)
  } catch (error) {
    errors.value = validationErrors(error)
    if (Object.keys(errors.value).length === 0) {
      failure.value = errorMessage(error)
    }
  } finally {
    submitting.value = false
  }
}

async function switchAccount() {
  await auth.logout()
}
</script>

<template>
  <AuthLayout
    :title="invitation ? `Join ${invitation.workspace.name}` : 'Workspace invitation'"
    :subtitle="
      invitation
        ? `${invitation.invited_by ?? 'A teammate'} invited ${invitation.email} as ${invitation.role}.`
        : undefined
    "
  >
    <p v-if="loading" class="text-sm text-slate-500">Checking your invitation…</p>

    <div v-else-if="loadError" class="space-y-4" data-test="load-error">
      <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ loadError }}</p>
      <p class="text-sm text-slate-500">Ask the person who invited you to send a new link.</p>
    </div>

    <template v-else-if="invitation">
      <p v-if="failure" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
        {{ failure }}
      </p>

      <div v-if="auth.isAuthenticated" class="space-y-4">
        <template v-if="signedInAsInvitee">
          <BaseButton block :loading="submitting" data-test="accept" @click="accept">
            Accept invitation
          </BaseButton>
        </template>
        <template v-else>
          <p class="text-sm text-slate-600" data-test="wrong-account">
            You're signed in as {{ auth.user?.email }}, but this invitation is for
            {{ invitation.email }}.
          </p>
          <BaseButton block variant="secondary" @click="switchAccount">
            Sign in with another account
          </BaseButton>
        </template>
      </div>

      <div v-else-if="invitation.has_account" class="space-y-4" data-test="sign-in-prompt">
        <p class="text-sm text-slate-600">
          You already have a HelpNest account. Sign in to accept the invitation.
        </p>
        <RouterLink
          :to="{ name: 'login', query: { redirect: route.fullPath } }"
          class="block rounded-lg bg-brand-600 px-4 py-2 text-center text-sm font-medium text-white hover:bg-brand-700"
        >
          Sign in to accept
        </RouterLink>
      </div>

      <form
        v-else
        class="space-y-4"
        novalidate
        data-test="register-form"
        @submit.prevent="register"
      >
        <BaseInput :model-value="invitation.email" label="Email" type="email" disabled />
        <BaseInput
          v-model="form.name"
          label="Your name"
          autocomplete="name"
          :error="errors.name"
          required
        />
        <BaseInput
          v-model="form.password"
          label="Password"
          type="password"
          autocomplete="new-password"
          :error="errors.password"
          required
        />
        <BaseInput
          v-model="form.password_confirmation"
          label="Confirm password"
          type="password"
          autocomplete="new-password"
          required
        />
        <BaseButton type="submit" block :loading="submitting">Create account and join</BaseButton>
      </form>
    </template>
  </AuthLayout>
</template>
