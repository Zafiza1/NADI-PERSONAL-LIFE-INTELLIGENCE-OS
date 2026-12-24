import { AlertTriangle, ChevronLeft, ChevronRight, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Form } from '../../components/Form'
import { Related } from '../../components/Related'
import { TaskRow } from '../../components/TaskRow'
import { Button, cx, Dialog, Empty, IconButton, Load, Section } from '../../components/ui'
import { eventSchema } from '../../lib/fields'
import { addDays, day, localDate, localInput, longDay, time, today } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { usePending } from '../../lib/tasks'
import { useOpen } from '../../lib/useOpen'
import { toast, toastError } from '../../stores/ui'
import type { CalendarEvent, Project, Task } from '../../types'
import { EditTask } from './TaskDialog'

const covers = (e: CalendarEvent, d: string) => localDate(e.starts_at) <= d && localDate(new Date(Date.parse(e.ends_at) - 1)) >= d

export default function Calendar() {
  const [selected, setSelected] = useState(today)
  const [month, setMonth] = useState(() => today().slice(0, 7))
  const [creating, setCreating] = useState(false)
  const [task, setTask] = useState<string | null>(null)
  const { id, open, close } = useOpen()
  const first = `${month}-01`
  const start = addDays(first, -((new Date(`${first}T00:00:00Z`).getUTCDay() + 6) % 7))
  const end = addDays(start, 41)
  const events = useApi<CalendarEvent[]>(`calendar?from=${start}&to=${end}`, { keep: true })
  const { apply } = usePending()
  const tasks = (useApi<Task[]>(`tasks?scope=open&due_from=${start}&due_to=${end}&per_page=100`, { keep: true }).data ?? []).map(apply)
  const go = (n: number) => { const d = new Date(`${first}T00:00:00Z`); d.setUTCMonth(d.getUTCMonth() + n); const m = d.toISOString().slice(0, 7); setMonth(m); setSelected(m === today().slice(0, 7) ? today() : `${m}-01`) }

  return (
    <Load q={events}>{(list) => {
      const dayEvents = list.filter((e) => covers(e, selected))
      const dayTasks = tasks.filter((t) => t.due_date === selected)
      return (
        <div className="grid gap-8 xl:grid-cols-[1fr_20rem]">
          <div className="min-w-0">
            <div className="mb-2 flex items-center gap-1">
              <h2 className="mr-auto text-lg font-semibold">{day(first, { month: 'long', year: 'numeric' })}</h2>
              <IconButton icon={ChevronLeft} label="Bulan sebelumnya" onClick={() => go(-1)} /><Button onClick={() => { setMonth(today().slice(0, 7)); setSelected(today()) }}>Hari ini</Button><IconButton icon={ChevronRight} label="Bulan berikutnya" onClick={() => go(1)} />
            </div>
            <div className="grid grid-cols-7 text-center text-sm text-muted" aria-hidden>{Array.from({ length: 7 }, (_, i) => <span key={i} className="pb-1">{day(addDays(start, i), { weekday: 'short' })}</span>)}</div>
            <div className="grid grid-cols-7 gap-px overflow-hidden rounded-md border border-line bg-line">
              {Array.from({ length: 42 }, (_, i) => addDays(start, i)).map((d) => {
                const items = [...list.filter((e) => covers(e, d)).map((e) => ({ id: e.id, title: e.title, event: true })), ...tasks.filter((t) => t.due_date === d).map((t) => ({ id: t.id, title: t.title, event: false }))]
                return (
                  <button key={d} type="button" aria-pressed={d === selected} aria-label={`${longDay(d)}, ${items.length} item`} onClick={() => setSelected(d)}
                    className={cx('flex min-h-14 min-w-0 flex-col gap-1 p-1.5 text-left transition md:min-h-24', d === selected ? 'bg-raised' : 'bg-bg hover:bg-surface', d.slice(0, 7) !== month && 'text-muted')}>
                    <span className={cx('num grid size-6 place-items-center rounded-full text-sm', d === today() && 'bg-accent font-semibold text-white')}>{Number(d.slice(8))}</span>
                    <span className="hidden w-full space-y-0.5 md:block">{items.slice(0, 3).map((x) => <span key={x.id} className="flex items-center gap-1.5 text-[13px]"><span className={cx('h-3 w-0.5 shrink-0', x.event ? 'bg-cyan' : 'bg-accent-text')} /><span className="truncate">{x.title}</span></span>)}{items.length > 3 && <span className="text-[13px] text-muted">+{items.length - 3} lagi</span>}</span>
                    <span className="flex gap-0.5 md:hidden">{items.slice(0, 4).map((x) => <span key={x.id} className={cx('size-1.5 rounded-full', x.event ? 'bg-cyan' : 'bg-accent-text')} />)}</span>
                  </button>
                )
              })}
            </div>
            <p className="mt-2 flex gap-5 text-sm text-muted"><span><span aria-hidden className="mr-2 inline-block h-3 w-0.5 bg-cyan" />Acara</span><span><span aria-hidden className="mr-2 inline-block h-3 w-0.5 bg-accent-text" />Tenggat tugas</span></p>
          </div>
          <Section title={longDay(selected)} action={<Button variant="ghost" icon={Plus} onClick={() => setCreating(true)}>Acara</Button>}>
            {!dayEvents.length && !dayTasks.length && <Empty>Tidak ada acara atau tenggat.</Empty>}
            <ul className="divide-y divide-line">
              {dayEvents.map((e) => {
                const clash = dayEvents.some((o) => o.id !== e.id && o.starts_at < e.ends_at && o.ends_at > e.starts_at)
                return <li key={e.id}><button type="button" onClick={() => open(e.id)} className="flex w-full gap-4 py-2.5 text-left hover:text-accent-text"><span className="num w-24 shrink-0 text-muted">{time(e.starts_at)}–{time(e.ends_at)}</span><span className="min-w-0">{e.title}{e.location && <span className="block text-sm text-muted">{e.location}</span>}{clash && <span className="flex items-center gap-1 text-sm text-warning"><AlertTriangle size={14} aria-hidden />Bentrok</span>}</span></button></li>
              })}
              {dayTasks.map((t) => <TaskRow key={t.id} task={t} onOpen={setTask} />)}
            </ul>
          </Section>
          {creating && <EventDialog date={selected} onClose={() => setCreating(false)} />}
          {id && <EventDialog id={id} date={selected} onClose={close} />}
          {task && <EditTask id={task} onClose={() => setTask(null)} />}
        </div>
      )
    }}</Load>
  )
}

