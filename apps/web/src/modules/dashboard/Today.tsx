import { AlertTriangle, ArrowRight, Info, RefreshCw, Sparkles } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { Link } from 'react-router'
import { TaskRow } from '../../components/TaskRow'
import { Button, cx, Empty, Load, Progress, Section, Tabs } from '../../components/ui'
import { day, localInput, longDay, MEMORY_TYPE, money, relativeDay, time } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { useUser } from '../../lib/session'
import { useOpen } from '../../lib/useOpen'
import { toastError } from '../../stores/ui'
import type { Dashboard, Review } from '../../types'
import { CaptureBox } from '../capture/CaptureBox'
import { HabitCheck } from '../growth/HabitCheck'
import { RecurringRow } from '../finance/Recurring'
import { EditTask } from '../planning/TaskDialog'
import { Pulse } from './Pulse'

const More = ({ to, children }: { to: string; children: ReactNode }) => <Link to={to} className="flex min-h-10 items-center gap-1 text-sm text-accent-text hover:underline">{children}<ArrowRight size={15} aria-hidden /></Link>

export default function Today() {
  const user = useUser()
  const q = useApi<Dashboard>('dashboard')
  const [now, setNow] = useState(() => new Date())
  useEffect(() => { const t = setInterval(() => setNow(new Date()), 30_000); return () => clearInterval(t) }, [])
  const hour = Number(localInput(now).slice(11, 13))
  const [view, setView] = useState<'today' | 'review'>('today')
  const { id, open, close } = useOpen()
  const greeting = hour < 4 ? 'Selamat malam' : hour < 11 ? 'Selamat pagi' : hour < 15 ? 'Selamat siang' : hour < 18 ? 'Selamat sore' : 'Selamat malam'

  return (
    <>
      <header className="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div><h1 className="text-2xl font-semibold tracking-tight">{greeting}, {user.name.split(' ')[0]}</h1><p className="num mt-1 text-muted">{longDay(localInput(now).slice(0, 10))}, {time(now.toISOString())}</p></div>
        <Tabs label="Tampilan hari" value={view} onChange={setView} items={[{ value: 'today', label: 'Hari ini' }, { value: 'review', label: 'Tinjauan malam' }]} />
      </header>
      {view === 'review' ? <DayReview onOpen={open} /> : (
        <Load q={q} rows={8}>{(d) => (
          <>
            <Pulse data={d} now={now} />
            <div className="grid gap-x-12 gap-y-9 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
              <div className="space-y-9">
                <Briefing />
                <Section title="Prioritas" action={<More to="/planning">Semua tugas</More>}>
                  {d.priorities.length ? <ul className="divide-y divide-line">{d.priorities.map((t) => <TaskRow key={t.id} task={t} onOpen={open} />)}</ul>
                    : <Empty>{d.counts.open ? 'Tidak ada yang mendesak. Pilih tugas dari daftar mendatang.' : 'Belum ada tugas. Tulis satu hal di kotak tangkap.'}</Empty>}
                </Section>
                <CaptureBox />
                {!!d.upcoming.length && <Section title="Tujuh hari ke depan"><ul className="divide-y divide-line">{d.upcoming.map((t) => <TaskRow key={t.id} task={t} onOpen={open} />)}</ul></Section>}
                {!!d.habits.length && <Section title="Kebiasaan" action={<More to="/growth">Growth</More>}><ul className="divide-y divide-line">{d.habits.map((h) => <HabitCheck key={h.id} habit={h} />)}</ul></Section>}
              </div>
              <div className="space-y-9">
                {!!d.recommendations.length && (
                  <Section title="Perlu perhatian"><ul className="divide-y divide-line">{d.recommendations.map((r) => {
                    const Icon = r.level === 'info' ? Info : AlertTriangle
                    return <li key={r.text}><Link to={r.to} className="flex gap-3 py-2.5 hover:text-accent-text"><Icon size={18} aria-hidden className={cx('mt-0.5 shrink-0', { info: 'text-accent-text', warning: 'text-warning', danger: 'text-danger' }[r.level])} />{r.text}</Link></li>
                  })}</ul></Section>
                )}
                <Section title="Jadwal" action={<More to="/planning/calendar">Kalender</More>}>
                  {d.schedule.length ? <ul className="divide-y divide-line">{d.schedule.map((e) => <li key={e.id}><Link to={`/planning/calendar?open=${e.id}`} className={cx('flex gap-4 py-2.5 hover:text-accent-text', Date.parse(e.ends_at) < +now && 'text-muted')}><span className="num w-24 shrink-0 text-muted">{time(e.starts_at)}–{time(e.ends_at)}</span><span className="min-w-0">{e.title}</span></Link></li>)}</ul>
                    : <Empty>Tidak ada acara hari ini.</Empty>}
                </Section>
                {!!d.finance.recurring?.length && <Section title="Transaksi rutin" action={<More to="/finance/recurring">Semua</More>}><ul className="divide-y divide-line">{d.finance.recurring.map((r) => <RecurringRow key={r.id} item={r} />)}</ul></Section>}
                <Section title="Keuangan bulan ini" action={<More to="/finance">Finance</More>}>
                  <p className="num pt-3 text-2xl font-semibold tracking-tight">{money(d.finance.total_balance_minor, d.finance.currency)}</p>
                  <p className="text-sm text-muted">Saldo semua akun {d.finance.currency}</p>
                  <dl className="num mt-3 space-y-1.5">{([['Pemasukan', d.finance.income_minor], ['Pengeluaran', d.finance.expense_minor], ['Pengeluaran hari ini', d.finance.today.expense_minor]] as const).map(([k, v]) => <div key={k} className="flex justify-between gap-4"><dt className="text-muted">{k}</dt><dd>{money(v, d.finance.currency)}</dd></div>)}</dl>
                </Section>
                {!!(d.projects.length + d.goals.length) && (
                  <Section title="Proyek dan tujuan" action={<More to="/projects">Semua</More>}><ul className="space-y-4 pt-3">
                    {d.projects.map((p) => <li key={p.id}><Link to={`/projects/${p.id}`} className="block hover:text-accent-text"><span className="mb-1.5 flex justify-between gap-3"><span className="truncate">{p.name}</span><span className="num text-sm text-muted">{p.progress}%{p.deadline && `, ${relativeDay(p.deadline)}`}</span></span><Progress value={p.progress} label={`Kemajuan ${p.name}`} /></Link></li>)}
                    {d.goals.map((g) => <li key={g.id}><Link to={`/goals?open=${g.id}`} className="block hover:text-accent-text"><span className="mb-1.5 flex justify-between gap-3"><span className="truncate">{g.name}</span><span className="num text-sm text-muted">{g.progress}%</span></span><Progress value={g.progress} label={`Kemajuan ${g.name}`} /></Link></li>)}
                  </ul></Section>
                )}
                {!!d.memories.length && <Section title="Memori terbaru" action={<More to="/memory">Memory</More>}><ul className="divide-y divide-line">{d.memories.map((m) => <li key={m.id}><Link to={`/memory/${m.id}`} className="flex justify-between gap-4 py-2.5 hover:text-accent-text"><span className="truncate">{m.title}</span><span className="shrink-0 text-sm text-muted">{MEMORY_TYPE[m.type]}</span></Link></li>)}</ul></Section>}
              </div>
            </div>
          </>
        )}</Load>
      )}
      {id && <EditTask key={id} id={id} onClose={close} />}
    </>
  )
}

