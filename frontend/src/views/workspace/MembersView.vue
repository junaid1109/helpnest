<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'

import InviteForm from '@/components/team/InviteForm.vue'
import PendingInvitations from '@/components/team/PendingInvitations.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { errorMessage } from '@/lib/http'
import { invitationService } from '@/services/invitations'
import { workspaceService } from '@/services/workspaces'
import { useAuthStore } from '@/stores/auth'
import type { Invitation, Member } from '@/types/api'

const auth = useAuthStore()
const { slug, canManage } = useCurrentWorkspace()

const members = ref<Member[]>([])
const invitations = ref<Invitation[]>([])
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''

  try {
    const [team, pending] = await Promise.all([
      workspaceService.members(slug.value),
      canManage.value ? invitationService.list(slug.value) : Promise.resolve([]),
    ])
    members.value = team
    invitations.value = pending
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
}

async function changeRole(member: Member, role: 'admin' | 'agent') {
  try {
    const updated = await workspaceService.updateMember(slug.value, member.id, role)
    Object.assign(member, updated)
  } catch (e) {
    error.value = errorMessage(e)
  }
}

async function remove(member: Member) {
  if (!window.confirm(`Remove ${member.name} from this workspace?`)) return

  try {
    await workspaceService.removeMember(slug.value, member.id)
    members.value = members.value.filter((item) => item.id !== member.id)
  } catch (e) {
    error.value = errorMessage(e)
  }
}

function upsertInvitation(invitation: Invitation) {
  invitations.value = [
    invitation,
    ...invitations.value.filter((item) => item.email !== invitation.email),
  ]
}

function dropInvitation(id: number) {
  invitations.value = invitations.value.filter((item) => item.id !== id)
}

onMounted(load)
watch(slug, load)
</script>

<template>
  <PageHeader
    title="Team"
    description="People who can view and answer tickets in this workspace."
  />

  <section class="space-y-6 p-8">
    <template v-if="canManage">
      <InviteForm :workspace="slug" @sent="upsertInvitation" />
      <PendingInvitations
        :workspace="slug"
        :invitations="invitations"
        @resent="upsertInvitation"
        @revoked="dropInvitation"
      />
    </template>

    <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="px-5 py-3 font-medium">Name</th>
            <th class="px-5 py-3 font-medium">Role</th>
            <th class="px-5 py-3 font-medium">Joined</th>
            <th class="px-5 py-3" />
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="loading">
            <td colspan="4" class="px-5 py-6 text-center text-slate-400">Loading team…</td>
          </tr>
          <tr v-for="member in members" v-else :key="member.id">
            <td class="px-5 py-3">
              <p class="font-medium text-slate-900">{{ member.name }}</p>
              <p class="text-slate-500">{{ member.email }}</p>
            </td>
            <td class="px-5 py-3">
              <select
                v-if="canManage && member.role !== 'owner' && member.id !== auth.user?.id"
                :value="member.role"
                class="rounded-md border border-slate-300 px-2 py-1"
                @change="
                  changeRole(
                    member,
                    ($event.target as HTMLSelectElement).value as 'admin' | 'agent',
                  )
                "
              >
                <option value="admin">Admin</option>
                <option value="agent">Agent</option>
              </select>
              <span v-else class="capitalize text-slate-700">{{ member.role }}</span>
            </td>
            <td class="px-5 py-3 text-slate-500">
              {{ new Date(member.joined_at).toLocaleDateString() }}
            </td>
            <td class="px-5 py-3 text-right">
              <BaseButton
                v-if="canManage && member.role !== 'owner' && member.id !== auth.user?.id"
                variant="ghost"
                @click="remove(member)"
              >
                Remove
              </BaseButton>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
