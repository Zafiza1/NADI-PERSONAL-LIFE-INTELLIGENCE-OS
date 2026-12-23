import { EVENT_KIND, localInput, time } from '../../lib/format'
import type { Dashboard } from '../../types'

const at = (iso: string) => { const t = localInput(iso).slice(11); return (Number(t.slice(0, 2)) * 60 + Number(t.slice(3))) / 1440 * 100 }

/** Today as a pulse: scheduled time is the band, each recorded act is a beat, the bright point is now. */
export function Pulse({ data, now }: { data: Dashboard; now: Date }) {
  const beats = data.activity.map((e) => ({ x: at(e.occurred_at), done: e.kind.endsWith('completed'), label: `${time(e.occurred_at)} ${EVENT_KIND[e.kind] ?? ''}: ${e.title}` }))
  const x = at(now.toISOString())
  const path = [...beats].sort((a, b) => a.x - b.x).reduce((d, b) => { const h = b.done ? 26 : 14; return `${d} L${Math.max(0, b.x - 0.5)} 40 L${b.x} ${40 - h} L${b.x + 0.35} ${40 + h / 3} L${b.x + 0.7} 40` }, 'M0 40') + ` L${x} 40`
  return (
    <figure className="mb-8">
      <figcaption className="mb-1 flex justify-between text-sm text-muted"><span>Denyut hari ini</span><span>{data.activity.length} aktivitas, {data.schedule.length} acara</span></figcaption>
      <div className="relative h-16">
        <svg viewBox="0 0 100 64" preserveAspectRatio="none" className="absolute inset-0 size-full" aria-hidden>
          <line x1="0" x2="100" y1="40" y2="40" stroke="var(--line)" vectorEffect="non-scaling-stroke" />
          {data.schedule.map((e) => { const s = at(e.starts_at); const w = at(e.ends_at) - s; return <rect key={e.id} x={s} width={w > 0 ? w : 100 - s} y="34" height="12" fill="var(--accent)" opacity="0.4" /> })}
          <path d={path} fill="none" stroke="var(--cyan)" strokeWidth="2" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
        </svg>
        <span aria-hidden className="absolute top-[40px] size-2.5 -translate-1/2 rounded-full bg-cyan ring-4 ring-cyan/20" style={{ left: `${x}%` }} />
        {data.schedule.map((e) => <span key={e.id} title={`${time(e.starts_at)} ${e.title}`} className="absolute top-7 h-6 min-w-2" style={{ left: `${at(e.starts_at)}%`, width: `${Math.max(1, at(e.ends_at) - at(e.starts_at))}%` }} />)}
        {beats.map((b, i) => <span key={i} title={b.label} className="absolute top-1 h-10 w-3 -translate-x-1/2" style={{ left: `${b.x}%` }} />)}
      </div>
      <div className="num flex justify-between text-[13px] text-muted" aria-hidden>{['00', '06', '12', '18', '24'].map((h) => <span key={h}>{h}</span>)}</div>
    </figure>
  )
}
