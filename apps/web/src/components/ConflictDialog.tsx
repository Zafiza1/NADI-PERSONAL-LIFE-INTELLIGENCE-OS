import { PRIORITY, RECURRENCE, TASK_STATUS } from '../lib/format'
import { useApi } from '../lib/query'
import type { Goal, Project } from '../types'
import { Button, Dialog } from './ui'

type Values = Record<string, unknown>
const LABEL: Record<string, string> = {
  title: 'Judul', description: 'Catatan', body: 'Isi', status: 'Status', priority: 'Prioritas', start_date: 'Mulai', due_date: 'Tenggat',
  recurrence: 'Berulang', estimated_minutes: 'Estimasi', category: 'Kategori', project_id: 'Proyek', goal_id: 'Tujuan', milestone_id: 'Milestone',
}
const WORDS: Record<string, Record<string, string>> = { status: TASK_STATUS, priority: PRIORITY, recurrence: RECURRENCE }

/** Two versions of one record, side by side. Nothing is overwritten until the user picks. */
export function ConflictDialog({ mine, current, busy, onMine, onTheirs, onClose }: { mine: Values; current: Values; busy?: boolean; onMine: () => void; onTheirs: () => void; onClose: () => void }) {
  const changed = Object.keys(mine).filter((k) => LABEL[k] && (mine[k] ?? null) !== (current[k] ?? null))
  const projects = useApi<Project[]>('projects?per_page=100', { enabled: changed.includes('project_id') }).data
  const goals = useApi<Goal[]>('goals', { enabled: changed.includes('goal_id') }).data
  const text = (k: string, v: unknown) => {
    if (v === null || v === undefined || v === '') return '—'
    if (k === 'project_id' || k === 'goal_id') return (k === 'project_id' ? projects : goals)?.find((i) => i.id === v)?.name ?? 'Pilihan lain'
    if (k === 'milestone_id') return 'Milestone lain'
    return (WORDS[k]?.[String(v)] ?? String(v)).slice(0, 300)
  }
  return (
    <Dialog title="Sudah diubah di tempat lain" onClose={onClose} wide>
      <p className="mb-4 text-muted">Catatan ini berubah sejak Anda membukanya. Pilih versi yang disimpan.</p>
      <table className="mb-5 w-full table-fixed text-left text-sm">
        <thead className="text-muted"><tr><th className="w-20 py-2 font-medium" /><th className="py-2 font-medium">Versi Anda</th><th className="py-2 font-medium">Versi tersimpan</th></tr></thead>
        <tbody className="divide-y divide-line">{changed.map((k) => (
          <tr key={k} className="align-top"><th className="py-2 font-medium text-muted">{LABEL[k]}</th><td className="py-2 pr-3 break-words">{text(k, mine[k])}</td><td className="py-2 break-words">{text(k, current[k])}</td></tr>
        ))}</tbody>
      </table>
      <div className="flex flex-wrap justify-end gap-2">
        <Button onClick={onTheirs}>Pakai versi tersimpan</Button>
        <Button variant="primary" busy={busy} onClick={onMine}>Simpan versi saya</Button>
      </div>
    </Dialog>
  )
}
