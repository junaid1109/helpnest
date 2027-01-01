<script setup lang="ts">
import ChangePasswordForm from '@/components/profile/ChangePasswordForm.vue'
import NotificationPreferencesForm from '@/components/profile/NotificationPreferencesForm.vue'
import ProfileDetailsForm from '@/components/profile/ProfileDetailsForm.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
</script>

<template>
  <PageHeader
    title="Your profile"
    description="Your name, sign-in email, password and email notifications."
  />

  <section v-if="auth.user" class="max-w-xl space-y-6 p-8">
    <ProfileDetailsForm :key="auth.user.id" :user="auth.user" @saved="auth.setUser" />
    <ChangePasswordForm />
    <NotificationPreferencesForm />
  </section>
</template>
