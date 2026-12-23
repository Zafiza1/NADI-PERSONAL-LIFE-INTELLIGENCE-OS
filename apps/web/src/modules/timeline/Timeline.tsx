import { Link, useSearchParams } from 'react-router'
import { inputClass } from '../../components/Form'
import { Button, cx, Empty, Load, PageHeader } from '../../components/ui'
import { EVENT_KIND, localDate, longDay, money, nodePath, NODE_TYPE, options, relativeDay, time } from '../../lib/format'
import { useApiPage } from '../../lib/query'
import type { LifeEvent } from '../../types'
import { Pager } from '../planning/Planning'

const { milestone, goal, project, task, memory, transaction, habit } = NODE_TYPE

export default function Timeline() {
  const [params, setParams] = useSearchParams()
  const get = (k: string) => params.get(k) ?? ''
  const set = (k: string, v: string) => setParams((p) => { if (v) p.set(k, v); else p.delete(k); if (k !== 'page') p.delete('page'); return p }, { replace: true })
  const query = new URLSearchParams({ per_page: '50' })
  for (const k of ['from', 'to', 'type', 'page']) if (get(k)) query.set(k, get(k))
  const q = useApiPage<LifeEvent>(`timeline?${query}`)
  const field = cx(inputClass, 'w-auto')
  return (
    <div className="max-w-3xl">
      <PageHeader title="Life Timeline" note="Apa yang terjadi, urut dari yang terbaru." />
      <div className="mb-6 flex flex-wrap items-center gap-2">
        <label className="flex items-center gap-2 text-sm text-muted">Dari<input type="date" className={field} value={get('from')} max={get('to') || undefined} onChange={(e) => set('from', e.target.value)} /></label>
        <label className="flex items-center gap-2 text-sm text-muted">Sampai<input type="date" className={field} value={get('to')} min={get('from') || undefined} onChange={(e) => set('to', e.target.value)} /></label>
        <select aria-label="Jenis" className={field} value={get('type')} onChange={(e) => set('type', e.target.value)}><option value="">Semua jenis</option>{options({ task, project, milestone, goal, transaction, memory, habit }).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>
        {query.size > 1 && <Button variant="ghost" onClick={() => setParams({}, { replace: true })}>Hapus filter</Button>}
      </div>
      <Load q={q}>{({ data, meta }) => {
        if (!data.length) return <Empty>{query.size > 1 ? 'Tidak ada kejadian pada filter ini.' : 'Garis waktu Anda dimulai saat Anda mencatat hal pertama.'}</Empty>
        const days = new Map<string, LifeEvent[]>()
        for (const e of data) { const d = localDate(e.occurred_at); days.set(d, [...(days.get(d) ?? []), e]) }
        return <>{[...days].map(([date, events]) => (
          <section key={date} className="mb-7"><h2 className="mb-1 font-semibold">{longDay(date)} <span className="font-normal text-muted">{relativeDay(date)}</span></h2>
            <ol className="ml-1.5 border-l border-line">{events.map((e) => (
              <li key={e.id} className="relative pl-6"><span aria-hidden className={cx('absolute top-4 -left-[5px] size-2.5 rounded-full ring-4 ring-bg', /completed|achieved/.test(e.kind) ? 'bg-success' : 'bg-accent-text')} />
                <Link to={nodePath(e.node)} className="flex items-baseline gap-4 py-2.5 hover:text-accent-text"><span className="min-w-0 flex-1">{e.title}<span className="block text-sm text-muted">{EVENT_KIND[e.kind] ?? e.kind}{e.meta?.amount_minor != null && `, ${money(Number(e.meta.amount_minor), String(e.meta.currency))}`}</span></span><time dateTime={e.occurred_at} className="num text-sm text-muted">{time(e.occurred_at)}</time></Link></li>))}</ol></section>))}
          <Pager meta={meta} onPage={(p) => set('page', String(p))} /></>
      }}</Load>
    </div>
  )
}
