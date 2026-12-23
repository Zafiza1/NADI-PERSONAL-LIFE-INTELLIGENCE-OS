import { useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import type { User } from '../types'
import { request, type Reply } from './api'
import { eraseLocalData } from './db'
import { prefs } from './format'
import { flushOutbox, refreshOutbox } from './outbox'
import { disablePush } from './push'
import { useApi } from './query'

const ME = ['api', 'auth/me']

export const useMe = () => useApi<User | null>('auth/me')

/** The signed-in user. Only call below the Shell, which guarantees one. */
export const useUser = () => useMe().data as User

export function useAuthActions() {
  const client = useQueryClient()
  return {
    enter: async (path: 'auth/login' | 'auth/register', body: unknown) => {
      const reply: Reply<User> = await request('POST', path, body)
      forget() // nothing cached for a previous user may survive
      client.setQueryData(ME, reply)
    },
    logout: async () => {
      await disablePush().catch(() => {}) // a signed-out device must not keep showing reminders
      await request('POST', 'auth/logout')
      await wipe()
    },
    wipe,
  }

  // The profile query itself stays: the router is watching it, and a removed query notifies nobody.
  function forget() {
    client.removeQueries({ predicate: (q) => q.queryKey[1] !== ME[1] })
  }

  async function wipe() {
    forget()
    await disablePush().catch(() => {})
    await eraseLocalData()
    client.setQueryData(ME, null)
  }
}

export function applyTheme(theme: string) {
  localStorage.setItem('nadi.theme', theme)
  const resolved = theme === 'system' ? (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark') : theme
  document.documentElement.dataset.theme = resolved
  document.querySelector('meta[name=theme-color]')?.setAttribute('content', resolved === 'light' ? '#f3f6fb' : '#0a1122')
}

export function applyPrefs(user: User) {
  prefs.locale = user.settings.locale
  prefs.timezone = user.settings.timezone
  prefs.currency = user.settings.currency
  prefs.exponents = user.currencies
}

/** Sends queued captures on start, on reconnect, when the app returns to view, and every minute. */
export function useSync(userId: string) {
  useEffect(() => {
    const go = () => { if (navigator.onLine) void flushOutbox(userId) }
    void refreshOutbox(userId).then(go)
    const visible = () => { if (document.visibilityState === 'visible') go() }
    const timer = setInterval(go, 60_000)
    addEventListener('online', go)
    document.addEventListener('visibilitychange', visible)
    return () => { clearInterval(timer); removeEventListener('online', go); document.removeEventListener('visibilitychange', visible) }
  }, [userId])
}
