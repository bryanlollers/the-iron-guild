import type { Guild } from '../guild/guildTypes'
import { request } from '../../shared/api/api'

export interface Session {
  user: { id: string; display_name: string; email: string }
  guild: Guild
}

type Credentials = { email: string; password: string }

type Registration = Credentials & {
  display_name: string
  guild_name: string
  password_confirmation: string
}

export const accountApi = {
  session: () => request<Session>('/auth/me'),
  login: (credentials: Credentials) => request<Session>('/auth/login', 'POST', credentials),
  register: (registration: Registration) => request<Session>('/auth/register', 'POST', registration),
  logout: () => request<void>('/auth/logout', 'POST'),
}
