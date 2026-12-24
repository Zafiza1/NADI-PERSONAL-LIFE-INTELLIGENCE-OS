import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { TaskRow } from '../components/TaskRow'
import { eraseLocalData, type TaskItem } from '../lib/db'
import { enqueueTaskEdit, flushOutbox, keepMine, refreshOutbox, useOutbox } from '../lib/outbox'
import { queryClient } from '../lib/query'
import { withPending } from '../lib/tasks'
import { EditTask, NewTask } from '../modules/planning/TaskDialog'
import type { Task } from '../types'
import { mockApi, show } from './helpers'

const task: Task = { id: 't1', title: 'Bayar pajak', description: null, status: 'pending', priority: 'medium', category: null, start_date: null, due_date: '2026-01-10', recurrence: null, estimated_minutes: null, completed_at: null, project_id: 'p1', milestone_id: null, goal_id: null, version: 1, project: { id: 'p1', name: 'Rumah' } }
const items = () => useOutbox.getState().items as TaskItem[]
const goOffline = () => {
  mockApi({})
  vi.stubGlobal('fetch', async () => { throw new TypeError('offline') })
  vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false)
}
const answer = (status: string, extra = {}) => ({ 'POST sync': (b: { operations: { key: string }[] }) => ({ data: b.operations.map((o) => ({ key: o.key, status, id: 't1', ...extra })) }) })

it('a saved form closes even when a refresh behind it never answers', async () => {
  const u = userEvent.setup()
  mockApi({ 'POST tasks': () => ({ status: 201, data: task }) })
  const answered = globalThis.fetch
  let saved = false
  vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
    if (init?.method === 'POST') saved = true
    else if (saved) return new Promise(() => {}) // a connection lost on a bad signal
    return answered(url, init)
  })
  const close = vi.fn()
  show(<NewTask onClose={close} />)
  await u.type(await screen.findByLabelText(/Judul/), 'Bayar pajak')
  await u.click(screen.getByRole('button', { name: 'Buat tugas' }))
  await waitFor(() => expect(close).toHaveBeenCalled(), { timeout: 4000 })
}, 10_000)

describe('offline task edits', () => {
  beforeEach(async () => { await eraseLocalData(); await refreshOutbox('u1') })

  it('completing a task offline shows at once and is sent later', async () => {
    const u = userEvent.setup()
    goOffline()
    show(<ul><TaskRow task={task} onOpen={() => {}} /></ul>)
    await u.click(screen.getByRole('checkbox'))
    await waitFor(() => expect(screen.getByRole('checkbox')).toBeChecked())
    expect(screen.getByText('Menunggu dikirim')).toBeVisible()

    vi.restoreAllMocks()
    const calls = mockApi(answer('done'))
    await flushOutbox('u1')
    const [op] = calls.find((c) => c.key === 'POST sync')!.body.operations
    expect(op).toMatchObject({ type: 'task.update', payload: { id: 't1', changes: { status: 'completed' }, base: { status: 'pending' } } })
    expect(items()).toHaveLength(0)
  })

  it('edits a task known only from a list, and queues just what changed', async () => {
    const u = userEvent.setup()
    goOffline()
    queryClient.setQueryData(['api', 'tasks?scope=open'], { data: [task], meta: {} })
    const close = vi.fn()
    show(<EditTask id="t1" onClose={close} />)
    const title = await screen.findByLabelText(/Judul/)
    await u.clear(title)
    await u.type(title, 'Bayar pajak motor')
    await u.click(screen.getByRole('button', { name: 'Simpan' }))
    await waitFor(() => expect(close).toHaveBeenCalled())
    // The project list is not on this device; the project must survive anyway.
    expect(items()[0].payload).toMatchObject({ changes: { title: 'Bayar pajak motor' }, base: { title: 'Bayar pajak' } })
    expect(Object.keys(items()[0].payload.changes)).toEqual(['title'])
  })

  it('replays several edits in order, each based on the one before', async () => {
    goOffline()
    await enqueueTaskEdit('u1', task, { title: 'B' })
    await enqueueTaskEdit('u1', withPending(task, items()), { title: 'C' })
    expect(withPending(task, items()).title).toBe('C')
    const calls = mockApi(answer('done'))
    await flushOutbox('u1')
    expect(calls.find((c) => c.key === 'POST sync')!.body.operations.map((o: TaskItem) => [o.payload.base.title, o.payload.changes.title])).toEqual([['Bayar pajak', 'B'], ['B', 'C']])
  })

  it('asks once per task on a clash, and sends the chosen version against the copy that was compared', async () => {
    goOffline()
    await enqueueTaskEdit('u1', task, { title: 'B' })
    await enqueueTaskEdit('u1', task, { priority: 'high' })
    mockApi(answer('conflict', { current: { ...task, title: 'Laptop', priority: 'low' } }))
    await flushOutbox('u1')
    expect(items()).toHaveLength(1)
    expect(items()[0]).toMatchObject({ status: 'failed', payload: { changes: { title: 'B', priority: 'high' } } })
    expect(withPending(task, items()).title).toBe('Bayar pajak')

    const calls = mockApi(answer('done'))
    await keepMine(items()[0])
    expect(calls.find((c) => c.key === 'POST sync')!.body.operations[0].payload).toMatchObject({ base: { title: 'Laptop', priority: 'low' }, changes: { title: 'B', priority: 'high' } })
    expect(items()).toHaveLength(0)
  })
})
