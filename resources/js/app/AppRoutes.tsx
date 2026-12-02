import { Link, Navigate, Route, Routes, useLocation, useParams, useSearchParams } from 'react-router-dom'
import type { Session } from '../features/auth/accountApi'
import { AuthScreen } from '../features/auth/AuthScreen'
import { PasswordResetScreen } from '../features/auth/PasswordResetScreen'
import { AdventurerScreen, RosterScreen } from '../features/adventurers/RosterScreens'
import { HallScreen } from '../features/guild/HallScreen'
import { PartiesScreen, PartyScreen } from '../features/parties/PartyScreens'
import { QuestBoard } from '../features/quests/QuestBoard'
import { ContractBoardTabs } from '../features/quests/ContractBoardTabs'
import { ExpeditionHistory, ExpeditionScreen } from '../features/expeditions/ExpeditionScreens'
import { RecruitmentScreen } from '../features/recruitment/RecruitmentScreen'
import { InventoryScreen } from '../features/inventory/InventoryScreen'
import { WorkshopScreen } from '../features/workshop/WorkshopScreen'
import { GuildOverview } from '../features/guild/GuildShell'
import { GuildPage } from '../shared/layouts/GuildPage'
import type { LineupStructure } from '../features/parties/partyApi'
import type { Formation } from '../features/combat/formations'
import { NotificationDot, useGuildNotifications, type ToastMessage } from '../features/notifications/GuildNotifications'
import { LostTrail } from './LostTrail'

function AdventurersPage({
  guild,
  onGuildChanged,
  notifications,
}: {
  guild: Session['guild']
  onGuildChanged: () => void
  notifications: Pick<ReturnType<typeof useGuildNotifications>, 'unread' | 'markSectionsRead' | 'showToast'>
}) {
  const [params] = useSearchParams()
  const recruitment = params.get('tab') === 'recruitment'
  return (
    <GuildPage title="Adventurers" art={recruitment ? 'recruitment' : 'roster'}>
      <nav className="page-tabs" aria-label="Adventurer sections">
        <Link
          className="relative"
          to="/adventurers"
          aria-current={!recruitment ? 'page' : undefined}
          onClick={() => void notifications.markSectionsRead(['roster'])}
        >
          Roster {notifications.unread.roster ? <NotificationDot /> : null}
        </Link>
        <Link
          className="relative"
          to="/adventurers?tab=recruitment"
          aria-current={recruitment ? 'page' : undefined}
          onClick={() => void notifications.markSectionsRead(['recruitment'])}
        >
          Recruitment {notifications.unread.recruitment ? <NotificationDot /> : null}
        </Link>
      </nav>
      {recruitment ? (
        <RecruitmentScreen guild={guild} onGuildChanged={onGuildChanged} showToast={notifications.showToast} />
      ) : (
        <RosterScreen guild={guild} />
      )}
    </GuildPage>
  )
}

function ContractBoardRoute({
  guild,
  onGuildChanged,
  notifications,
}: {
  guild: Session['guild']
  onGuildChanged: () => void
  notifications: Pick<ReturnType<typeof useGuildNotifications>, 'unread' | 'markSectionsRead'>
}) {
  const [params] = useSearchParams()
  const tab = params.get('tab')
  const mode = tab === 'raids' || tab === 'siege' ? tab : 'quests'
  const navigation = {
    raidUnread: !!notifications.unread.raids,
    logUnread: !!(notifications.unread.expeditions || notifications.unread.raids),
    onRaidsOpened: () => void notifications.markSectionsRead(['raids']),
    onLogOpened: () => void notifications.markSectionsRead(['expeditions', 'raids']),
  }
  if (tab === 'expeditions') {
    return (
      <GuildPage title="Contract Board" art="expeditions">
        <ContractBoardTabs
          tab="expeditions"
          hallLevel={guild.hall.level}
          maxHallLevel={guild.hall.max_level}
          raidUnlockLevel={guild.hall.raid_unlock_level}
          {...navigation}
        />
        <ExpeditionHistory activeExpeditions={guild.active_expeditions} />
      </GuildPage>
    )
  }
  return (
    <QuestBoard key={params.toString()} mode={mode} guild={guild} onGuildChanged={onGuildChanged} {...navigation} />
  )
}

function ContractBoardRedirect({ raid = false }: { raid?: boolean }) {
  const { search } = useLocation()
  const params = new URLSearchParams(search)
  if (raid) params.set('tab', 'raids')
  else params.delete('tab')
  return <Navigate to={'/contract-board' + (params.size ? '?' + params.toString() : '')} replace />
}

