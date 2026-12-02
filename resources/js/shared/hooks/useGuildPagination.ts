import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { messageFor } from '../api/api'

type CursorPage<T> = {
  data: T[]
  meta: {
    next_cursor: string | null
  }
}

type PageLoader<T> = (cursor?: string, signal?: AbortSignal) => Promise<CursorPage<T>>

type PaginationResult<T> = {
  data: T[] | null
  cursor: string | null
  pageCount: number
}

type Operation = 'refresh' | 'append'

function mergeRecords<T extends { id: string | number }>(records: T[]): T[] {
  return [...new Map(records.map((record) => [record.id, record])).values()]
}

export function useGuildPagination<T extends { id: string | number }>(loadPage: PageLoader<T>, refreshKey: string) {
  const source = useMemo(() => ({ loadPage, refreshKey }), [loadPage, refreshKey])

  const [result, setResult] = useState<PaginationResult<T>>({
    data: null,
    cursor: null,
    pageCount: 0,
  })

  const resultRef = useRef(result)
  const requestId = useRef(0)
  const pending = useRef(false)
  const controllerRef = useRef<AbortController | null>(null)

  const [status, setStatus] = useState<{
    source: typeof source | null
    operation: Operation | null
    failedOperation: Operation | null
    error: string
  }>({
    source: null,
    operation: null,
    failedOperation: null,
    error: '',
  })

  const execute = useCallback(
    async (operation: Operation) => {
      if (operation === 'append' && pending.current) return

      const previous = resultRef.current
      const appendCursor = operation === 'append' ? previous.cursor : null
      if (operation === 'append' && !appendCursor) return

      const id = ++requestId.current

      controllerRef.current?.abort()

      const controller = new AbortController()
      controllerRef.current = controller

      pending.current = true

      const isCurrent = () => requestId.current === id && !controller.signal.aborted

      setStatus({
        source,
        operation,
        failedOperation: null,
        error: '',
      })

      try {
        let next: PaginationResult<T>

        if (appendCursor) {
          const page = await source.loadPage(appendCursor, controller.signal)

          if (!isCurrent()) return

          next = {
            data: mergeRecords([...(previous.data ?? []), ...page.data]),
            cursor: page.meta.next_cursor,
            pageCount: previous.pageCount + 1,
          }
        } else {
          const targetPageCount = Math.max(1, previous.pageCount)
          const records: T[] = []

          let cursor: string | null = null
          let pageCount = 0

          do {
            if (!isCurrent()) return

            const page = await source.loadPage(cursor ?? undefined, controller.signal)

            if (!isCurrent()) return

            records.push(...page.data)
            cursor = page.meta.next_cursor
            pageCount++
          } while (cursor && pageCount < targetPageCount)

          next = {
            data: mergeRecords(records),
            cursor,
            pageCount,
          }
        }

        if (!isCurrent()) return

        resultRef.current = next
        setResult(next)

        setStatus({
          source,
          operation: null,
          failedOperation: null,
          error: '',
        })
      } catch (failure: unknown) {
        if (!isCurrent()) return

        setStatus({
          source,
          operation: null,
          failedOperation: operation,
          error: messageFor(failure),
        })
      } finally {
        if (controllerRef.current === controller) {
          controllerRef.current = null
          pending.current = false
        }
      }
    },
    [source],
  )

  useEffect(() => {
    void execute('refresh')

    return () => {
      requestId.current++

      controllerRef.current?.abort()
      controllerRef.current = null

      pending.current = false
    }
  }, [execute])

  const loading = status.source !== source || status.operation === 'refresh'

  const loadingMore = status.source === source && status.operation === 'append'

  const loadMore = useCallback(() => {
    if (loading || loadingMore || status.error) return

    void execute('append')
  }, [execute, loading, loadingMore, status.error])

  const retry = useCallback(() => {
    if (loading || loadingMore) return

    void execute(status.failedOperation ?? 'refresh')
  }, [execute, loading, loadingMore, status.failedOperation])

  const refresh = useCallback(() => {
    void execute('refresh')
  }, [execute])

  return {
    data: result.data,
    error: status.source === source ? status.error : '',
    loading,
    loadingMore,
    hasMore: result.cursor !== null,
    loadMore,
    retry,
    refresh,
  }
}
