import { openDB, type DBSchema, type IDBPDatabase } from 'idb'
import type { Task } from '../types'
import type { TaskChanges } from './tasks'

interface Queued { key: string; userId: string; status: 'pending' | 'failed'; error?: string }
export interface CaptureItem extends Queued { type: 'capture.create'; payload: { content: string; source: string; captured_at: string } }
export interface TaskItem extends Queued {
  type: 'task.update'
  /** `base` holds the changed fields as the user saw them, so the server can tell a clash from a merge. */
  payload: { id: string; changes: TaskChanges; base: TaskChanges; changed_at: string }
  title: string
  /** The server's copy, present when both sides changed the same field and the user must choose. */
  current?: Task
}
export type OutboxItem = CaptureItem | TaskItem

interface NadiDb extends DBSchema {
  outbox: { key: string; value: OutboxItem }
  cache: { key: string; value: unknown }
}

let db: Promise<IDBPDatabase<NadiDb>> | undefined

export const localDb = () =>
  (db ??= openDB<NadiDb>('nadi', 1, {
    upgrade(d) {
      d.createObjectStore('outbox', { keyPath: 'key' })
      d.createObjectStore('cache')
    },
  })) 

export async function eraseLocalData() {
  const d = await localDb()
  await Promise.all([d.clear('outbox'), d.clear('cache')])
}
