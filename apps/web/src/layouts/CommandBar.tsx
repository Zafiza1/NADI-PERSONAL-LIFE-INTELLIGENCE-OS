import { CornerDownLeft, Search, type LucideIcon } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router'
import { cx, Dialog } from '../components/ui'
import { nodePath, NODE_TYPE } from '../lib/format'
import { enqueueCapture, flushOutbox } from '../lib/outbox'
import { useApi, useWrite } from '../lib/query'
import { useUser } from '../lib/session'
import { useChat } from '../stores/chat'
import { toast, toastError, useUi } from '../stores/ui'
import type { LifeNode } from '../types'
import { NAV } from './nav'

interface Item { key: string; label: string; hint: string; icon?: LucideIcon; run: () => void }

export function CommandBar() {
  const set = useUi((s) => s.set)
  const user = useUser()
  const navigate = useNavigate()
  const write = useWrite()
  const ask = useChat((s) => s.ask)
  const [text, setText] = useState('')
  const [index, setIndex] = useState(0)
  const term = text.trim()
  const found = useApi<LifeNode[]>(`search?q=${encodeURIComponent(term)}`, { enabled: term.length > 1, keep: true })
  const close = () => set({ command: false })
  const go = (to: string) => () => { close(); navigate(to) }

  const modules: Item[] = NAV.flatMap((g) => g.items).filter((m) => `${m.label} ${m.words}`.toLowerCase().includes(term.toLowerCase())).map((m) => ({ key: m.to, label: m.label, hint: 'Buka', icon: m.icon, run: go(m.to) }))
  const records: Item[] = term.length > 1 ? (found.data ?? []).slice(0, 8).map((n) => ({ key: n.id, label: n.title, hint: NODE_TYPE[n.type], run: go(nodePath(n)) })) : []
  const actions: Item[] = term ? [
    { key: 'task', label: `Buat tugas “${term}”`, hint: 'Tugas', run: () => { close(); write.mutate({ method: 'POST', path: 'tasks', body: { title: term } }, { onError: toastError, onSuccess: () => toast('Tugas dibuat.') }) } },
    { key: 'capture', label: `Tangkap “${term}”`, hint: 'Inbox', run: () => { close(); enqueueCapture(user.id, term).then(() => { toast('Ditangkap. Tinjau di Capture Inbox.'); return flushOutbox(user.id) }).catch(toastError) } },
    ...(user.settings.ai_provider !== 'off' ? [{ key: 'ask', label: `Tanya AI “${term}”`, hint: 'AI', run: () => { ask(term); close(); navigate('/ai') } }] : []),
  ] : []
  const items = [...records, ...modules, ...actions]
  const active = Math.min(index, items.length - 1)

  return (
    <Dialog bare wide title="Bilah perintah" onClose={close}>
      <div className="flex items-center gap-3 border-b border-line px-4"><Search size={19} aria-hidden className="text-muted" />
        <input autoFocus role="combobox" aria-expanded aria-controls="cmd" aria-activedescendant={items[active] && `cmd-${active}`} aria-label="Cari atau jalankan perintah" placeholder="Cari catatan, buka modul, atau tulis sesuatu" className="min-h-14 w-full bg-transparent text-[17px] outline-none placeholder:text-muted" value={text}
          onChange={(e) => { setText(e.target.value); setIndex(0) }}
          onKeyDown={(e) => {
            if (e.key === 'ArrowDown') { e.preventDefault(); setIndex((active + 1) % items.length) }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setIndex((active - 1 + items.length) % items.length) }
            else if (e.key === 'Enter' && !e.nativeEvent.isComposing) { e.preventDefault(); items[active]?.run() }
          }} /></div>
      <ul id="cmd" role="listbox" aria-label="Hasil" className="max-h-[55dvh] overflow-y-auto p-2">
        {items.map((it, i) => (
          <li key={it.key} id={`cmd-${i}`} role="option" aria-selected={i === active} onMouseMove={() => setIndex(i)} onClick={it.run} className={cx('flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-3', i === active && 'bg-raised')}>
            {it.icon ? <it.icon size={18} aria-hidden className="shrink-0 text-muted" /> : <span className="w-[18px] shrink-0" />}<span className="min-w-0 flex-1 truncate">{it.label}</span><span className="text-sm text-muted">{it.hint}</span>{i === active && <CornerDownLeft size={15} aria-hidden className="text-muted" />}</li>))}
        {!items.length && <li className="px-3 py-4 text-muted">Tidak ada hasil.</li>}
      </ul>
    </Dialog>
  )
}
