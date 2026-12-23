import { Plus } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { Button, cx, Empty, Load, Progress, Section } from '../../components/ui'
import { ACCOUNT_TYPE, money, today } from '../../lib/format'
import { useApi } from '../../lib/query'
import type { Account, FinanceSummary, Goal, Transaction } from '../../types'
import { AccountDialog, TransactionDialog } from './dialogs'
import { MonthPicker, monthName, shiftMonth } from './month'
import { TransactionRow } from './Transactions'

function Delta({ now, before, currency }: { now: number; before: number; currency: string }) {
  const d = now - before
  return <span className="num text-sm text-muted">{d === 0 ? 'Sama dengan bulan lalu' : `${money(Math.abs(d), currency)} ${d > 0 ? 'lebih banyak' : 'lebih sedikit'} dari bulan lalu`}</span>
}

export default function Overview() {
  const [month, setMonth] = useState(() => today().slice(0, 7))
  const [currency, setCurrency] = useState('')
  const [account, setAccount] = useState<Account | 'new' | null>(null)
  const [tx, setTx] = useState<string | null>(null)
  const accounts = useApi<Account[]>('finance/accounts')
  const q = useApi<FinanceSummary>(`finance/summary?month=${month}${currency && `&currency=${currency}`}`, { keep: true })
  const recent = useApi<Transaction[]>('finance/transactions?per_page=6').data
  const goals = useApi<Goal[]>('goals').data?.filter((g) => g.target_amount_minor && g.status === 'active')
  const currencies = [...new Set(accounts.data?.map((a) => a.currency))]

  return (
    <Load q={accounts}>{(list) => !list.length ? (
      <><Empty action={<Button variant="primary" icon={Plus} onClick={() => setAccount('new')}>Buat akun pertama</Button>}>Mulai dengan tempat uang Anda berada: dompet, rekening, atau dompet digital.</Empty>{account && <AccountDialog onClose={() => setAccount(null)} />}</>
    ) : (
      <>
        <div className="mb-6 flex flex-wrap items-center gap-3"><MonthPicker month={month} onChange={setMonth} />
          {currencies.length > 1 && <select aria-label="Mata uang" value={currency || q.data?.currency} onChange={(e) => setCurrency(e.target.value)} className="min-h-10 rounded-md border border-line bg-bg px-3">{currencies.map((c) => <option key={c}>{c}</option>)}</select>}</div>
        <Load q={q}>{(s) => (
          <>
            <dl className="num mb-10 grid gap-x-10 gap-y-5 sm:grid-cols-3">
              {([['Arus kas bersih', s.net_minor, s.previous.net_minor], ['Pemasukan', s.income_minor, s.previous.income_minor], ['Pengeluaran', s.expense_minor, s.previous.expense_minor]] as const).map(([k, v, p], i) => (
                <div key={k}><dt className="text-muted">{k}</dt><dd className={cx('font-semibold tracking-tight', i ? 'text-xl leading-9' : 'text-3xl', i === 0 && v < 0 && 'text-danger')}>{money(v, s.currency)}</dd><Delta now={v} before={p} currency={s.currency} /></div>))}
            </dl>
            <div className="grid gap-x-12 gap-y-10 lg:grid-cols-[1.35fr_1fr]">
              <div className="space-y-10">
                <Section title="Enam bulan"><Trend data={s} /></Section>
                <Section title="Pengeluaran per kategori">{s.by_category.length ? <ul className="space-y-3.5 pt-4">{s.by_category.map((c) => (
                  <li key={c.category_id ?? 'none'}><Link to={`/finance/transactions?${new URLSearchParams({ type: 'expense', from: `${month}-01`, to: endOf(month), ...(c.category_id && { category_id: c.category_id }) })}`} className="block hover:text-accent-text"><span className="num mb-1.5 flex justify-between gap-3"><span>{c.name}</span><span>{money(c.total_minor, s.currency)} <span className="text-muted">{Math.round((c.total_minor / s.expense_minor) * 100)}%</span></span></span><Progress value={(c.total_minor / s.by_category[0].total_minor) * 100} label={c.name} /></Link></li>))}</ul> : <Empty>Belum ada pengeluaran bulan ini.</Empty>}</Section>
              </div>
              <div className="space-y-10">
                <Section title="Akun" action={<Button variant="ghost" icon={Plus} onClick={() => setAccount('new')}>Akun</Button>}><ul className="divide-y divide-line">{list.map((a) => (
                  <li key={a.id}><button type="button" onClick={() => setAccount(a)} className="flex w-full items-center justify-between gap-4 py-2.5 text-left hover:text-accent-text"><span className={cx(a.archived_at && 'text-muted')}>{a.name}<span className="block text-sm text-muted">{ACCOUNT_TYPE[a.type]}{a.archived_at && ', diarsipkan'}</span></span><span className="num">{money(a.balance_minor, a.currency)}</span></button></li>))}</ul></Section>
                {!!goals?.length && <Section title="Tabungan menuju tujuan"><ul className="space-y-4 pt-4">{goals.map((g) => <li key={g.id}><Link to={`/goals?open=${g.id}`} className="block hover:text-accent-text"><span className="num mb-1.5 flex justify-between gap-3"><span>{g.name}</span><span className="text-sm text-muted">{money(g.saved_amount_minor, g.currency!)} dari {money(g.target_amount_minor!, g.currency!)}</span></span><Progress value={g.progress} label={g.name} /></Link></li>)}</ul></Section>}
                <Section title="Transaksi terbaru" action={<Link to="/finance/transactions" className="text-sm text-accent-text hover:underline">Semua</Link>}>{recent?.length ? <ul className="divide-y divide-line">{recent.map((t) => <TransactionRow key={t.id} tx={t} onOpen={setTx} />)}</ul> : <Empty>Belum ada transaksi.</Empty>}</Section>
              </div>
            </div>
          </>
        )}</Load>
        {account && <AccountDialog account={account === 'new' ? undefined : account} onClose={() => setAccount(null)} />}
        {tx && <TransactionDialog id={tx} onClose={() => setTx(null)} />}
      </>
    )}</Load>
  )
}

