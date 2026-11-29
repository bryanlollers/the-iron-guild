import { useCallback, useEffect, useState } from 'react'
import { messageFor } from '../api/api'

export function useGuildRead<T>(load: () => Promise<T>, { keepDataOnRetry = false } = {}) {
  const [result, setResult] = useState<{ data: T | null; error: string }>({ data: null, error: '' })
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let current = true
    load().then(
      (data) => {
        if (current) setResult({ data, error: '' })
      },
      (failure: unknown) => {
        if (current)
          setResult((previous) => ({ data: keepDataOnRetry ? previous.data : null, error: messageFor(failure) }))
      },
    )
    return () => {
      current = false
    }
  }, [load, attempt, keepDataOnRetry])

  const retry = useCallback(() => {
    setResult((previous) => ({ data: keepDataOnRetry ? previous.data : null, error: '' }))
    setAttempt((previous) => previous + 1)
  }, [keepDataOnRetry])

  return {
    ...result,
    retry,
  }
}
