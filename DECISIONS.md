# Keputusan

| # | Keputusan | Alasan |
|---|---|---|
| 1 | Cookie sesi satu origin, bukan token | Tidak ada rahasia di JavaScript; PWA dan API memang satu alamat |
| 2 | Uang sebagai bilangan bulat, saldo dihitung dari transaksi | Tidak ada pembulatan, tidak ada saldo yang bisa melenceng |
| 3 | `life_nodes` berbagi id dengan catatan | Hubungan bebas tetap punya foreign key sungguhan |
| 4 | Foreign key ganda dengan `user_id` | Kebocoran antar pengguna dicegah database, bukan hanya kode |
| 5 | Tangkapan dikenali aturan dulu, AI atas permintaan | Cepat, gratis, bisa diuji, berjalan tanpa AI |
| 6 | Persetujuan lewat service yang sama dengan formulir | Satu tempat aturan; AI tidak punya jalur khusus |
| 7 | Offline untuk tangkapan dan perubahan tugas saja | Kebutuhan nyata saat tanpa sinyal; catatan lain jarang diubah tanpa koneksi |
| 8 | Konflik versi pada tugas dan memori saja | Keduanya paling sering diubah dari dua perangkat |
| 9 | Panggilan AI sinkron, tanpa worker antrean | Satu pengguna; satu proses lebih sedikit untuk dirawat |
| 10 | Teks antarmuka Indonesia, nama modul Inggris | Mengikuti spesifikasi navigasi |
| 11 | Setiap penulisan menyegarkan semua data yang tampak | Satu catatan memengaruhi banyak layar; benar lebih penting daripada hemat permintaan |
| 12 | Pencarian teks penuh PostgreSQL, tanpa vektor | Cukup untuk MVP; semantik ada di luar cakupan |
| 13 | Tugas berikutnya dibuat saat yang sekarang selesai, bukan oleh penjadwal | Tidak ada tumpukan tugas terlewat dan tidak ada proses tambahan |
| 14 | Hanya dua jenis notifikasi: ringkasan harian dan sebelum acara | Pengingat per tugas cepat diabaikan; tugas di NADI bertanggal, bukan berjam |
| 15 | Konflik offline dinilai per kolom terhadap nilai asal, bukan per versi | Perubahan di kolom berbeda bergabung sendiri; pengguna hanya ditanya bila benar-benar bertabrakan |
| 16 | Baris mutasi dikenali dari sidik jari isinya (rekening, tanggal, arah, jumlah, keterangan, urutan kembar) | Bank tidak memberi nomor unik di CSV; berkas yang tumpang tindih tetap aman diimpor. Impor tidak menambah Life Timeline agar tidak membanjirinya |
