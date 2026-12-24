# Arsitektur

Monolit modular: satu API Laravel, satu PostgreSQL, satu PWA React. Browser hanya bicara ke satu origin; nginx (atau proxy Vite saat pengembangan) meneruskan `/api` dan `/sanctum`.

## Backend

Setiap folder di `apps/api/app/Modules` memiliki model, request (validasi), service (aturan), dan controller (HTTP) sendiri. Controller tipis; aturan ada di service karena dipakai oleh tiga jalur yang sama: formulir, usulan yang disetujui, dan sinkronisasi.

- `Identity` akun, sesi, pengaturan, ekspor, hapus akun
- `LifeGraph` registri `life_nodes`, hubungan antar catatan, pencarian global
- `Timeline` mendengarkan `LifeEventOccurred` dan menyimpan kejadian
- `Projects` (tujuan, proyek, milestone), `Tasks`, `Planning` (kalender), `Finance`, `Memory`, `Growth`
- `Capture` teks mentah → pengenalan berbasis aturan → usulan
- `Intelligence` dashboard, rekomendasi, percakapan, persetujuan usulan
- `Simulation` bentrokan, beban kerja, skenario
- `Synchronization` idempotensi dan antrean offline

**Kejadian.** Service mengirim `LifeEventOccurred` di dalam transaksi yang sama dengan perubahannya. Bila perubahan batal, kejadiannya ikut batal.

**Life Graph.** Catatan utama berbagi id dengan barisnya di `life_nodes`. Karena itu hubungan bebas dan linimasa memakai foreign key sungguhan, dan menghapus catatan ikut membersihkan keduanya. Hubungan struktural (tugas → proyek → tujuan) dibaca dari kolomnya sendiri, tidak digandakan.

**Pengingat.** `nadi:remind` berjalan tiap menit (container `scheduler`). Dua jenis pesan saja: satu ringkasan harian dan acara yang akan mulai. Kunci di `notification_log` diklaim sebelum mengirim, sehingga pesan tidak terkirim dua kali, dan dilepas lagi bila pengiriman gagal sementara. Ringkasan yang terlewat lebih dari tiga jam tidak dikirim.

## Frontend

- `lib/query.ts` membaca lewat `useApi(path)`, menulis lewat `useWrite()`. Setiap penulisan menyegarkan semua yang tampak, karena satu transaksi menggeser saldo, anggaran, tujuan, dan dashboard sekaligus.
- `components/Form.tsx` satu mesin formulir: validasi Zod, input uang bilangan bulat, dan galat server di kolomnya.
- Zustand hanya untuk keadaan tampilan dan antrean offline. Data server milik TanStack Query.

## Offline

| Lapisan | Isi |
|---|---|
| Service worker | Kerangka aplikasi saja, tanpa data pribadi |
| IndexedDB `cache` | Data terakhir yang dibuka, maksimal 7 hari, dihapus saat keluar |
| IndexedDB `outbox` | Tangkapan dan perubahan tugas yang belum terkirim, per pengguna |

Semua tangkapan melewati outbox, juga saat online, dengan UUID yang dibuat di perangkat. Server mengunci dan mencatat kunci itu, sehingga jawaban yang hilang di jalan aman diulang. Pengiriman berjalan saat aplikasi dibuka, kembali online, kembali terlihat, dan tiap menit.

Perubahan tugas langsung ke server bila terjangkau, dan masuk outbox bila tidak. Layar menampilkan salinan server ditambah perubahan yang menunggu. Setiap perubahan membawa nilai asal kolomnya, dan server memutuskan per kolom:

- Kolom belum berubah di server, atau nilainya sudah sama: diterapkan.
- Kolom yang sama berubah menjadi nilai lain: tidak ada yang ditimpa, pengguna memilih di Capture Inbox.

Waktu selesai memakai waktu di perangkat, dibatasi sampai waktu server.

**Batas:** offline, hanya tangkapan baru dan perubahan tugas yang sudah ada. Membuat dan menghapus tugas, juga catatan lain, butuh koneksi. Layar yang belum pernah dibuka di perangkat itu tidak punya data offline.
