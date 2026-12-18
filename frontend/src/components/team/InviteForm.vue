<script setup lang="ts">
import { reactive, ref } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { invitationService, type InvitableRole } from '@/services/invitations'
import type { Invitation } from '@/types/api'

const props = defineProps<{ workspace: string }>()
const emit = defineEmits<{ sent: [invitation: Invitation] }>()

const form = reactive<{ email: string; role: InvitableRole }>({ email: '', role: 'agent' })
const errors = ref<Record<string, string>>({})
const status = ref('')
const sending = ref(false)

async function submit() {
  sending.value = true
  errors.value = {}
  status.value = ''

  try {
    const invitation = await invitationService.send(props.workspace, { ...form })
    status.value = `Invitation sent to ${invitation.email}.`
    form.email = ''
    emit('sent', invitation)
  } catch (error) {
    errors.value = validationErrors(error)
    if (Object.keys(errors.value).length === 0) {
      errors.value = { email: errorMessage(error) }
    }
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <form
    class="flex flex-wrap items-start gap-3 rounded-xl border border-slate-200 bg-white p-5"
    novalidate
    @submit.prevent="submit"
  >
    <div class="min-w-64 flex-1 space-y-1">
      <label for="invite-email" class="sr-only">Email address</label>
      <input
        id="invite-email"
        v-model="form.email"
        type="email"
        placeholder="teammate@company.com"
        autocomplete="off"
        :aria-invalid="!!errors.email"
        class="block w-full rounded-lg border px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
        :class="errors.email ? 'border-red-400' : 'border-slate-300'"
      />
      <p v-if="errors.email" class="text-xs text-red-600" data-test="email-error">
        {{ errors.email }}
      </p>
      <p v-else-if="status" class="text-xs text-emerald-600" data-test="status">{{ status }}</p>
    </div>
    <label for="invite-role" class="sr-only">Role</label>
    <select
      id="invite-role"
      v-model="form.role"
      class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
    >
      <option value="agent">Agent</option>
      <option value="admin">Admin</option>
    </select>
    <BaseButton type="submit" :loading="sending">Send invite</BaseButton>
  </form>
</template>
