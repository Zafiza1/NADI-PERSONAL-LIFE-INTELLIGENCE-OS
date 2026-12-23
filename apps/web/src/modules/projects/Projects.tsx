import { Plus } from 'lucide-react'
import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { Form } from '../../components/Form'
import { Related } from '../../components/Related'
import { Button, Confirm, Dialog, Empty, Load, PageHeader, Progress, Tabs, Tag } from '../../components/ui'
import { goalSchema, projectSchema, useGoalFields, useProjectFields } from '../../lib/fields'
import { GOAL_STATUS, money, PROJECT_STATUS, relativeDay, today } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { useOpen } from '../../lib/useOpen'
import { toast, toastError } from '../../stores/ui'
import type { Goal, Project } from '../../types'

export default function Projects() {
  const goals = useLocation().pathname === '/goals'
  const navigate = useNavigate()
  const [creating, setCreating] = useState(false)
  return (
    <>
      <PageHeader title="Projects & Goals"><Button variant="primary" icon={Plus} onClick={() => setCreating(true)}>{goals ? 'Tujuan' : 'Proyek'}</Button></PageHeader>
      <Tabs label="Jenis" value={goals ? '/goals' : '/projects'} onChange={(v) => navigate(v)} items={[{ value: '/projects', label: 'Proyek' }, { value: '/goals', label: 'Tujuan' }]} />
      <div className="mt-4">{goals ? <GoalList onNew={() => setCreating(true)} /> : <ProjectList onNew={() => setCreating(true)} />}</div>
      {creating && (goals ? <GoalDialog onClose={() => setCreating(false)} /> : <NewProject onClose={() => setCreating(false)} />)}
    </>
  )
}

function ProjectList({ onNew }: { onNew: () => void }) {
  const q = useApi<Project[]>('projects?per_page=100')
  return (
    <Load q={q}>{(list) => list.length ? (
      <ul className="divide-y divide-line border-y border-line">{list.map((p) => {
        const late = !!p.deadline && p.deadline < today() && !['completed', 'cancelled'].includes(p.status)
        return (
          <li key={p.id}><Link to={`/projects/${p.id}`} className="grid items-center gap-x-8 gap-y-2 py-4 hover:bg-surface sm:grid-cols-[1fr_14rem] sm:px-2">
            <span><span className="font-medium">{p.name}</span><span className="mt-0.5 flex flex-wrap gap-x-4"><Tag tone={p.status === 'active' ? 'accent' : 'muted'}>{PROJECT_STATUS[p.status]}</Tag>{p.deadline && <Tag tone={late ? 'danger' : 'muted'}>{late ? 'Terlambat, ' : 'Tenggat '}{relativeDay(p.deadline)}</Tag>}{p.goal && <Tag>{p.goal.name}</Tag>}</span></span>
            <span><span className="num mb-1.5 flex justify-between text-sm text-muted"><span>{p.tasks_total ? `${p.tasks_done} dari ${p.tasks_total} tugas` : 'Belum ada tugas'}</span><span>{p.progress}%</span></span><Progress value={p.progress} label={`Kemajuan ${p.name}`} /></span>
          </Link></li>)
      })}</ul>
    ) : <Empty action={<Button icon={Plus} onClick={onNew}>Buat proyek</Button>}>Proyek mengumpulkan tugas, milestone, acara, dan catatan yang menuju satu hasil.</Empty>}</Load>
  )
}

function NewProject({ onClose }: { onClose: () => void }) {
  const fields = useProjectFields()
  const write = useWrite<Project>()
  const navigate = useNavigate()
  return <Dialog title="Proyek baru" onClose={onClose}><Form fields={fields} schema={projectSchema} values={{ status: 'active' }} submit="Buat proyek" onSubmit={async (body) => { const { data } = await write.mutateAsync({ method: 'POST', path: 'projects', body }); toast('Proyek dibuat.'); navigate(`/projects/${data.id}`) }} /></Dialog>
}

