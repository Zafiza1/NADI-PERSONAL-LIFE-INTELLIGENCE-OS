import { QueryClientProvider } from '@tanstack/react-query'
import { render } from '@testing-library/react'
import type { ReactNode } from 'react'
import { MemoryRouter } from 'react-router'
import { vi } from 'vitest'
import { queryClient } from '../lib/query'

type Handler = (body: any, path: string) => { status?: number; data?: unknown; meta?: unknown; error?: unknown } | undefined // eslint-disable-line @typescript-eslint/no-explicit-any

export const user = {
  id: 'u1', name: 'Budi Santoso', email: 'budi@example.test', created_at: '2026-01-01T00:00:00Z', currencies: { IDR: 0, USD: 2 },
  settings: { locale: 'id-ID', timezone: 'Asia/Jakarta', currency: 'IDR', theme: 'dark', daily_capacity_minutes: 360, ai_provider: 'off', ai_external_consent: false, reminder_time: '07:00', event_lead_minutes: 15, push_details: true, onboarded_at: '2026-01-01T00:00:00Z' },
}

/** Answers API calls from a table keyed "METHOD path"; unknown GETs return an empty list. Returns the recorded calls. */
export function mockApi(routes: Record<string, Handler>) {
  document.cookie = 'XSRF-TOKEN=t'
  const calls: { key: string; body: any; headers: Record<string, string> }[] = [] // eslint-disable-line @typescript-eslint/no-explicit-any
  vi.stubGlobal('fetch', async (url: string, init: RequestInit = {}) => {
    const path = url.replace('/api/v1/', ''), key = `${init.method ?? 'GET'} ${path}`
    const body = init.body ? JSON.parse(String(init.body)) : undefined
    calls.push({ key, body, headers: init.headers as Record<string, string> })
    const r = (routes[key] ?? routes[key.split('?')[0]])?.(body, path) ?? (key === 'GET auth/me' ? { data: user } : { data: [] })
    const status = r.status ?? 200
    return new Response(status === 204 ? null : JSON.stringify(r.error ? { error: r.error } : { data: r.data, meta: r.meta ?? {} }), { status })
  })
  queryClient.clear()
  queryClient.setQueryData(['api', 'auth/me'], { data: user, meta: {} })
  return calls
}

export const show = (ui: ReactNode, at = '/') => render(<QueryClientProvider client={queryClient}><MemoryRouter initialEntries={[at]}>{ui}</MemoryRouter></QueryClientProvider>)
