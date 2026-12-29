<script setup lang="ts">
defineEmits<{ close: [] }>()

const shortcuts: [string, string][] = [
  ['j / k', 'Move down / up the list'],
  ['Enter or o', 'Open the highlighted ticket'],
  ['r', 'Open the highlighted ticket and start a reply'],
  ['x', 'Select or unselect the highlighted ticket'],
  ['/', 'Search tickets'],
  ['?', 'Show or hide these shortcuts'],
]
</script>

<template>
  <div
    class="fixed inset-0 z-40 grid place-items-center bg-slate-900/30 p-4"
    data-test="shortcut-help"
    @click.self="$emit('close')"
  >
    <div
      class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl"
      role="dialog"
      aria-label="Keyboard shortcuts"
    >
      <div class="mb-3 flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-900">Keyboard shortcuts</h2>
        <button
          type="button"
          class="text-xs text-slate-500 hover:text-slate-800"
          @click="$emit('close')"
        >
          Close
        </button>
      </div>
      <dl class="space-y-2 text-sm">
        <div v-for="[keys, action] in shortcuts" :key="keys" class="flex justify-between gap-4">
          <dt>
            <kbd
              class="rounded border border-slate-300 bg-slate-50 px-1.5 py-0.5 font-mono text-xs"
              >{{ keys }}</kbd
            >
          </dt>
          <dd class="text-right text-slate-600">{{ action }}</dd>
        </div>
      </dl>
    </div>
  </div>
</template>