export const SOURCE: Record<string, string> = { manual: 'diisi manual', status: 'dari status', tasks: 'dari tugas selesai', milestones: 'dari milestone selesai', savings: 'dari tabungan tercatat', projects: 'rata-rata proyek', none: 'belum ada yang dihitung' }

function GoalList({ onNew }: { onNew: () => void }) {
  const q = useApi<Goal[]>('goals')
  const { id, open, close } = useOpen()
  return (
    <>
      <Load q={q}>{(list) => list.length ? (
        <ul className="divide-y divide-line border-y border-line">{list.map((g) => (
          <li key={g.id}><button type="button" onClick={() => open(g.id)} className="grid w-full items-center gap-x-8 gap-y-2 py-4 text-left hover:bg-surface sm:grid-cols-[1fr_14rem] sm:px-2">
            <span><span className="font-medium">{g.name}</span><span className="mt-0.5 flex flex-wrap gap-x-4"><Tag tone={g.status === 'active' ? 'accent' : g.status === 'achieved' ? 'success' : 'muted'}>{GOAL_STATUS[g.status]}</Tag>{g.life_area && <Tag>{g.life_area.name}</Tag>}{g.target_date && <Tag>Target {relativeDay(g.target_date)}</Tag>}</span></span>
            <span><span className="num mb-1.5 flex justify-between gap-3 text-sm text-muted"><span>{g.target_amount_minor ? `${money(g.saved_amount_minor, g.currency!)} dari ${money(g.target_amount_minor, g.currency!)}` : SOURCE[g.progress_source]}</span><span>{g.progress}%</span></span><Progress value={g.progress} label={`Kemajuan ${g.name}`} /></span>
          </button></li>))}</ul>
      ) : <Empty action={<Button icon={Plus} onClick={onNew}>Tetapkan tujuan</Button>}>Tujuan memberi arah pada proyek, tugas, dan tabungan Anda.</Empty>}</Load>
      {id && <GoalDialog key={id} id={id} onClose={close} />}
    </>
  )
}

function GoalDialog({ id, onClose }: { id?: string; onClose: () => void }) {
  const q = useApi<Goal>(`goals/${id}`, { enabled: !!id })
  const fields = useGoalFields()
  const write = useWrite()
  const [asking, setAsking] = useState(false)
  const form = (g?: Goal) => <Form fields={fields} schema={goalSchema} values={g ?? { status: 'active' }} submit={g ? 'Simpan' : 'Tetapkan tujuan'}
    onSubmit={async (body) => { await write.mutateAsync({ method: g ? 'PATCH' : 'POST', path: g ? `goals/${g.id}` : 'goals', body }); toast('Tujuan disimpan.'); onClose() }}
    footer={g && <Button variant="danger" className="mr-auto" onClick={() => setAsking(true)}>Hapus</Button>} />
  return (
    <Dialog title={id ? 'Tujuan' : 'Tujuan baru'} onClose={onClose}>
      {id ? <Load q={q}>{(g) => <>
        <div className="mb-5"><p className="num mb-1.5 flex justify-between text-sm text-muted"><span>Kemajuan {SOURCE[g.progress_source]}</span><span>{g.progress}%</span></p><Progress value={g.progress} label="Kemajuan" /></div>
        {form(g)}<div className="mt-6"><Related id={g.id} /></div>
        {asking && <Confirm title="Hapus tujuan?" confirm="Hapus tujuan" busy={write.isPending} onClose={() => setAsking(false)} onConfirm={() => write.mutate({ method: 'DELETE', path: `goals/${g.id}` }, { onError: toastError, onSuccess: () => { toast('Tujuan dihapus.'); onClose() } })}>Proyek, tugas, dan transaksi yang terhubung tetap ada, hanya lepas dari “{g.name}”.</Confirm>}
      </>}</Load> : form()}
    </Dialog>
  )
}
