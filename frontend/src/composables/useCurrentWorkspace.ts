import { computed } from 'vue'
import { useRoute } from 'vue-router'

import { useAuthStore } from '@/stores/auth'

/**
 * The workspace selected in the URL (`/w/:workspace/...`) and the user's role in it.
 */
export function useCurrentWorkspace() {
  const route = useRoute()
  const auth = useAuthStore()

  const slug = computed(() => route.params.workspace as string)
  const workspace = computed(() => auth.workspaces.find((ws) => ws.slug === slug.value) ?? null)
  const role = computed(() => workspace.value?.role ?? null)
  const canManage = computed(() => role.value === 'owner' || role.value === 'admin')

  return { slug, workspace, role, canManage }
}
