import { useEffect } from 'react'
import { useNavigate } from 'react-router'
import { ApiError, request } from './api'

export interface PushDevice { id: string; label: string; created_at: string }

// Which account enabled notifications in this browser, and under which device id.
const KEY = 'nadi.push'
const saved = (): { user: string; id: string; at: number } | null => { try { return JSON.parse(localStorage.getItem(KEY) ?? 'null') } catch { return null } }
export const deviceId = (userId: string) => { const s = saved(); return s?.user === userId ? s.id : null }

export const pushSupported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window

function label() {
  const ua = navigator.userAgent
  const pick = (list: [RegExp, string][]) => list.find(([r]) => r.test(ua))?.[1]
  return `${pick([[/Edg/, 'Edge'], [/OPR/, 'Opera'], [/SamsungBrowser/, 'Samsung Internet'], [/Firefox/, 'Firefox'], [/Chrome/, 'Chrome'], [/Safari/, 'Safari']]) ?? 'Browser'} di ${pick([[/Android/, 'Android'], [/iPhone/, 'iPhone'], [/iPad/, 'iPad'], [/Windows/, 'Windows'], [/Mac/, 'Mac'], [/Linux/, 'Linux']]) ?? 'perangkat ini'}`
}

const bytes = (key: string) => Uint8Array.from(atob(key.replaceAll('-', '+').replaceAll('_', '/')), (c) => c.charCodeAt(0))
const same = (a: ArrayBuffer | null | undefined, b: Uint8Array) => !!a && a.byteLength === b.length && new Uint8Array(a).every((x, i) => x === b[i])

async function register(userId: string, publicKey: string) {
  const worker = await navigator.serviceWorker.getRegistration()
  if (!worker) throw new Error('Aplikasi belum siap. Muat ulang halaman lalu coba lagi.')
  const key = bytes(publicKey)
  let sub = await worker.pushManager.getSubscription()
  // A subscription is tied to the server's key; after a key change the old one is dead.
  if (sub && !same(sub.options.applicationServerKey, key)) { await sub.unsubscribe(); sub = null }
  sub ??= await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key })
  const { endpoint, keys } = sub.toJSON()
  const { data } = await request<PushDevice>('POST', 'push/subscriptions', { endpoint, keys, label: label() })
  localStorage.setItem(KEY, JSON.stringify({ user: userId, id: data.id, at: Date.now() }))
}

/** Must run from a click: browsers only then ask for permission. */
export async function enablePush(userId: string, publicKey: string) {
  if (await Notification.requestPermission() !== 'granted') throw new Error('Izin notifikasi ditolak. Ubah di pengaturan situs pada browser Anda.')
  try { await register(userId, publicKey) } catch (e) {
    throw e instanceof DOMException ? new Error('Browser ini tidak dapat terhubung ke layanan notifikasinya.') : e
  }
}

/** Forgets this browser. The local part always succeeds, so signing out offline or late still stops messages. */
export async function disablePush() {
  const s = saved()
  localStorage.removeItem(KEY)
  if (!pushSupported()) return
  const sub = await (await navigator.serviceWorker.getRegistration())?.pushManager.getSubscription()
  await sub?.unsubscribe().catch(() => false)
  if (s) await request('DELETE', `push/subscriptions/${s.id}`).catch((e) => { if (!(e instanceof ApiError)) throw e })
}

/** Registers again if this browser had notifications on. A failure is harmless: the next start retries. */
export async function refreshPush(userId: string) {
  if (!pushSupported() || saved()?.user !== userId || Notification.permission !== 'granted') return
  try {
    const key = (await request<PushDevice[]>('GET', 'push/subscriptions')).meta.public_key as string | null
    if (key) await register(userId, key)
  } catch { /* retried at the next start */ }
}

/** Once a day, keeps the server's record current, and opens the screen a notification points to. */
export function usePush(userId: string) {
  const navigate = useNavigate()
  useEffect(() => {
    if (!pushSupported()) return
    const s = saved()
    if (s && s.user !== userId) void disablePush().catch(() => {})
    else if (s && Date.now() - s.at > 86_400_000 && navigator.onLine) void refreshPush(userId)
  }, [userId])
  useEffect(() => {
    if (!('serviceWorker' in navigator)) return
    const open = (e: MessageEvent) => { if (e.data?.type === 'open' && String(e.data.path).startsWith('/')) void navigate(e.data.path) }
    navigator.serviceWorker.addEventListener('message', open)
    return () => navigator.serviceWorker.removeEventListener('message', open)
  }, [navigate])
}
