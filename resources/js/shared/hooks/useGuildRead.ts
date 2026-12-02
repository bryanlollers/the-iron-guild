import { useCallback, useEffect, useMemo, useState } from 'react'
import { messageFor } from '../api/api'

export function useGuildRead<T>(load: (signal: AbortSignal) => Promise<T>, { keepDataOnRetry = false } = {}) {
  const [attempt, setAttempt] = useState(0)

  const request = useMemo(() => ({ load, attempt, keepDataOnRetry }), [load, attempt, keepDataOnRetry])

  const [result, setResult] = useState<{
    data: T | null
    error: string
    completedRequest: typeof request | null
  }>({
    data: null,
    error: '',
    completedRequest: null,
  })

  useEffect(() => {
    const controller = new AbortController()
    let current = true

    request.load(controller.signal).then(
      (data) => {
        if (!current || controller.signal.aborted) return

        setResult({
          data,
          error: '',
          completedRequest: request,
        })
      },
      (failure: unknown) => {
        if (!current || controller.signal.aborted) return

        setResult((previous) => ({
          data: request.keepDataOnRetry ? previous.data : null,
          error: messageFor(failure),
          completedRequest: request,
        }))
      },
    )

    return () => {
      current = false
      controller.abort()
    }
  }, [request])

  const retry = useCallback(() => {
    setResult((previous) => ({
      ...previous,
      data: keepDataOnRetry ? previous.data : null,
      error: '',
    }))

    setAttempt((previous) => previous + 1)
  }, [keepDataOnRetry])

  return {
    data: result.data,
    error: result.completedRequest === request ? result.error : '',
    loading: result.completedRequest !== request,
    retry,
  }
}
