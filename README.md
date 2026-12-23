# NADI — Personal Life Intelligence OS

Satu aplikasi web pribadi untuk rencana, uang, ingatan, dan pertumbuhan. Bisa dipasang di Android dan desktop (PWA), terbuka saat offline, dan berjalan penuh tanpa AI. Bila AI diaktifkan, ia hanya membaca dan mengusulkan; Anda yang menyetujui.

## Menjalankan dengan Docker

1. Salin konfigurasi: `cp .env.example .env`
2. Isi dua rahasia di `.env`:

   ```bash
   echo "APP_KEY=base64:$(openssl rand -base64 32)"
   echo "DB_PASSWORD=$(openssl rand -hex 24)"
   ```

3. Jalankan:

   ```bash
   docker compose up -d --build
   ```

4. Buka <http://localhost:8080> dan buat akun. Pendaftaran tertutup otomatis setelah akun pertama.

Migrasi database berjalan sendiri saat container API menyala. Untuk server publik, HTTPS, dan cadangan data, baca [panduan deployment](infrastructure/deployment/README.md).

## Menjalankan untuk pengembangan

Butuh PHP 8.3 (pdo_pgsql), Composer, Node 22, dan PostgreSQL 15 atau lebih baru.

```bash
createuser nadi --createdb --pwprompt && createdb -O nadi nadi && createdb -O nadi nadi_test
```

```bash
cd apps/api && composer install && cp .env.example .env && php artisan key:generate && php artisan migrate && PHP_CLI_SERVER_WORKERS=4 php artisan serve --no-reload
```

Di terminal kedua:

```bash
cd apps/web && npm install && npm run dev
```

Buka <http://localhost:5173>. Isi `DB_PASSWORD` di `apps/api/.env` sesuai kata sandi yang Anda buat.

## Mengaktifkan AI

**Lokal (Ollama).** Data tidak keluar dari server Anda.

```bash
docker compose --profile ai up -d
```

```bash
docker compose exec ollama ollama pull qwen2.5:3b
```

Lalu pilih Ollama di Settings. Model harus mendukung *tool calling*; model yang lebih besar menjawab lebih baik tetapi butuh memori lebih banyak. Ganti lewat `OLLAMA_MODEL`.

**Eksternal.** Isi `AI_EXTERNAL_URL`, `AI_EXTERNAL_MODEL`, dan `AI_EXTERNAL_KEY` (format OpenAI-compatible) di server. NADI baru mengirim data setelah Anda menyetujuinya di Settings.

## Mengaktifkan notifikasi

Buat sepasang kunci, lalu salin dua baris `VAPID_...` terakhir ke `.env`:

```bash
docker compose run --rm --no-deps api php artisan nadi:push-keys
```

```bash
docker compose up -d
```

Buka Settings → Notifikasi dan nyalakan di setiap perangkat. Selain di `localhost`, browser mewajibkan HTTPS. Di iPhone dan iPad (iOS 16.4 ke atas), tambahkan NADI ke Layar Utama lebih dulu.

## Variabel lingkungan

| Variabel | Guna |
|---|---|
| `APP_KEY` | Enkripsi sesi. Wajib, rahasia |
| `DB_PASSWORD` | Kata sandi PostgreSQL. Wajib, rahasia |
| `APP_URL`, `NADI_DOMAIN` | Alamat aplikasi; `NADI_DOMAIN` harus sama dengan host di browser |
| `SESSION_SECURE_COOKIE` | `true` di balik HTTPS |
| `TRUSTED_PROXIES` | Alamat proxy TLS di depan NADI |
| `NADI_ALLOW_REGISTRATION` | `true` untuk mengizinkan akun kedua dan seterusnya |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | Notifikasi. Kunci privat rahasia; bila pasangannya diganti, setiap perangkat harus mendaftar ulang |
| `OLLAMA_URL`, `OLLAMA_MODEL`, `AI_TIMEOUT` | AI lokal |
| `AI_EXTERNAL_URL`, `AI_EXTERNAL_MODEL`, `AI_EXTERNAL_KEY` | AI eksternal |

Dalam pengembangan, padanan `NADI_DOMAIN` adalah `SANCTUM_STATEFUL_DOMAINS` di `apps/api/.env`.

## Isi repositori

```
apps/api                Laravel: app/Modules/* (domain), app/AI (gateway, alat, prompt), app/Shared
apps/web                React PWA: src/modules/* (layar), src/lib (API, offline), src/components
infrastructure          Dockerfile, nginx, panduan deployment
docs                    Dokumentasi teknis
```

[PRD](docs/PRD.md) · [Arsitektur](docs/ARCHITECTURE.md) · [Database](docs/DATABASE.md) · [API](docs/API.md) · [AI](docs/AI_SYSTEM.md) · [Keamanan](docs/SECURITY.md) · [Pengembangan](docs/DEVELOPMENT.md) · [Keputusan](DECISIONS.md) · [Status](PROJECT_STATUS.md)