function DetailScreen(
  props:
    | {
        type: 'adventurer'
        hallLevel: number
        activeExpeditionKey: string | undefined
      }
    | {
        type: 'party'
        guildFormations: Formation[]
        lineupStructure: LineupStructure
        showToast: (message: ToastMessage) => void
      },
) {
  const { id } = useParams()
  if (!id) return <Navigate to={props.type === 'party' ? '/parties' : '/adventurers'} replace />

  return props.type === 'party' ? (
    <PartyScreen
      key={id}
      id={id}
      guildFormations={props.guildFormations}
      lineupStructure={props.lineupStructure}
      showToast={props.showToast}
    />
  ) : (
    <AdventurerScreen key={id} id={id} hallLevel={props.hallLevel} activeExpeditionKey={props.activeExpeditionKey} />
  )
}

function ExpeditionDetail({ onGuildChanged }: { onGuildChanged: () => void }) {
  const { id } = useParams()
  return id ? (
    <ExpeditionScreen key={id} id={id} onGuildChanged={onGuildChanged} />
  ) : (
    <Navigate to="/contract-board?tab=expeditions" replace />
  )
}

export function AppRoutes({
  session,
  setSession,
  refreshGuild,
  notifications,
  activeExpeditionKey,
}: {
  session: Session | null
  setSession: (session: Session) => void
  refreshGuild: () => void
  notifications: ReturnType<typeof useGuildNotifications>
  activeExpeditionKey: string | undefined
}) {
  return (
    <Routes>
      <Route path="/" element={<Navigate to={session ? '/guild' : '/login'} replace />} />
      <Route
        path="/login"
        element={
          session ? (
            <Navigate to="/guild" replace />
          ) : (
            <AuthScreen key="login" register={false} onSession={setSession} />
          )
        }
      />
      <Route
        path="/register"
        element={
          session ? <Navigate to="/guild" replace /> : <AuthScreen key="register" register onSession={setSession} />
        }
      />
      <Route
        path="/forgot-password"
        element={session ? <Navigate to="/guild" replace /> : <PasswordResetScreen key="request" />}
      />
      <Route
        path="/reset-password/:token"
        element={session ? <Navigate to="/guild" replace /> : <PasswordResetScreen key="reset" />}
      />
      <Route
        path="/guild"
        element={
          session ? <GuildOverview session={session} onGuildChanged={refreshGuild} /> : <Navigate to="/login" replace />
        }
      />
      <Route
        path="/adventurers"
        element={
          session ? (
            <AdventurersPage guild={session.guild} onGuildChanged={refreshGuild} notifications={notifications} />
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />
      <Route path="/roster" element={<Navigate to="/adventurers" replace />} />
      <Route path="/recruitment" element={<Navigate to="/adventurers?tab=recruitment" replace />} />
      <Route
        path="/roster/:id"
        element={
          session ? (
            <DetailScreen
              type="adventurer"
              hallLevel={session.guild.hall.level}
              activeExpeditionKey={activeExpeditionKey}
            />
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />
      <Route
        path="/parties"
        element={
          session ? (
            <PartiesScreen
              hallLevel={session.guild.hall.level}
              maxHallLevel={session.guild.hall.max_level}
              raidUnlockLevel={session.guild.hall.raid_unlock_level}
              guildFormations={session.guild.hall.formations}
              lineupStructure={session.guild.lineup_structure}
            />
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />
      <Route
        path="/parties/:id"
        element={
          session ? (
            <DetailScreen
              type="party"
              guildFormations={session.guild.hall.formations}
              lineupStructure={session.guild.lineup_structure}
              showToast={notifications.showToast}
            />
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />
      <Route
        path="/contract-board"
        element={
          session ? (
            <ContractBoardRoute guild={session.guild} onGuildChanged={refreshGuild} notifications={notifications} />
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />
      <Route path="/dungeon-raids" element={<ContractBoardRedirect raid />} />
      <Route path="/quests" element={<ContractBoardRedirect />} />
      <Route
        path="/inventory"
        element={session ? <InventoryScreen showToast={notifications.showToast} /> : <Navigate to="/login" replace />}
      />
      <Route
        path="/workshop"
        element={
          session ? (
            <WorkshopScreen guild={session.guild} onGuildChanged={refreshGuild} />
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />
      <Route
        path="/expeditions"
        element={session ? <Navigate to="/contract-board?tab=expeditions" replace /> : <Navigate to="/login" replace />}
      />
      <Route
        path="/expeditions/:id"
        element={session ? <ExpeditionDetail onGuildChanged={refreshGuild} /> : <Navigate to="/login" replace />}
      />
      <Route
        path="/guild/hall"
        element={
          session ? (
            <HallScreen
              guild={session.guild}
              onGuildChanged={refreshGuild}
              unread={notifications.unread}
              markSectionsRead={notifications.markSectionsRead}
            />
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />
      <Route
        path="/achievements"
        element={session ? <Navigate to="/guild/hall?tab=achievements" replace /> : <Navigate to="/login" replace />}
      />
      <Route path="*" element={<LostTrail />} />
    </Routes>
  )
}
