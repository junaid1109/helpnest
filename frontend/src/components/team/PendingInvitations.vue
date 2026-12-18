<script setup lang="ts">
import { ref } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import { errorMessage } from '@/lib/http'
import { invitationService } from '@/services/invitations'
import type { Invitation } from '@/types/api'

const props = defineProps<{ workspace: string; invitations: Invitation[] }>()
const emit = defineEmits<{ resent: [invitation: Invitation]; revoked: [id: number] }>()

const busy = ref<number | null>(null)
const notice = ref('')

async function resend(invitation: Invitation) {
  busy.value = invitation.id
  notice.value = ''

  try {
    const fresh = await invitationService.send(props.workspace, {
      email: invitation.email,
      role: invitation.role,
    })
    notice.value = `A new link was sent to ${fresh.email}.`
    emit('resent', fresh)
  } catch (error) {
    notice.value = errorMessage(error)
  } finally {
    busy.value = null
  }
}

async function revoke(invitation: Invitation) {
  if (!window.confirm(`Revoke the invitation for ${invitation.email}?`)) return

  busy.value = invitation.id
  notice.value = ''

  try {
    await invitationService.revoke(props.workspace, invitation.id)
    emit('revoked', invitation.id)
  } catch (error) {
    notice.value = errorMessage(error)
  } finally {
    busy.value = null
  }
}

function expiresIn(date: string) {
  const days = Math.ceil((new Date(date).getTime() - Date.now()) / 86_400_000)
  return days <= 1 ? 'expires today' : `expires in ${days} days`
}
</script>

<template>
  <div v-if="invitations.length" class="rounded-xl border border-slate-200 bg-white">
    <h2 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">
      Pending invitations
    </h2>
    <p v-if="notice" class="px-5 pt-3 text-xs text-slate-500" data-test="notice">{{ notice }}</p>
    <ul class="divide-y divide-slate-100">
      <li
        v-for="invitation in invitations"
        :key="invitation.id"
        class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm"
        data-test="invitation"
      >
        <div class="min-w-0 flex-1">
          <p class="truncate font-medium text-slate-900">{{ invitation.email }}</p>
          <p class="text-xs text-slate-500">
            <span class="capitalize">{{ invitation.role }}</span> ·
            {{ expiresIn(invitation.expires_at) }}
          </p>
        </div>
        <BaseButton
          variant="secondary"
          :loading="busy === invitation.id"
          data-test="resend"
          @click="resend(invitation)"
        >
          Resend
        </BaseButton>
        <BaseButton
          variant="ghost"
          :disabled="busy === invitation.id"
          data-test="revoke"
          @click="revoke(invitation)"
        >
          Revoke
        </BaseButton>
      </li>
    </ul>
  </div>
</template>
