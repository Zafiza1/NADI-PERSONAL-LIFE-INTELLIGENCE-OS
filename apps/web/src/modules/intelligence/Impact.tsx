import { AlertTriangle, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { z } from 'zod'
import { Form, type FieldDef } from '../../components/Form'
import { Button, cx, Empty, IconButton, Load, PageHeader, Section, Tabs, Tag } from '../../components/ui'
import { addDays, day, localInput, minutes, nodePath, NODE_TYPE, prefs, relativeDay, time, today } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { toast, toastError } from '../../stores/ui'
import type { Category, ImpactOverview, SavedScenario, Simulation } from '../../types'

export default function Impact() {
  const [view, setView] = useState<'state' | 'whatif'>('state')
  return (
    <>
      <PageHeader title="Life Impact" note="Melihat akibat sebelum berkomitmen. Dihitung dari data Anda dengan aturan tetap, tanpa AI." />
      <Tabs label="Bagian" value={view} onChange={setView} items={[{ value: 'state', label: 'Beban dan bentrokan' }, { value: 'whatif', label: 'Bagaimana jika' }]} />
      <div className="mt-6">{view === 'state' ? <State /> : <WhatIf />}</div>
    </>
  )
}

const LEVEL = { ok: { bar: 'bg-accent-text', text: 'Muat' }, high: { bar: 'bg-warning', text: 'Padat' }, over: { bar: 'bg-danger', text: 'Lewat kapasitas' } }

function State() {
  const q = useApi<ImpactOverview>('intelligence/impact')
  return (
    <Load q={q} rows={8}>{({ workload: w, conflicts, deadlines }) => {
      const top = Math.max(w.capacity_minutes * 1.15, ...w.days.map((d) => d.total_minutes))
      return (
        <div className="grid gap-x-12 gap-y-10 lg:grid-cols-[1.35fr_1fr]">
          <Section title="Beban 14 hari" action={<span className="text-sm text-muted">{w.overloaded_days ? `${w.overloaded_days} hari lewat kapasitas` : 'Semua muat'}</span>}>
            <ul className="mt-3 mb-3 flex flex-wrap gap-x-5 text-sm">{Object.values(LEVEL).map((l) => <li key={l.text} className="flex items-center gap-2"><span aria-hidden className={cx('size-3 rounded-sm', l.bar)} />{l.text}</li>)}<li className="flex items-center gap-2 text-muted"><span aria-hidden className="w-4 border-t border-dashed border-text" />Kapasitas {minutes(w.capacity_minutes)}</li></ul>
            <ol className="relative flex h-48 items-end gap-0.5 sm:gap-1.5" aria-label="Beban per hari">
              <span aria-hidden className="absolute inset-x-0 border-t border-dashed border-text/70" style={{ bottom: `calc(1.5rem + (100% - 1.5rem) * ${w.capacity_minutes / top})` }} />
              {w.days.map((d) => (
                <li key={d.date} tabIndex={0} aria-label={`${day(d.date)}: ${minutes(d.total_minutes)}, ${d.percent}%, ${LEVEL[d.level].text}`} className="group relative flex h-full flex-1 flex-col justify-end">
                  <span className={cx('mx-auto w-full max-w-6 rounded-t', LEVEL[d.level].bar)} style={{ height: `calc((100% - 1.5rem) * ${d.total_minutes / top})` }} />
                  <span className="num h-6 text-center text-[13px] leading-6 text-muted">{Number(d.date.slice(8))}</span>
                  <span role="tooltip" className="num pointer-events-none absolute bottom-full left-1/2 z-10 hidden w-max -translate-x-1/2 rounded-md border border-line bg-surface px-3 py-2 text-sm shadow-lg group-hover:block group-focus:block group-first:left-0 group-first:translate-x-0 group-last:right-0 group-last:left-auto group-last:translate-x-0"><b className="font-medium">{day(d.date, { weekday: 'long', day: 'numeric', month: 'short' })}</b><br />Tugas {minutes(d.task_minutes)}<br />Acara {minutes(d.event_minutes)}<br />{d.percent}% kapasitas</span>
                </li>))}
            </ol>
            <Notes title="Cara menghitung" items={w.assumptions} />
          </Section>
          <div className="space-y-10">
            <Section title={`Jadwal bentrok (${conflicts.length})`}>{conflicts.length ? <ul className="divide-y divide-line">{conflicts.map((c) => (
              <li key={c.events.map((e) => e.id).join()} className="flex gap-3 py-2.5"><AlertTriangle size={18} aria-hidden className="mt-0.5 shrink-0 text-warning" /><span>{c.events.map((e, i) => <span key={e.id}>{i > 0 && ' dan '}<Link className="text-accent-text hover:underline" to={nodePath({ type: 'event', id: e.id })}>{e.title}</Link></span>)}<span className="num block text-sm text-muted">{day(localInput(c.events[1].starts_at))}, {time(c.events[1].starts_at)}, tumpang tindih {minutes(c.overlap_minutes)}</span></span></li>))}</ul> : <Empty>Tidak ada bentrokan dalam 14 hari.</Empty>}</Section>
            <Section title="Tenggat terdekat">{deadlines.length ? <ul className="divide-y divide-line">{deadlines.slice(0, 12).map((d) => <li key={d.id}><Link to={nodePath(d)} className="flex gap-3 py-2.5 hover:text-accent-text"><span className="w-20 shrink-0 text-sm text-muted">{NODE_TYPE[d.type]}</span><span className="min-w-0 flex-1 truncate">{d.title}</span><Tag tone={d.days_left < 0 ? 'danger' : d.days_left < 3 ? 'warning' : 'muted'}>{relativeDay(d.date)}</Tag></Link></li>)}</ul> : <Empty>Tidak ada tenggat dalam 14 hari.</Empty>}</Section>
          </div>
        </div>
      )
    }}</Load>
  )
}

const Notes = ({ title, items }: { title: string; items: string[] }) => <div className="mt-5"><h3 className="text-sm font-medium text-muted">{title}</h3><ul className="mt-1 max-w-prose list-disc space-y-1 pl-5 text-sm text-muted">{items.map((i) => <li key={i}>{i}</li>)}</ul></div>

const num = (message: string, min: number, max: number) => z.number({ error: message }).int(message).min(min, message).max(max, message)
const name = z.string({ error: 'Nama wajib diisi.' })
const PROJECT = z.looseObject({ name, hours_per_week: num('Isi 1 sampai 80 jam.', 1, 80), weeks: num('Isi 1 sampai 20 minggu.', 1, 20), start_date: z.string({ error: 'Tanggal wajib diisi.' }), delay_weeks: num('Isi 0 sampai 6 minggu.', 0, 6) })
const PURCHASE = z.looseObject({ name, amount_minor: z.number({ error: 'Harga wajib diisi.' }).min(1, 'Harga harus lebih dari nol.') })

function WhatIf() {
  const [kind, setKind] = useState<'new_project' | 'purchase'>('new_project')
  const [result, setResult] = useState<{ data: Simulation; body?: Record<string, unknown>; title: string } | null>(null)
  const categories = useApi<Category[]>('finance/categories').data
  const saved = useApi<SavedScenario[]>('intelligence/scenarios').data
  const write = useWrite<Simulation>()
  const fields: FieldDef[] = kind === 'new_project' ? [
    { name: 'name', label: 'Proyek', required: true }, { name: 'hours_per_week', label: 'Jam per minggu', type: 'number', half: true, required: true }, { name: 'weeks', label: 'Lama (minggu)', type: 'number', half: true, required: true },
    { name: 'start_date', label: 'Mulai', type: 'date', half: true, required: true }, { name: 'delay_weeks', label: 'Bandingkan bila ditunda (minggu)', type: 'number', half: true }, { name: 'value_minor', label: 'Nilai proyek', type: 'money', hint: 'Opsional.' },
  ] : [
    { name: 'name', label: 'Barang atau pengeluaran', required: true }, { name: 'amount_minor', label: 'Harga', type: 'money', required: true, currency: () => prefs.currency },
    { name: 'category_id', label: 'Kategori anggaran', type: 'select', empty: 'Tanpa kategori', options: categories?.filter((c) => c.kind === 'expense').map((c) => ({ value: c.id, label: c.name })) },
  ]
  return (
    <div className="grid gap-x-12 gap-y-10 lg:grid-cols-[20rem_1fr]">
      <div className="space-y-10">
        <div>
          <Tabs label="Jenis keputusan" value={kind} onChange={(k) => { setKind(k); setResult(null) }} items={[{ value: 'new_project', label: 'Menerima proyek' }, { value: 'purchase', label: 'Membeli sesuatu' }]} />
          <div className="mt-4"><Form key={kind} fields={fields} schema={kind === 'new_project' ? PROJECT : PURCHASE} values={{ start_date: addDays(today(), 1), delay_weeks: 2 }} submit="Bandingkan" onSubmit={async (v) => { const body = { ...v, kind }; const { data } = await write.mutateAsync({ method: 'POST', path: 'intelligence/simulate', body }); setResult({ data, body, title: String(v.name) }) }} /></div>
        </div>
        {!!saved?.length && <Section title="Tersimpan"><ul className="divide-y divide-line">{saved.map((s) => <li key={s.id} className="flex items-center"><button type="button" onClick={() => setResult({ data: s.result, title: s.name })} className="min-h-11 min-w-0 flex-1 text-left hover:text-accent-text">{s.name}<span className="num block text-sm text-muted">Dihitung {day(localInput(s.created_at))}</span></button><IconButton icon={Trash2} label={`Hapus skenario ${s.name}`} onClick={() => write.mutate({ method: 'DELETE', path: `intelligence/scenarios/${s.id}` }, { onError: toastError })} /></li>)}</ul></Section>}
      </div>
      <div aria-live="polite">{result ? (
        <>
          <div className="mb-2 flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold">{result.title}</h2>{result.body && <Button busy={write.isPending} onClick={() => write.mutate({ method: 'POST', path: 'intelligence/simulate', body: { ...result.body, save: true } }, { onError: toastError, onSuccess: () => { toast('Skenario disimpan.'); setResult({ ...result, body: undefined }) } })}>Simpan skenario</Button>}</div>
          <div className="grid gap-x-8 gap-y-6 border-y border-line py-5 md:grid-cols-3">{result.data.scenarios.map((s) => (
            <section key={s.key}><h3 className="font-semibold">{s.name}</h3><p className="mt-1 mb-3">{s.impact}</p>
              <dl className="num space-y-2">{s.metrics.map((m) => <div key={m.label}><dt className="text-sm text-muted">{m.label}</dt><dd className="font-medium">{/^\d{4}-\d{2}-\d{2}$/.test(m.value) ? day(m.value, { dateStyle: 'medium' }) : m.value}{m.kind === 'estimate' && <span className="ml-2 text-sm font-normal text-warning">perkiraan</span>}</dd></div>)}</dl>
              {[['Manfaat', s.benefits], ['Risiko', s.risks]].map(([k, v]) => v.length > 0 && <div key={String(k)} className="mt-3"><h4 className="text-sm text-muted">{k}</h4><ul className="text-[15px]">{(v as string[]).map((x) => <li key={x}>{x}</li>)}</ul></div>)}
            </section>))}</div>
          <div className="grid gap-x-10 md:grid-cols-2"><Notes title="Asumsi" items={result.data.assumptions} />
            <div className="mt-5"><h3 className="text-sm font-medium text-muted">Data yang dipakai</h3><ul className="num mt-1 space-y-1 text-sm">{result.data.sources.map((s) => <li key={s.label}><Link to={s.to} className="text-accent-text hover:underline">{s.label}</Link> <span className="text-muted">{s.value ?? s.count}</span></li>)}</ul></div>
            <Notes title="Batasan" items={result.data.limitations} /></div>
        </>
      ) : <Empty>Isi rencana Anda untuk membandingkan beberapa pilihan berdampingan. Tidak ada yang berubah pada data Anda.</Empty>}</div>
    </div>
  )
}
