import { request } from '../../shared/api/api'
import type { ClassCode, CombatProfile, Trait } from '../combat/combatProfile'
import type { Adventurer } from '../adventurers/adventurerApi'

interface Offer {
  id: string
  locked: boolean
  special_recruit: boolean
  name: string
  class_code: ClassCode
  level: number
  cost_gold: number
  combat_profile: CombatProfile
  traits: Trait[]
}

export const recruitmentApi = {
  offers: (signal?: AbortSignal) =>
    request<Offer[], { refresh_at: string; can_refresh: boolean }>('/recruitment-offers', 'GET', undefined, true, {
      signal,
    }),
  refreshOffers: () => request<void>('/recruitment-offers/refresh', 'POST'),
  lockOffer: (id: string, locked: boolean) =>
    request<void>('/recruitment-offers/' + id + '/lock', locked ? 'PUT' : 'DELETE'),
  recruit: (offer_id: string, name: string) => request<Adventurer>('/adventurers', 'POST', { offer_id, name }),
}
