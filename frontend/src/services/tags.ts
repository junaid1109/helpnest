import { http } from '@/lib/http'
import type { Tag } from '@/types/api'

export const tagColors = [
  'slate',
  'red',
  'orange',
  'amber',
  'green',
  'teal',
  'blue',
  'indigo',
  'purple',
  'pink',
] as const

export type TagColor = (typeof tagColors)[number]

export const tagService = {
  async list(slug: string) {
    const { data } = await http.get<Tag[]>(`/workspaces/${slug}/tags`)
    return data
  },

  async create(slug: string, payload: { name: string; color: TagColor }) {
    const { data } = await http.post<Tag>(`/workspaces/${slug}/tags`, payload)
    return data
  },

  async update(slug: string, id: number, payload: Partial<{ name: string; color: TagColor }>) {
    const { data } = await http.patch<Tag>(`/workspaces/${slug}/tags/${id}`, payload)
    return data
  },

  async remove(slug: string, id: number) {
    await http.delete(`/workspaces/${slug}/tags/${id}`)
  },
}
