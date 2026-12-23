import { ArrowDownLeft, ArrowLeftRight, ArrowUpRight, Search } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { inputClass } from '../../components/Form'
import { cx, Empty, Load, Tag } from '../../components/ui'
import { day, money, options, TX_TYPE } from '../../lib/format'
import { useApi, useApiPage } from '../../lib/query'
import { useOpen } from '../../lib/useOpen'
import type { Account, Category, Transaction } from '../../types'
import { Pager } from '../planning/Planning'
import { TransactionDialog } from './dialogs'

export function TransactionRow({ tx, onOpen }: { tx: Transaction; onOpen: (id: string) => void }) {
  const Icon = { income: ArrowDownLeft, expense: ArrowUpRight, transfer: ArrowLeftRight }[tx.type]
  return (
    <li><button type="button" onClick={() => onOpen(tx.id)} className="flex w-full items-center gap-3 py-2.5 text-left hover:text-accent-text">
      <Icon size={18} aria-label={TX_TYPE[tx.type]} className="shrink-0 text-muted" />
      <span className="min-w-0 flex-1"><span className="block truncate">{tx.description}</span><span className="flex flex-wrap gap-x-4"><Tag>{day(tx.date)}</Tag><Tag>{tx.account?.name}{tx.to_account && ` ke ${tx.to_account.name}`}</Tag>{tx.category && <Tag>{tx.category.name}</Tag>}</span></span>
      <span className={cx('num shrink-0', tx.type === 'income' && 'text-success')}>{{ income: '+', expense: '−', transfer: '' }[tx.type]}{money(tx.amount_minor, tx.currency)}</span>
    </button></li>
  )
}

export function Transactions() {
  const [params, setParams] = useSearchParams()
  const get = (k: string) => params.get(k) ?? ''
  const set = (k: string, v: string) => setParams((p) => { if (v) p.set(k, v); else p.delete(k); if (k !== 'page') p.delete('page'); return p }, { replace: true })
  const query = new URLSearchParams({ per_page: '40' })
  for (const k of ['type', 'account_id', 'category_id', 'from', 'to', 'q', 'sort', 'page']) if (get(k)) query.set(k, get(k))
  const q = useApiPage<Transaction>(`finance/transactions?${query}`)
  const accounts = useApi<Account[]>('finance/accounts').data
  const categories = useApi<Category[]>('finance/categories').data
  const { id, open, close } = useOpen()
  const filter = cx(inputClass, 'w-auto min-w-32 flex-1')
  const pick = (k: string, label: string, list: { value: string; label: string }[]) => <select aria-label={label} className={filter} value={get(k)} onChange={(e) => set(k, e.target.value)}><option value="">{label}</option>{list.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>
  return (
    <>
      <div className="mb-4 flex flex-wrap gap-2">
        <div className="relative min-w-52 flex-2"><Search size={17} aria-hidden className="absolute top-3 left-3 text-muted" /><input type="search" aria-label="Cari transaksi" placeholder="Cari transaksi" className={cx(inputClass, 'pl-9')} value={get('q')} onChange={(e) => set('q', e.target.value)} /></div>
        {pick('type', 'Semua jenis', options(TX_TYPE))}
        {pick('account_id', 'Semua akun', (accounts ?? []).map((a) => ({ value: a.id, label: a.name })))}
        {pick('category_id', 'Semua kategori', (categories ?? []).map((c) => ({ value: c.id, label: c.kind === 'income' ? `${c.name} (masuk)` : c.name })))}
        <label className="flex items-center gap-2 text-sm text-muted">Dari<input type="date" className={cx(inputClass, 'w-auto')} value={get('from')} onChange={(e) => set('from', e.target.value)} /></label>
        <label className="flex items-center gap-2 text-sm text-muted">Sampai<input type="date" className={cx(inputClass, 'w-auto')} value={get('to')} onChange={(e) => set('to', e.target.value)} /></label>
      </div>
      <Load q={q}>{({ data, meta }) => data.length ? <><ul className="divide-y divide-line border-y border-line">{data.map((t) => <TransactionRow key={t.id} tx={t} onOpen={open} />)}</ul><Pager meta={meta} onPage={(p) => set('page', String(p))} /></> : <Empty>{query.size > 1 ? 'Tidak ada transaksi yang cocok.' : 'Belum ada transaksi. Catat yang pertama, atau tulis “makan siang 25rb” di kotak tangkap.'}</Empty>}</Load>
      {id && <TransactionDialog key={id} id={id} onClose={close} />}
    </>
  )
}
