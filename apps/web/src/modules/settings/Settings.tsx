import { Download } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { useLocation } from 'react-router'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, Dialog, PageHeader, Tag } from '../../components/ui'
import { request } from '../../lib/api'
import { prefs, zones } from '../../lib/format'
import { useApiPage, useWrite } from '../../lib/query'
import { applyTheme, useAuthActions, useUser } from '../../lib/session'
import { toast, toastError } from '../../stores/ui'
import { Notifications } from './Notifications'
import type { Settings as S } from '../../types'

const Block = ({ title, id, children, note }: { title: string; id?: string; note?: string; children: ReactNode }) => (
  <section id={id} className="grid gap-x-12 gap-y-4 border-t border-line py-8 md:grid-cols-[15rem_minmax(0,1fr)]"><div><h2 className="font-semibold">{title}</h2>{note && <p className="mt-1 text-sm text-muted">{note}</p>}</div><div className="max-w-xl">{children}</div></section>
)


export default function Settings() {
  const { settings: s } = useUser()
  const { hash } = useLocation()
  const write = useWrite()
  const auth = useAuthActions()
  const [consent, setConsent] = useState(false)
  const [deleting, setDeleting] = useState(false)
  const providers = useApiPage<never>('settings').data?.meta.ai_providers as Record<string, { name: string; model: string; configured: boolean }> | undefined
  useEffect(() => { document.getElementById(hash.slice(1))?.scrollIntoView() }, [hash])
  const save = (body: Partial<S>) => write.mutate({ method: 'PATCH', path: 'settings', body }, { onError: toastError, onSuccess: () => toast('Pengaturan disimpan.') })
  const choose = (p: S['ai_provider']) => p === 'external' && !s.ai_external_consent ? setConsent(true) : save(p === 'external' ? { ai_provider: p } : { ai_provider: p, ai_external_consent: false })

  const choices = [
    { value: 'off', title: 'Tanpa AI', text: 'Semua fitur lain tetap berjalan, termasuk pengenalan tangkapan berbasis aturan.' },
    { value: 'ollama', title: 'Ollama, model lokal', text: 'Data tetap di server Anda.' },
    { value: 'external', title: 'Penyedia eksternal', text: 'Pertanyaan dan data terkait dikirim keluar ke layanan pihak ketiga.' },
  ] as const

  return (
    <>
      <PageHeader title="Settings" />
      <Block title="Tampilan"><div role="group" aria-label="Tema" className="flex flex-wrap gap-2">{([['dark', 'Gelap'], ['light', 'Terang'], ['system', 'Ikuti perangkat']] as const).map(([v, l]) => <Button key={v} aria-pressed={s.theme === v} variant={s.theme === v ? 'primary' : 'outline'} onClick={() => { applyTheme(v); save({ theme: v }) }}>{l}</Button>)}</div></Block>
      <Block title="Wilayah dan kapasitas" note="Zona waktu menentukan kapan hari Anda berganti. Kapasitas dipakai Life Impact.">
        <Form key={JSON.stringify(s)} submit="Simpan" values={s} schema={z.looseObject({ daily_capacity_minutes: z.number({ error: 'Kapasitas wajib diisi.' }).min(30, 'Minimal 30 menit.').max(1440, 'Maksimal 1440 menit.') })}
          fields={[{ name: 'timezone', label: 'Zona waktu', type: 'select', options: zones() }, { name: 'locale', label: 'Format angka dan tanggal', type: 'select', half: true, options: [{ value: 'id-ID', label: 'Indonesia (Rp25.000)' }, { value: 'en-US', label: 'Inggris (IDR 25,000)' }] }, { name: 'currency', label: 'Mata uang utama', type: 'select', half: true, options: Object.keys(prefs.exponents).map((c) => ({ value: c, label: c })) }, { name: 'daily_capacity_minutes', label: 'Kapasitas kerja harian (menit)', type: 'number', half: true }]}
          onSubmit={async (body) => { await write.mutateAsync({ method: 'PATCH', path: 'settings', body }); toast('Pengaturan disimpan.') }} />
      </Block>
      <Block id="notifications" title="Notifikasi" note="Satu ringkasan harian dan pengingat sebelum acara. Pesan terenkripsi, lewat layanan push milik pembuat browser."><Notifications /></Block>
      <Block id="ai" title="AI dan berbagi data" note="AI hanya membaca data Anda dan membuat usulan. Kunci API disimpan di server, tidak pernah di aplikasi ini.">
        <div role="radiogroup" aria-label="Penyedia AI" className="divide-y divide-line border-y border-line">{choices.map((c) => {
          const p = providers?.[c.value]
          return <label key={c.value} className="flex cursor-pointer gap-3 py-3"><input type="radio" name="ai" className="mt-1 size-5 accent-(--accent)" checked={s.ai_provider === c.value} disabled={write.isPending} onChange={() => choose(c.value)} /><span><span className="font-medium">{c.title}</span><span className="block text-muted">{c.text}</span>{p && <Tag tone={p.configured ? 'success' : 'warning'}>{p.configured ? `Model ${p.model}` : 'Belum dikonfigurasi di server'}</Tag>}</span></label>
        })}</div>
      </Block>
      <Block title="Data Anda" note="Ekspor berisi semua catatan Anda dalam satu berkas JSON.">
        <div className="flex flex-wrap gap-2"><Button icon={Download} onClick={() => void download()}>Unduh data saya</Button><Button variant="danger" onClick={() => setDeleting(true)}>Hapus akun dan semua data</Button></div>
      </Block>
      {consent && <Dialog title="Kirim data ke penyedia eksternal?" onClose={() => setConsent(false)}>
        <p className="mb-3">Setiap kali Anda memakai AI, NADI akan mengirim ke layanan ini:</p>
        <ul className="mb-4 list-disc space-y-1 pl-5"><li>Nama dan pertanyaan Anda</li><li>Ringkasan hari: tugas, jadwal, proyek, kebiasaan, angka keuangan</li><li>Isi memori yang cocok dengan pertanyaan</li><li>Teks tangkapan yang Anda minta dibaca AI</li></ul>
        <p className="mb-5 text-muted">Anda bisa menghentikannya kapan saja dengan memilih pilihan lain. Data yang sudah terkirim tunduk pada kebijakan penyedia itu.</p>
        <div className="flex justify-end gap-2"><Button onClick={() => setConsent(false)}>Batal</Button><Button variant="primary" onClick={() => { save({ ai_provider: 'external', ai_external_consent: true }); setConsent(false) }}>Saya setuju</Button></div>
      </Dialog>}
      {deleting && <Dialog title="Hapus akun dan semua data" onClose={() => setDeleting(false)}>
        <p className="mb-4 text-muted">Semua catatan, transaksi, dan percakapan dihapus permanen dari server dan perangkat ini. Unduh data Anda dulu bila masih diperlukan.</p>
        <Form submit="Hapus permanen" fields={[{ name: 'password', label: 'Kata sandi', type: 'password', autoComplete: 'current-password' }]} onSubmit={async (body) => { await request('DELETE', 'account', body); await auth.wipe() }} />
      </Dialog>}
    </>
  )
}

async function download() {
  try {
    const res = await fetch('/api/v1/account/export', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    if (!res.ok) throw new Error('Ekspor gagal. Coba lagi.')
    const url = URL.createObjectURL(await res.blob())
    Object.assign(document.createElement('a'), { href: url, download: `nadi-export-${new Date().toISOString().slice(0, 10)}.json` }).click()
    setTimeout(() => URL.revokeObjectURL(url), 10_000)
  } catch (e) { toastError(e) }
}
