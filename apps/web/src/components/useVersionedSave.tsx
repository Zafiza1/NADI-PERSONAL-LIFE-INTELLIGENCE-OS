import { useState, type ReactNode } from 'react'
import { ApiError } from '../lib/api'
import { useWrite } from '../lib/query'
import { toast, toastError } from '../stores/ui'
import { ConflictDialog } from './ConflictDialog'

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

  const dialog = conflict && (
    <ConflictDialog mine={conflict.body} current={conflict.current} busy={write.isPending} onClose={() => setConflict(null)}
      onTheirs={() => { setConflict(null); done(); toast('Versi tersimpan dipertahankan.') }}
      onMine={() => void send(conflict.body, conflict.current.version).catch(toastError)} />
  )
  return { save: (body) => send(body, version), dialog }
}
