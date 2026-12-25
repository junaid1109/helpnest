<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { useCurrentWorkspace } from '@/composables/useCurrentWorkspace'
import { errorMessage, validationErrors } from '@/lib/http'
import { tagColorClasses } from '@/lib/tagColors'
import { type TagColor, tagColors, tagService } from '@/services/tags'
import type { Tag } from '@/types/api'

const { slug, canManage } = useCurrentWorkspace()

const tags = ref<Tag[]>([])
const loading = ref(true)
const error = ref('')
const form = reactive<{ name: string; color: TagColor }>({ name: '', color: 'blue' })
const formError = ref('')
const creating = ref(false)
const editing = ref<number | null>(null)
const draftName = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    tags.value = await tagService.list(slug.value)
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch(slug, load)

function sorted(list: Tag[]) {
  return [...list].sort((a, b) => a.name.localeCompare(b.name))
}

async function create() {
  creating.value = true
  formError.value = ''
  try {
    const tag = await tagService.create(slug.value, { ...form })
    tags.value = sorted([...tags.value, { ...tag, tickets_count: 0 }])
    form.name = ''
  } catch (e) {
    formError.value = validationErrors(e).name ?? errorMessage(e)
  } finally {
    creating.value = false
  }
}

function startRename(tag: Tag) {
  editing.value = tag.id
  draftName.value = tag.name
}

async function save(tag: Tag, changes: Partial<{ name: string; color: TagColor }>) {
  error.value = ''
  try {
    const updated = await tagService.update(slug.value, tag.id, changes)
    tags.value = sorted(
      tags.value.map((item) => (item.id === tag.id ? { ...item, ...updated } : item)),
    )
    editing.value = null
  } catch (e) {
    error.value = validationErrors(e).name ?? errorMessage(e)
  }
}

async function remove(tag: Tag) {
  const used = tag.tickets_count ?? 0
  const warning = used
    ? `Delete "${tag.name}"? It will be removed from ${used} ticket${used === 1 ? '' : 's'}.`
    : `Delete "${tag.name}"?`
  if (!window.confirm(warning)) return

  error.value = ''
  try {
    await tagService.remove(slug.value, tag.id)
    tags.value = tags.value.filter((item) => item.id !== tag.id)
  } catch (e) {
    error.value = errorMessage(e)
  }
}
</script>

<template>
  <PageHeader
    title="Tags"
    description="Labels your team puts on tickets to group and filter them."
  />

  <section class="max-w-3xl space-y-6 p-8">
    <form
      class="flex flex-wrap items-start gap-3 rounded-xl border border-slate-200 bg-white p-5"
      novalidate
      @submit.prevent="create"
    >
      <div class="min-w-56 flex-1 space-y-1">
        <label for="tag-name" class="sr-only">Tag name</label>
        <input
          id="tag-name"
          v-model="form.name"
          maxlength="40"
          placeholder="New tag, for example billing"
          class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
          data-test="new-tag-name"
        />
        <p v-if="formError" class="text-xs text-red-600" data-test="form-error">{{ formError }}</p>
      </div>
      <label for="tag-color" class="sr-only">Colour</label>
      <select
        id="tag-color"
        v-model="form.color"
        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm capitalize"
        data-test="new-tag-color"
      >
        <option v-for="color in tagColors" :key="color" :value="color">{{ color }}</option>
      </select>
      <BaseButton type="submit" :loading="creating" :disabled="!form.name.trim()"
        >Add tag</BaseButton
      >
    </form>

    <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" data-test="error">
      {{ error }}
    </p>
    <p v-if="!canManage" class="text-xs text-slate-500">
      Only owners and admins can rename, recolour or delete tags.
    </p>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <p v-if="loading" class="px-5 py-6 text-sm text-slate-500">Loading tags…</p>
      <p v-else-if="tags.length === 0" class="px-5 py-6 text-sm text-slate-500" data-test="empty">
        No tags yet. Add one above, or type a new tag on any ticket.
      </p>
      <ul v-else class="divide-y divide-slate-100">
        <li
          v-for="tag in tags"
          :key="tag.id"
          class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm"
          data-test="tag-row"
        >
          <form
            v-if="editing === tag.id"
            class="flex flex-1 gap-2"
            @submit.prevent="save(tag, { name: draftName })"
          >
            <input
              v-model="draftName"
              maxlength="40"
              class="flex-1 rounded-lg border border-slate-300 px-2 py-1"
              aria-label="New name"
              data-test="rename-input"
            />
            <BaseButton type="submit" data-test="rename-save">Save</BaseButton>
            <BaseButton variant="ghost" @click="editing = null">Cancel</BaseButton>
          </form>
          <template v-else>
            <span
              class="rounded px-2 py-0.5 text-xs font-medium"
              :class="tagColorClasses[tag.color] ?? tagColorClasses.slate"
            >
              {{ tag.name }}
            </span>
            <span class="flex-1 text-xs text-slate-500" data-test="count">
              {{ tag.tickets_count ?? 0 }} ticket{{ tag.tickets_count === 1 ? '' : 's' }}
            </span>
            <template v-if="canManage">
              <label class="sr-only" :for="`color-${tag.id}`">Colour for {{ tag.name }}</label>
              <select
                :id="`color-${tag.id}`"
                :value="tag.color"
                class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs capitalize"
                data-test="recolor"
                @change="
                  save(tag, { color: ($event.target as HTMLSelectElement).value as TagColor })
                "
              >
                <option v-for="color in tagColors" :key="color" :value="color">{{ color }}</option>
              </select>
              <BaseButton variant="ghost" data-test="rename" @click="startRename(tag)"
                >Rename</BaseButton
              >
              <BaseButton variant="ghost" data-test="delete" @click="remove(tag)"
                >Delete</BaseButton
              >
            </template>
          </template>
        </li>
      </ul>
    </div>
  </section>
</template>
