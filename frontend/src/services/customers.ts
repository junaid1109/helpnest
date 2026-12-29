import { http } from '@/lib/http'
import type { Customer } from '@/types/api'

export type CustomerChanges = Partial<
  Pick<Customer, 'name' | 'email' | 'phone' | 'company' | 'timezone'>
>

export const customerService = {
  async get(slug: string, id: number) {
    const { data } = await http.get<Customer>(`/workspaces/${slug}/customers/${id}`)
    return data
  },

  async update(slug: string, id: number, changes: CustomerChanges) {
    const { data } = await http.patch<Customer>(`/workspaces/${slug}/customers/${id}`, changes)
    return data
  },
}
