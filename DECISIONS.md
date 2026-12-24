# Keputusan

| # | Keputusan | Alasan |
|---|---|---|
| 1 | Cookie sesi satu origin, bukan token | Tidak ada rahasia di JavaScript; PWA dan API memang satu alamat |
| 2 | Uang sebagai bilangan bulat, saldo dihitung dari transaksi | Tidak ada pembulatan, tidak ada saldo yang bisa melenceng |
| 3 | `life_nodes` berbagi id dengan catatan | Hubungan bebas tetap punya foreign key sungguhan |
| 4 | Foreign key ganda dengan `user_id` | Kebocoran antar pengguna dicegah database, bukan hanya kode |
| 5 | Tangkapan dikenali aturan dulu, AI atas permintaan | Cepat, gratis, bisa diuji, berjalan tanpa AI |
| 6 | Persetujuan lewat service yang sama dengan formulir | Satu tempat aturan; AI tidak punya jalur khusus |
| 7 | Offline hanya untuk tangkapan | Kebutuhan nyata saat tanpa sinyal, tanpa kerumitan menggabungkan perubahan |
| 8 | Konflik versi pada tugas dan memori saja | Keduanya paling sering diubah dari dua perangkat |
| 9 | Panggilan AI sinkron, tanpa worker antrean | Satu pengguna; satu proses lebih sedikit untuk dirawat |
| 10 | Teks antarmuka Indonesia, nama modul Inggris | Mengikuti spesifikasi navigasi |
| 11 | Setiap penulisan menyegarkan semua data yang tampak | Satu catatan memengaruhi banyak layar; benar lebih penting daripada hemat permintaan |
| 12 | Pencarian teks penuh PostgreSQL, tanpa vektor | Cukup untuk MVP; semantik ada di luar cakupan |
| 13 | Transaksi rutin dikonfirmasi, tidak dicatat otomatis | Tagihan berubah dan bisa telat; saldo harus sesuai kenyataan. Tidak perlu penjadwal |
| 14 | Aturan pengulangan berpindah ke tugas berikutnya saat tugas selesai | Hanya satu tugas terbuka per rangkaian; membatalkan penyelesaian cukup menarik satu tugas |
