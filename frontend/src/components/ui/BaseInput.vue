<script setup lang="ts">
import { useId } from 'vue'

defineProps<{
  label: string
  type?: string
  error?: string
  autocomplete?: string
  placeholder?: string
  required?: boolean
  disabled?: boolean
}>()

const model = defineModel<string>({ default: '' })
const id = useId()
</script>

<template>
  <div class="space-y-1">
    <label :for="id" class="block text-sm font-medium text-slate-700">{{ label }}</label>
    <input
      :id="id"
      v-model="model"
      :type="type ?? 'text'"
      :autocomplete="autocomplete"
      :placeholder="placeholder"
      :required="required"
      :disabled="disabled"
      :aria-invalid="!!error"
      :aria-describedby="error ? `${id}-error` : undefined"
      class="block w-full rounded-lg border bg-white px-3 py-2 text-sm shadow-sm outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-100 disabled:bg-slate-50 disabled:text-slate-500"
      :class="error ? 'border-red-400' : 'border-slate-300'"
    />
    <p v-if="error" :id="`${id}-error`" class="text-xs text-red-600">{{ error }}</p>
  </div>
</template>
