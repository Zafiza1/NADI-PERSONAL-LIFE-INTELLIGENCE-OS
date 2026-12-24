import { Plus, Search } from 'lucide-react'
import { lazy, useState, type DragEvent } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router'
import { inputClass } from '../../components/Form'
import { TaskRow } from '../../components/TaskRow'
import { Button, cx, Empty, Load, PageHeader, Tabs } from '../../components/ui'
import { addDays, day, options, PRIORITY, relativeDay, TASK_STATUS, today } from '../../lib/format'
import { useApi, useApiPage } from '../../lib/query'
import { usePending, useTaskUpdate } from '../../lib/tasks'
import { useOpen } from '../../lib/useOpen'
import { toastError } from '../../stores/ui'
import type { Priority, Project, Task, TaskStatus } from '../../types'
import { EditTask, NewTask } from './TaskDialog'

const Calendar = lazy(() => import('./Calendar'))
type View = 'list' | 'calendar' | 'board' | 'timeline'

export default function Planning() {
  const view = (useParams().view ?? 'list') as View
  const navigate = useNavigate()
  const [creating, setCreating] = useState(false)
  const { id, open, close } = useOpen()
  return (
    <>
      <PageHeader title="Planning"><Button variant="primary" icon={Plus} onClick={() => setCreating(true)}>Tugas</Button></PageHeader>
      <Tabs label="Tampilan" value={view} onChange={(v) => navigate(v === 'list' ? '/planning' : `/planning/${v}`)}
        items={[{ value: 'list', label: 'Daftar' }, { value: 'calendar', label: 'Kalender' }, { value: 'board', label: 'Papan' }, { value: 'timeline', label: 'Linimasa' }]} />
      <div className="mt-4">
        {view === 'calendar' ? <Calendar /> : view === 'board' ? <Board onOpen={open} /> : view === 'timeline' ? <Gantt onOpen={open} /> : <List onOpen={open} onNew={() => setCreating(true)} />}
      </div>
      {creating && <NewTask onClose={() => setCreating(false)} />}
      {id && view !== 'calendar' && <EditTask key={id} id={id} onClose={close} />}
    </>
  )
}

const SCOPES = [{ value: 'open', label: 'Terbuka' }, { value: 'today', label: 'Hari ini' }, { value: 'overdue', label: 'Terlambat' }, { value: 'upcoming', label: 'Mendatang' }, { value: 'done', label: 'Selesai' }, { value: 'all', label: 'Semua' }]

