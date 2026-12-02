import { syncServerClock } from '../hooks/serverClock'

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly fields: Record<string, string[]> = {},
  ) {
    super(message)
  }
}

interface Page<T, Meta = { next_cursor: string | null }> {
  data: T
  meta: Meta
}

interface RequestOptions {
  idempotencyKey?: string
  signal?: AbortSignal
  /** Set false for endpoints that return their payload without a `data` envelope. */
  envelope?: boolean
}

export function request<T>(
  path: string,
  method?: string,
  body?: object,
  paginated?: false,
  options?: RequestOptions,
): Promise<T>
export function request<T, Meta = { next_cursor: string | null }>(
  path: string,
  method: string,
  body: object | undefined,
  paginated: true,
  options?: RequestOptions,
): Promise<Page<T, Meta>>
export async function request<T>(
  path: string,
  method = 'GET',
  body?: object,
  paginated = false,
  options?: RequestOptions,
): Promise<T | Page<T>> {
  const headers = new Headers({ Accept: 'application/json' })

  if (method !== 'GET') {
    const csrfResponse = await fetch('/sanctum/csrf-cookie', { cache: 'no-store' })
    if (!csrfResponse.ok) {
      throw new ApiError(csrfResponse.status, 'Could not start a secure session. Try again.')
    }

    const csrfCookie = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))
    if (!csrfCookie) {
      throw new ApiError(419, 'Enable cookies to continue.')
    }
    headers.set('X-XSRF-TOKEN', decodeURIComponent(csrfCookie.slice('XSRF-TOKEN='.length)))
  }

  if (options?.idempotencyKey) headers.set('Idempotency-Key', options.idempotencyKey)
  if (body) headers.set('Content-Type', 'application/json')

  const response = await fetch('/api/v1' + path, {
    method,
    signal: options?.signal,
    headers,
    body: body ? JSON.stringify(body) : undefined,
    cache: 'no-store',
  })

  syncServerClock(response.headers.get('X-Server-Time'))

  if (response.status === 204) return undefined as T

  const payload = await response.json()
  if (!response.ok) {
    throw new ApiError(response.status, payload.message, payload.errors)
  }

  return paginated || options?.envelope === false ? payload : payload.data
}

export function messageFor(failure: unknown): string {
  return failure instanceof ApiError
    ? (Object.values(failure.fields).flat()[0] ?? failure.message)
    : 'Could not reach the guild. Try again.'
}
