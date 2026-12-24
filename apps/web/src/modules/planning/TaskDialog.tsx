import { Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Form } from '../../components/Form'
import { Related } from '../../components/Related'
import { Button, Confirm, Dialog, Load } from '../../components/ui'
import { useVersionedSave } from '../../components/useVersionedSave'
import { taskSchema, useTaskFields } from '../../lib/fields'
import { useApi, useWrite } from '../../lib/query'
import { changedFields, unreachable, usePending, useTask, useTaskUpdate } from '../../lib/tasks'
import { toast, toastError } from '../../stores/ui'
import type { Milestone, Task } from '../../types'

export function NewTask({ onClose, defaults }: { onClose: () => void; defaults?: Partial<Task> }) {
  const fields = useTaskFields()
  const write = useWrite()
  return (
    <Dialog title="Tugas baru" onClose={onClose}>
      <Form fields={fields} schema={taskSchema} values={{ status: 'pending', priority: 'medium', ...defaults }} submit="Buat tugas" onSubmit={async (body) => {
        await write.mutateAsync({ method: 'POST', path: 'tasks', body: { ...body, ...(defaults?.milestone_id && { milestone_id: defaults.milestone_id }) } })
        toast('Tugas dibuat.')
        onClose()
      }} />
    </Dialog>
  )
}

export function EditTask({ id, onClose }: { id: string; onClose: () => void }) {
  const q = useTask(id)
  const { apply } = usePending()
  return <Dialog title="Tugas" onClose={onClose}><Load q={q}>{(task) => <Editor key={task.id} initial={apply(task)} onClose={onClose} />}</Load></Dialog>
}

function Editor({ initial, onClose }: { initial: Task; onClose: () => void }) {
  // The version first shown is the one being edited, even if a refetch brings a newer record.
  const [task] = useState(initial)
  const base = useTaskFields()
  const milestones = useApi<{ milestones: Milestone[] }>(`projects/${task.project_id}`, { enabled: !!task.project_id }).data?.milestones
  const fields = milestones?.length ? [...base, { name: 'milestone_id', label: 'Milestone', type: 'select' as const, empty: 'Tanpa milestone', options: milestones.map((m) => ({ value: m.id, label: m.name })), show: (v: Record<string, unknown>) => v.project_id === task.project_id }] : base
  const { save, dialog } = useVersionedSave(`tasks/${task.id}`, task.version, onClose)
  const { queue, mustQueue } = useTaskUpdate()
  const submit = async (body: Record<string, unknown>) => {
    if (!mustQueue(task.id)) {
      try { return await save(body) } catch (e) { if (!unreachable(e)) throw e }
    }
    await queue(task, changedFields(task, body))
    toast('Disimpan di perangkat ini. Dikirim saat server terjangkau.')
    onClose()
  }
  const write = useWrite()
  const [asking, setAsking] = useState(false)
  return (
    <>
      <Form key={milestones?.length ?? 0} fields={fields} schema={taskSchema} values={task} submit="Simpan" onSubmit={submit} footer={<Button variant="danger" icon={Trash2} className="mr-auto" onClick={() => setAsking(true)}>Hapus</Button>} />
      <div className="mt-6"><Related id={task.id} /></div>
      {dialog}
      {asking && <Confirm title="Hapus tugas?" confirm="Hapus tugas" busy={write.isPending} onClose={() => setAsking(false)} onConfirm={() => write.mutate({ method: 'DELETE', path: `tasks/${task.id}` }, { onError: toastError, onSuccess: () => { toast('Tugas dihapus.'); onClose() } })}>“{task.title}” beserta riwayatnya di Life Timeline akan hilang permanen.</Confirm>}
    </>
  )
}
