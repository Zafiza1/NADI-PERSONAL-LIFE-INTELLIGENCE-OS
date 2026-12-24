import { Trash2 } from 'lucide-react'
import { useState } from 'react'
import { z } from 'zod'
import { Form } from '../../components/Form'
import { Button, IconButton, Tag } from '../../components/ui'
import { request } from '../../lib/api'
import { day, localInput } from '../../lib/format'
import { deviceId, disablePush, enablePush, pushSupported, type PushDevice } from '../../lib/push'
import { useApiPage, useWrite } from '../../lib/query'
import { useUser } from '../../lib/session'
import { toast, toastError } from '../../stores/ui'

export function Notifications() {
  const user = useUser()
  const s = user.settings
  const q = useApiPage<PushDevice>('push/subscriptions')
  const write = useWrite()
  const [busy, setBusy] = useState(false)
  const key = q.data?.meta.public_key as string | null | undefined
  const devices = q.data?.data ?? []
  const here = devices.find((d) => d.id === deviceId(user.id))
  const run = async (action: () => Promise<unknown>, done: string) => {
    setBusy(true)
    try { await action(); toast(done) } catch (e) { toastError(e) } finally { setBusy(false); void q.refetch() }
  }

  if (q.isPending) return null
  if (q.isError) return <p className="text-muted">Status notifikasi tidak dapat dimuat. Coba lagi saat terhubung ke server.</p>
  if (!key) return <p className="text-muted">Belum dikonfigurasi di server. Buat kuncinya dengan <code className="break-all">php artisan nadi:push-keys</code>, lalu isi <code className="break-all">VAPID_PUBLIC_KEY</code> dan <code className="break-all">VAPID_PRIVATE_KEY</code>.</p>
  return (
    <>
      {!q.data?.meta.scheduler_running && <p role="alert" className="mb-4 text-warning">Penjadwal di server tidak berjalan, jadi pengingat tidak akan terkirim.</p>}
      {here ? (
        <div className="flex flex-wrap gap-2">
          <Button busy={busy} onClick={() => void run(() => request('POST', `push/subscriptions/${here.id}/test`), 'Notifikasi percobaan dikirim.')}>Kirim percobaan</Button>
          <Button variant="ghost" disabled={busy} onClick={() => void run(disablePush, 'Notifikasi dimatikan di perangkat ini.')}>Matikan di perangkat ini</Button>
        </div>
      ) : pushSupported() ? <Button variant="primary" busy={busy} onClick={() => void run(() => enablePush(user.id, key), 'Notifikasi aktif di perangkat ini.')}>Nyalakan di perangkat ini</Button>
        : <p className="text-muted">Browser ini belum bisa menerima notifikasi. Buka NADI lewat HTTPS. Di iPhone dan iPad, tambahkan NADI ke Layar Utama lebih dulu.</p>}
      {!!devices.length && <ul className="mt-5 divide-y divide-line border-y border-line">{devices.map((d) => (
        <li key={d.id} className="flex items-center justify-between gap-3 py-1"><span>{d.label} <Tag>{d === here ? 'perangkat ini' : `sejak ${day(localInput(d.created_at))}`}</Tag></span>
          {d !== here && <IconButton icon={Trash2} label={`Hentikan notifikasi ke ${d.label}`} onClick={() => write.mutate({ method: 'DELETE', path: `push/subscriptions/${d.id}` }, { onError: toastError })} />}</li>
      ))}</ul>}
      <div className="mt-6">
        <Form key={JSON.stringify(s)} submit="Simpan pengingat" values={{ ...s, event_lead_minutes: s.event_lead_minutes ?? '' }}
          schema={z.looseObject({ event_lead_minutes: z.number().int().min(1, 'Minimal 1 menit.').max(1440, 'Maksimal 1440 menit.').nullish() })}
          fields={[
            { name: 'reminder_time', label: 'Ringkasan harian pukul', type: 'time', half: true, hint: 'Kosongkan untuk mematikan.' },
            { name: 'event_lead_minutes', label: 'Sebelum acara (menit)', type: 'number', half: true, hint: 'Kosongkan untuk mematikan.' },
            { name: 'push_details', label: 'Tampilkan judul acara dan jumlah tugas di notifikasi', type: 'checkbox' },
          ]}
          onSubmit={async (body) => { await write.mutateAsync({ method: 'PATCH', path: 'settings', body }); toast('Pengingat disimpan.') }} />
      </div>
    </>
  )
}
