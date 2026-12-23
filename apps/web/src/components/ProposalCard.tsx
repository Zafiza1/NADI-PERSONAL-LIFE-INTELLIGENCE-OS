import { Check, Pencil, Sparkles, X } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { memorySchema, projectSchema, taskSchema, transactionSchema, useMemoryFields, useProjectFields, useTaskFields, useTransactionFields } from '../lib/fields'
import { day, MEMORY_TYPE, money, nodePath, PRIORITY, TX_TYPE } from '../lib/format'
import { useApi, useWrite } from '../lib/query'
import { toast, toastError } from '../stores/ui'
import type { Account, Category, Proposal, ProposalAction } from '../types'
import { Form, type FieldDef } from './Form'
import { Button, Dialog, Tag } from './ui'

const KIND: Record<ProposalAction, string> = { create_task: 'Tugas baru', create_transaction: 'Transaksi baru', create_memory: 'Memori baru', create_project: 'Proyek baru' }
const NODE: Record<ProposalAction, string> = { create_task: 'task', create_transaction: 'transaction', create_memory: 'memory', create_project: 'project' }
const CONFIDENCE = { high: 'Cukup yakin', medium: 'Perlu dicek', low: 'Kurang yakin' }

/** A suggestion waiting for the user. Nothing is stored until "Simpan". */
export function ProposalCard({ proposal: p, onDone }: { proposal: Proposal; onDone?: () => void }) {
  const [editing, setEditing] = useState(false)
  const write = useWrite<Proposal>()
  const accounts = useApi<Account[]>('finance/accounts', { enabled: p.action === 'create_transaction' }).data
  const categories = useApi<Category[]>('finance/categories', { enabled: p.action === 'create_transaction' }).data
  const v = p.payload as Record<string, string & number>
  const account = accounts?.find((a) => a.id === v.account_id)

  const decide = async (action: 'approve' | 'reject', payload?: unknown) => {
    await write.mutateAsync({ method: 'POST', path: `ai/proposals/${p.id}/${action}`, body: payload ? { payload } : {} })
    toast(action === 'approve' ? `${KIND[p.action]} disimpan.` : 'Usulan ditolak.')
    setEditing(false)
    onDone?.()
  }

  const rows: [string, string | undefined][] = {
    create_task: [['Tenggat', v.due_date ? day(v.due_date) : 'Belum ada'], ['Prioritas', PRIORITY[v.priority as keyof typeof PRIORITY]]],
    create_transaction: [
      ['Jenis', TX_TYPE[v.type as keyof typeof TX_TYPE]], ['Jumlah', v.amount_minor ? money(v.amount_minor, account?.currency) : 'Belum diisi'],
      ['Kategori', categories?.find((c) => c.id === v.category_id)?.name ?? 'Belum dipilih'], ['Tanggal', v.date && day(v.date)], ['Akun', account?.name ?? 'Belum dipilih'],
    ],
    create_memory: [['Jenis', MEMORY_TYPE[v.type as keyof typeof MEMORY_TYPE]]],
    create_project: [['Tenggat', v.deadline ? day(v.deadline) : 'Belum ada']],
  }[p.action] as [string, string | undefined][]

  // Money needs an amount and an account before it can be saved in one tap.
  const incomplete = p.action === 'create_transaction' && (!v.amount_minor || !v.account_id)

  return (
    <article aria-label={`Usulan: ${KIND[p.action]}`} className="rounded-md border border-line bg-surface p-4">
      <div className="mb-2 flex flex-wrap items-center gap-x-4 gap-y-1">
        <span className="text-sm font-medium text-accent-text">{KIND[p.action]}</span>
        {p.origin === 'ai' && <Tag><Sparkles size={13} aria-hidden />Usulan AI</Tag>}
        {p.status === 'pending' && <Tag tone={p.confidence === 'high' ? 'muted' : 'warning'}>{CONFIDENCE[p.confidence]}</Tag>}
      </div>
      <p className="font-medium">{v.title ?? v.name ?? v.description}</p>
      <dl className="num mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm">{rows.map(([k, val]) => <div key={k} className="flex gap-2"><dt className="text-muted">{k}</dt><dd>{val}</dd></div>)}</dl>
      {p.status === 'pending' && p.questions?.map((q) => <p key={q} className="mt-2 text-sm text-warning">{q}</p>)}
      {p.status === 'pending' ? (
        <div className="mt-4 flex flex-wrap gap-2">
          {!incomplete && <Button variant="primary" icon={Check} busy={write.isPending} onClick={() => decide('approve').catch(toastError)}>Simpan</Button>}
          <Button variant={incomplete ? 'primary' : 'outline'} icon={Pencil} onClick={() => setEditing(true)}>{incomplete ? 'Lengkapi' : 'Ubah'}</Button>
          <Button variant="ghost" icon={X} disabled={write.isPending} onClick={() => decide('reject').catch(toastError)}>Tolak</Button>
        </div>
      ) : (
        <p className="mt-3 text-sm text-muted">{p.status === 'approved' ? <>Disimpan. {p.result_id && <Link className="text-accent-text hover:underline" to={nodePath({ type: NODE[p.action], id: p.result_id })}>Buka</Link>}</> : 'Ditolak.'}</p>
      )}
      {editing && <Dialog title={KIND[p.action]} onClose={() => setEditing(false)}><ProposalForm proposal={p} onSubmit={(values) => decide('approve', values)} /></Dialog>}
    </article>
  )
}

function ProposalForm({ proposal: p, onSubmit }: { proposal: Proposal; onSubmit: (v: Record<string, unknown>) => Promise<void> }) {
  const fields: Record<ProposalAction, FieldDef[]> = {
    create_task: useTaskFields(), create_transaction: useTransactionFields(), create_project: useProjectFields(),
    create_memory: useMemoryFields().filter((f) => ['title', 'type', 'body', 'project_id', 'goal_id'].includes(f.name)),
  }
  const schema = { create_task: taskSchema, create_transaction: transactionSchema, create_memory: memorySchema, create_project: projectSchema }[p.action]
  const defaults = { create_task: { status: 'pending', priority: 'medium' }, create_transaction: { type: 'expense' }, create_memory: { type: 'note' }, create_project: { status: 'planned' } }[p.action]
  return <Form fields={fields[p.action]} schema={schema} values={{ ...defaults, ...p.payload }} submit="Simpan" onSubmit={onSubmit} />
}
