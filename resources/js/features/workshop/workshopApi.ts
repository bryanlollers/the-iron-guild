import { request } from '../../shared/api/api'
import type { EquipmentSlot, EquipmentTooltipItem } from '../equipment/equipmentTypes'

export type WorkshopRequest =
  { kind: 'process'; material: string; quantity: number } | { kind: 'forge'; item_level: number; recipe: string }

export interface WorkshopJob {
  id: string
  kind: WorkshopRequest['kind']
  name: string
  quantity: number
  starts_at: string | null
  due_at: string
  completed_at: string | null
  status: 'active' | 'queued' | 'completed' | 'cancelled'
}

export interface WorkshopBoard {
  cap: number
  level: number
  ready_only: boolean
  gold: number
  stock: Record<string, number>
  processing: {
    material: string
    name: string
    output: string
    output_name: string
    method: string
    minutes: number
    item_level: number
  }[]
  batch_sizes: number[]
  process_input_per_output: number
  recipes: (EquipmentTooltipItem & {
    code: string
    slot: EquipmentSlot
    inputs: { code: string; name: string; quantity: number }[]
    gold: number
    minutes: number
  })[]
  jobs: WorkshopJob[]
  waiting_limit: number
}

export interface MaterialSources {
  hall_level: number
  sources: {
    code: string
    title: string
    level: number
    raid: boolean
    mode: 'easy' | 'normal' | 'hard'
    hall_level: number
    needs_normal_clear: boolean
    materials: string[]
  }[]
}

interface SigilExchangeBoard {
  balance: number
  cost: number
  items: (EquipmentTooltipItem & { code: string; slot: EquipmentSlot; equipment_type: string | null })[]
}

interface SigilExchangeResult {
  balance: number
  item: { id: string; code: string; name: string }
}

export const workshopApi = {
  activeJob: (signal?: AbortSignal) =>
    request<WorkshopJob | null>('/workshop/jobs/active', 'GET', undefined, false, { signal }),
  board: (level?: number, readyOnly = false, signal?: AbortSignal) => {
    const params = new URLSearchParams()

    if (level) params.set('level', String(level))
    if (readyOnly) params.set('ready', '1')

    return request<WorkshopBoard>(params.size ? '/workshop?' + params : '/workshop', 'GET', undefined, false, {
      signal,
    })
  },
  start: (input: WorkshopRequest, idempotencyKey: string) =>
    request<WorkshopJob>('/workshop/jobs', 'POST', input, false, { idempotencyKey }),
  moveUp: (id: string) => request<WorkshopJob>('/workshop/jobs/' + id + '/move-up', 'POST'),
  cancel: (id: string) => request<WorkshopJob>('/workshop/jobs/' + id, 'DELETE'),
  sources: (material: string, signal?: AbortSignal) =>
    request<MaterialSources>(
      '/workshop/material-sources?' + new URLSearchParams({ material }),
      'GET',
      undefined,
      false,
      { signal },
    ),
  sigilExchange: (signal?: AbortSignal) =>
    request<SigilExchangeBoard>('/workshop/sigil-exchange', 'GET', undefined, false, { signal }),
  exchangeSigils: (itemCode: string, idempotencyKey: string) =>
    request<SigilExchangeResult>('/workshop/sigil-exchange', 'POST', { item_code: itemCode }, false, {
      idempotencyKey,
    }),
}
