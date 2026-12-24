import { Brain, ChartNoAxesCombined, History, Inbox, LogOut, Settings as Cog, Sprout, Target, Wallet } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, Confirm, PageHeader, Section } from '../../components/ui'
import { useOutbox } from '../../lib/outbox'
import { refreshPush } from '../../lib/push'
import { useWrite } from '../../lib/query'
import { useAuthActions, useUser } from '../../lib/session'
import { toast, toastError } from '../../stores/ui'

const MORE = [['/finance', 'Finance', Wallet], ['/projects', 'Projects & Goals', Target], ['/growth', 'Growth', Sprout], ['/capture', 'Capture Inbox', Inbox], ['/ai', 'AI Companion', Brain], ['/impact', 'Life Impact', ChartNoAxesCombined], ['/timeline', 'Life Timeline', History], ['/settings', 'Settings', Cog]] as const
const password = z.string({ error: 'Kata sandi wajib diisi.' }).min(10, 'Minimal 10 karakter.')

export default function Profile() {
  const user = useUser()
  const write = useWrite()
  const { logout } = useAuthActions()
  const waiting = useOutbox((s) => s.items.length)
  const [asking, setAsking] = useState(false)
  const [round, setRound] = useState(0)
  const leave = () => void logout().catch(toastError)
  return (
    <div className="max-w-xl">
      <PageHeader title="Profile" note={user.email}><Button icon={LogOut} onClick={() => waiting ? setAsking(true) : leave()}>Keluar</Button></PageHeader>
      <nav aria-label="Modul lain" className="mb-9 grid grid-cols-2 gap-x-6 border-t border-line md:hidden">{MORE.map(([to, label, Icon]) => <Link key={to} to={to} className="flex min-h-13 items-center gap-3 border-b border-line"><Icon size={19} aria-hidden className="shrink-0 text-muted" />{label}</Link>)}</nav>
      <Section title="Identitas"><div className="pt-4"><Form key={user.name + user.email} submit="Simpan" values={user} fields={[{ name: 'name', label: 'Nama', autoComplete: 'name' }, { name: 'email', label: 'Email', type: 'email', autoComplete: 'email' }]} onSubmit={async (body) => { await write.mutateAsync({ method: 'PATCH', path: 'auth/me', body }); toast('Profil disimpan.') }} /></div></Section>
      <Section title="Kata sandi" className="mt-10"><div className="pt-4"><Form key={round} submit="Ganti kata sandi" schema={z.looseObject({ password, password_confirmation: z.string().nullish() }).refine((v) => v.password === v.password_confirmation, { message: 'Tidak sama dengan kata sandi baru.', path: ['password_confirmation'] })}
        fields={[{ name: 'current_password', label: 'Kata sandi saat ini', type: 'password', autoComplete: 'current-password' }, { name: 'password', label: 'Kata sandi baru', type: 'password', autoComplete: 'new-password', half: true, hint: 'Minimal 10 karakter.' }, { name: 'password_confirmation', label: 'Ulangi', type: 'password', autoComplete: 'new-password', half: true }]}
        onSubmit={async (body) => { await write.mutateAsync({ method: 'PUT', path: 'auth/password', body }); void refreshPush(user.id); toast('Kata sandi diganti. Perangkat lain dikeluarkan.'); setRound(round + 1) }} /></div></Section>
      {asking && <Confirm title="Tangkapan belum terkirim" confirm="Tetap keluar" onClose={() => setAsking(false)} onConfirm={leave}>{waiting} tangkapan hanya ada di perangkat ini dan akan hilang bila Anda keluar sekarang.</Confirm>}
    </div>
  )
}