function Briefing() {
  const user = useUser()
  const q = useApi<{ origin: 'ai' | 'rules'; text: string }>('ai/briefing')
  const write = useWrite()
  const ai = user.settings.ai_provider !== 'off'
  if (!q.data) return null
  return (
    <section aria-label="Pengarahan harian">
      <p className="max-w-prose text-[17px] leading-relaxed">{q.data.text}</p>
      <div className="mt-1 flex flex-wrap items-center gap-x-3 text-sm text-muted">
        <span>{q.data.origin === 'ai' ? 'Ditulis AI dari data Anda. Periksa bila penting.' : 'Dihitung dari data Anda.'}</span>
        {ai && <Button variant="ghost" icon={q.data.origin === 'ai' ? RefreshCw : Sparkles} busy={write.isPending} onClick={() => write.mutate({ method: 'POST', path: 'ai/briefing' }, { onError: toastError })}>{write.isPending ? 'AI menulis…' : q.data.origin === 'ai' ? 'Tulis ulang' : 'Tulis dengan AI'}</Button>}
      </div>
    </section>
  )
}

function DayReview({ onOpen }: { onOpen: (id: string) => void }) {
  const [days, setDays] = useState<'1' | '7'>('1')
  const q = useApi<Review>(`dashboard/review?days=${days}`, { keep: true })
  return (
    <>
      <Tabs label="Rentang" value={days} onChange={setDays} items={[{ value: '1', label: 'Hari ini' }, { value: '7', label: '7 hari' }]} />
      <Load q={q}>{(r) => (
        <div className="mt-6 grid gap-x-12 gap-y-9 lg:grid-cols-2">
          <Section title={`Selesai (${r.completed.length})`}>{r.completed.length ? <ul className="divide-y divide-line">{r.completed.map((t) => <li key={t.id} className="flex justify-between gap-4 py-2.5"><span>{t.title}</span><span className="num shrink-0 text-sm text-muted">{days === '7' && `${day(localInput(t.completed_at!))} `}{time(t.completed_at!)}</span></li>)}</ul> : <Empty>Belum ada tugas yang diselesaikan.</Empty>}</Section>
          <Section title={`Belum selesai (${r.incomplete.length})`}>{r.incomplete.length ? <ul className="divide-y divide-line">{r.incomplete.map((t) => <TaskRow key={t.id} task={t} onOpen={onOpen} />)}</ul> : <Empty>Tidak ada tenggat yang tertinggal.</Empty>}</Section>
          <Section title="Keuangan"><dl className="num space-y-2 pt-3">{([['Pemasukan', r.finance.income_minor], ['Pengeluaran', r.finance.expense_minor], ['Bersih', r.finance.net_minor]] as const).map(([k, v]) => <div key={k} className="flex justify-between"><dt className="text-muted">{k}</dt><dd>{money(v, r.finance.currency)}</dd></div>)}</dl></Section>
          <Section title="Berikutnya">{r.next.length ? <ul className="divide-y divide-line">{r.next.map((t) => <TaskRow key={t.id} task={t} onOpen={onOpen} />)}</ul> : <Empty>Belum ada tugas bertenggat setelah hari ini.</Empty>}</Section>
          <Section title="Memori disimpan">{r.memories.length ? <ul className="divide-y divide-line">{r.memories.map((m) => <li key={m.id}><Link className="block py-2.5 hover:text-accent-text" to={`/memory/${m.id}`}>{m.title}</Link></li>)}</ul> : <Empty>Belum ada. Apa yang ingin Anda ingat dari hari ini?</Empty>}</Section>
          <Section title="Kebiasaan"><p className="py-3">{r.habits_done ? `${r.habits_done} kebiasaan diselesaikan.` : 'Belum ada kebiasaan yang diselesaikan.'}</p></Section>
        </div>
      )}</Load>
    </>
  )
}
