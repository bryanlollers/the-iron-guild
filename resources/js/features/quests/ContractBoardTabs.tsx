import { Link } from 'react-router-dom'
import { Tooltip } from '../../shared/components/Tooltip'
import { NotificationDot } from '../notifications/GuildNotifications'

export type ContractBoardNotifications = {
  raidUnread: boolean
  logUnread: boolean
  onRaidsOpened: () => void
  onLogOpened: () => void
}

export function ContractBoardTabs({
  tab,
  hallLevel,
  maxHallLevel,
  raidUnlockLevel,
  raidUnread,
  logUnread,
  onRaidsOpened,
  onLogOpened,
}: ContractBoardNotifications & {
  tab: 'quests' | 'raids' | 'siege' | 'expeditions'
  hallLevel: number
  maxHallLevel: number
  raidUnlockLevel: number
}) {
  return (
    <nav className="page-tabs" aria-label="Contract Board sections">
      <Link to="/contract-board" aria-current={tab === 'quests' ? 'page' : undefined}>
        Quests
      </Link>

      {hallLevel >= raidUnlockLevel ? (
        <Link
          className="relative"
          to="/contract-board?tab=raids"
          aria-current={tab === 'raids' ? 'page' : undefined}
          onClick={onRaidsOpened}
        >
          Dungeon Raids {raidUnread && <NotificationDot />}
        </Link>
      ) : (
        <Tooltip locked description={`Unlocks at Guild Hall level ${raidUnlockLevel}.`}>
          Dungeon Raids
        </Tooltip>
      )}

      {hallLevel >= maxHallLevel ? (
        <Link to="/contract-board?tab=siege" aria-current={tab === 'siege' ? 'page' : undefined}>
          Siege
        </Link>
      ) : (
        <Tooltip locked description={`Unlocks at Guild Hall level ${maxHallLevel}.`}>
          Siege
        </Tooltip>
      )}

      <Link
        className="relative"
        to="/contract-board?tab=expeditions"
        aria-current={tab === 'expeditions' ? 'page' : undefined}
        onClick={onLogOpened}
      >
        Expedition Logs {logUnread && <NotificationDot />}
      </Link>
    </nav>
  )
}
