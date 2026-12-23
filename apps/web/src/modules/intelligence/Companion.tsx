import { Plus, Trash2 } from 'lucide-react'
import { Button, cx, IconButton, PageHeader, Section } from '../../components/ui'
import { useApi, useWrite } from '../../lib/query'
import { useUser } from '../../lib/session'
import { toastError } from '../../stores/ui'
import type { Conversation, Proposal } from '../../types'
import { ProposalCard } from '../../components/ProposalCard'
import { useChat } from '../../stores/chat'
import Chat from './Chat'

const SUGGESTIONS = ['Apa yang paling penting hari ini?', 'Apa yang saya selesaikan tujuh hari terakhir?', 'Bagaimana keuangan saya bulan ini?', 'Proyek mana yang perlu perhatian?']

export default function Companion() {
  const user = useUser()
  const { id, open } = useChat()
  const list = useApi<Conversation[]>('ai/conversations').data
  const pending = useApi<Proposal[]>('ai/proposals').data?.filter((p) => p.origin === 'ai')
  const write = useWrite()
  return (
    <>
      <PageHeader title="AI Companion" note={user.settings.ai_provider === 'ollama' ? 'Berjalan di server Anda lewat Ollama.' : user.settings.ai_provider === 'external' ? 'Pertanyaan dan data terkait dikirim ke penyedia eksternal.' : undefined}><Button icon={Plus} onClick={() => open(null)}>Percakapan baru</Button></PageHeader>
      <div className="grid gap-10 lg:grid-cols-[1fr_17rem]">
        <div className="h-[calc(100dvh-15rem)] min-h-96"><Chat suggestions={SUGGESTIONS} /></div>
        <div className="space-y-8">
          {!!pending?.length && <Section title={`Menunggu persetujuan (${pending.length})`}><div className="space-y-2 pt-3">{pending.slice(0, 5).map((p) => <ProposalCard key={p.id} proposal={p} />)}</div></Section>}
          <Section title="Percakapan">{list?.length ? <ul className="divide-y divide-line">{list.map((c) => (
            <li key={c.id} className="flex items-center"><button type="button" aria-current={c.id === id || undefined} onClick={() => open(c.id)} className={cx('min-h-11 min-w-0 flex-1 truncate text-left hover:text-accent-text', c.id === id && 'font-medium text-accent-text')}>{c.title}</button>
              <IconButton icon={Trash2} label={`Hapus percakapan ${c.title}`} onClick={() => write.mutate({ method: 'DELETE', path: `ai/conversations/${c.id}` }, { onError: toastError, onSuccess: () => { if (c.id === id) open(null) } })} /></li>))}</ul> : <p className="py-4 text-muted">Belum ada percakapan.</p>}</Section>
        </div>
      </div>
    </>
  )
}
