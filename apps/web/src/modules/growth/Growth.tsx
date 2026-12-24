import { Archive, ArchiveRestore, Pencil, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, cx, Dialog, Empty, IconButton, Load, PageHeader, Progress, Section } from '../../components/ui'
import { goalSchema } from '../../lib/fields'
import { addDays, day } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Goal, Habit, Routine, Skill } from '../../types'
import { HabitCheck } from './HabitCheck'

const TIME: Record<string, string> = { morning: 'pagi', afternoon: 'siang', evening: 'malam', anytime: 'kapan saja' }

export default function Growth() {
  const [archived, setArchived] = useState(false)
  const habits = useApi<Habit[]>(`habits${archived ? '?archived=1' : ''}`, { keep: true })
  const routines = useApi<Routine[]>('routines').data ?? []
  const skills = useApi<Skill[]>('skills')
  const goals = useApi<Goal[]>('goals').data ?? []
  const write = useWrite()
  const [dialog, setDialog] = useState<{ habit?: Habit; skill?: Skill; routine?: Routine; kind: 'habit' | 'skill' | 'routine' } | null>(null)
  const close = () => setDialog(null)
  const send = (method: 'PATCH' | 'DELETE', path: string, body?: unknown) => write.mutate({ method, path, body }, { onError: toastError })

  const group = (title: string, list: Habit[], routine?: Routine) => (
    <Section key={title} title={title} action={routine && <span className="flex"><IconButton icon={Pencil} label={`Ubah rutinitas ${routine.name}`} onClick={() => setDialog({ kind: 'routine', routine })} /><IconButton icon={Trash2} label={`Hapus rutinitas ${routine.name}`} onClick={() => send('DELETE', `routines/${routine.id}`)} /></span>}>
      {list.length ? <ul className="divide-y divide-line">{list.map((h) => (
        <HabitCheck key={h.id} habit={h}><span className="flex"><IconButton icon={Pencil} label={`Ubah ${h.name}`} onClick={() => setDialog({ kind: 'habit', habit: h })} /><IconButton icon={archived ? ArchiveRestore : Archive} label={archived ? `Aktifkan ${h.name}` : `Arsipkan ${h.name}`} onClick={() => send('PATCH', `habits/${h.id}`, { archived: !archived })} /></span></HabitCheck>))}</ul> : <Empty>Belum ada kebiasaan di sini.</Empty>}
    </Section>
  )

  return (
    <>
      <PageHeader title="Growth"><Button onClick={() => setDialog({ kind: 'routine' })}>Rutinitas</Button><Button variant="primary" icon={Plus} onClick={() => setDialog({ kind: 'habit' })}>Kebiasaan</Button></PageHeader>
      <div className="grid gap-x-12 gap-y-10 xl:grid-cols-[1.5fr_1fr]">
        <div className="space-y-9">
          <Load q={habits}>{(list) => {
            const loose = list.filter((h) => !routines.some((r) => r.id === h.routine_id))
            return <>{!archived && routines.map((r) => group(`${r.name} (${TIME[r.time_of_day]})`, list.filter((h) => h.routine_id === r.id), r))}
              {(archived || loose.length > 0 || !routines.length) && group(archived ? 'Kebiasaan diarsipkan' : 'Kebiasaan', archived ? list : loose)}</>
          }}</Load>
          <Button variant="ghost" onClick={() => setArchived(!archived)}>{archived ? 'Kembali ke yang aktif' : 'Lihat arsip'}</Button>
        </div>
        <Section title="Keterampilan" action={<Button variant="ghost" icon={Plus} onClick={() => setDialog({ kind: 'skill' })}>Keterampilan</Button>}>
          <Load q={skills}>{(list) => list.length ? <ul className="divide-y divide-line">{list.map((s) => (
            <li key={s.id}><button type="button" onClick={() => setDialog({ kind: 'skill', skill: s })} className="block w-full py-3 text-left hover:text-accent-text"><span className="num mb-1.5 flex justify-between"><span>{s.name}</span><span className="text-sm text-muted">Tingkat {s.level} dari {s.target_level}</span></span><Progress value={(s.level / s.target_level) * 100} label={s.name} />{s.goal && <span className="mt-1 block text-sm text-muted">Untuk {s.goal.name}</span>}</button></li>))}</ul> : <Empty>Catat keterampilan yang sedang dilatih dan tingkat yang ingin dicapai.</Empty>}</Load>
        </Section>
      </div>
      {dialog?.kind === 'habit' && <Dialog title={dialog.habit ? 'Kebiasaan' : 'Kebiasaan baru'} onClose={close}><HabitForm habit={dialog.habit} routines={routines} onClose={close} /></Dialog>}
      {dialog?.kind === 'routine' && <Dialog title={dialog.routine ? 'Rutinitas' : 'Rutinitas baru'} onClose={close}><Form submit={dialog.routine ? 'Simpan' : 'Buat rutinitas'} schema={goalSchema} values={dialog.routine ?? { time_of_day: 'morning' }} fields={[{ name: 'name', label: 'Nama', required: true }, { name: 'time_of_day', label: 'Waktu', type: 'select', options: Object.entries(TIME).map(([value, label]) => ({ value, label })) }]} onSubmit={async (body) => { await write.mutateAsync({ method: dialog.routine ? 'PATCH' : 'POST', path: dialog.routine ? `routines/${dialog.routine.id}` : 'routines', body }); toast(dialog.routine ? 'Rutinitas disimpan.' : 'Rutinitas dibuat.'); close() }} /></Dialog>}
      {dialog?.kind === 'skill' && <Dialog title={dialog.skill ? 'Keterampilan' : 'Keterampilan baru'} onClose={close}><Form submit="Simpan" values={dialog.skill ?? { level: 1, target_level: 5 }}
        schema={z.looseObject({ name: z.string({ error: 'Nama wajib diisi.' }), level: z.number({ error: 'Isi 1 sampai 10.' }).min(1).max(10), target_level: z.number({ error: 'Isi 1 sampai 10.' }).min(1).max(10) })}
        fields={[{ name: 'name', label: 'Nama', required: true }, { name: 'level', label: 'Tingkat sekarang (1–10)', type: 'number', half: true }, { name: 'target_level', label: 'Tingkat dituju (1–10)', type: 'number', half: true }, { name: 'goal_id', label: 'Tujuan belajar', type: 'select', empty: 'Tanpa tujuan', options: goals.map((g) => ({ value: g.id, label: g.name })) }, { name: 'notes', label: 'Catatan', type: 'textarea' }]}
        onSubmit={async (body) => { await write.mutateAsync({ method: dialog.skill ? 'PATCH' : 'POST', path: dialog.skill ? `skills/${dialog.skill.id}` : 'skills', body }); close() }}
        footer={dialog.skill && <Button variant="danger" className="mr-auto" onClick={() => { send('DELETE', `skills/${dialog.skill!.id}`); close() }}>Hapus</Button>} /></Dialog>}
    </>
  )
}

