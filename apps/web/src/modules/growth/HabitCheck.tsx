import { Check } from 'lucide-react'
import { cx } from '../../components/ui'
import { day } from '../../lib/format'
import { useWrite } from '../../lib/query'
import { toastError } from '../../stores/ui'
import type { Habit } from '../../types'

/** One habit with its last seven days. Any of those days can be corrected. */
export function HabitCheck({ habit: h, children }: { habit: Habit; children?: React.ReactNode }) {
  const write = useWrite()
  return (
    <li className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
      <span className="min-w-40 flex-1">{h.name}<span className="block text-sm text-muted">{h.streak ? `${h.streak} hari berturut-turut` : 'Belum ada rangkaian'}</span></span>
      <span className="flex" role="group" aria-label={`Tujuh hari terakhir: ${h.name}`}>
        {h.week.map((d) => (
          <button key={d.date} type="button" role="checkbox" aria-checked={d.done} aria-label={`${h.name}, ${day(d.date)}`} disabled={write.isPending || (!d.scheduled && !d.done)}
            onClick={() => write.mutate({ method: 'PUT', path: `habits/${h.id}/log`, body: { date: d.date, done: !d.done } }, { onError: toastError })}
            className="flex w-9 flex-col items-center gap-1 py-1 text-[13px] text-muted disabled:opacity-40">
            {day(d.date, { weekday: 'narrow' })}<span className={cx('grid size-6 place-items-center rounded-full border-2', d.done ? 'border-success bg-success text-bg' : d === h.week[6] ? 'border-accent-text' : 'border-line')}>{d.done && <Check size={14} strokeWidth={3.5} aria-hidden />}</span>
          </button>
        ))}
      </span>
      {children}
    </li>
  )
}