const endOf = (m: string) => new Date(Date.parse(`${shiftMonth(m, 1)}-01T00:00:00Z`) - 86_400_000).toISOString().slice(0, 10)

const SERIES = [{ key: 'income_minor', name: 'Pemasukan', color: 'var(--income)' }, { key: 'expense_minor', name: 'Pengeluaran', color: 'var(--expense)' }] as const

function Trend({ data: s }: { data: FinanceSummary }) {
  if (!s.trend.some((m) => m.income_minor || m.expense_minor)) return <Empty>Grafik muncul setelah ada transaksi.</Empty>
  return (
    <div className="pt-4">
      <ul className="mb-3 flex gap-5 text-sm">{SERIES.map((x) => <li key={x.key} className="flex items-center gap-2"><span aria-hidden className="size-3 rounded-sm" style={{ background: x.color }} />{x.name}</li>)}</ul>
      <div className="h-56" aria-hidden>
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={s.trend} barGap={2} barCategoryGap="28%" margin={{ top: 4, right: 0, bottom: 0, left: 0 }} accessibilityLayer={false}>
            <CartesianGrid vertical={false} stroke="var(--line)" />
            <XAxis dataKey="month" tickFormatter={(m: string) => monthName(m, true)} tickLine={false} axisLine={{ stroke: 'var(--line)' }} tick={{ fill: 'var(--muted)', fontSize: 13 }} />
            <YAxis width={64} tickFormatter={(v: number) => money(v, s.currency, true)} tickLine={false} axisLine={false} tick={{ fill: 'var(--muted)', fontSize: 13 }} tickCount={4} />
            <Tooltip cursor={{ fill: 'var(--raised)', opacity: 0.6 }} content={({ active, payload }) => {
              const m = payload?.[0]?.payload as FinanceSummary['trend'][number] | undefined
              return active && m ? <div className="num rounded-md border border-line bg-surface px-3 py-2 text-sm shadow-lg"><p className="mb-1 font-medium">{monthName(m.month)}</p>{SERIES.map((x) => <p key={x.key} className="flex items-center gap-2"><span className="size-2.5 rounded-sm" style={{ background: x.color }} />{x.name} {money(m[x.key], s.currency)}</p>)}<p className="text-muted">Bersih {money(m.net_minor, s.currency)}</p></div> : null
            }} />
            {SERIES.map((x) => <Bar key={x.key} dataKey={x.key} fill={x.color} radius={[4, 4, 0, 0]} maxBarSize={22} isAnimationActive={false} />)}
          </BarChart>
        </ResponsiveContainer>
      </div>
      <details className="mt-3 text-sm"><summary className="min-h-10 cursor-pointer content-center text-muted">Lihat sebagai tabel</summary>
        <div className="overflow-x-auto"><table className="num w-full text-right"><thead className="text-muted"><tr><th className="py-1.5 text-left font-medium">Bulan</th><th className="font-medium">Pemasukan</th><th className="font-medium">Pengeluaran</th><th className="font-medium">Bersih</th></tr></thead><tbody className="divide-y divide-line">{s.trend.map((m) => <tr key={m.month}><th className="py-1.5 text-left font-normal">{monthName(m.month)}</th><td>{money(m.income_minor, s.currency)}</td><td>{money(m.expense_minor, s.currency)}</td><td>{money(m.net_minor, s.currency)}</td></tr>)}</tbody></table></div></details>
    </div>
  )
}

