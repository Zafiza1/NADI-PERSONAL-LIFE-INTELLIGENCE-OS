import { useState, type ReactNode } from 'react'
import { ApiError } from '../lib/api'
import { useWrite } from '../lib/query'
import { toast, toastError } from '../stores/ui'
import { Button, Dialog } from './ui'

type Values = Record<string, unknown>

/** Saves a versioned record. If another device changed it first, the user decides which version stays. */
export function useVersionedSave(path: string, version: number, done: () => void): { save: (body: Values) => Promise<void>; dialog: ReactNode } {
  const write = useWrite()
  const [conflict, setConflict] = useState<{ body: Values; current: Values & { title: string; version: number } } | null>(null)

  const send = async (body: Values, v: number) => {
    try {
      await write.mutateAsync({ method: 'PATCH', path, body: { ...body, version: v } })
      toast('Perubahan disimpan.')
      setConflict(null)
      done()
    } catch (e) {
      if (!(e instanceof ApiError && e.code === 'VERSION_CONFLICT')) throw e
      setConflict({ body, current: e.current as Values & { title: string; version: number } })
    }
  }

  const changed = conflict ? Object.keys(conflict.body).filter((k) => ['title', 'description', 'body', 'status', 'priority', 'due_date', 'start_date'].includes(k) && (conflict.body[k] ?? null) !== (conflict.current[k] ?? null)) : []
  const LABEL: Record<string, string> = { title: 'Judul', description: 'Catatan', body: 'Isi', status: 'Status', priority: 'Prioritas', due_date: 'Tenggat', start_date: 'Mulai' }
  const dialog = conflict && (
    <Dialog title="Sudah diubah di tempat lain" onClose={() => setConflict(null)} wide>
      <p className="mb-4 text-muted">Catatan ini berubah sejak Anda membukanya. Pilih versi yang disimpan.</p>
      <table className="mb-5 w-full table-fixed text-left text-sm">
        <thead className="text-muted"><tr><th className="w-20 py-2 font-medium" /><th className="py-2 font-medium">Versi Anda</th><th className="py-2 font-medium">Versi tersimpan</th></tr></thead>
        <tbody className="divide-y divide-line">{changed.map((k) => (
          <tr key={k} className="align-top"><th className="py-2 font-medium text-muted">{LABEL[k]}</th>
            <td className="line-clamp-6 py-2 pr-3">{String(conflict.body[k] ?? '—')}</td><td className="py-2">{String(conflict.current[k] ?? '—').slice(0, 300)}</td></tr>
        ))}</tbody>
      </table>
      <div className="flex flex-wrap justify-end gap-2">
        <Button onClick={() => { setConflict(null); done(); toast('Versi tersimpan dipertahankan.') }}>Pakai versi tersimpan</Button>
        <Button variant="primary" busy={write.isPending} onClick={() => send(conflict.body, conflict.current.version).catch(toastError)}>Simpan versi saya</Button>
      </div>
    </Dialog>
  )
  return { save: (body) => send(body, version), dialog }
}