function List({ onOpen, onNew }: { onOpen: (id: string) => void; onNew: () => void }) {
  const [params, setParams] = useSearchParams()
  const get = (k: string) => params.get(k) ?? ''
  const set = (k: string, v: string) => setParams((p) => { if (v) p.set(k, v); else p.delete(k); if (k !== 'page') p.delete('page'); return p }, { replace: true })
  const scope = get('scope') || 'open'
  const projects = useApi<Project[]>('projects?per_page=100').data
  const query = new URLSearchParams({ per_page: '50', ...(scope === 'done' ? { status: 'completed' } : scope !== 'all' && { scope }) })
  for (const k of ['q', 'priority', 'project_id', 'sort', 'page']) if (get(k)) query.set(k, get(k))
  const q = useApiPage<Task>(`tasks?${query}`)
  const filtered = !!(get('q') || get('priority') || get('project_id'))
  const select = cx(inputClass, 'w-auto min-w-36 flex-1 sm:max-w-44 sm:flex-none')

  return (
    <>
      <Tabs label="Cakupan" value={scope} onChange={(v) => set('scope', v === 'open' ? '' : v)} items={SCOPES} />
      <div className="my-3 flex flex-wrap gap-2">
        <div className="relative min-w-full flex-1 sm:min-w-52"><Search size={17} aria-hidden className="absolute top-3 left-3 text-muted" />
          <input type="search" aria-label="Cari tugas" placeholder="Cari tugas" className={cx(inputClass, 'pl-9')} value={get('q')} onChange={(e) => set('q', e.target.value)} /></div>
        <select aria-label="Prioritas" className={select} value={get('priority')} onChange={(e) => set('priority', e.target.value)}><option value="">Semua prioritas</option>{options(PRIORITY).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>
        <select aria-label="Proyek" className={select} value={get('project_id')} onChange={(e) => set('project_id', e.target.value)}><option value="">Semua proyek</option>{projects?.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select>
        <select aria-label="Urutkan" className={select} value={get('sort')} onChange={(e) => set('sort', e.target.value)}><option value="">Tenggat terdekat</option><option value="priority">Prioritas</option><option value="created">Terbaru dibuat</option></select>
      </div>
      <Load q={q}>{({ data, meta }) => data.length ? (
        <>
          <ul className="divide-y divide-line border-y border-line">{data.map((t) => <TaskRow key={t.id} task={t} onOpen={onOpen} />)}</ul>
          <Pager meta={meta} onPage={(p) => set('page', String(p))} />
        </>
      ) : filtered ? <Empty>Tidak ada tugas yang cocok dengan filter ini.</Empty>
        : scope === 'open' ? <Empty action={<Button icon={Plus} onClick={onNew}>Buat tugas</Button>}>Belum ada tugas terbuka. Mulai dari satu hal yang ingin Anda selesaikan.</Empty>
          : <Empty>Tidak ada tugas di sini.</Empty>}</Load>
    </>
  )
}

export function Pager({ meta, onPage }: { meta: Record<string, unknown>; onPage: (p: number) => void }) {
  const page = Number(meta.page ?? 1), last = Number(meta.last_page ?? 1)
  if (last < 2) return null
  return (
    <nav aria-label="Halaman" className="num mt-4 flex items-center justify-between text-sm text-muted">
      <Button disabled={page <= 1} onClick={() => onPage(page - 1)}>Sebelumnya</Button>Halaman {page} dari {last}<Button disabled={page >= last} onClick={() => onPage(page + 1)}>Berikutnya</Button>
    </nav>
  )
}

const MARK: Record<Priority, string> = { urgent: 'bg-danger', high: 'bg-warning', medium: 'bg-accent-text', low: 'bg-muted' }

function Board({ onOpen }: { onOpen: (id: string) => void }) {
  const open = useApi<Task[]>('tasks?scope=open&per_page=100')
  const closed = useApi<Task[]>(`tasks?status=completed&sort=created&per_page=20`).data ?? []
  const { apply } = usePending()
  const { update } = useTaskUpdate()
  const [over, setOver] = useState<TaskStatus | null>(null)
  const all = [...(open.data ?? []), ...closed].filter((t, i, list) => list.findIndex((o) => o.id === t.id) === i).map(apply)
  const move = (id: string, status: TaskStatus) => { const task = all.find((t) => t.id === id); if (task && task.status !== status) update(task, { status }).catch(toastError) }
  const drop = (e: DragEvent, status: TaskStatus) => { e.preventDefault(); setOver(null); const id = e.dataTransfer.getData('text/plain'); if (id) move(id, status) }
  return (
    <Load q={open}>{() => (
      <div className="grid gap-5 md:grid-cols-3">
        {(['pending', 'in_progress', 'completed'] as const).map((s) => {
          const items = all.filter((t) => t.status === s)
          return (
            <section key={s} aria-label={TASK_STATUS[s]} onDragOver={(e) => { e.preventDefault(); setOver(s) }} onDragLeave={() => setOver(null)} onDrop={(e) => drop(e, s)} className={cx('min-h-32 rounded-md', over === s && 'outline-2 outline-dashed outline-accent-text')}>
              <h2 className="mb-2 flex justify-between border-b border-line pb-2 font-semibold">{TASK_STATUS[s]}<span className="num font-normal text-muted">{items.length}</span></h2>
              <ul className="space-y-2">{items.map((t) => (
                <li key={t.id} draggable onDragStart={(e) => e.dataTransfer.setData('text/plain', t.id)} className="rounded-md border border-line bg-surface p-3 md:cursor-grab">
                  <button type="button" onClick={() => onOpen(t.id)} className="block w-full text-left hover:text-accent-text"><span aria-hidden className={cx('mr-2 inline-block size-2 rounded-full', MARK[t.priority])} />{t.title}</button>
                  <div className="mt-2 flex items-center justify-between gap-2 text-sm text-muted"><span>{PRIORITY[t.priority]}{t.due_date && `, ${relativeDay(t.due_date)}`}</span>
                    <select aria-label={`Pindahkan ${t.title}`} value={t.status} onChange={(e) => move(t.id, e.target.value as TaskStatus)} className="min-h-9 rounded-md border border-line bg-bg px-2">{options(TASK_STATUS).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></div>
                </li>))}</ul>
              {!items.length && <p className="py-3 text-muted">Kosong.</p>}
            </section>
          )
        })}
      </div>
    )}</Load>
  )
}

const SPAN = 28
function Gantt({ onOpen }: { onOpen: (id: string) => void }) {
  const [from, setFrom] = useState(() => addDays(today(), -3))
  const { apply } = usePending()
  const q = useApi<Task[]>('tasks?scope=open&per_page=100')
  const index = (d: string) => Math.round((Date.parse(d) - Date.parse(from)) / 86_400_000)
  return (
    <>
      <div className="mb-3 flex items-center gap-2"><Button onClick={() => setFrom(addDays(from, -14))}>Mundur</Button><Button onClick={() => setFrom(addDays(today(), -3))}>Hari ini</Button><Button onClick={() => setFrom(addDays(from, 14))}>Maju</Button></div>
      <Load q={q}>{(all) => {
        const rows = all.map(apply).filter((t) => t.due_date).map((t) => ({ t, a: Math.max(0, index(t.start_date ?? t.due_date!)), b: Math.min(SPAN - 1, index(t.due_date!)) })).filter((r) => r.b >= 0 && r.a < SPAN)
        if (!rows.length) return <Empty>Tidak ada tugas bertenggat pada rentang ini.</Empty>
        return (
          <div className="overflow-x-auto" tabIndex={0} role="group" aria-label="Linimasa tugas">
            <div className="relative min-w-[680px]">
              <div className="num grid border-b border-line pb-1 text-sm text-muted" style={{ gridTemplateColumns: `repeat(${SPAN},1fr)` }}>
                {Array.from({ length: 4 }, (_, i) => <span key={i} style={{ gridColumn: `${i * 7 + 1} / span 7` }}>{day(addDays(from, i * 7))}</span>)}
              </div>
              {index(today()) >= 0 && index(today()) < SPAN && <div aria-hidden className="absolute top-6 bottom-0 w-px bg-cyan" style={{ left: `${((index(today()) + 0.5) / SPAN) * 100}%` }} />}
              {rows.map(({ t, a, b }) => (
                <div key={t.id} className="grid border-b border-line/50 py-1.5" style={{ gridTemplateColumns: `repeat(${SPAN},1fr)` }}>
                  <button type="button" onClick={() => onOpen(t.id)} style={{ gridColumn: `${Math.min(a + 1, SPAN - 8)} / -1` }} className="relative min-h-9 text-left">
                    <span className="block truncate pr-2 text-sm">{t.title} <span className="text-muted">{day(t.due_date!)}</span></span>
                    <span aria-hidden className={cx('mt-1 block h-1.5 rounded-full', MARK[t.priority])} style={{ marginLeft: `${((a - (Math.min(a + 1, SPAN - 8) - 1)) / (SPAN - Math.min(a + 1, SPAN - 8) + 1)) * 100}%`, width: `${((b - a + 1) / (SPAN - Math.min(a + 1, SPAN - 8) + 1)) * 100}%` }} />
                  </button>
                </div>
              ))}
            </div>
          </div>
        )
      }}</Load>
    </>
  )
}
