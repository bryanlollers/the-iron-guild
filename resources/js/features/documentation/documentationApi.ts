import { ApiError, request } from '../../shared/api/api'

export interface DocumentationResponse {
  titles: Record<string, string>
  document: string
  html: string
}

interface CacheEntry {
  data: DocumentationResponse
  expiresAt: number
}

const CACHE_TTL = 5 * 60 * 1000

const cache = new Map<string, CacheEntry>()
const pending = new Map<string, Promise<DocumentationResponse>>()

function getCached(document: string): DocumentationResponse | undefined {
  const entry = cache.get(document)

  if (!entry) return undefined

  if (entry.expiresAt <= Date.now()) {
    cache.delete(document)
    return undefined
  }

  return entry.data
}

async function get(document: string): Promise<DocumentationResponse> {
  const cached = getCached(document)

  if (cached) return cached

  const existing = pending.get(document)

  if (existing) return existing

  const pendingRequest = request<DocumentationResponse>(
    `/docs/${encodeURIComponent(document)}`,
    'GET',
    undefined,
    false,
    { envelope: false },
  )
    .catch((failure: unknown) => {
      throw new Error(
        failure instanceof ApiError && failure.status === 404 ? 'Document not found.' : 'Unable to load documentation.',
      )
    })
    .then((data) => {
      cache.set(document, {
        data,
        expiresAt: Date.now() + CACHE_TTL,
      })

      return data
    })
    .finally(() => {
      pending.delete(document)
    })

  pending.set(document, pendingRequest)

  return pendingRequest
}

function prefetch(document: string): void {
  void get(document).catch(() => {
    // Prefetch failures should not interrupt navigation.
  })
}

export const documentationApi = {
  get,
  getCached,
  prefetch,
}
