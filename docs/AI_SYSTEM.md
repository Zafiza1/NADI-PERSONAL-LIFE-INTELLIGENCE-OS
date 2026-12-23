# Sistem AI

AI bersifat opsional. Pengenalan tangkapan, pengarahan harian, rekomendasi, dan Life Impact punya versi berbasis aturan yang selalu berjalan.

```
pertanyaan → AiGateway (penyedia + persetujuan) → model
                 ↑                                  ↓ meminta alat
          konteks milik pengguna  ←  ToolRegistry (daftar tertutup)
                                                    ↓ *_proposal
                                    usulan → pengguna menyetujui → service biasa
```

**Penyedia.** `OllamaProvider` dan `ExternalProvider` (format OpenAI-compatible) di balik `AiProvider`. Penyedia baru cukup mengimplementasikan antarmuka itu.

**Alat.**

| Alat | Sifat |
|---|---|
| `get_period_review`, `list_tasks`, `search_memories`, `get_financial_summary`, `get_project_progress` | Baca, dibatasi ke pengguna yang masuk |
| `create_task_proposal`, `create_transaction_proposal` | Membuat draf, tidak menulis catatan |

Ringkasan hari ini tidak perlu alat: selalu ada di konteks. Tidak ada alat untuk mengubah, menghapus, menyetujui, atau menjalankan SQL. Nama lain dijawab "tidak tersedia". Pengguna ditentukan aplikasi, bukan argumen model. Satu jawaban maksimal empat putaran.

**Penjaga.**

- Keluaran model diperiksa kolom demi kolom sebelum menjadi usulan, lalu divalidasi lagi dengan aturan formulir saat disetujui.
- Jumlah uang harus tertulis dalam teks pengguna. Bila tidak, jumlah itu dibuang dan ditanyakan.
- Klaim palsu seperti "sudah disimpan" dibuang atau diberi catatan koreksi oleh aplikasi (`Companion::honest`).
- Isi catatan ditandai sebagai data dalam prompt. Bila model tetap tertipu oleh instruksi di dalam catatan, akibat terburuknya adalah usulan aneh yang bisa ditolak.
- Setiap jawaban menyebut catatan yang diambil untuknya.

**Yang dikirim** saat bertanya: nama, pertanyaan, 12 pesan terakhir, ringkasan hari (tugas, jadwal, proyek, kebiasaan, angka keuangan), memori yang cocok, dan hasil alat. Pada penyedia eksternal semua ini keluar dari server, karena itu perlu persetujuan.

**Batas.** Jawaban tampil sekaligus setelah selesai, tidak mengalir. Diuji dengan `qwen2.5:3b` tanpa GPU: 7–16 detik per jawaban, fakta umumnya benar, kalimatnya kadang kaku. Mutu bergantung pada model; model kecil bisa salah memilih alat atau salah menyimpulkan.
