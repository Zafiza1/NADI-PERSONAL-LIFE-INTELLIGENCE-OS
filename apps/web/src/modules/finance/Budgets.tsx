import { Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, Dialog, Empty, IconButton, Load, Progress, Section } from '../../components/ui'
import { money, prefs, today } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Budget, Category } from '../../types'
import { MonthPicker, monthName } from './month'

export function Budgets() {
  const [month, setMonth] = useState(() => today().slice(0, 7))
  const [dialog, setDialog] = useState<Budget | 'new' | 'category' | null>(null)
  const q = useApi<Budget[]>(`finance/budgets?month=${month}`, { keep: true })
  const categories = useApi<Category[]>('finance/categories').data
  const write = useWrite()
  const budget = dialog && typeof dialog === 'object' ? dialog : null
  const close = () => setDialog(null)
  return (
    <div className="max-w-3xl">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-3"><MonthPicker month={month} onChange={setMonth} /><Button icon={Plus} onClick={() => setDialog('new')}>Anggaran</Button></div>
      <Load q={q}>{(list) => list.length ? <ul className="divide-y divide-line border-y border-line">{list.map((b) => {
        const name = b.category?.name ?? 'Semua pengeluaran'
        return (
          <li key={b.id} className="flex items-center gap-2 py-4">
            <button type="button" onClick={() => setDialog(b)} className="num min-w-0 flex-1 text-left hover:text-accent-text">
              <span className="mb-2 flex flex-wrap justify-between gap-x-4"><span className="font-medium">{name}</span><span>{money(b.used_minor, b.currency)} <span className="text-muted">dari {money(b.amount_minor, b.currency)}</span></span></span>
              <Progress value={b.percent} tone={{ ok: 'accent', near: 'warning', over: 'danger' }[b.level] as 'accent'} label={`Terpakai ${name}`} />
              <span className="mt-1.5 flex justify-between text-sm"><span className={{ ok: 'text-muted', near: 'text-warning', over: 'text-danger' }[b.level]}>{b.level === 'over' ? `Lewat ${money(-b.remaining_minor, b.currency)}` : `Sisa ${money(b.remaining_minor, b.currency)}`}{b.level === 'near' && ', hampir habis'}</span><span className="text-muted">{b.percent}%</span></span>
            </button>
            <IconButton icon={Trash2} label={`Hapus anggaran ${name}`} onClick={() => write.mutate({ method: 'DELETE', path: `finance/budgets/${b.id}` }, { onError: toastError, onSuccess: () => toast('Anggaran dihapus.') })} />
          </li>)
      })}</ul> : <Empty action={<Button variant="primary" icon={Plus} onClick={() => setDialog('new')}>Buat anggaran</Button>}>Belum ada anggaran untuk {monthName(month)}. Mulai dari satu kategori yang paling ingin Anda kendalikan.</Empty>}</Load>
      <Section className="mt-10" title="Kategori" action={<Button variant="ghost" icon={Plus} onClick={() => setDialog('category')}>Kategori</Button>}>
        <ul className="grid gap-x-10 sm:grid-cols-2">{categories?.map((c) => <li key={c.id} className="flex items-center justify-between border-b border-line"><span>{c.name} <span className="text-sm text-muted">{c.kind === 'income' ? 'pemasukan' : 'pengeluaran'}</span></span><IconButton icon={Trash2} label={`Hapus kategori ${c.name}`} onClick={() => { if (confirm(`Hapus kategori ${c.name}? Transaksinya tetap ada tanpa kategori, anggarannya ikut terhapus.`)) write.mutate({ method: 'DELETE', path: `finance/categories/${c.id}` }, { onError: toastError }) }} /></li>)}</ul>
      </Section>
      {(dialog === 'new' || budget) && <Dialog title={`Anggaran ${monthName(month)}`} onClose={close}><Form submit="Simpan" schema={z.looseObject({ amount_minor: z.number({ error: 'Jumlah wajib diisi.' }).min(1, 'Jumlah harus lebih dari nol.') })} values={budget ?? {}}
        fields={[...(budget ? [] : [{ name: 'category_id', label: 'Kategori', type: 'select' as const, empty: 'Semua pengeluaran', options: categories?.filter((c) => c.kind === 'expense').map((c) => ({ value: c.id, label: c.name })) }]), { name: 'amount_minor', label: 'Batas bulan ini', type: 'money', required: true, currency: () => budget?.currency ?? prefs.currency }]}
        onSubmit={async (body) => { await write.mutateAsync({ method: 'POST', path: 'finance/budgets', body: { category_id: budget?.category_id, ...body, month } }); toast('Anggaran disimpan.'); close() }} /></Dialog>}
      {dialog === 'category' && <Dialog title="Kategori baru" onClose={close}><Form submit="Tambah" values={{ kind: 'expense' }} schema={z.looseObject({ name: z.string({ error: 'Nama wajib diisi.' }) })} fields={[{ name: 'name', label: 'Nama', required: true }, { name: 'kind', label: 'Untuk', type: 'select', options: [{ value: 'expense', label: 'Pengeluaran' }, { value: 'income', label: 'Pemasukan' }] }]} onSubmit={async (body) => { await write.mutateAsync({ method: 'POST', path: 'finance/categories', body }); close() }} /></Dialog>}
    </div>
  )
}
