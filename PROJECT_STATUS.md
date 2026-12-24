# Status

MVP lengkap dan berjalan. Diperbarui 24 Desember 2026.

## Selesai

Today dan tinjauan malam, Universal Capture, Planning (daftar, kalender, papan, linimasa), Projects/Goals/Milestones, notifikasi push, Finance, transaksi rutin, impor mutasi bank dari CSV, dan anggaran, tugas berulang, Memory dan keputusan, Growth, AI Companion dengan persetujuan, Life Impact, Life Timeline, hubungan antar catatan, bilah perintah, tema gelap dan terang, PWA dengan tangkapan dan perubahan tugas offline, ekspor dan hapus data, stack Docker.

## Pemeriksaan terakhir

| Pemeriksaan | Hasil |
|---|---|
| Tes API (PostgreSQL) | 101 lolos, 727 assertion |
| Tes frontend | 20 lolos |
| End-to-end Chromium | 19 langkah lolos, tanpa galat konsol (server lokal; stack Docker terakhir diuji sebelum impor mutasi ada) |
| Tampilan di 360, 820, dan 1360 px | Tidak ada layar yang meluber |
| TypeScript, Pint | Bersih; oxlint hanya memberi peringatan |
| `composer audit`, `npm audit` (produksi) | Tidak ada temuan |
| Cadangan dan pemulihan database | Berhasil |
| AI dengan `qwen2.5:3b` lewat Ollama | Menjawab dari data, membuat usulan, tidak bisa menghapus |

End-to-end memakai pengganti Ollama berskrip agar hasilnya tetap; model sungguhan diuji terpisah dengan tangan.

## Belum diuji

- Pengiriman notifikasi lewat Google, Apple, atau Mozilla sungguhan. Yang sudah diuji: enkripsi dibuka penerima independen, dan tampilan serta klik di Chromium
- Penyedia AI eksternal sungguhan (hanya dengan respons tiruan)
- Pemasangan di ponsel fisik, Safari, dan Firefox
- Server publik dengan HTTPS

## Batas yang diketahui

- Offline hanya untuk menangkap dan mengubah tugas yang sudah ada; membuat atau menghapus tugas dan mengubah catatan lain butuh koneksi
- Pengenalan aturan membaca satu catatan per tangkapan; "Baca dengan AI" bisa memecahnya, tetapi model kecil kadang melewatkan salah satunya
- Impor mutasi hanya untuk CSV, paling banyak 1.000 baris atau 1 MB sekali impor, dan transfer hanya antar rekening bermata uang sama
- Pencarian mencocokkan kata, belum makna atau imbuhan
- Lupa kata sandi dipulihkan dari server, bukan lewat email
- Tidak ada verifikasi dua langkah

## Berikutnya

1. Dipakai sehari-hari selama dua minggu; perbaiki yang paling mengganggu
