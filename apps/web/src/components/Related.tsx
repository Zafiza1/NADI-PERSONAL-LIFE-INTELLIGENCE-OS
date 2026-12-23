import { Link2, X } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { nodePath, NODE_TYPE, RELATION } from '../lib/format'
import { useApi, useWrite } from '../lib/query'
import { toastError } from '../stores/ui'
import type { LifeNode, Related as Rel } from '../types'
import { inputClass } from './Form'
import { Button, Empty, IconButton, Load, Section } from './ui'

/** The Life Graph around one record: everything it belongs to, contains, or was linked with. */
export function Related({ id }: { id: string }) {
  const q = useApi<Rel[]>(`nodes/${id}/context`)
  const write = useWrite()
  const [adding, setAdding] = useState(false)
  const [term, setTerm] = useState('')
  const found = useApi<LifeNode[]>(`search?q=${encodeURIComponent(term.trim())}`, { enabled: adding && term.trim().length > 1, keep: true })

  return (
    <Section title="Terhubung dengan" action={<Button variant="ghost" icon={Link2} onClick={() => setAdding(!adding)}>{adding ? 'Selesai' : 'Hubungkan'}</Button>}>
      {adding && (
        <div className="py-3">
          <input autoFocus aria-label="Cari catatan untuk dihubungkan" placeholder="Cari tugas, proyek, memori…" className={inputClass} value={term} onChange={(e) => setTerm(e.target.value)} />
          {term.trim().length > 1 && found.data && (
            <ul className="mt-2">
              {found.data.filter((n) => n.id !== id).slice(0, 6).map((n) => (
                <li key={n.id}><button type="button" className="flex min-h-10 w-full items-center gap-2 rounded-md px-2 text-left hover:bg-raised"
                  onClick={() => write.mutate({ method: 'POST', path: 'relationships', body: { from_id: id, to_id: n.id } }, { onError: toastError, onSuccess: () => { setAdding(false); setTerm('') } })}>
                  <span className="w-20 shrink-0 text-sm text-muted">{NODE_TYPE[n.type]}</span><span className="truncate">{n.title}</span></button></li>
              ))}
              {!found.data.length && <li className="px-2 py-2 text-muted">Tidak ada yang cocok.</li>}
            </ul>
          )}
        </div>
      )}
      <Load q={q} rows={2}>{(items) => items.length ? (
        <ul className="divide-y divide-line">
          {items.map((r, i) => (
            <li key={r.relationship_id ?? `${r.node.id}${i}`} className="flex min-h-11 items-center gap-3">
              <span className="w-20 shrink-0 text-sm text-muted">{NODE_TYPE[r.node.type]}</span>
              <Link to={nodePath(r.node)} className="min-w-0 flex-1 truncate py-2 hover:text-accent-text">{r.node.title}</Link>
              <span className="text-sm text-muted max-sm:hidden">{RELATION[r.kind] ?? r.kind}</span>
              {r.relationship_id && <IconButton icon={X} label={`Lepas hubungan dengan ${r.node.title}`} onClick={() => write.mutate({ method: 'DELETE', path: `relationships/${r.relationship_id}` }, { onError: toastError })} />}
            </li>
          ))}
        </ul>
      ) : <Empty>Belum terhubung dengan apa pun.</Empty>}</Load>
    </Section>
  )
}
