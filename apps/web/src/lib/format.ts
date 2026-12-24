import type { Frequency, MemoryType, NodeType, Priority, TaskStatus } from '../types'

/** Display preferences, set once the profile is loaded. */
export const prefs = { locale: 'id-ID', timezone: 'Asia/Jakarta', currency: 'IDR', exponents: { IDR: 0 } as Record<string, number> }

export const exponent = (currency: string) => prefs.exponents[currency] ?? 2

/** Integer minor units to text. Division happens only here, for display. */
export function money(minor: number, currency = prefs.currency, compact = false) {
  const exp = exponent(currency)
  return new Intl.NumberFormat(prefs.locale, {
    style: 'currency', currency, minimumFractionDigits: compact ? 0 : exp, maximumFractionDigits: compact ? 1 : exp,
    ...(compact && { notation: 'compact' }),
  }).format(minor / 10 ** exp).replace(/Rp\s/, 'Rp') // Indonesian spelling writes Rp25.000 without a space
}

/** "25.000" or "1.234,5" to minor units, without floating point. Null when it is not an amount. */
export function parseMoney(text: string, currency = prefs.currency): number | null {
  const exp = exponent(currency)
  const clean = text.replace(/[^\d.,-]/g, '')
  const negative = clean.startsWith('-')
  const m = exp ? clean.match(/^-?([\d.,]*?)(?:[.,](\d{1,2}))?$/) : null
  const whole = (m ? m[1] : clean).replace(/\D/g, '')
  const fraction = (m?.[2] ?? '').slice(0, exp).padEnd(exp, '0')
  if (!whole && !m?.[2]) return null
  const value = Number(whole + fraction)
  return Number.isSafeInteger(value) ? (negative ? -value : value) : null
}

/** Calendar dates ("2026-06-10") have no timezone; formatting them in UTC keeps the day intact. */
export const day = (date: string, opts: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short' }) =>
  new Intl.DateTimeFormat(prefs.locale, { ...opts, timeZone: 'UTC' }).format(new Date(`${date.slice(0, 10)}T00:00:00Z`))

export const longDay = (date: string) => day(date, { weekday: 'long', day: 'numeric', month: 'long' })
export const time = (iso: string) => new Intl.DateTimeFormat(prefs.locale, { hour: '2-digit', minute: '2-digit', timeZone: prefs.timezone }).format(new Date(iso))

/** An instant as "YYYY-MM-DDTHH:mm" in the user's timezone, for datetime-local inputs. */
export const localInput = (at: string | Date) =>
  new Intl.DateTimeFormat('sv-SE', { dateStyle: 'short', timeStyle: 'short', timeZone: prefs.timezone }).format(new Date(at)).replace(' ', 'T')

export const localDate = (at: string | Date) => localInput(at).slice(0, 10)
export const today = () => localDate(new Date())
export const addDays = (date: string, n: number) => new Date(Date.parse(`${date}T00:00:00Z`) + n * 86_400_000).toISOString().slice(0, 10)

export function relativeDay(date: string) {
  const diff = Math.round((Date.parse(`${date}T00:00:00Z`) - Date.parse(`${today()}T00:00:00Z`)) / 86_400_000)
  if (Math.abs(diff) > 6) return day(date)
  return new Intl.RelativeTimeFormat(prefs.locale, { numeric: 'auto' }).format(diff, 'day')
}

export const minutes = (m: number) => (m < 60 ? `${m} mnt` : `${Math.floor(m / 60)} jam${m % 60 ? ` ${m % 60} mnt` : ''}`)

export const TASK_STATUS: Record<TaskStatus, string> = { pending: 'Menunggu', in_progress: 'Dikerjakan', completed: 'Selesai', cancelled: 'Dibatalkan' }
export const FREQUENCY: Record<Frequency, string> = { daily: 'Setiap hari', weekdays: 'Setiap hari kerja', weekly: 'Setiap minggu', monthly: 'Setiap bulan', yearly: 'Setiap tahun' }
export const PRIORITY: Record<Priority, string> = { low: 'Rendah', medium: 'Sedang', high: 'Tinggi', urgent: 'Mendesak' }
export const PROJECT_STATUS: Record<string, string> = { planned: 'Direncanakan', active: 'Aktif', on_hold: 'Ditunda', completed: 'Selesai', cancelled: 'Dibatalkan' }
export const GOAL_STATUS: Record<string, string> = { active: 'Aktif', paused: 'Dijeda', achieved: 'Tercapai', dropped: 'Dilepas' }
export const MEMORY_TYPE: Record<MemoryType, string> = { note: 'Catatan', idea: 'Ide', learning: 'Pelajaran', reflection: 'Refleksi', decision: 'Keputusan', information: 'Informasi' }
export const ACCOUNT_TYPE: Record<string, string> = { cash: 'Tunai', bank: 'Bank', ewallet: 'Dompet digital', custom: 'Lainnya' }
export const TX_TYPE = { expense: 'Pengeluaran', income: 'Pemasukan', transfer: 'Transfer' }
export const NODE_TYPE: Record<NodeType, string> = { goal: 'Tujuan', project: 'Proyek', milestone: 'Milestone', task: 'Tugas', event: 'Acara', memory: 'Memori', transaction: 'Transaksi', habit: 'Kebiasaan', capture: 'Tangkapan' }
export const RELATION: Record<string, string> = { contains: 'di dalamnya', part_of: 'induk', related: 'terkait', supports: 'mendukung', blocks: 'menghambat', inspired_by: 'terinspirasi' }
export const EVENT_KIND: Record<string, string> = {
  'task.created': 'Tugas dibuat', 'task.completed': 'Tugas selesai', 'project.created': 'Proyek dibuat', 'project.completed': 'Proyek selesai',
  'milestone.completed': 'Milestone selesai', 'goal.created': 'Tujuan dibuat', 'goal.updated': 'Tujuan diperbarui', 'goal.achieved': 'Tujuan tercapai',
  'expense.recorded': 'Pengeluaran dicatat', 'income.recorded': 'Pemasukan dicatat', 'transfer.recorded': 'Transfer dicatat',
  'memory.created': 'Memori disimpan', 'decision.recorded': 'Keputusan dicatat', 'habit.completed': 'Kebiasaan selesai',
}
export const options = (map: Record<string, string>) => Object.entries(map).map(([value, label]) => ({ value, label }))

export const nodePath = (n: { type: string; id: string | null }) =>
  ({ goal: `/goals?open=${n.id}`, project: `/projects/${n.id}`, milestone: `/milestones/${n.id}`, task: `/planning?open=${n.id}`, event: `/planning/calendar?open=${n.id}`,
    memory: `/memory/${n.id}`, transaction: `/finance/transactions?open=${n.id}`, finance: '/finance/transactions', habit: '/growth', capture: '/capture' })[n.type] ?? '/'

export const zones = () => { const all = Intl.supportedValuesOf('timeZone'); return (all.includes(prefs.timezone) ? all : [prefs.timezone, ...all]).map((z) => ({ value: z, label: z.replaceAll('_', ' ') })) }
