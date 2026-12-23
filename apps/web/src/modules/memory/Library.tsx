import { Plus, Search, Star } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { inputClass } from '../../components/Form'
import { Button, cx, Dialog, Empty, Load, PageHeader, Tag } from '../../components/ui'
import { day, localInput, MEMORY_TYPE, options } from '../../lib/format'
import { useApi, useApiPage } from '../../lib/query'
import type { Memory } from '../../types'
import { Pager } from '../planning/Planning'
import { MemoryForm } from './MemoryPage'

export default function Library() {
  const [params, setParams] = useSearchParams()
  const get = (k: string) => params.get(k) ?? ''
  const set = (k: string, v: string) => setParams((p) => { if (v) p.set(k, v); else p.delete(k); if (k !== 'page') p.delete('page'); return p }, { replace: true })
  const [creating, setCreating] = useState(false)
  const navigate = useNavigate()
  const query = new URLSearchParams()
  for (const k of ['q', 'type', 'tag', 'favorite', 'archived', 'page']) if (get(k)) query.set(k, get(k))
  const q = useApiPage<Memory>(`memories?${query}`)
  const tags = useApi<{ id: string; name: string; memories_count: number }[]>('tags').data
  const toggle = (k: string, label: string) => <Button aria-pressed={!!get(k)} className={cx(get(k) && 'bg-raised')} onClick={() => set(k, get(k) ? '' : '1')}>{label}</Button>
  return (
    <>
      <PageHeader title="Memory"><Button variant="primary" icon={Plus} onClick={() => setCreating(true)}>Memori</Button></PageHeader>
      <div className="mb-3 flex flex-wrap gap-2">
        <div className="relative min-w-60 flex-1"><Search size={17} aria-hidden className="absolute top-3 left-3 text-muted" /><input type="search" aria-label="Cari memori" placeholder="Cari judul dan isi" className={cx(inputClass, 'pl-9')} value={get('q')} onChange={(e) => set('q', e.target.value)} /></div>
        <select aria-label="Jenis" className={cx(inputClass, 'w-auto')} value={get('type')} onChange={(e) => set('type', e.target.value)}><option value="">Semua jenis</option>{options(MEMORY_TYPE).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>
        {toggle('favorite', 'Favorit')}{toggle('archived', 'Arsip')}
      </div>
      {!!tags?.length && <div role="group" aria-label="Tag" className="mb-4 flex flex-wrap gap-x-4">{tags.map((t) => <button key={t.id} type="button" aria-pressed={get('tag') === t.name} onClick={() => set('tag', get('tag') === t.name ? '' : t.name)} className={cx('min-h-9 text-sm', get('tag') === t.name ? 'font-semibold text-accent-text' : 'text-muted hover:text-text')}>#{t.name} <span className="num">{t.memories_count}</span></button>)}</div>}
      <Load q={q}>{({ data, meta }) => data.length ? (
        <><ul className="divide-y divide-line border-y border-line">{data.map((m) => (
          <li key={m.id}><Link to={`/memory/${m.id}`} className="block py-4 hover:bg-surface sm:px-2">
            <span className="flex items-baseline justify-between gap-4"><span className="font-medium">{m.is_favorite && <Star size={14} aria-label="Favorit" className="mr-1.5 inline fill-warning text-warning" />}{m.title}</span><span className="num shrink-0 text-sm text-muted">{day(localInput(m.updated_at))}</span></span>
            {m.body && <span className="mt-1 line-clamp-2 max-w-prose text-muted">{m.body.replace(/[#*_>`[\]]/g, '').slice(0, 260)}</span>}
            <span className="mt-1 flex flex-wrap gap-x-4"><Tag tone="accent">{MEMORY_TYPE[m.type]}</Tag>{m.project && <Tag>{m.project.name}</Tag>}{m.tags.map((t) => <Tag key={t.id}>#{t.name}</Tag>)}</span>
          </Link></li>))}</ul><Pager meta={meta} onPage={(p) => set('page', String(p))} /></>
      ) : query.size ? <Empty>Tidak ada memori yang cocok.</Empty> : <Empty action={<Button icon={Plus} onClick={() => setCreating(true)}>Tulis memori</Button>}>Simpan catatan, ide, pelajaran, dan keputusan agar bisa ditemukan lagi, termasuk oleh AI Companion.</Empty>}</Load>
      {creating && <Dialog title="Memori baru" wide onClose={() => setCreating(false)}><MemoryForm onSaved={(m) => navigate(`/memory/${m.id}`)} /></Dialog>}
    </>
  )
}
