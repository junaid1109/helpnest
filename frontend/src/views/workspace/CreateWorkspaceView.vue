<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import { validationErrors } from '@/lib/http'
import { workspaceService } from '@/services/workspaces'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()

const name = ref('')
const errors = ref<Record<string, string>>({})
const saving = ref(false)

async function submit() {
  saving.value = true
  errors.value = {}

  try {
    const workspace = await workspaceService.create({
      name: name.value,
      timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    })
    auth.upsertWorkspace({ ...workspace, role: 'owner' })
    await router.push({ name: 'dashboard', params: { workspace: workspace.slug } })
  } catch (e) {
    errors.value = validationErrors(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <AuthLayout
    title="Create a workspace"
    subtitle="Each workspace has its own inbox, team and plan."
  >
    <form class="space-y-4" @submit.prevent="submit">
      <BaseInput
        v-model="name"
        label="Workspace name"
        placeholder="Globex Support"
        :error="errors.name"
      />
      <BaseButton type="submit" block :loading="saving">Create workspace</BaseButton>
    </form>
  </AuthLayout>
</template>