function EventDialog({ id, date, onClose }: { id?: string; date: string; onClose: () => void }) {
  const q = useApi<CalendarEvent>(`calendar/${id}`, { enabled: !!id })
  const projects = useApi<Project[]>('projects?per_page=100').data
  const write = useWrite<CalendarEvent>()
  const form = (e?: CalendarEvent) => (
    <Form schema={eventSchema} submit={e ? 'Simpan' : 'Buat acara'}
      fields={[
        { name: 'title', label: 'Judul', required: true }, { name: 'starts_at', label: 'Mulai', type: 'datetime-local', half: true, required: true }, { name: 'ends_at', label: 'Selesai', type: 'datetime-local', half: true, required: true },
        { name: 'location', label: 'Lokasi', half: true }, { name: 'project_id', label: 'Proyek', type: 'select', half: true, empty: 'Tanpa proyek', options: projects?.map((p) => ({ value: p.id, label: p.name })) }, { name: 'description', label: 'Catatan', type: 'textarea' },
      ]}
      values={e ? { ...e, starts_at: localInput(e.starts_at), ends_at: localInput(e.ends_at) } : { starts_at: `${date}T09:00`, ends_at: `${date}T10:00` }}
      onSubmit={async (body) => {
        const { meta } = await write.mutateAsync({ method: e ? 'PATCH' : 'POST', path: e ? `calendar/${e.id}` : 'calendar', body })
        const clash = meta.conflicts as { title: string }[] | undefined
        toast(clash?.length ? `Tersimpan, tetapi bentrok dengan ${clash.map((c) => c.title).join(', ')}.` : 'Acara disimpan.', clash?.length ? 'error' : 'ok')
        onClose()
      }}
      footer={e && <Button variant="danger" icon={Trash2} className="mr-auto" busy={write.isPending} onClick={() => write.mutate({ method: 'DELETE', path: `calendar/${e.id}` }, { onError: toastError, onSuccess: () => { toast('Acara dihapus.'); onClose() } })}>Hapus</Button>} />
  )
  return <Dialog title={id ? 'Acara' : 'Acara baru'} onClose={onClose}>{id ? <Load q={q}>{(e) => <>{form(e)}<div className="mt-6"><Related id={e.id} /></div></>}</Load> : form()}</Dialog>
}
