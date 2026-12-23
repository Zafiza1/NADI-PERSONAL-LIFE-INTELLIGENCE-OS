import { ChevronLeft, ChevronRight } from 'lucide-react'
import { IconButton } from '../../components/ui'
import { day } from '../../lib/format'

export const shiftMonth = (m: string, n: number) => { const d = new Date(`${m}-01T00:00:00Z`); d.setUTCMonth(d.getUTCMonth() + n); return d.toISOString().slice(0, 7) }
export const monthName = (m: string, short?: boolean) => day(`${m}-01`, short ? { month: 'short' } : { month: 'long', year: 'numeric' })

export function MonthPicker({ month, onChange }: { month: string; onChange: (m: string) => void }) {
  return <div className="flex items-center gap-1"><IconButton icon={ChevronLeft} label="Bulan sebelumnya" onClick={() => onChange(shiftMonth(month, -1))} /><h2 className="min-w-36 text-center font-semibold">{monthName(month)}</h2><IconButton icon={ChevronRight} label="Bulan berikutnya" onClick={() => onChange(shiftMonth(month, 1))} /></div>
}
