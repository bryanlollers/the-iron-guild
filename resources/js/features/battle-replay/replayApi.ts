import { ApiError, request } from '../../shared/api/api'
import type { ReplayData } from './replayTimeline'

type ReplayResult = { status: 'success'; data: ReplayData } | { status: 'sign_in' } | { status: 'unavailable' }

export const replayApi = {
  get: async (expeditionId: string, signal: AbortSignal): Promise<ReplayResult> => {
    let data: ReplayData
    try {
      data = await request<ReplayData>('/expeditions/' + expeditionId + '/replay', 'GET', undefined, false, {
        signal,
        envelope: false,
      })
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 401) return { status: 'sign_in' }
      if (failure instanceof ApiError && failure.status === 404) return { status: 'unavailable' }
      throw failure
    }

    if (data.schema_version !== 1 || data.events?.[0]?.type !== 'wave_started' || !Array.isArray(data.combatants)) {
      throw new Error()
    }

    return { status: 'success', data }
  },
}
