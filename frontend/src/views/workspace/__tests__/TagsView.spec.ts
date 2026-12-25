import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { tagService } from '@/services/tags'
import { useAuthStore } from '@/stores/auth'
import type { Tag, WorkspaceRole } from '@/types/api'
import TagsView from '@/views/workspace/TagsView.vue'

vi.mock('@/services/tags', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/services/tags')>()),
  tagService: {
    list: vi.fn<typeof tagService.list>(),
    create: vi.fn<typeof tagService.create>(),
    update: vi.fn<typeof tagService.update>(),
    remove: vi.fn<typeof tagService.remove>(),
  },
}))

const tags: Tag[] = [
  { id: 1, name: 'billing', color: 'amber', tickets_count: 3 },
  { id: 2, name: 'vip', color: 'purple', tickets_count: 0 },
]

async function mountAs(role: WorkspaceRole) {
  useAuthStore().upsertWorkspace({
    id: 7,
    name: 'Acme',
    slug: 'acme',
    plan: 'free',
    timezone: 'UTC',
    settings: {},
    role,
    created_at: '2026-01-01T00:00:00Z',
  })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/w/:workspace/tags', component: TagsView }],
  })
  await router.push('/w/acme/tags')
  const wrapper = mount(TagsView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(tagService.list).mockResolvedValue(tags.map((tag) => ({ ...tag })))
})
afterEach(() => {
  vi.clearAllMocks()
  vi.restoreAllMocks()
})

describe('TagsView', () => {
  it('lists tags with how many tickets use them', async () => {
    const wrapper = await mountAs('agent')

    const rows = wrapper.findAll('[data-test="tag-row"]')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.text()).toContain('billing')
    expect(rows[0]!.get('[data-test="count"]').text()).toBe('3 tickets')
  })

  it('lets an agent add tags but not change them', async () => {
    vi.mocked(tagService.create).mockResolvedValue({ id: 3, name: 'safari', color: 'teal' })
    const wrapper = await mountAs('agent')

    expect(wrapper.find('[data-test="delete"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Only owners and admins can rename')

    await wrapper.get('[data-test="new-tag-name"]').setValue('Safari')
    await wrapper.get('[data-test="new-tag-color"]').setValue('teal')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(tagService.create).toHaveBeenCalledWith('acme', { name: 'Safari', color: 'teal' })
    expect(wrapper.findAll('[data-test="tag-row"]').map((row) => row.text())).toEqual([
      expect.stringContaining('billing'),
      expect.stringContaining('safari'),
      expect.stringContaining('vip'),
    ])
  })

  it('lets an admin rename, recolour and delete', async () => {
    vi.mocked(tagService.update).mockImplementation(async (_slug, id, changes) => ({
      ...tags.find((tag) => tag.id === id)!,
      ...changes,
    }))
    vi.mocked(tagService.remove).mockResolvedValue()
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true)
    const wrapper = await mountAs('admin')

    await wrapper.findAll('[data-test="rename"]')[1]!.trigger('click')
    await wrapper.get('[data-test="rename-input"]').setValue('priority')
    await wrapper.get('[data-test="rename-save"]').trigger('submit')
    await flushPromises()
    expect(tagService.update).toHaveBeenCalledWith('acme', 2, { name: 'priority' })

    await wrapper.findAll('[data-test="recolor"]')[0]!.setValue('red')
    await flushPromises()
    expect(tagService.update).toHaveBeenLastCalledWith('acme', 1, { color: 'red' })

    await wrapper.findAll('[data-test="delete"]')[0]!.trigger('click')
    await flushPromises()
    expect(confirm).toHaveBeenCalledWith('Delete "billing"? It will be removed from 3 tickets.')
    expect(tagService.remove).toHaveBeenCalledWith('acme', 1)
    expect(wrapper.findAll('[data-test="tag-row"]')).toHaveLength(1)
  })

  it('shows why a new tag was refused', async () => {
    const { AxiosError, AxiosHeaders } = await import('axios')
    const headers = new AxiosHeaders()
    vi.mocked(tagService.create).mockRejectedValue(
      new AxiosError('Unprocessable', 'ERR_BAD_REQUEST', { headers }, null, {
        status: 422,
        statusText: 'Unprocessable Content',
        headers,
        config: { headers },
        data: {
          message: 'x',
          errors: { name: ['This workspace already has a tag with that name.'] },
        },
      }),
    )
    const wrapper = await mountAs('agent')

    await wrapper.get('[data-test="new-tag-name"]').setValue('billing')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[data-test="form-error"]').text()).toBe(
      'This workspace already has a tag with that name.',
    )
  })
})
