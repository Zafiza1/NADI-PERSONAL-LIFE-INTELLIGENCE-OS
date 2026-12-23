import { Trash2 } from 'lucide-react'
import { useState } from 'react'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, Confirm, Dialog, Load } from '../../components/ui'
import { transactionSchema, useTransactionFields } from '../../lib/fields'
import { ACCOUNT_TYPE, money, options, prefs, today } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Account, Transaction } from '../../types'

export function TransactionDialog({ id, onClose }: { id?: string; onClose: () => void }) {
  const q = useApi<Transaction>(`finance/transactions/${id}`, { enabled: !!id })
  const accounts = useApi<Account[]>('finance/accounts')
  return <Dialog title={id ? 'Transaksi' : 'Transaksi baru'} onClose={onClose}><Load q={accounts}>{(list) => id ? <Load q={q}>{(t) => <Editor tx={t} onClose={onClose} />}</Load> : <Editor account={list.find((a) => !a.archived_at)?.id} onClose={onClose} />}</Load></Dialog>
}

function Editor({ tx, account, onClose }: { tx?: Transaction; account?: string; onClose: () => void }) {
  const fields = useTransactionFields(tx ? [tx.account_id, tx.to_account_id] : [])
  const write = useWrite()
  const [asking, setAsking] = useState(false)
  // One key per opened form: a retry after a lost answer cannot record the money twice.
  const [key, setKey] = useState(() => crypto.randomUUID())
  const [sent, setSent] = useState('')
  return (
    <>
      <Form fields={fields} schema={transactionSchema} values={tx ?? { type: 'expense', date: today(), account_id: account }} submit={tx ? 'Simpan' : 'Catat transaksi'}
        onSubmit={async (body) => {
          const text = JSON.stringify(body)
          let use = key
          if (sent && sent !== text) { use = crypto.randomUUID(); setKey(use) }
          setSent(text)
          await write.mutateAsync({ method: tx ? 'PATCH' : 'POST', path: tx ? `finance/transactions/${tx.id}` : 'finance/transactions', body, headers: tx ? undefined : { 'Idempotency-Key': use } })
          toast(tx ? 'Transaksi diperbarui.' : 'Transaksi dicatat.')
          onClose()
        }}
        footer={tx && <Button variant="danger" icon={Trash2} className="mr-auto" onClick={() => setAsking(true)}>Hapus</Button>} />
      {asking && tx && <Confirm title="Hapus transaksi?" confirm="Hapus transaksi" busy={write.isPending} onClose={() => setAsking(false)} onConfirm={() => write.mutate({ method: 'DELETE', path: `finance/transactions/${tx.id}` }, { onError: toastError, onSuccess: () => { toast('Transaksi dihapus.'); onClose() } })}>{money(tx.amount_minor, tx.currency)} untuk “{tx.description}” akan dikeluarkan dari saldo dan laporan.</Confirm>}
    </>
  )
}

export function AccountDialog({ account: a, onClose }: { account?: Account; onClose: () => void }) {
  const write = useWrite()
  const used = !!a?.transactions_count
  const run = (method: 'PATCH' | 'DELETE', body: unknown, text: string) => write.mutate({ method, path: `finance/accounts/${a!.id}`, body }, { onError: toastError, onSuccess: () => { toast(text); onClose() } })
  return (
    <Dialog title={a ? 'Akun' : 'Akun baru'} onClose={onClose}>
      <Form submit={a ? 'Simpan' : 'Buat akun'} schema={z.looseObject({ name: z.string({ error: 'Nama wajib diisi.' }).min(1) })}
        values={a ?? { type: 'cash', currency: prefs.currency, opening_balance_minor: 0 }}
        fields={[
          { name: 'name', label: 'Nama akun', required: true, placeholder: 'Dompet, BCA, GoPay' }, { name: 'type', label: 'Jenis', type: 'select', options: options(ACCOUNT_TYPE), half: true },
          ...(used ? [] : [{ name: 'currency', label: 'Mata uang', type: 'select' as const, half: true, options: Object.keys(prefs.exponents).map((c) => ({ value: c, label: c })) }]),
          { name: 'opening_balance_minor', label: 'Saldo awal', type: 'money', currency: (v) => v.currency ?? a?.currency ?? prefs.currency, hint: 'Saldo sebelum transaksi pertama dicatat di NADI.' },
        ]}
        onSubmit={async (body) => { await write.mutateAsync({ method: a ? 'PATCH' : 'POST', path: a ? `finance/accounts/${a.id}` : 'finance/accounts', body: { ...body, opening_balance_minor: body.opening_balance_minor ?? 0 } }); toast('Akun disimpan.'); onClose() }}
        footer={a && (used || a.archived_at ? <Button variant="ghost" className="mr-auto" onClick={() => run('PATCH', { archived: !a.archived_at }, a.archived_at ? 'Akun diaktifkan.' : 'Akun diarsipkan.')}>{a.archived_at ? 'Aktifkan lagi' : 'Arsipkan'}</Button>
          : <Button variant="danger" className="mr-auto" onClick={() => run('DELETE', undefined, 'Akun dihapus.')}>Hapus</Button>)} />
    </Dialog>
  )
}
