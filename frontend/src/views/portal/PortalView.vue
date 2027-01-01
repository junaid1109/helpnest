<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { portalService, type PortalInfo } from '@/services/portal'

const route = useRoute()
const slug = computed(() => String(route.params.portal))

const portal = ref<PortalInfo | null>(null)
const loadError = ref('')
const form = reactive({ name: '', email: '', subject: '', message: '', website: '' })
const errors = ref<Record<string, string>>({})
const sending = ref(false)
const sent = ref<{ reference: string; message: string } | null>(null)

watch(
  slug,
  async (value) => {
    loadError.value = ''
    portal.value = null
    try {
      portal.value = await portalService.get(value)
    } catch (e) {
      loadError.value = errorMessage(e)
    }
  },
  { immediate: true },
)

async function submit() {
  sending.value = true
  errors.value = {}
  try {
    sent.value = await portalService.submit(slug.value, { ...form })
  } catch (e) {
    errors.value = validationErrors(e)
    if (Object.keys(errors.value).length === 0) errors.value = { form: errorMessage(e) }
  } finally {
    sending.value = false
  }
}

function another() {
  Object.assign(form, { subject: '', message: '' })
  sent.value = null
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 px-4 py-12">
    <main class="mx-auto w-full max-w-lg space-y-6">
      <p
        v-if="loadError"
        class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
        data-test="load-error"
      >
        {{ loadError }}
      </p>

      <template v-else-if="portal">
        <header class="space-y-1 text-center">
          <h1 class="text-2xl font-bold text-slate-900" data-test="portal-name">
            {{ portal.name }}
          </h1>
          <p class="text-sm text-slate-500">
            Tell us what you need and we'll get back to you by email.
          </p>
        </header>

        <p
          v-if="!portal.accepting_tickets"
          class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600"
          data-test="closed"
        >
          {{ portal.name }} is not taking requests through this form right now. Please contact them
          another way.
        </p>

        <section
          v-else-if="sent"
          class="space-y-3 rounded-xl border border-emerald-200 bg-white p-6 text-center"
          data-test="sent"
        >
          <p class="text-lg font-semibold text-slate-900">Request sent</p>
          <p class="text-sm text-slate-600">{{ sent.message }}</p>
          <p class="text-xs text-slate-500">
            Keep the reference {{ sent.reference }} for any follow-up.
          </p>
          <BaseButton variant="secondary" @click="another">Send another request</BaseButton>
        </section>

        <form
          v-else
          class="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
          novalidate
          data-test="portal-form"
          @submit.prevent="submit"
        >
          <p v-if="errors.form" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
            {{ errors.form }}
          </p>
          <BaseInput
            v-model="form.name"
            label="Your name"
            autocomplete="name"
            :error="errors.name"
          />
          <BaseInput
            v-model="form.email"
            label="Email"
            type="email"
            autocomplete="email"
            :error="errors.email"
          />
          <BaseInput v-model="form.subject" label="Subject" :error="errors.subject" />
          <label class="block space-y-1">
            <span class="text-sm font-medium text-slate-700">How can we help?</span>
            <textarea
              v-model="form.message"
              rows="6"
              class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              :class="{ 'border-red-400': errors.message }"
              data-test="message"
            />
            <span v-if="errors.message" class="text-xs text-red-600">{{ errors.message }}</span>
          </label>
          <!-- Kept off screen: people never see it, bots fill it in. -->
          <div class="absolute -left-[9999px]" aria-hidden="true">
            <label>Website <input v-model="form.website" tabindex="-1" autocomplete="off" /></label>
          </div>
          <BaseButton type="submit" block :loading="sending">Send request</BaseButton>
        </form>

        <p class="text-center text-xs text-slate-400">Powered by HelpNest</p>
      </template>

      <p v-else class="text-center text-sm text-slate-500">Loading…</p>
    </main>
  </div>
</template>
