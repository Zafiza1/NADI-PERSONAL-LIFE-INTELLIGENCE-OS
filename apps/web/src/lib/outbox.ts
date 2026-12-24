import { create } from 'zustand'
import { ApiError, request } from './api'
import { localDb, type OutboxItem, type TaskItem } from './db'
import { queryClient } from './query'
import type { Task } from '../types'
import type { TaskChanges } from './tasks'

interface SyncResult { key: string; status: 'done' | 'duplicate' | 'failed' | 'conflict'; current?: Task; id?: string; retryable?: boolean; error?: string }

/**
 * Every capture goes through this queue, online or not; task edits only when the server is out of reach. The key travels with the entry, so a request
 * whose answer got lost can be repeated and the server still stores it once.
 */
export const useOutbox = create<{ items: OutboxItem[]; syncing: boolean }>(() => ({ items: [], syncing: false }))

const mine = async (userId: string): Promise<OutboxItem[]> =>
  ((await (await localDb()).getAll('outbox')) as OutboxItem[]).filter((i) => i.userId === userId).sort((a, b) => (madeAt(a) < madeAt(b) ? -1 : 1))

const madeAt = (i: OutboxItem) => (i.type === 'task.update' ? i.payload.changed_at : i.payload.captured_at)

export const refreshOutbox = async (userId: string) => useOutbox.setState({ items: await mine(userId) })

export async function enqueueCapture(userId: string, content: string): Promise<string> {
  const item: OutboxItem = {
    key: crypto.randomUUID(), userId, type: 'capture.create', status: 'pending',
    payload: { content, source: navigator.onLine ? 'text' : 'offline', captured_at: new Date().toISOString() },
  }
  await (await localDb()).put('outbox', item)
  await refreshOutbox(userId)
  return item.key
}

/** `seen` is the task as shown when the user changed it, including edits still queued. */
export async function enqueueTaskEdit(userId: string, seen: Task, changes: TaskChanges) {
  const base = Object.fromEntries(Object.keys(changes).map((k) => [k, seen[k as keyof Task] ?? null])) as TaskChanges
  // Edits replay in order, so two made within one millisecond still need different times.
  const last = useOutbox.getState().items.at(-1)
  const at = Math.max(Date.now(), last ? Date.parse(madeAt(last)) + 1 : 0)
  await (await localDb()).put('outbox', {
    key: crypto.randomUUID(), userId, type: 'task.update', status: 'pending', title: seen.title,
    payload: { id: seen.id, changes, base, changed_at: new Date(at).toISOString() },
  })
  await refreshOutbox(userId)
}

/** Sends the user's version again, now based on the copy they compared it with. */
export async function keepMine(item: TaskItem) {
  await enqueueTaskEdit(item.userId, item.current!, item.payload.changes)
  await discardOutboxItem(item)
  await flushOutbox(item.userId)
}

let running: Promise<Map<string, string>> | undefined

/** Sends pending entries. Returns server ids by key. Concurrent calls share one run. */
export function flushOutbox(userId: string): Promise<Map<string, string>> {
  const run = async (): Promise<Map<string, string>> => {
    const ids = new Map<string, string>()
    useOutbox.setState({ syncing: true })
    try {
      for (;;) {
        const batch = (await mine(userId)).filter((i) => i.status === 'pending' && !ids.has(i.key)).slice(0, 50)
        if (!batch.length) break
        const { data } = await request<SyncResult[]>('POST', 'sync', { operations: batch.map(({ key, type, payload }) => ({ key, type, payload })) })
        const db = await localDb()
        let progress = false
        let edited = false
        for (const r of data) {
          const item = batch.find((i) => i.key === r.key)!
          if (r.status === 'conflict' && item.type === 'task.update') {
            // One question per task: a later clash joins the one already waiting for an answer.
            const open = (await mine(userId)).find((i): i is TaskItem => i.type === 'task.update' && !!i.current && i.payload.id === item.payload.id)
            if (open) await db.delete('outbox', open.key)
            await db.put('outbox', { ...item, status: 'failed', error: r.error, current: r.current, payload: { ...item.payload, changes: { ...open?.payload.changes, ...item.payload.changes } } })
            progress = true
          } else if (r.status !== 'failed') {
            edited ||= item.type === 'task.update'
            ids.set(r.key, r.id!)
            await db.delete('outbox', r.key)
            progress = true
          } else if (!r.retryable) {
            await db.put('outbox', { ...item, status: 'failed', error: r.error })
            progress = true
          }
        }
        // Fresh data first, then drop the overlay: a finished task must not flash back to unfinished.
        if (edited) await queryClient.invalidateQueries({ queryKey: ['api'] })
        if (!progress) break // only temporary failures left; the next trigger retries them
      }
    } catch (e) {
      if (!(e instanceof ApiError)) throw e // offline or server down: entries stay queued
    } finally {
      useOutbox.setState({ syncing: false })
      await refreshOutbox(userId)
    }
    if (ids.size) void queryClient.invalidateQueries({ queryKey: ['api'] })
    return ids
  }
  running = (running ?? Promise.resolve(new Map<string, string>())).then(run, run)
  return running
}

export async function discardOutboxItem(item: OutboxItem) {
  await (await localDb()).delete('outbox', item.key)
  await refreshOutbox(item.userId)
}
