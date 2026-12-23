import { Plus } from 'lucide-react'
import { useState } from 'react'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, Dialog, Empty, Load, Tag } from '../../components/ui'
import { recurringSchema, useTransactionFields } from '../../lib/fields'
import { money, options, RECURRENCE, relativeDay, today } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Account, RecurringTransaction } from '../../types'

export function Recurring() {
  const q = useApi<RecurringTransaction[]>('finance/recurring')
  const [editing, setEditing] = useState<RecurringTransaction | 'new' | null>(null)
  const [recording, setRecording] = useState<RecurringTransaction | null>(null)
  const now = today()
  return (
    <div className="max-w-3xl">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-prose text-muted">Gaji, tagihan, dan langganan. NADI mengingatkan saat jatuh tempo; saldo berubah hanya setelah Anda mencatatnya.</p>
        <Button icon={Plus} onClick={() => setEditing('new')}>Transaksi rutin</Button>
      </div>
      <Load q={q}>{(list) => list.length ? <ul className="divide-y divide-line border-y border-line">{list.map((p) => {
        const late = p.next_date < now
        return (
          <li key={p.id} className="flex items-center gap-3 py-2">
            <button type="button" onClick={() => setEditing(p)} className="min-w-0 flex-1 py-1.5 text-left hover:text-accent-text">
              <span className="flex flex-wrap justify-between gap-x-4"><span>{p.description}</span><span className="num">{p.type === 'income' ? '+' : p.type === 'expense' ? '−' : ''}{money(p.amount_minor, p.currency)}</span></span>
              <span className="mt-0.5 flex flex-wrap gap-x-4"><Tag tone={late ? 'danger' : p.next_date === now ? 'warning' : 'muted'}>{late ? 'Belum dicatat, ' : ''}{relativeDay(p.next_date)}</Tag><Tag>{RECURRENCE[p.frequency]}</Tag><Tag>{p.account?.name}{p.to_account && ` ke ${p.to_account.name}`}</Tag></span>
            </button>
            <Button variant={p.next_date <= now ? 'primary' : undefined} aria-label={`Catat ${p.description}`} onClick={() => setRecording(p)}>Catat</Button>
          </li>)
      })}</ul> : <Empty action={<Button variant="primary" icon={Plus} onClick={() => setEditing('new')}>Buat transaksi rutin</Button>}>Belum ada transaksi rutin. Mulai dari tagihan yang paling sering terlupa.</Empty>}</Load>
      {editing && <PlanDialog plan={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
      {recording && <RecordDialog plan={recording} onClose={() => setRecording(null)} />}
    </div>
  )
}

function PlanDialog({ plan, onClose }: { plan?: RecurringTransaction; onClose: () => void }) {
  const accounts = useApi<Account[]>('finance/accounts')
  return <Dialog title={plan ? 'Transaksi rutin' : 'Transaksi rutin baru'} onClose={onClose}><Load q={accounts}>{(list) => <PlanForm plan={plan} account={list.find((a) => !a.archived_at)?.id} onClose={onClose} />}</Load></Dialog>
}

function PlanForm({ plan, account, onClose }: { plan?: RecurringTransaction; account?: string; onClose: () => void }) {
  const write = useWrite()
  const base = useTransactionFields(plan ? [plan.account_id, plan.to_account_id] : [])
  const fields = base.filter((f) => !['date', 'notes', 'to_amount_minor'].includes(f.name)).flatMap((f) => f.name === 'type' ? [f, { name: 'frequency', label: 'Berulang', type: 'select' as const, options: options(RECURRENCE), half: true }]
    : f.name === 'amount_minor' ? [f, { name: 'next_date', label: 'Jatuh tempo berikutnya', type: 'date' as const, required: true }] : [f])
  return (
    <Form fields={fields} schema={recurringSchema} submit="Simpan" values={plan ?? { type: 'expense', frequency: 'monthly', next_date: today(), account_id: account }}
      onSubmit={async (body) => { await write.mutateAsync({ method: plan ? 'PATCH' : 'POST', path: plan ? `finance/recurring/${plan.id}` : 'finance/recurring', body }); toast('Transaksi rutin disimpan.'); onClose() }}
      footer={plan && <Button variant="danger" className="mr-auto" busy={write.isPending} onClick={() => { if (confirm(`Hapus ${plan.description}? Transaksi yang sudah dicatat tetap ada.`)) write.mutate({ method: 'DELETE', path: `finance/recurring/${plan.id}` }, { onError: toastError, onSuccess: () => { toast('Transaksi rutin dihapus.'); onClose() } }) }}>Hapus</Button>} />
  )
}

function RecordDialog({ plan, onClose }: { plan: RecurringTransaction; onClose: () => void }) {
  const write = useWrite()
  const path = `finance/recurring/${plan.id}`
  return (
    <Dialog title={`Catat ${plan.description}`} onClose={onClose}>
      <Form submit="Catat transaksi" values={{ amount_minor: plan.amount_minor, date: plan.next_date < today() ? plan.next_date : today() }}
        schema={z.looseObject({ amount_minor: z.number({ error: 'Jumlah wajib diisi.' }).min(1, 'Jumlah harus lebih dari nol.'), date: z.string({ error: 'Tanggal wajib diisi.' }) })}
        fields={[{ name: 'amount_minor', label: 'Jumlah kali ini', type: 'money', required: true, currency: () => plan.currency, half: true }, { name: 'date', label: 'Tanggal', type: 'date', required: true, half: true }]}
        onSubmit={async (body) => { await write.mutateAsync({ method: 'POST', path: `${path}/record`, body: { ...body, due_date: plan.next_date } }); toast('Transaksi dicatat.'); onClose() }}
        footer={<Button variant="ghost" className="mr-auto" busy={write.isPending} onClick={() => write.mutate({ method: 'POST', path: `${path}/skip`, body: { due_date: plan.next_date } }, { onError: toastError, onSuccess: () => { toast('Jatuh tempo ini dilewati.'); onClose() } })}>Lewati kali ini</Button>} />
    </Dialog>
  )
}
