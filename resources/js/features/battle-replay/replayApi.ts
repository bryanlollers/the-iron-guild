import type { ReplayData } from './replayTimeline'

type ReplayResult = { status: 'success'; data: ReplayData } | { status: 'sign_in' } | { status: 'unavailable' }

export const replayApi = {
  get: async (expeditionId: string, signal: AbortSignal): Promise<ReplayResult> => {
    const response = await fetch('/api/v1/expeditions/' + expeditionId + '/replay', {
      headers: { Accept: 'application/json' },
      cache: 'no-store',
      signal,
    })

    if (response.status === 401) {
      return { status: 'sign_in' }
    }

    if (response.status === 404) {
      return { status: 'unavailable' }
    }

    if (!response.ok) throw new Error()

    const data: ReplayData = await response.json()

    if (data.schema_version !== 1 || data.events?.[0]?.type !== 'wave_started' || !Array.isArray(data.combatants)) {
      throw new Error()
    }

    return { status: 'success', data }
  },
}
