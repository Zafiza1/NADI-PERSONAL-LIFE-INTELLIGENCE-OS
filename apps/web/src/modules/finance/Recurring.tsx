import { Check, Pencil, Plus } from 'lucide-react'
import { useState } from 'react'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, Confirm, cx, Dialog, Empty, IconButton, Load, Tag } from '../../components/ui'
import { recurringSchema, useRecurringFields } from '../../lib/fields'
import { FREQUENCY, money, relativeDay, today } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Account, Recurring as Schedule } from '../../types'

export function Recurring() {
  const q = useApi<Schedule[]>('finance/recurring')
  const [dialog, setDialog] = useState<Schedule | 'new' | null>(null)
  return (
    <div className="max-w-3xl">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-prose text-muted">NADI mengingatkan saat jatuh tempo. Saldo baru berubah setelah Anda mencatatnya.</p>
        <Button icon={Plus} onClick={() => setDialog('new')}>Transaksi rutin</Button>
      </div>
      <Load q={q}>{(list) => list.length
        ? <ul className="divide-y divide-line border-y border-line">{list.map((r) => <RecurringRow key={r.id} item={r} onEdit={() => setDialog(r)} />)}</ul>
        : <Empty>Belum ada transaksi rutin. Tambahkan gaji, sewa, atau langganan.</Empty>}</Load>
      {dialog && <ScheduleDialog item={dialog === 'new' ? undefined : dialog} onClose={() => setDialog(null)} />}
    </div>
  )
}

export function RecurringRow({ item: r, onEdit }: { item: Schedule; onEdit?: () => void }) {
  const [recording, setRecording] = useState(false)
  const late = r.next_date < today()
  return (
    <li className="flex items-center gap-2 py-3">
      <div className="min-w-0 flex-1">
        <span className="flex flex-wrap justify-between gap-x-4"><span className="min-w-0 truncate">{r.description}</span><span className={cx('num', r.type === 'income' && 'text-success')}>{money(r.amount_minor, r.currency)}</span></span>
        <span className="mt-0.5 flex flex-wrap gap-x-4 gap-y-0.5">
          <Tag tone={late ? 'danger' : r.due ? 'warning' : 'muted'}>{late ? 'Terlewat, ' : ''}{relativeDay(r.next_date)}</Tag>
          <Tag>{FREQUENCY[r.frequency]}</Tag>
          {r.account && <Tag>{r.account.name}{r.to_account && ` ke ${r.to_account.name}`}</Tag>}
        </span>
      </div>
      {(r.due || !onEdit) && <Button icon={Check} aria-label={`Catat ${r.description}`} onClick={() => setRecording(true)}>Catat</Button>}
      {onEdit && <IconButton icon={Pencil} label={`Ubah ${r.description}`} onClick={onEdit} />}
      {recording && <RecordDialog item={r} onClose={() => setRecording(false)} />}
    </li>
  )
}

/** The amount and date stay editable: bills vary, and people pay late. */
function RecordDialog({ item, onClose }: { item: Schedule; onClose: () => void }) {
  // The occurrence shown is the one recorded, even if a refetch moves the schedule on.
  const [r] = useState(item)
  const write = useWrite()
  const path = `finance/recurring/${r.id}`
  const to = useApi<Account[]>('finance/accounts', { enabled: !!r.to_account_id }).data?.find((a) => a.id === r.to_account_id)
  return (
    <Dialog title={`Catat ${r.description}`} onClose={onClose}>
      <Form submit="Catat transaksi" values={{ amount_minor: r.amount_minor, to_amount_minor: r.to_amount_minor, date: r.next_date < today() ? r.next_date : today() }}
        schema={z.looseObject({ amount_minor: z.number({ error: 'Jumlah wajib diisi.' }).int().min(1, 'Jumlah harus lebih dari nol.'), date: z.string({ error: 'Tanggal wajib diisi.' }).min(1, 'Tanggal wajib diisi.') })}
        fields={[
          { name: 'amount_minor', label: 'Jumlah', type: 'money', required: true, currency: () => r.currency, half: true },
          { name: 'date', label: 'Tanggal', type: 'date', required: true, half: true },
          ...(to && to.currency !== r.currency ? [{ name: 'to_amount_minor', label: 'Jumlah diterima', type: 'money' as const, required: true, currency: () => to.currency }] : []),
        ]}
        onSubmit={async (body) => { await write.mutateAsync({ method: 'POST', path: `${path}/record`, body: { ...body, occurrence: r.next_date } }); toast('Transaksi dicatat.'); onClose() }}
        footer={<Button variant="ghost" className="mr-auto" busy={write.isPending} onClick={() => write.mutate({ method: 'POST', path: `${path}/skip`, body: { occurrence: r.next_date } }, { onError: toastError, onSuccess: () => { toast('Jadwal kali ini dilewati.'); onClose() } })}>Lewati kali ini</Button>} />
    </Dialog>
  )
}

function ScheduleDialog({ item: r, onClose }: { item?: Schedule; onClose: () => void }) {
  const fields = useRecurringFields(r ? [r.account_id, r.to_account_id] : [])
  const write = useWrite()
  const [asking, setAsking] = useState(false)
  return (
    <Dialog title={r ? 'Transaksi rutin' : 'Transaksi rutin baru'} onClose={onClose}>
      <Form fields={fields} schema={recurringSchema} values={r ?? { type: 'expense', frequency: 'monthly', next_date: today() }} submit={r ? 'Simpan' : 'Buat jadwal'}
        onSubmit={async (body) => { await write.mutateAsync({ method: r ? 'PATCH' : 'POST', path: r ? `finance/recurring/${r.id}` : 'finance/recurring', body }); toast('Jadwal disimpan.'); onClose() }}
        footer={r && <Button variant="danger" className="mr-auto" onClick={() => setAsking(true)}>Hapus</Button>} />
      {asking && r && <Confirm title="Hapus transaksi rutin?" confirm="Hapus jadwal" busy={write.isPending} onClose={() => setAsking(false)} onConfirm={() => write.mutate({ method: 'DELETE', path: `finance/recurring/${r.id}` }, { onError: toastError, onSuccess: () => { toast('Jadwal dihapus.'); onClose() } })}>Pengingat “{r.description}” berhenti. Transaksi yang sudah dicatat tetap ada.</Confirm>}
    </Dialog>
  )
}
