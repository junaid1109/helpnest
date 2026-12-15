<script setup lang="ts">
import { reactive, ref, watchEffect } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { errorMessage, validationErrors } from '@/lib/http'
import { workspaceService } from '@/services/workspaces'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { slug, workspace, canManage } = useCurrentWorkspace()

const form = reactive({ name: '', timezone: 'UTC' })
const errors = ref<Record<string, string>>({})
const status = ref('')
const saving = ref(false)

const timezones = Intl.supportedValuesOf('timeZone')

watchEffect(() => {
  if (workspace.value) {
    form.name = workspace.value.name
    form.timezone = workspace.value.timezone
  }
})

async function save() {
  saving.value = true
  errors.value = {}
  status.value = ''

  try {
    auth.upsertWorkspace(await workspaceService.update(slug.value, form))
    status.value = 'Settings saved.'
  } catch (e) {
    errors.value = validationErrors(e)
    status.value = Object.keys(errors.value).length ? '' : errorMessage(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <PageHeader title="Workspace settings" description="Name, time zone and general preferences." />

  <section class="max-w-xl p-8">
    <form class="space-y-5 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="save">
      <fieldset :disabled="!canManage" class="space-y-5">
        <BaseInput v-model="form.name" label="Workspace name" :error="errors.name" />
        <label class="block space-y-1">
          <span class="text-sm font-medium text-slate-700">Time zone</span>
          <select
            v-model="form.timezone"
            class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
          >
            <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
          </select>
        </label>
      </fieldset>
      <div class="flex items-center gap-3">
        <BaseButton type="submit" :loading="saving" :disabled="!canManage">Save changes</BaseButton>
        <p v-if="status" class="text-sm text-slate-500">{{ status }}</p>
      </div>
      <p v-if="!canManage" class="text-xs text-slate-500">
        Only owners and admins can change workspace settings.
      </p>
    </form>
  </section>
</template>
