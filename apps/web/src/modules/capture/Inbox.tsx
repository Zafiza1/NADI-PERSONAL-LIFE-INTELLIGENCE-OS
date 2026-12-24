import { Archive, RefreshCw, Sparkles, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { ConflictDialog } from '../../components/ConflictDialog'
import { ProposalCard } from '../../components/ProposalCard'
import { Button, Empty, IconButton, Load, PageHeader, Section, Tabs, Tag } from '../../components/ui'
import { day, localInput, time } from '../../lib/format'
import type { TaskItem } from '../../lib/db'
import { discardOutboxItem, flushOutbox, keepMine, useOutbox } from '../../lib/outbox'
import { useApiPage, useWrite } from '../../lib/query'
import { useUser } from '../../lib/session'
import { toast, toastError } from '../../stores/ui'
import type { Capture } from '../../types'
import { Pager } from '../planning/Planning'
import { CaptureBox } from './CaptureBox'

export default function Inbox() {
  const user = useUser()
  const [status, setStatus] = useState<'open' | 'processed' | 'dismissed'>('open')
  const [page, setPage] = useState(1)
  const q = useApiPage<Capture>(`captures?status=${status}&page=${page}`)
  const { items, syncing } = useOutbox()
  return (
    <div className="max-w-3xl">
      <PageHeader title="Capture Inbox" note="Teks mentah masuk ke sini. NADI mengusulkan bentuknya, Anda yang memutuskan." />
      <CaptureBox />
      {!!items.length && (
        <Section className="mt-8" title={`Menunggu dikirim (${items.length})`} action={<Button variant="ghost" icon={RefreshCw} busy={syncing} onClick={() => void flushOutbox(user.id)}>Kirim sekarang</Button>}>
          <ul className="divide-y divide-line">{items.map((i) => i.type === 'task.update' ? <PendingEdit key={i.key} item={i} /> : (
            <li key={i.key} className="flex items-center gap-3 py-2"><span className="min-w-0 flex-1">{i.payload.content}{i.status === 'failed' && <span className="block text-sm text-danger">Ditolak server: {i.error}</span>}</span><Tag>{time(i.payload.captured_at)}</Tag><IconButton icon={Trash2} label="Buang tangkapan ini" onClick={() => void discardOutboxItem(i)} /></li>))}</ul>
        </Section>
      )}
      <div className="mt-8"><Tabs label="Status" value={status} onChange={(v) => { setStatus(v); setPage(1) }} items={[{ value: 'open', label: 'Perlu ditinjau' }, { value: 'processed', label: 'Diproses' }, { value: 'dismissed', label: 'Diabaikan' }]} /></div>
      <Load q={q}>{({ data, meta }) => data.length ? <><ul className="divide-y divide-line">{data.map((c) => <Item key={c.id} capture={c} />)}</ul><Pager meta={meta} onPage={setPage} /></> : <Empty>{status === 'open' ? 'Inbox kosong. Semua tangkapan sudah ditinjau.' : 'Belum ada.'}</Empty>}</Load>
    </div>
  )
}

function PendingEdit({ item }: { item: TaskItem }) {
  const [choosing, setChoosing] = useState(false)
  const [busy, setBusy] = useState(false)
  const close = () => setChoosing(false)
  return (
    <li className="flex items-center gap-3 py-2">
      <span className="min-w-0 flex-1">Ubah tugas: {item.title}{item.status === 'failed' && <span className="block text-sm text-danger">{item.current ? 'Tugas ini juga diubah di tempat lain.' : `Ditolak server: ${item.error}`}</span>}</span>
      {item.current && <Button onClick={() => setChoosing(true)}>Pilih versi</Button>}
      <Tag>{time(item.payload.changed_at)}</Tag>
      <IconButton icon={Trash2} label="Buang perubahan ini" onClick={() => void discardOutboxItem(item)} />
      {choosing && item.current && <ConflictDialog mine={item.payload.changes} current={item.current as unknown as Record<string, unknown>} busy={busy} onClose={close}
        onTheirs={() => void discardOutboxItem(item).then(() => toast('Versi tersimpan dipertahankan.'))}
        onMine={() => { setBusy(true); void keepMine(item).then(() => toast('Perubahan disimpan.')).catch(toastError).finally(() => setBusy(false)) }} />}
    </li>
  )
}

function Item({ capture: c }: { capture: Capture }) {
  const user = useUser()
  const write = useWrite()
  const open = c.status === 'proposed' || c.status === 'inbox'
  const run = (method: 'POST' | 'DELETE', path: string, done?: string) => write.mutate({ method, path }, { onError: toastError, onSuccess: () => { if (done) toast(done) } })
  return (
    <li className="py-5">
      <div className="mb-3 flex items-start gap-3">
        <div className="min-w-0 flex-1"><p className="whitespace-pre-wrap">{c.content}</p><p className="num mt-1 text-sm text-muted">{day(localInput(c.captured_at))}, {time(c.captured_at)}{c.source === 'offline' && ', ditangkap offline'}</p></div>
        {open && user.settings.ai_provider !== 'off' && <Button variant="ghost" icon={Sparkles} busy={write.isPending} onClick={() => run('POST', `captures/${c.id}/interpret`)}>Baca dengan AI</Button>}
        {open ? <IconButton icon={Archive} label="Abaikan" disabled={write.isPending} onClick={() => run('POST', `captures/${c.id}/dismiss`)} />
          : <IconButton icon={Trash2} label="Hapus tangkapan" disabled={write.isPending} onClick={() => run('DELETE', `captures/${c.id}`, 'Tangkapan dihapus.')} />}
      </div>
      <div className="space-y-2">{c.proposals.map((p) => <ProposalCard key={p.id} proposal={p} />)}</div>
    </li>
  )
}
