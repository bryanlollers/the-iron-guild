import { useEffect, useState } from 'react'
import { documentationApi, type DocumentationResponse } from './documentationApi'

interface DocumentationState {
  filename: string
  data: DocumentationResponse | null
  loading: boolean
  error: string | null
}

export function useDocumentation(filename: string) {
  const [state, setState] = useState<DocumentationState>({
    filename,
    data: null,
    loading: true,
    error: null,
  })

  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let active = true

    const cached = documentationApi.getCached(filename)

    if (cached) {
      setState({
        filename,
        data: cached,
        loading: false,
        error: null,
      })

      return
    }

    setState({
      filename,
      data: null,
      loading: true,
      error: null,
    })

    documentationApi.get(filename).then(
      (data) => {
        if (!active) return

        setState({
          filename,
          data,
          loading: false,
          error: null,
        })
      },
      (failure: unknown) => {
        if (!active) return

        setState({
          filename,
          data: null,
          loading: false,
          error: failure instanceof Error
            ? failure.message
            : 'Unable to load documentation.',
        })
      },
    )

    return () => {
      active = false
    }
  }, [filename, attempt])

  const cached = documentationApi.getCached(filename)
  const current = state.filename === filename

  return {
    data: cached ?? (current ? state.data : null),
    loading: !cached && (!current || state.loading),
    error: current ? state.error : null,
    retry: () => setAttempt((value) => value + 1),
  }
}
