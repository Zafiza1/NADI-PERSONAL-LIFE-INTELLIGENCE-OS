import { openDB, type DBSchema, type IDBPDatabase } from 'idb'

export interface OutboxItem {
  key: string
  userId: string
  type: 'capture.create'
  payload: { content: string; source: string; captured_at: string }
  status: 'pending' | 'failed'
  error?: string
}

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
