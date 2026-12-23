import { useQueryClient } from '@tanstack/react-query'
import { ArrowUp, Sparkles } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import Markdown from 'react-markdown'
import { Link } from 'react-router'
import { inputClass } from '../../components/Form'
import { ProposalCard } from '../../components/ProposalCard'
import { Empty, IconButton, Load } from '../../components/ui'
import { nodePath } from '../../lib/format'
import { useApi, useWrite } from '../../lib/query'
import { useUser } from '../../lib/session'
import { useChat } from '../../stores/chat'
import type { AiMessage } from '../../types'

export default function Chat({ suggestions }: { suggestions: string[] }) {
  const user = useUser()
  const { id, draft, open, ask } = useChat()
  const q = useApi<AiMessage[]>(`ai/conversations/${id}`, { enabled: !!id })
  const write = useWrite<AiMessage>()
  const client = useQueryClient()
  const [asked, setAsked] = useState<string | null>(null)
  const end = useRef<HTMLDivElement>(null)
  useEffect(() => { end.current?.scrollIntoView?.({ block: 'nearest' }) }, [q.data?.length, asked])

  if (user.settings.ai_provider === 'off') return <Empty><Sparkles size={18} className="mr-2 inline" aria-hidden />AI Companion belum aktif. Semua fitur lain tetap berjalan. Pilih model lokal atau penyedia lain di <Link to="/settings#ai" className="text-accent-text underline">Settings</Link>.</Empty>

  const send = async (text: string) => {
    const content = text.trim()
    if (!content || write.isPending) return
    setAsked(content)
    ask('')
    try {
      const { data } = await write.mutateAsync({ method: 'POST', path: id ? `ai/conversations/${id}/messages` : 'ai/chat', body: { content } })
      open(data.conversation_id)
      await client.refetchQueries({ queryKey: ['api', `ai/conversations/${data.conversation_id}`] })
    } catch {
      ask(content) // the question returns to the box; the error is shown below
    }
    setAsked(null)
  }

  const messages = id ? q.data : []
  return (
    <div className="flex h-full min-h-0 flex-col">
      <div className="min-h-0 flex-1 space-y-6 overflow-y-auto pr-1 pb-4" aria-live="polite">
        {id && !q.data ? <Load q={q}>{() => null}</Load> : messages?.map((m) => m.role === 'user' ? <p key={m.id} className="ml-auto w-fit max-w-[85%] rounded-md bg-raised px-3.5 py-2 whitespace-pre-wrap">{m.content}</p> : (
          <div key={m.id}><div className="prose-nadi max-w-prose"><Markdown>{m.content}</Markdown></div>
            {!!m.proposals?.length && <div className="mt-3 space-y-2">{m.proposals.map((p) => <ProposalCard key={p.id} proposal={p} />)}</div>}
            {!!m.sources?.length && <p className="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted">Memakai:{m.sources.map((s) => <Link key={`${s.type}${s.id}${s.title}`} to={nodePath(s)} className="text-accent-text hover:underline">{s.title}</Link>)}</p>}
          </div>))}
        {asked && <><p className="ml-auto w-fit max-w-[85%] rounded-md bg-raised px-3.5 py-2 whitespace-pre-wrap">{asked}</p><p className="animate-pulse text-muted">Membaca data Anda…</p></>}
        {!id && !asked && <div><p className="mb-3 text-muted">Tanyakan apa pun tentang data Anda. Usulan baru disimpan hanya bila Anda setujui.</p><ul className="space-y-1">{suggestions.map((s) => <li key={s}><button type="button" onClick={() => void send(s)} className="min-h-10 text-left text-accent-text hover:underline">{s}</button></li>)}</ul></div>}
        <div ref={end} />
      </div>
      {write.isError && !asked && <p role="alert" className="mb-2 text-sm text-danger">{write.error.message}</p>}
      <form className="flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); void send(draft) }}>
        <textarea aria-label="Pesan untuk AI" rows={2} maxLength={4000} className={inputClass + ' resize-none'} placeholder="Tanya tentang hari, uang, atau catatan Anda" value={draft} onChange={(e) => ask(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) { e.preventDefault(); void send(draft) } }} />
        <IconButton icon={ArrowUp} label="Kirim" type="submit" disabled={!draft.trim() || write.isPending} className="bg-accent text-white hover:bg-accent hover:text-white" />
      </form>
    </div>
  )
}
