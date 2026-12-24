import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { ProposalCard } from '../components/ProposalCard'
import { TransactionDialog } from '../modules/finance/dialogs'
import { RecurringRow } from '../modules/finance/Recurring'
import Chat from '../modules/intelligence/Chat'
import { EditTask, NewTask } from '../modules/planning/TaskDialog'
import Shell from '../layouts/Shell'
import type { Proposal, Task } from '../types'
import { mockApi, show } from './helpers'

const task: Task = { id: 't1', title: 'Lama', description: null, status: 'pending', priority: 'medium', category: null, start_date: null, due_date: null, estimated_minutes: null, completed_at: null, project_id: null, milestone_id: null, goal_id: null, recurrence: null, version: 3 }
const accounts = [{ id: 'a1', name: 'Kas', currency: 'IDR', archived_at: null }, { id: 'a2', name: 'Dolar', currency: 'USD', archived_at: null }]
const categories = [{ id: 'c1', name: 'Makanan', kind: 'expense' }, { id: 'c2', name: 'Gaji', kind: 'income' }]
const finance = { 'GET finance/accounts': () => ({ data: accounts }), 'GET finance/categories': () => ({ data: categories }) }

describe('forms', () => {
  it('validates before sending and maps server errors to their field', async () => {
    const u = userEvent.setup()
    const calls = mockApi({ 'POST tasks': () => ({ status: 422, error: { code: 'VALIDATION_FAILED', message: 'x', details: { title: ['Judul terlalu mirip.'] } } }) })
    show(<NewTask onClose={() => {}} />)
    await u.click(screen.getByRole('button', { name: 'Buat tugas' }))
    expect(await screen.findByText('Judul wajib diisi.')).toBeVisible()
    expect(calls.some((c) => c.key === 'POST tasks')).toBe(false)
    await u.type(screen.getByLabelText(/Judul/), 'Baru')
    await u.click(screen.getByRole('button', { name: 'Buat tugas' }))
    expect(await screen.findByText('Judul terlalu mirip.')).toBeVisible()
    expect(calls.find((c) => c.key === 'POST tasks')!.body).toMatchObject({ title: 'Baru', priority: 'medium', due_date: null })
  })

  it('sends integer money, drops a category of the other type, and reuses the key on retry', async () => {
    const u = userEvent.setup()
    let tries = 0
    const calls = mockApi({ ...finance, 'POST finance/transactions': () => (tries++ ? { status: 201, data: {} } : { status: 500, error: { code: 'INTERNAL_ERROR', message: 'Gagal' } }) })
    let closed = false
    show(<TransactionDialog onClose={() => { closed = true }} />)
    await u.type(await screen.findByLabelText(/Jumlah/), '25000')
    expect(screen.getByLabelText(/Jumlah/)).toHaveValue('25.000')
    await u.type(screen.getByLabelText(/Deskripsi/), 'Bonus')
    await u.selectOptions(screen.getByLabelText('Kategori'), 'Makanan')
    await u.selectOptions(screen.getByLabelText('Jenis'), 'Pemasukan')
    await u.click(screen.getByRole('button', { name: 'Catat transaksi' }))
    expect(await screen.findByText('Gagal')).toBeVisible()
    await u.click(screen.getByRole('button', { name: 'Catat transaksi' }))
    await waitFor(() => expect(closed).toBe(true))
    const sent = calls.filter((c) => c.key === 'POST finance/transactions')
    expect(sent[0].body).toMatchObject({ type: 'income', amount_minor: 25000, account_id: 'a1', category_id: null })
    expect(sent[0].headers['Idempotency-Key']).toBe(sent[1].headers['Idempotency-Key'])
  })

  it('asks which version to keep when another device changed the task', async () => {
    const u = userEvent.setup()
    const calls = mockApi({
      'GET tasks/t1': () => ({ data: task }),
      'PATCH tasks/t1': (b) => (b.version === 3 ? { status: 409, error: { code: 'VERSION_CONFLICT', message: 'x', current: { ...task, title: 'Dari ponsel', version: 4 } } } : { data: task }),
    })
    show(<EditTask id="t1" onClose={() => {}} />)
    const title = await screen.findByLabelText(/Judul/)
    await u.clear(title)
    await u.type(title, 'Dari laptop')
    await u.click(screen.getByRole('button', { name: 'Simpan' }))
    const dialog = await screen.findByRole('dialog', { name: 'Sudah diubah di tempat lain' })
    expect(within(dialog).getByText('Dari ponsel')).toBeVisible()
    await u.click(within(dialog).getByRole('button', { name: 'Simpan versi saya' }))
    await waitFor(() => expect(calls.filter((c) => c.key.startsWith('PATCH')).at(-1)!.body).toMatchObject({ title: 'Dari laptop', version: 4 }))
  })
})

