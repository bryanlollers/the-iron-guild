import { request } from '../../shared/api/api'
import type { Guild } from './guildTypes'

export interface GuildActivity {
  id: string
  kind: string
  description: string
  occurred_at: string
}

export const guildApi = {
  activity: (cursor?: string, signal?: AbortSignal) =>
    request<GuildActivity[]>(
      '/guild/activity?per_page=8' + (cursor ? '&cursor=' + encodeURIComponent(cursor) : ''),
      'GET',
      undefined,
      true,
      { signal },
    ),
  guild: (signal?: AbortSignal) => request<Guild>('/guild', 'GET', undefined, false, { signal }),
  upgrade: (target_level: number) => request<Guild['hall']>('/guild/hall/upgrades', 'POST', { target_level }),
}
