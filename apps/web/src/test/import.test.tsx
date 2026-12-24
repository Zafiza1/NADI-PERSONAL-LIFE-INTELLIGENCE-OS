import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it } from 'vitest'
import Import, { readText } from '../modules/finance/Import'
import { mockApi, show } from './helpers'

const account = (id: string, name: string, type: string) => ({ id, name, type, currency: 'IDR', balance_minor: 100_000, archived_at: null })
const row = (ref: string, description: string, status: string, extra = {}) => ({ ref, line: 2, date: '2026-06-01', direction: 'out', amount_minor: 25_000, description, category_id: null, status, similar: null, ...extra })

it('imports only the ticked lines, with the category or transfer chosen for each', async () => {
  const u = userEvent.setup()
  const columns = { date: 0, description: 1, amount: 2, direction: null, debit: null, credit: null }
  const calls = mockApi({
    'GET finance/accounts': () => ({ data: [account('w', 'Dompet', 'cash'), account('b', 'BCA', 'bank')] }),
    'GET finance/categories': () => ({ data: [{ id: 'food', name: 'Makanan', kind: 'expense' }, { id: 'pay', name: 'Gaji', kind: 'income' }] }),
    'POST finance/import/preview': () => ({ data: { headers: ['Tanggal', 'Ket', 'Jumlah'], columns, skipped: [], rows: [row('r1', 'Kopi', 'new', { category_id: 'food' }), row('r2', 'Tarik tunai', 'new'), row('r3', 'Pulsa', 'similar', { similar: 'Isi pulsa' }), row('r4', 'Lama', 'imported')] } }),
    'POST finance/import': () => ({ status: 201, data: { created: 2, already: 0 } }),
  })
  show(<Import />)
  await u.upload(await screen.findByLabelText('File CSV'), new File(['isi'], 'mutasi.csv', { type: 'text/csv' }))
  expect(await screen.findByLabelText('Impor Pulsa')).not.toBeChecked()
  expect(screen.getByLabelText('Impor Lama')).toBeDisabled()
  expect(screen.getByText(/setelah impor: Rp\s?50\.000/)).toBeVisible()
  await u.selectOptions(screen.getByLabelText('Kategori Tarik tunai'), 'Dompet')
  await u.click(screen.getByRole('button', { name: 'Impor 2 transaksi' }))
  await waitFor(() => expect(calls.find((c) => c.key === 'POST finance/import')?.body).toEqual({
    account_id: 'b', content: 'isi', columns, rows: [{ ref: 'r1', category_id: 'food', transfer_account_id: null }, { ref: 'r2', category_id: null, transfer_account_id: 'w' }],
  }))
})

it('reads files in the old Windows encoding', async () => {
  expect(await readText({ arrayBuffer: async () => new Uint8Array([67, 97, 102, 0xe9]).buffer } as Blob)).toBe('Café')
})
