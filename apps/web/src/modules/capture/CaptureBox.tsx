import { CornerDownLeft } from 'lucide-react'
import { useState } from 'react'
import { inputClass } from '../../components/Form'
import { ProposalCard } from '../../components/ProposalCard'
import { Button } from '../../components/ui'
import { enqueueCapture, flushOutbox } from '../../lib/outbox'
import { useApi } from '../../lib/query'
import { useUser } from '../../lib/session'
import type { Capture } from '../../types'

/** Write first, sort later. The text is safe on this device before anything is sent. */
export function CaptureBox({ autoFocus, onDone }: { autoFocus?: boolean; onDone?: () => void }) {
  const user = useUser()
  const [text, setText] = useState('')
  const [state, setState] = useState<{ id?: string; note?: string }>({})
  const [busy, setBusy] = useState(false)
  const capture = useApi<Capture>(`captures/${state.id}`, { enabled: !!state.id }).data

  const save = async () => {
    const content = text.trim()
    if (!content || busy) return
    setBusy(true)
    try {
      const key = await enqueueCapture(user.id, content)
      setText('')
      const id = (await flushOutbox(user.id)).get(key)
      setState(id ? { id } : { note: 'Tersimpan di perangkat ini. Akan dikirim saat server terhubung.' })
    } catch {
      setState({ note: 'Perangkat menolak menyimpan. Teks Anda masih di kotak ini.' })
    } finally {
      setBusy(false)
    }
  }

  const pending = capture?.proposals.filter((p) => p.status === 'pending') ?? []
  return (
    <div>
      <form onSubmit={(e) => { e.preventDefault(); void save() }} className="flex items-end gap-2">
        <textarea aria-label="Tangkap cepat" autoFocus={autoFocus} rows={autoFocus ? 3 : 1} maxLength={5000} value={text} placeholder="Tangkap apa saja, misalnya “makan siang 25rb”" className={inputClass + ' resize-none bg-surface'}
          onChange={(e) => setText(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) { e.preventDefault(); void save() } }} />
        <Button type="submit" variant="primary" icon={CornerDownLeft} busy={busy} disabled={!text.trim()}>Tangkap</Button>
      </form>
      <div aria-live="polite">
        {state.note && <p className="mt-2 text-sm text-muted">{state.note}</p>}
        {!!pending.length && <div className="mt-3 space-y-2">{pending.map((p) => <ProposalCard key={p.id} proposal={p} onDone={() => { setState({}); onDone?.() }} />)}</div>}
      </div>
    </div>
  )
}
