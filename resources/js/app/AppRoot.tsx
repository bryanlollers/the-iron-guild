import { lazy, Suspense } from 'react'
import { BrowserRouter, Route, Routes } from 'react-router-dom'
import { App } from './App'
import { LostTrail } from './LostTrail'

const ReplayViewer = lazy(() => import('../features/battle-replay/ReplayViewer').then((module) => ({ default: module.ReplayViewer })))

const DocumentationPage = lazy(() =>
  import('../features/documentation/DocumentationPage').then((module) => ({
    default: module.DocumentationPage,
  })),
)

function RootRouter() {
  return (
    <Routes>
      <Route
        path="/docs/:document?"
        element={
          <Suspense
            fallback={
              <p className="p-4" role="status">
                Loading documentation…
              </p>
            }
          >
            <DocumentationPage />
          </Suspense>
        }
      />

      <Route path="*" element={<App />} />
    </Routes>
  )
}

export function AppRoot({ pageNotFound }: { pageNotFound: boolean }) {
  const replayExpedition = window.location.pathname
    .match(/^\/expeditions\/(\d+)\/replay\/?$/)?.[1]

  return pageNotFound
      ? <LostTrail standalone />
      : replayExpedition
        ? (
          <Suspense
            fallback={
              <p className="p-4" role="status">
                Loading replay…
              </p>
            }
          >
            <ReplayViewer expeditionId={replayExpedition} />
          </Suspense>
        )
        : (
          <BrowserRouter>
            <RootRouter />
          </BrowserRouter>
        )
}
