import { request } from '../../shared/api/api'
import type { Guild } from '../guild/guildTypes'

export interface ResearchProject {
  code: string
  name: string
  description: string
  rank: number
  effect: number | null
  next: { rank: number; hall_level: number; gold: number; seconds: number; effect: number } | null
}

export interface ResearchBoard {
  hall_level: number
  gold: number
  active: Guild['hall']['research_in_progress']
  projects: ResearchProject[]
}

export const researchApi = {
  board: (signal?: AbortSignal) => request<ResearchBoard>('/guild/hall/research', 'GET', undefined, false, { signal }),
  start: (code: string, rank: number) => request<ResearchBoard>('/guild/hall/research', 'POST', { code, rank }),
}
