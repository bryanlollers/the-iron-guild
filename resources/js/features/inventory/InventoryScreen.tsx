import { Link, useSearchParams } from 'react-router-dom'
import type { ToastMessage } from '../notifications/GuildNotifications'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { GearSourceLookup } from './GearSourceLookup'
import { InventoryContents } from './InventoryContents'

interface InventoryScreenProps {
  showToast: (message: ToastMessage) => void
}

export function InventoryScreen({ showToast }: InventoryScreenProps) {
  const [params] = useSearchParams()
  const lookup = params.get('tab') === 'gear-sources'

  return (
    <GuildPage title="Inventory" art="inventory">
      <nav className="page-tabs" aria-label="Inventory sections">
        <Link aria-current={!lookup ? 'page' : undefined} to="/inventory">
          Stash
        </Link>
        <Link aria-current={lookup ? 'page' : undefined} to="/inventory?tab=gear-sources">
          Gear Sources
        </Link>
      </nav>

      {lookup ? <GearSourceLookup /> : <InventoryContents showToast={showToast} />}
    </GuildPage>
  )
}
