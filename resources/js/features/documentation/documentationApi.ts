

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

  const request = fetch(
    `/api/v1/docs/${encodeURIComponent(document)}`,
    {
      headers: {
        Accept: 'application/json',
      },
    },
  )
    .then(async (response) => {
      if (!response.ok) {
        throw new Error(
          response.status === 404
            ? 'Document not found.'
            : 'Unable to load documentation.',
        )
      }

      const data: DocumentationResponse = await response.json()

      cache.set(document, {
        data,
        expiresAt: Date.now() + CACHE_TTL,
      })

      return data
    })
    .finally(() => {
      pending.delete(document)
    })

  pending.set(document, request)

  return request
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
