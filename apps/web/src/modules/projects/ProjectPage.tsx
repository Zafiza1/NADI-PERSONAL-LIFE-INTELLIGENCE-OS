import { ArrowLeft, Check, Pencil, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router'
import { Form } from '../../components/Form'
import { Related } from '../../components/Related'
import { TaskRow } from '../../components/TaskRow'
import { Button, Confirm, cx, Dialog, Empty, IconButton, Load, PageHeader, Progress, Section, Skeleton } from '../../components/ui'
import { goalSchema, overrideField, projectSchema, useProjectFields } from '../../lib/fields'
import { PROJECT_STATUS, relativeDay } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { useOpen } from '../../lib/useOpen'
import { toast, toastError } from '../../stores/ui'
import type { Milestone, Project, Related as Rel, Task } from '../../types'
import { EditTask, NewTask } from '../planning/TaskDialog'
import { SOURCE } from './Projects'

export default function ProjectPage() {
  const { id } = useParams()
  const q = useApi<Project>(`projects/${id}`)
  const tasks = useApi<Task[]>(`tasks?project_id=${id}&per_page=100`)
  const fields = useProjectFields()
  const write = useWrite()
  const navigate = useNavigate()
  const task = useOpen()
  const [dialog, setDialog] = useState<'edit' | 'delete' | 'task' | Milestone | 'milestone' | null>(null)
  const close = () => setDialog(null)
  const milestone = dialog && typeof dialog === 'object' ? dialog : null

  return (
    <>
      <Link to="/projects" className="mb-3 inline-flex min-h-10 items-center gap-2 text-sm text-muted hover:text-text"><ArrowLeft size={16} aria-hidden />Semua proyek</Link>
      <Load q={q}>{(p) => (
        <>
          <PageHeader title={p.name} note={p.description}><Button icon={Pencil} onClick={() => setDialog('edit')}>Ubah</Button><IconButton icon={Trash2} label="Hapus proyek" onClick={() => setDialog('delete')} /></PageHeader>
          <div className="mb-8 max-w-xl"><p className="num mb-2 flex flex-wrap justify-between gap-x-4 text-sm text-muted"><span>{PROJECT_STATUS[p.status]}{p.deadline && `, tenggat ${relativeDay(p.deadline)}`}{p.goal && <>, menuju <Link className="text-accent-text hover:underline" to={`/goals?open=${p.goal.id}`}>{p.goal.name}</Link></>}</span><span>{p.progress}% {SOURCE[p.progress_source]}</span></p><Progress value={p.progress} label="Kemajuan proyek" /></div>
          <div className="grid gap-x-12 gap-y-9 lg:grid-cols-[1.35fr_1fr]">
            <Section title="Tugas" action={<Button variant="ghost" icon={Plus} onClick={() => setDialog('task')}>Tugas</Button>}>
              <Load q={tasks}>{(list) => list.length ? <ul className="divide-y divide-line">{[...list].sort((a, b) => Number(a.status === 'completed') - Number(b.status === 'completed')).map((t) => <TaskRow key={t.id} task={t} onOpen={task.open} />)}</ul> : <Empty>Belum ada tugas di proyek ini.</Empty>}</Load>
            </Section>
            <div className="space-y-9">
              <Section title="Milestone" action={<Button variant="ghost" icon={Plus} onClick={() => setDialog('milestone')}>Milestone</Button>}>
                {p.milestones?.length ? <ul className="divide-y divide-line">{p.milestones.map((m) => (
                  <li key={m.id} className="flex items-center gap-1">
                    <button type="button" role="checkbox" aria-checked={!!m.completed_at} aria-label={`Tercapai: ${m.name}`} disabled={write.isPending} className="grid size-11 shrink-0 place-items-center" onClick={() => write.mutate({ method: 'PATCH', path: `milestones/${m.id}`, body: { completed: !m.completed_at } }, { onError: toastError })}>
                      <span className={cx('grid size-5 rotate-45 place-items-center border-2', m.completed_at ? 'border-success bg-success text-bg' : 'border-muted')}>{m.completed_at && <Check size={13} strokeWidth={3.5} className="-rotate-45" aria-hidden />}</span></button>
                    <button type="button" onClick={() => setDialog(m)} className="flex min-h-11 min-w-0 flex-1 items-center justify-between gap-3 text-left hover:text-accent-text"><span className={cx(m.completed_at && 'text-muted')}>{m.name}</span>{m.due_date && <span className="shrink-0 text-sm text-muted">{relativeDay(m.due_date)}</span>}</button>
                  </li>))}</ul> : <Empty>Tandai titik penting di jalan menuju hasil akhir.</Empty>}
              </Section>
              <Related id={p.id} />
            </div>
          </div>
          {dialog === 'edit' && <Dialog title="Ubah proyek" onClose={close}><Form fields={[...fields, overrideField]} schema={projectSchema} values={p} submit="Simpan" onSubmit={async (body) => { await write.mutateAsync({ method: 'PATCH', path: `projects/${p.id}`, body }); toast('Proyek disimpan.'); close() }} /></Dialog>}
          {dialog === 'task' && <NewTask defaults={{ project_id: p.id }} onClose={close} />}
          {(dialog === 'milestone' || milestone) && <Dialog title={milestone ? 'Milestone' : 'Milestone baru'} onClose={close}>
            <Form schema={goalSchema} fields={[{ name: 'name', label: 'Nama', required: true }, { name: 'due_date', label: 'Tenggat', type: 'date' }]} values={milestone ?? {}} submit="Simpan"
              onSubmit={async (body) => { await write.mutateAsync({ method: milestone ? 'PATCH' : 'POST', path: milestone ? `milestones/${milestone.id}` : `projects/${p.id}/milestones`, body }); close() }}
              footer={milestone && <Button variant="danger" className="mr-auto" onClick={() => write.mutate({ method: 'DELETE', path: `milestones/${milestone.id}` }, { onError: toastError, onSuccess: () => { toast('Milestone dihapus.'); close() } })}>Hapus</Button>} /></Dialog>}
          {dialog === 'delete' && <Confirm title="Hapus proyek?" confirm="Hapus proyek" busy={write.isPending} onClose={close} onConfirm={() => write.mutate({ method: 'DELETE', path: `projects/${p.id}` }, { onError: toastError, onSuccess: () => { toast('Proyek dihapus.'); navigate('/projects') } })}>Milestone ikut terhapus. Tugas, acara, dan memori tetap ada tanpa proyek.</Confirm>}
          {task.id && <EditTask key={task.id} id={task.id} onClose={task.close} />}
        </>
      )}</Load>
    </>
  )
}

/** Milestones live on their project's page; links from the graph arrive here first. */
export function MilestoneRedirect() {
  const { id } = useParams()
  const q = useApi<Rel[]>(`nodes/${id}/context`)
  if (!q.data) return q.isError ? <Empty>Milestone tidak ditemukan.</Empty> : <Skeleton />
  const project = q.data.find((r) => r.node.type === 'project')
  return <Navigate replace to={project ? `/projects/${project.node.id}` : '/projects'} />
}
