import { useMutation } from '@tanstack/react-query'
import { FileUp } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router'
import { inputClass } from '../../components/Form'
import { Button, cx, Empty, Load, Section, Tag } from '../../components/ui'
import { request } from '../../lib/api'
import { day, money } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Account, Category } from '../../types'

type Column = 'date' | 'description' | 'amount' | 'direction' | 'debit' | 'credit'
interface Row { ref: string; line: number; date: string; direction: 'in' | 'out'; amount_minor: number; description: string; category_id: string | null; status: 'new' | 'imported' | 'similar'; similar: string | null }
interface Preview { headers: string[]; columns: Record<Column, number | null>; rows: Row[]; skipped: { line: number; text: string; reason: string }[] }
/** What the user decided for one line. `target` is "", "c:<category>" or "t:<account>". */
interface Choice { on: boolean; target: string }

const COLUMN: Record<Column, string> = { date: 'Tanggal', description: 'Keterangan', amount: 'Jumlah', direction: 'Penanda DB/CR', debit: 'Uang keluar', credit: 'Uang masuk' }
const PAGE = 100

/** Bank exports are UTF-8 or the old Windows encoding. */
export async function readText(file: Blob) {
  const bytes = await file.arrayBuffer()
  try { return new TextDecoder('utf-8', { fatal: true }).decode(bytes) } catch { return new TextDecoder('windows-1252').decode(bytes) }
}

export default function Import() {
  const accounts = useApi<Account[]>('finance/accounts')
  return <Load q={accounts}>{(list) => { const open = list.filter((a) => !a.archived_at); return open.length ? <Importer accounts={open} /> : <Empty>Buat akun bank dulu, lalu kembali ke sini.</Empty> }}</Load>
}

function Importer({ accounts }: { accounts: Account[] }) {
  const navigate = useNavigate()
  const [accountId, setAccountId] = useState((accounts.find((a) => a.type === 'bank') ?? accounts[0]).id)
  const account = accounts.find((a) => a.id === accountId)!
  const [file, setFile] = useState<{ name: string; content: string } | null>(null)
  const [choices, setChoices] = useState<Record<string, Choice>>({})
  const [shown, setShown] = useState(PAGE)
  const write = useWrite<{ created: number; already: number }>()
  // Reading a file changes nothing, so it must not refresh the rest of the app the way a write does.
  const read = useMutation({
    mutationFn: async (v: { account_id: string; content: string; columns?: Preview['columns'] }) => (await request<Preview>('POST', 'finance/import/preview', v)).data,
    onSuccess: (p) => {
      setChoices(Object.fromEntries(p.rows.map((r) => [r.ref, { on: r.status === 'new', target: r.category_id ? `c:${r.category_id}` : '' }])))
      setShown(PAGE)
    },
    onError: toastError,
  })
  const preview = read.data
  const open = async (picked?: File) => {
    if (!picked) return
    if (picked.size > 1_000_000) return toastError(new Error('File lebih dari 1 MB. Pecah per bulan.'))
    const content = await readText(picked)
    setFile({ name: picked.name, content })
    read.mutate({ account_id: accountId, content })
  }
  const pickAccount = (id: string) => { setAccountId(id); if (file) read.mutate({ account_id: id, content: file.content, columns: preview?.columns }) }
  const chosen = preview?.rows.filter((r) => choices[r.ref]?.on) ?? []
  const net = chosen.reduce((sum, r) => sum + (r.direction === 'in' ? r.amount_minor : -r.amount_minor), 0)
  const save = () => write.mutate({
    method: 'POST', path: 'finance/import', body: {
      account_id: accountId, content: file!.content, columns: preview!.columns,
      rows: chosen.map(({ ref }) => { const t = choices[ref].target; return { ref, category_id: t.startsWith('c:') ? t.slice(2) : null, transfer_account_id: t.startsWith('t:') ? t.slice(2) : null } }),
    },
  }, { onError: toastError, onSuccess: ({ data }) => { toast(`${data.created} transaksi diimpor.${data.already ? ` ${data.already} sudah ada.` : ''}`); navigate('/finance/transactions') } })

  return (
    <div className="max-w-4xl">
      <p className="mb-4 max-w-prose text-muted">Unduh mutasi rekening sebagai CSV dari internet banking, lalu pilih filenya. Tidak ada yang tersimpan sebelum Anda menekan Impor.</p>
      <div className="flex flex-wrap items-end gap-3">
        <label className="min-w-48 flex-1 sm:max-w-72"><span className="mb-1.5 block text-sm font-medium">Akun</span>
          <select className={inputClass} value={accountId} onChange={(e) => pickAccount(e.target.value)}>{accounts.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}</select></label>
        <label className="flex min-h-10 cursor-pointer items-center gap-2 rounded-md border border-line px-3 font-medium focus-within:ring-2 focus-within:ring-accent-text hover:bg-raised"><FileUp size={18} aria-hidden />{file ? file.name : 'Pilih file CSV'}
          <input type="file" aria-label="File CSV" accept=".csv,.txt,text/csv" className="sr-only" onChange={(e) => { void open(e.target.files?.[0]); e.target.value = '' }} /></label>
        {read.isPending && <span className="py-2 text-muted">Membaca…</span>}
      </div>

      {preview && file && (
        <>
          <details className="my-5" open={!preview.rows.length}>
            <summary className="cursor-pointer py-1 text-sm text-muted">Kolom yang dibaca</summary>
            {preview.headers.length < 2 ? <Empty>File ini tidak terbaca sebagai CSV. Pastikan Anda mengunduh format CSV, bukan PDF atau Excel.</Empty> : (
              <div className="mt-2 grid gap-3 sm:grid-cols-3">{(Object.keys(COLUMN) as Column[]).map((c) => (
                <label key={c}><span className="mb-1 block text-sm">{COLUMN[c]}</span>
                  <select className={inputClass} value={preview.columns[c] ?? ''} onChange={(e) => read.mutate({ account_id: accountId, content: file.content, columns: { ...preview.columns, [c]: e.target.value === '' ? null : Number(e.target.value) } })}>
                    <option value="">Tidak ada</option>{preview.headers.map((h, i) => <option key={i} value={i}>{h}</option>)}</select></label>))}</div>)}
          </details>
          {preview.rows.length ? (
            <>
              <Rows rows={preview.rows.slice(0, shown)} choices={choices} account={account} accounts={accounts} onChange={(ref, c) => setChoices({ ...choices, [ref]: c })} />
              {shown < preview.rows.length && <Button variant="ghost" className="mt-2" onClick={() => setShown(shown + PAGE)}>Tampilkan {Math.min(PAGE, preview.rows.length - shown)} lagi dari {preview.rows.length}</Button>}
              <div className="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line bg-bg py-3 max-md:bottom-0">
                <p className="num text-sm"><span className="font-medium">{chosen.length} dari {preview.rows.length} dipilih</span><span className="block text-muted">Saldo {account.name} setelah impor: {money(account.balance_minor + net, account.currency)}</span></p>
                <Button variant="primary" busy={write.isPending || read.isPending} disabled={!chosen.length} onClick={save}>Impor {chosen.length} transaksi</Button>
              </div>
            </>
          ) : preview.headers.length > 1 && <Empty>Belum ada transaksi yang terbaca. Periksa pilihan kolom di atas.</Empty>}
          {!!preview.skipped.length && (
            <Section className="mt-6" title={`Dilewati (${preview.skipped.length})`}><ul className="divide-y divide-line text-sm">{preview.skipped.slice(0, 20).map((s) => <li key={s.line} className="flex flex-wrap justify-between gap-x-4 py-2"><span className="min-w-0 break-words">Baris {s.line}: {s.text}</span><span className="text-muted">{s.reason}</span></li>)}</ul></Section>
          )}
        </>
      )}
    </div>
  )
}

