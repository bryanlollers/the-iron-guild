import { buttonClass } from '../../shared/components/guildUi'

function getReplayWindowSize(adventurerCount: number) {
  const partyCount = Math.ceil(adventurerCount / 4)

  if (partyCount === 1) {
    return { width: 900, height: 700 }
  }

  if (partyCount === 2) {
    return { width: 1200, height: 800 }
  }

  return { width: 1440, height: 900 }
}

export function JournalReplayControls({
  expeditionId,
  adventurerCount,
}: {
  expeditionId: string
  adventurerCount: number
}) {
  const replayPath = '/expeditions/' + expeditionId + '/replay'

  return (
    <div className="flex flex-wrap gap-2">
      <a
        href={replayPath + '?opened=journal'}
        target="_blank"
        rel="noopener"
        className={buttonClass}
        onClick={(event) => {
          if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return

          const {
            availWidth,
            availHeight,
            availLeft = 0,
            availTop = 0,
          } = window.screen as Screen & {
            availLeft?: number
            availTop?: number
          }

          const size = getReplayWindowSize(adventurerCount)

          const width = Math.min(size.width, availWidth)
          const height = Math.min(size.height, availHeight)

          const left = Math.round(availLeft + (availWidth - width) / 2)

          const top = Math.round(availTop + (availHeight - height) / 2)

          const features = [
            'popup=yes',
            `width=${width}`,
            `height=${height}`,
            `left=${left}`,
            `top=${top}`,
            'resizable=no',
            'scrollbars=yes',
            'toolbar=no',
            'menubar=no',
            'location=no',
            'status=no',
          ].join(',')

          const popup = window.open('about:blank', '_blank', features)

          if (!popup) return

          event.preventDefault()
          popup.opener = null
          popup.location.replace(event.currentTarget.href)
        }}
      >
        Watch Replay
      </a>

      <a className={buttonClass} href={'/api/v1' + replayPath}>
        Download Replay JSON
      </a>
    </div>
  )
}
