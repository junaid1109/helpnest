<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { workspaceService } from '@/services/workspaces'
import type { Member, Workspace } from '@/types/api'

const props = defineProps<{ workspace: string }>()
const emit = defineEmits<{ transferred: [workspace: Workspace] }>()

const members = ref<Member[]>([])
const form = reactive<{ user_id: number | null; password: string }>({ user_id: null, password: '' })
const errors = ref<Record<string, string>>({})
const failure = ref('')
const submitting = ref(false)

const candidates = computed(() => members.value.filter((member) => member.role !== 'owner'))
const selected = computed(() => candidates.value.find((member) => member.id === form.user_id))

onMounted(async () => {
  try {
    members.value = await workspaceService.members(props.workspace)
  } catch (error) {
    failure.value = errorMessage(error)
  }
})

async function submit() {
  if (!selected.value) return
  if (!window.confirm(`Make ${selected.value.name} the owner? You will become an admin.`)) return

  submitting.value = true
  errors.value = {}
  failure.value = ''

  try {
    const workspace = await workspaceService.transferOwnership(props.workspace, {
      user_id: selected.value.id,
      password: form.password,
    })
    form.password = ''
    emit('transferred', workspace)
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
  <form
    class="space-y-4 rounded-xl border border-red-200 bg-white p-6"
    novalidate
    @submit.prevent="submit"
  >
    <div class="space-y-1">
      <h2 class="text-sm font-semibold text-slate-900">Transfer ownership</h2>
      <p class="text-sm text-slate-500">
        The new owner gets billing and deletion rights. You stay on the team as an admin.
      </p>
    </div>

    <p v-if="!candidates.length" class="text-sm text-slate-500" data-test="no-candidates">
      Invite a teammate first. Ownership can only go to an existing member.
    </p>

    <template v-else>
      <label class="block space-y-1">
        <span class="text-sm font-medium text-slate-700">New owner</span>
        <select
          v-model="form.user_id"
          class="block w-full rounded-lg border bg-white px-3 py-2 text-sm"
          :class="errors.user_id ? 'border-red-400' : 'border-slate-300'"
        >
          <option :value="null" disabled>Choose a member</option>
          <option v-for="member in candidates" :key="member.id" :value="member.id">
            {{ member.name }} ({{ member.email }})
          </option>
        </select>
        <span v-if="errors.user_id" class="text-xs text-red-600">{{ errors.user_id }}</span>
      </label>
      <BaseInput
        v-model="form.password"
        label="Your password"
        type="password"
        autocomplete="current-password"
        :error="errors.password"
        required
      />
      <BaseButton
        type="submit"
        variant="danger"
        :loading="submitting"
        :disabled="!selected || !form.password"
      >
        Transfer ownership
      </BaseButton>
    </template>

    <p v-if="failure" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ failure }}</p>
  </form>
</template>
