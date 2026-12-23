# Keamanan

- **Sesi** cookie `HttpOnly`, `SameSite=Lax`, terenkripsi, satu origin, dengan perlindungan CSRF. Tidak ada token di JavaScript.
- **Kata sandi** bcrypt, minimal 10 karakter. Mengganti kata sandi mengeluarkan perangkat lain. Login dibatasi 5 kali per menit per email dan IP.
- **Pendaftaran** tertutup setelah akun pertama, kecuali dibuka lewat konfigurasi.
- **Otorisasi** setiap id di URL dicari hanya di antara milik pengguna; milik orang lain dijawab 404. Foreign key ganda menjadi lapis kedua.
- **AI** lihat [AI_SYSTEM.md](AI_SYSTEM.md). Kunci API hanya di server dan tidak pernah dikirim ke browser. Badan galat penyedia tidak dicatat.
- **Header** CSP ketat, `nosniff`, larangan bingkai, tanpa cache pada API.
- **Notifikasi** mati sampai pengguna menyalakannya per perangkat. Isi pesan terenkripsi ujung ke ujung; layanan push (Google, Apple, Mozilla, Microsoft) hanya melihat waktu, ukuran, dan alamat perangkat. Server hanya mau mengirim ke alamat layanan itu, sehingga tidak bisa disuruh menghubungi alamat lain. Keluar dari akun atau mengganti kata sandi mencabut perangkat. Isi pesan bisa disamarkan untuk layar kunci.
- **Hak pengguna** ekspor JSON lengkap dan hapus akun permanen di Settings.
- **Jejak audit** login, perubahan pengaturan AI, perubahan dan penghapusan transaksi, persetujuan usulan.

## Yang perlu Anda ketahui

- Data di IndexedDB perangkat tidak dienkripsi NADI. Kunci perangkat Anda, dan keluar dari akun di perangkat bersama.
- Database tidak dienkripsi per kolom. Lindungi disk dan cadangan server.
- Belum ada verifikasi dua langkah.
- Gambar dalam Markdown dimuat dari alamat asalnya (`https`), sehingga pemilik alamat itu bisa melihat permintaannya.
