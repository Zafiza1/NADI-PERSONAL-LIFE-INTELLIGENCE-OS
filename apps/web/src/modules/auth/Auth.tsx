import { useState } from 'react'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, Load } from '../../components/ui'
import { useApi, useWrite } from '../../lib/query'
import { useAuthActions, useUser } from '../../lib/session'
import { prefs, zones } from '../../lib/format'
import { toast } from '../../stores/ui'

export const Mark = ({ size = 28 }: { size?: number }) => <svg width={size} height={size} viewBox="0 0 64 64" aria-hidden><path d="M4 36h15l6-19 11 36 7-23 4 6h13" fill="none" stroke="var(--cyan)" strokeWidth="5.5" strokeLinecap="round" strokeLinejoin="round" /></svg>

const need = (message: string) => z.string({ error: message })

export function Login() {
  const status = useApi<{ registration_open: boolean }>('auth/status')
  const { enter } = useAuthActions()
  const [register, setRegister] = useState<boolean | null>(null)
  return (
    <main className="mx-auto flex min-h-full max-w-sm flex-col justify-center px-5 py-10">
      <div className="mb-8"><p className="flex items-center gap-2 text-3xl font-semibold tracking-tight"><Mark size={38} />NADI</p><p className="mt-2 text-muted">Personal Life Intelligence OS</p></div>
      <Load q={status}>{({ registration_open }) => {
        const signUp = register ?? false
        return signUp && registration_open ? (
          <><h1 className="mb-5 text-xl font-semibold">Buat akun</h1><Form key="r" submit="Buat akun" schema={z.looseObject({ name: need('Nama wajib diisi.'), email: need('Email wajib diisi.'), password: need('Kata sandi wajib diisi.').min(10, 'Minimal 10 karakter.'), password_confirmation: z.string().nullish() }).refine((v) => v.password === v.password_confirmation, { message: 'Tidak sama.', path: ['password_confirmation'] })}
            fields={[{ name: 'name', label: 'Nama', autoComplete: 'name' }, { name: 'email', label: 'Email', type: 'email', autoComplete: 'email' }, { name: 'password', label: 'Kata sandi', type: 'password', autoComplete: 'new-password', hint: 'Minimal 10 karakter.' }, { name: 'password_confirmation', label: 'Ulangi kata sandi', type: 'password', autoComplete: 'new-password' }]} onSubmit={(v) => enter('auth/register', v)} footer={<Button variant="ghost" className="mr-auto" onClick={() => setRegister(false)}>Sudah punya akun</Button>} /></>
        ) : (
          <><h1 className="mb-5 text-xl font-semibold">Masuk</h1><Form key="l" submit="Masuk" schema={z.looseObject({ email: need('Email wajib diisi.'), password: need('Kata sandi wajib diisi.') })} fields={[{ name: 'email', label: 'Email', type: 'email', autoComplete: 'email' }, { name: 'password', label: 'Kata sandi', type: 'password', autoComplete: 'current-password' }]} onSubmit={(v) => enter('auth/login', v)} footer={registration_open && <Button variant="ghost" className="mr-auto" onClick={() => setRegister(true)}>Buat akun</Button>} /></>
        )
      }}</Load>
    </main>
  )
}

/** Four answers that make the first day useful. Everything except the clock can be skipped. */
export function Onboarding() {
  const user = useUser()
  const write = useWrite()
  const detected = Intl.DateTimeFormat().resolvedOptions().timeZone
  const known = zones().some((z) => z.value === detected)
  // Finished steps are remembered, so a retry after an error does not create them twice.
  const [done] = useState(() => new Set<string>())
  const once = async (step: string, run: () => Promise<unknown>) => { if (!done.has(step)) { await run(); done.add(step) } }
  return (
    <main className="mx-auto min-h-full max-w-lg px-5 py-12">
      <Mark size={38} /><h1 className="mt-4 text-2xl font-semibold tracking-tight">Selamat datang, {user.name.split(' ')[0]}</h1><p className="mt-2 mb-7 text-muted">Beberapa hal agar NADI langsung berguna. Semuanya bisa diubah nanti.</p>
      <Form submit="Mulai" values={{ timezone: known ? detected : user.settings.timezone, hours: user.settings.daily_capacity_minutes / 60 }}
        schema={z.looseObject({ hours: z.number({ error: 'Isi jam kerja harian.' }).min(0.5, 'Minimal setengah jam.').max(24, 'Maksimal 24 jam.') })}
        fields={[{ name: 'timezone', label: 'Zona waktu', type: 'select', options: zones() }, { name: 'hours', label: 'Jam produktif per hari', type: 'number', hint: 'Dipakai untuk memberi tahu saat jadwal terlalu padat.' }, { name: 'account', label: 'Tempat uang utama', placeholder: 'Dompet atau nama bank', half: true }, { name: 'balance', label: 'Saldo sekarang', type: 'money', half: true, currency: () => prefs.currency }, { name: 'goal', label: 'Satu tujuan yang ingin dicapai', placeholder: 'Dana darurat tiga bulan' }]}
        onSubmit={async (v) => {
          if (v.account) await once('account', () => write.mutateAsync({ method: 'POST', path: 'finance/accounts', body: { name: v.account, type: 'cash', opening_balance_minor: v.balance ?? 0 } }))
          if (v.goal) await once('goal', () => write.mutateAsync({ method: 'POST', path: 'goals', body: { name: v.goal } }))
          await write.mutateAsync({ method: 'PATCH', path: 'settings', body: { timezone: v.timezone, daily_capacity_minutes: Math.round(v.hours * 60), onboarded: true } })
          toast('NADI siap dipakai.')
        }} />
    </main>
  )
}
