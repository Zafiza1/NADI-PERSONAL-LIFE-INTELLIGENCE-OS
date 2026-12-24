import type { UseQueryResult } from '@tanstack/react-query'
import type { Dashboard, Task } from '../types'
import { ApiError, type Reply } from './api'
import type { OutboxItem } from './db'
import { enqueueTaskEdit, flushOutbox, useOutbox } from './outbox'
import { queryClient, useApi, useWrite } from './query'
import { useUser } from './session'

export type TaskChanges = Partial<Omit<Task, 'id' | 'version' | 'project' | 'goal' | 'next' | 'completed_at'>>

const waiting = (items: OutboxItem[], id: string) => items.flatMap((i) => (i.type === 'task.update' && i.status === 'pending' && i.payload.id === id ? [i.payload.changes] : []))

/** The task as the user left it: the server's copy plus edits still waiting on this device. */
export function withPending(task: Task, items: OutboxItem[]): Task {
  const next = waiting(items, task.id).reduce<Task>((t, changes) => ({ ...t, ...changes }), task)
  // The name of a newly picked project or goal is unknown until the server answers.
  if (next.project_id !== task.project_id) next.project = null
  if (next.goal_id !== task.goal_id) next.goal = null
  return next
}

export function usePending() {
  const items = useOutbox((s) => s.items)
  return { apply: (task: Task) => withPending(task, items), isPending: (id: string) => waiting(items, id).length > 0 }
}

/** Fields of a submitted form that differ from the task it was opened with. */
export const changedFields = (task: Task, values: Record<string, unknown>) =>
  Object.fromEntries(Object.entries(values).filter(([k, v]) => k !== 'version' && (v ?? null) !== ((task as unknown as Record<string, unknown>)[k] ?? null))) as TaskChanges

export const unreachable = (e: unknown) => e instanceof ApiError && [0, 502, 503, 504].includes(e.status)

/**
 * Changes a task now, or keeps the change on this device when the server cannot be reached.
 * Edits also queue behind earlier ones that are still waiting, so they arrive in the order they were made.
 * `task` must be what the user was looking at. Resolves to null when the change was queued.
 */
export function useTaskUpdate() {
  const user = useUser()
  const write = useWrite<Task>()
  const { isPending } = usePending()
  const queue = async (task: Task, changes: TaskChanges) => {
    if (!Object.keys(changes).length) return
    await enqueueTaskEdit(user.id, task, changes)
    if (navigator.onLine) void flushOutbox(user.id)
  }
  const mustQueue = (id: string) => !navigator.onLine || isPending(id)
  const update = async (task: Task, changes: TaskChanges): Promise<Task | null> => {
    if (!mustQueue(task.id)) {
      try {
        return (await write.mutateAsync({ method: 'PATCH', path: `tasks/${task.id}`, body: changes })).data
      } catch (e) {
        if (!unreachable(e)) throw e
      }
    }
    await queue(task, changes)
    return null
  }
  return { update, queue, mustQueue, busy: write.isPending }
}

/** One task; offline, a copy from any list already on this device will do. */
export function useTask(id: string): UseQueryResult<Task> {
  const q = useApi<Task>(`tasks/${id}`)
  if (q.data || !(q.fetchStatus === 'paused' || !navigator.onLine || unreachable(q.error))) return q
  const data = cachedTask(id)
  return data ? ({ ...q, data } as unknown as UseQueryResult<Task>) : q
}

function cachedTask(id: string): Task | undefined {
  for (const [key, reply] of queryClient.getQueriesData<Reply<unknown>>({ queryKey: ['api'] })) {
    const path = String(key[1])
    const list = path.startsWith('tasks?') ? (reply?.data as Task[]) : path === 'dashboard' && reply ? [...(reply.data as Dashboard).priorities, ...(reply.data as Dashboard).upcoming] : []
    const found = list?.find((t) => t.id === id)
    if (found) return found
  }
}