function Rows({ rows, choices, account, accounts, onChange }: { rows: Row[]; choices: Record<string, Choice>; account: Account; accounts: Account[]; onChange: (ref: string, c: Choice) => void }) {
  const categories = useApi<Category[]>('finance/categories').data ?? []
  const others = accounts.filter((a) => a.id !== account.id && a.currency === account.currency)
  return (
    <ul className="divide-y divide-line border-y border-line">{rows.map((r) => {
      const c = choices[r.ref] ?? { on: false, target: '' }
      const done = r.status === 'imported'
      return (
        <li key={r.ref} className={cx('flex flex-wrap items-center gap-x-3 gap-y-1 py-2', !c.on && 'text-muted')}>
          <label className="flex min-w-0 flex-1 basis-64 cursor-pointer items-start gap-3 py-1">
            <input type="checkbox" className="mt-0.5 size-5 shrink-0 accent-(--accent)" aria-label={`Impor ${r.description}`} checked={c.on} disabled={done} onChange={(e) => onChange(r.ref, { ...c, on: e.target.checked })} />
            <span className="min-w-0 flex-1"><span className="block break-words">{r.description}</span>
              <span className="flex flex-wrap gap-x-4"><Tag>{day(r.date)}</Tag>{done && <Tag>Sudah pernah diimpor</Tag>}{r.status === 'similar' && <Tag tone="warning">Mirip “{r.similar}” yang sudah dicatat</Tag>}</span></span>
            <span className={cx('num shrink-0', r.direction === 'in' && c.on && 'text-success')}>{r.direction === 'in' ? '+' : '−'}{money(r.amount_minor, account.currency)}</span>
          </label>
          {!done && (
            <select aria-label={`Kategori ${r.description}`} className={cx(inputClass, 'sm:w-52')} value={c.target} onChange={(e) => onChange(r.ref, { ...c, target: e.target.value })}>
              <option value="">Tanpa kategori</option>
              {categories.filter((k) => k.kind === (r.direction === 'in' ? 'income' : 'expense')).map((k) => <option key={k.id} value={`c:${k.id}`}>{k.name}</option>)}
              {!!others.length && <optgroup label={r.direction === 'in' ? 'Transfer dari' : 'Transfer ke'}>{others.map((a) => <option key={a.id} value={`t:${a.id}`}>{a.name}</option>)}</optgroup>}
            </select>
          )}
        </li>
      )
    })}</ul>
  )
}
