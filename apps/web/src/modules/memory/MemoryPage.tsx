import { Archive, ArrowLeft, Pencil, Star, Trash2 } from 'lucide-react'
import { useState } from 'react'
import Markdown from 'react-markdown'
import { Link, useNavigate, useParams } from 'react-router'
import { Form } from '../../components/Form'
import { Related } from '../../components/Related'
import { Button, Confirm, cx, IconButton, Load, PageHeader } from '../../components/ui'
import { useVersionedSave } from '../../components/useVersionedSave'
import { memorySchema, useMemoryFields } from '../../lib/fields'
import { day, localInput, MEMORY_TYPE } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Memory } from '../../types'

const toBody = ({ tags, rationale, alternatives, decided_on, review_on, ...rest }: Record<string, unknown>) => ({
  ...rest, tags: String(tags ?? '').split(',').map((t) => t.trim()).filter(Boolean),
  ...(rest.type === 'decision' && { decision: { rationale, alternatives, decided_on, review_on } }),
})

export function MemoryForm({ onSaved }: { onSaved: (m: Memory) => void }) {
  const fields = useMemoryFields()
  const write = useWrite<Memory>()
  return <Form fields={fields} schema={memorySchema} values={{ type: 'note' }} submit="Simpan memori" onSubmit={async (v) => { const { data } = await write.mutateAsync({ method: 'POST', path: 'memories', body: toBody(v) }); toast('Memori disimpan.'); onSaved(data) }} />
}

function Edit({ initial, done }: { initial: Memory; done: () => void }) {
  const [m] = useState(initial)
  const fields = useMemoryFields()
  const { save, dialog } = useVersionedSave(`memories/${m.id}`, m.version, done)
  return <><Form fields={fields} schema={memorySchema} values={{ ...m, ...m.decision, tags: m.tags.map((t) => t.name).join(', ') }} submit="Simpan" onSubmit={(v) => save(toBody(v))} footer={<Button variant="ghost" onClick={done}>Batal</Button>} />{dialog}</>
}

export default function MemoryPage() {
  const { id } = useParams()
  const q = useApi<Memory>(`memories/${id}`)
  const write = useWrite()
  const navigate = useNavigate()
  const [editing, setEditing] = useState(false)
  const [asking, setAsking] = useState(false)
  return (
    <div className="max-w-3xl">
      <Link to="/memory" className="mb-3 inline-flex min-h-10 items-center gap-2 text-sm text-muted hover:text-text"><ArrowLeft size={16} aria-hidden />Memory</Link>
      <Load q={q}>{(m) => {
        const patch = (body: unknown) => write.mutate({ method: 'PATCH', path: `memories/${m.id}`, body }, { onError: toastError })
        if (editing) return <Edit initial={m} done={() => setEditing(false)} />
        return (
          <article>
            <PageHeader title={m.title} note={<span className="num text-sm">{MEMORY_TYPE[m.type]}, {day(localInput(m.created_at), { dateStyle: 'long' })}{m.archived_at && ', diarsipkan'} {m.tags.map((t) => <Link key={t.id} to={`/memory?tag=${encodeURIComponent(t.name)}`} className="ml-2 text-accent-text hover:underline">#{t.name}</Link>)}</span>}>
              <IconButton icon={Star} label={m.is_favorite ? 'Hapus dari favorit' : 'Jadikan favorit'} aria-pressed={m.is_favorite} className={cx(m.is_favorite && '[&>svg]:fill-warning [&>svg]:text-warning')} onClick={() => patch({ is_favorite: !m.is_favorite })} />
              <IconButton icon={Archive} label={m.archived_at ? 'Keluarkan dari arsip' : 'Arsipkan'} onClick={() => patch({ archived: !m.archived_at })} />
              <IconButton icon={Trash2} label="Hapus memori" onClick={() => setAsking(true)} />
              <Button icon={Pencil} onClick={() => setEditing(true)}>Ubah</Button>
            </PageHeader>
            {m.body && <div className="prose-nadi mb-8 max-w-prose text-[17px] leading-relaxed"><Markdown>{m.body}</Markdown></div>}
            {m.decision && <dl className="mb-8 space-y-4">{([['Alasan', m.decision.rationale], ['Pilihan lain', m.decision.alternatives], ['Diputuskan', m.decision.decided_on && day(m.decision.decided_on, { dateStyle: 'long' })], ['Tinjau kembali', m.decision.review_on && day(m.decision.review_on, { dateStyle: 'long' })]] as const).filter(([, v]) => v).map(([k, v]) => <div key={k}><dt className="text-sm text-muted">{k}</dt><dd className="max-w-prose whitespace-pre-wrap">{v}</dd></div>)}</dl>}
            <Related id={m.id} />
            {asking && <Confirm title="Hapus memori?" confirm="Hapus memori" busy={write.isPending} onClose={() => setAsking(false)} onConfirm={() => write.mutate({ method: 'DELETE', path: `memories/${m.id}` }, { onError: toastError, onSuccess: () => { toast('Memori dihapus.'); navigate('/memory') } })}>“{m.title}” akan hilang permanen. Arsipkan bila hanya ingin menyembunyikannya.</Confirm>}
          </article>
        )
      }}</Load>
    </div>
  )
}
