# Pengembangan

| Perintah | Di | Guna |
|---|---|---|
| `php artisan test` | apps/api | Tes API pada database `nadi_test` |
| `./vendor/bin/pint` | apps/api | Format kode |
| `npm test` | apps/web | Tes komponen dan offline |
| `npm run typecheck`, `npm run lint` | apps/web | Tipe dan lint |
| `npm run build` | apps/web | Build produksi dan service worker |

## End-to-end

`apps/web/e2e/critical.mjs` menjalankan alur kritis di Chromium terhadap API sungguhan. Ia mendaftarkan pengguna pertama, jadi **butuh database kosong**, dan memakai port 11434 untuk pengganti Ollama yang berskrip.

1. Buat database kosong, lalu jalankan API dengan `DB_DATABASE` mengarah ke sana.
2. `npm run build && npx vite preview`
3. Pasang Playwright di luar proyek (`npm i -g playwright && npx playwright install chromium`), lalu `NODE_PATH=$(npm root -g) node e2e/critical.mjs`. Tambahkan `NADI_SHOTS=folder` untuk tangkapan layar, dan `NADI_TIMEOUT=20000` bila komputer sedang sibuk.

Langkah notifikasi dilewati bila server tidak punya kunci VAPID. Di Windows, bila muncul "Unable to create the key", arahkan `OPENSSL_CONF` ke sebuah `openssl.cnf`, misalnya milik Git: `C:/Program Files/Git/mingw64/etc/ssl/openssl.cnf`. Pengingat saat pengembangan: `php artisan schedule:work`.

## Menambah sesuatu

- **Jenis catatan baru:** turunkan `OwnedModel`, pakai trait `IsLifeNode` bila perlu muncul di pencarian dan hubungan, tulis aturan di `*Request::fields()`, dan tambahkan ke `OwnershipTest`.
- **Alat AI:** tambahkan definisi dan cabang di `ToolRegistry`. Alat tulis harus berakhiran `_proposal` dan mengembalikan draf; tes memeriksa penamaannya.
- **Operasi offline:** tambahkan jenis di `SyncController` dan `outbox.ts`.

Commit mengikuti Conventional Commits.
