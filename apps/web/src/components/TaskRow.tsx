import { Check } from 'lucide-react'
import { PRIORITY, RECURRENCE, relativeDay, today } from '../lib/format'
import { usePending, useTaskUpdate } from '../lib/tasks'
import { toast, toastError } from '../stores/ui'
import type { Task } from '../types'
import { cx, Tag } from './ui'

export function TaskRow({ task: stored, onOpen }: { task: Task; onOpen: (id: string) => void }) {
  const { apply, isPending } = usePending()
  const task = apply(stored)
  const queued = isPending(task.id)
  const { update, busy } = useTaskUpdate()
  const saved = task.status === 'completed'
  const done = busy ? !saved : saved
  const toggle = () => update(task, { status: saved ? 'pending' : 'completed' })
    // A promise, because the row may be gone from the list before a mutation callback would run.
    .then((r) => { if (!saved && r?.next) toast(`Berikutnya: ${relativeDay(r.next.due_date)}.`) }, toastError)
  const late = !saved && task.status !== 'cancelled' && !!task.due_date && task.due_date < today()
  return (
    <li className="flex items-start gap-1">
      <button type="button" role="checkbox" aria-checked={done} aria-label={`Selesai: ${task.title}`} disabled={busy} className="grid size-11 shrink-0 place-items-center"
        onClick={toggle}>
        <span className={cx('grid size-5 place-items-center rounded-full border-2 transition', done ? 'border-success bg-success text-bg' : 'border-muted hover:border-accent-text')}>{done && <Check size={13} strokeWidth={3.5} aria-hidden />}</span>
      </button>
      <button type="button" onClick={() => onOpen(task.id)} className="min-w-0 flex-1 py-2.5 text-left hover:text-accent-text">
        <span className={cx('block', (done || task.status === 'cancelled') && 'text-muted line-through')}>{task.title}</span>
        <span className="mt-0.5 flex flex-wrap gap-x-4 gap-y-0.5 empty:hidden">
          {task.due_date && <Tag tone={late ? 'danger' : 'muted'}>{late ? 'Terlambat, ' : ''}{relativeDay(task.due_date)}</Tag>}
          {(task.priority === 'urgent' || task.priority === 'high') && <Tag tone={task.priority === 'urgent' ? 'danger' : 'warning'}>{PRIORITY[task.priority]}</Tag>}
          {task.status === 'in_progress' && <Tag tone="accent">Dikerjakan</Tag>}
          {task.recurrence && <Tag>{RECURRENCE[task.recurrence]}</Tag>}
          {queued && <Tag tone="warning">Menunggu dikirim</Tag>}
          {task.project && <Tag>{task.project.name}</Tag>}
          {task.category && <Tag>{task.category}</Tag>}
        </span>
      </button>
    </li>
  )
}
