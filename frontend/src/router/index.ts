import { createRouter, createWebHistory } from 'vue-router'

import { onUnauthorized } from '@/lib/http'
import { useAuthStore } from '@/stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    guest?: boolean
    requiresAuth?: boolean
  }
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/auth/LoginView.vue'),
      meta: { guest: true },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/views/auth/RegisterView.vue'),
      meta: { guest: true },
    },
    {
      path: '/invitations/:token',
      name: 'invitations.accept',
      component: () => import('@/views/invitations/AcceptInvitationView.vue'),
    },
    {
      // Public: customers reach it from the workspace's website, signed in or not.
      path: '/portal/:portal',
      name: 'portal',
      component: () => import('@/views/portal/PortalView.vue'),
    },
    {
      path: '/',
      name: 'home',
      meta: { requiresAuth: true },
      redirect: () => {
        const workspace = useAuthStore().defaultWorkspace
        return workspace
          ? { name: 'dashboard', params: { workspace: workspace.slug } }
          : { name: 'workspaces.create' }
      },
    },
    {
      path: '/workspaces/new',
      name: 'workspaces.create',
      component: () => import('@/views/workspace/CreateWorkspaceView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/w/:workspace',
      component: () => import('@/layouts/AppLayout.vue'),
      meta: { requiresAuth: true },
      children: [
        { path: '', redirect: { name: 'dashboard' } },
        {
          path: 'dashboard',
          name: 'dashboard',
          component: () => import('@/views/workspace/DashboardView.vue'),
        },
        {
          path: 'tickets',
          name: 'tickets',
          component: () => import('@/views/tickets/TicketsInboxView.vue'),
        },
        {
          path: 'tickets/:number(\\d+)',
          name: 'tickets.show',
          component: () => import('@/views/tickets/TicketDetailView.vue'),
        },
        {
          path: 'customers/:id(\\d+)',
          name: 'customers.show',
          component: () => import('@/views/customers/CustomerProfileView.vue'),
        },
        {
          path: 'tags',
          name: 'tags',
          component: () => import('@/views/workspace/TagsView.vue'),
        },
        {
          path: 'team',
          name: 'members',
          component: () => import('@/views/workspace/MembersView.vue'),
        },
        {
          path: 'settings',
          name: 'settings',
          component: () => import('@/views/workspace/SettingsView.vue'),
        },
        {
          path: 'profile',
          name: 'profile',
          component: () => import('@/views/account/ProfileView.vue'),
        },
      ],
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/views/NotFoundView.vue'),
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (auth.isAuthenticated && !auth.loaded) {
    try {
      await auth.fetchMe()
    } catch {
      auth.reset()
    }
  }

  if (to.matched.some((record) => record.meta.requiresAuth) && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.guest && auth.isAuthenticated) {
    return { name: 'home' }
  }

  const slug = to.params.workspace
  if (typeof slug === 'string' && !auth.workspaces.some((ws) => ws.slug === slug)) {
    return { name: 'not-found', params: { pathMatch: to.path.substring(1).split('/') } }
  }
})

onUnauthorized(() => {
  const auth = useAuthStore()
  auth.reset()

  if (router.currentRoute.value.name !== 'login') {
    router.replace({ name: 'login' })
  }
})

export default router