function HabitForm({ habit, routines, onClose }: { habit?: Habit; routines: Routine[]; onClose: () => void }) {
  const [days, setDays] = useState<number[]>(habit?.weekdays ?? [1, 2, 3, 4, 5, 6, 7])
  const [asking, setAsking] = useState(false)
  const write = useWrite()
  return (
    <Form submit="Simpan" schema={goalSchema} values={habit} fields={[{ name: 'name', label: 'Kebiasaan', required: true, placeholder: 'Membaca 10 halaman' }, { name: 'routine_id', label: 'Rutinitas', type: 'select', empty: 'Tanpa rutinitas', options: routines.map((r) => ({ value: r.id, label: r.name })) }]}
      onSubmit={async (body) => { await write.mutateAsync({ method: habit ? 'PATCH' : 'POST', path: habit ? `habits/${habit.id}` : 'habits', body: { ...body, weekdays: days } }); toast('Kebiasaan disimpan.'); onClose() }}
      footer={habit && <Button variant="danger" className="mr-auto" onClick={() => asking ? write.mutate({ method: 'DELETE', path: `habits/${habit.id}` }, { onError: toastError, onSuccess: onClose }) : setAsking(true)}>{asking ? 'Hapus beserta riwayat' : 'Hapus'}</Button>}>
      <fieldset className="mt-4"><legend className="mb-1.5 text-sm font-medium">Hari</legend><div className="flex flex-wrap gap-1.5">{Array.from({ length: 7 }, (_, i) => i + 1).map((n) => (
        <button key={n} type="button" aria-pressed={days.includes(n)} onClick={() => setDays(days.includes(n) ? days.filter((d) => d !== n) : [...days, n].sort())} className={cx('min-h-10 min-w-12 rounded-md border px-2 text-sm', days.includes(n) ? 'border-accent-text bg-raised font-medium' : 'border-line text-muted')}>{day(addDays('2024-01-01', n - 1), { weekday: 'short' })}</button>))}</div>{!days.length && <p className="mt-1.5 text-sm text-danger">Pilih minimal satu hari.</p>}</fieldset>
    </Form>
  )
}
