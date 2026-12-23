# Status

MVP lengkap dan berjalan. Diperbarui 23 Desember 2026.

## Selesai

Today dan tinjauan malam, Universal Capture, Planning (daftar, kalender, papan, linimasa), Projects/Goals/Milestones, Finance, transaksi rutin, dan anggaran, tugas berulang, Memory dan keputusan, Growth, AI Companion dengan persetujuan, Life Impact, Life Timeline, hubungan antar catatan, bilah perintah, tema gelap dan terang, PWA dengan tangkapan offline, ekspor dan hapus data, stack Docker.

## Pemeriksaan terakhir

| Pemeriksaan | Hasil |
|---|---|
| Tes API (PostgreSQL) | 77 lolos, 591 assertion |
| Tes frontend | 13 lolos |
| End-to-end Chromium | 16 langkah lolos, tanpa galat konsol |
| Stack Docker lengkap | 15 langkah lolos pada versi sebelum fitur berulang |
| Tampilan di 360, 820, dan 1360 px | Tidak ada layar yang meluber |
| TypeScript, Pint | Bersih; oxlint hanya memberi peringatan |
| `composer audit`, `npm audit` (produksi) | Tidak ada temuan |
| Cadangan dan pemulihan database | Berhasil |
| AI dengan `qwen2.5:3b` lewat Ollama | Menjawab dari data, membuat usulan, tidak bisa menghapus |

End-to-end memakai pengganti Ollama berskrip agar hasilnya tetap; model sungguhan diuji terpisah dengan tangan.

## Belum diuji

- Penyedia AI eksternal sungguhan (hanya dengan respons tiruan)
- Pemasangan di ponsel fisik, Safari, dan Firefox
- Server publik dengan HTTPS

## Batas yang diketahui

- Offline hanya untuk menangkap; mengubah catatan butuh koneksi
- Pengenalan aturan membaca satu catatan per tangkapan; "Baca dengan AI" bisa memecahnya, tetapi model kecil kadang melewatkan salah satunya
- Pencarian mencocokkan kata, belum makna atau imbuhan
- Lupa kata sandi dipulihkan dari server, bukan lewat email
- Tidak ada verifikasi dua langkah dan notifikasi push

## Berikutnya

1. Dipakai sehari-hari selama dua minggu; perbaiki yang paling mengganggu
2. Pengingat lewat notifikasi push
3. Mengubah tugas saat offline
4. Impor mutasi bank dari CSV