describe('proposals', () => {
  const p: Proposal = { id: 'p1', action: 'create_transaction', payload: { type: 'expense', amount_minor: 25000, description: 'Lunch', date: '2026-06-10', category_id: 'c1', account_id: 'a1' }, origin: 'rules', confidence: 'high', questions: [], status: 'pending', result_id: null }

  it('previews every field and saves only on approval', async () => {
    const calls = mockApi(finance)
    show(<ProposalCard proposal={p} />)
    expect(await screen.findByText('Makanan')).toBeVisible()
    expect(screen.getByText(/25\.000/)).toBeVisible()
    expect(calls.some((c) => c.key.startsWith('POST'))).toBe(false)
    await userEvent.click(screen.getByRole('button', { name: 'Simpan' }))
    expect(calls.some((c) => c.key === 'POST ai/proposals/p1/approve')).toBe(true)
  })

  it('cannot be saved in one tap while the amount is missing', async () => {
    mockApi(finance)
    show(<ProposalCard proposal={{ ...p, payload: { ...p.payload, amount_minor: null } }} />)
    expect(await screen.findByRole('button', { name: 'Lengkapi' })).toBeVisible()
    expect(screen.queryByRole('button', { name: 'Simpan' })).toBeNull()
  })
})

describe('shell', () => {
  it('opens a module from the command bar by keyboard', async () => {
    const u = userEvent.setup()
    mockApi({})
    show(<Shell />)
    await u.keyboard('{Control>}k{/Control}')
    await u.type(await screen.findByRole('combobox'), 'keuangan{Enter}')
    await waitFor(() => expect(screen.queryByRole('combobox')).toBeNull())
    expect(screen.getAllByRole('link', { name: 'Finance' })[0]).toHaveAttribute('aria-current', 'page')
  })

  it('records the bill occurrence that was shown, with the amount actually paid', async () => {
    const u = userEvent.setup()
    const calls = mockApi({ 'POST finance/recurring/r1/record': () => ({ status: 201, data: {} }) })
    show(<ul><RecurringRow item={{ id: 'r1', type: 'expense', account_id: 'a1', to_account_id: null, category_id: null, goal_id: null, amount_minor: 300000, to_amount_minor: null, currency: 'IDR', description: 'Internet', notes: null, frequency: 'monthly', next_date: '2026-01-31', due: true }} /></ul>)
    await u.click(screen.getByRole('button', { name: 'Catat Internet' }))
    const amount = screen.getByLabelText(/Jumlah/)
    await u.clear(amount)
    await u.type(amount, '310000')
    await u.click(screen.getByRole('button', { name: 'Catat transaksi' }))
    await waitFor(() => expect(calls.find((c) => c.key === 'POST finance/recurring/r1/record')?.body).toMatchObject({ occurrence: '2026-01-31', date: '2026-01-31', amount_minor: 310000 }))
  })

  it('explains how to enable AI instead of showing a dead chat box', () => {
    mockApi({})
    show(<Chat suggestions={[]} />)
    expect(screen.getByText(/belum aktif/)).toBeVisible()
    expect(screen.queryByRole('textbox')).toBeNull()
  })
})
