import { create } from 'zustand'
import { ApiError, request } from './api'
import { localDb, type OutboxItem } from './db'
import { queryClient } from './query'

interface SyncResult { key: string; status: 'done' | 'duplicate' | 'failed'; id?: string; retryable?: boolean; error?: string }

/**
 * Every capture goes through this queue, online or not. The key travels with the entry, so a request
 * whose answer got lost can be repeated and the server still stores it once.
 */
export const useOutbox = create<{ items: OutboxItem[]; syncing: boolean }>(() => ({ items: [], syncing: false }))

const mine = async (userId: string): Promise<OutboxItem[]> =>
  ((await (await localDb()).getAll('outbox')) as OutboxItem[]).filter((i) => i.userId === userId)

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
        for (const r of data) {
          if (r.status !== 'failed') {
            ids.set(r.key, r.id!)
            await db.delete('outbox', r.key)
            progress = true
          } else if (!r.retryable) {
            await db.put('outbox', { ...batch.find((i) => i.key === r.key)!, status: 'failed', error: r.error })
            progress = true
          }
        }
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
