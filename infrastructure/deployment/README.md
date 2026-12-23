# Deployment

## Server publik

NADI hanya membuka port di `127.0.0.1:8080`. Pasang proxy TLS di depannya, misalnya Caddy:

```
nadi.contoh.id {
    reverse_proxy 127.0.0.1:8080
}
```

Di `.env`:

```
APP_URL=https://nadi.contoh.id
NADI_DOMAIN=nadi.contoh.id
SESSION_SECURE_COOKIE=true
```

HTTPS wajib: pemasangan PWA dan mode offline tidak berjalan lewat HTTP kecuali di `localhost`.

Isi `TRUSTED_PROXIES` hanya bila pembatasan login harus melihat alamat IP asli. nginx di container `web` meneruskan alamat asal dari jaringan Docker, jadi nilainya adalah alamat gateway jaringan itu (`docker network inspect nadi_default`).

## Memperbarui

```bash
git pull && docker compose up -d --build
```

Migrasi berjalan saat container `api` menyala. Cadangkan dulu.

## Cadangan

```bash
docker compose exec -T db pg_dump -U nadi -Fc nadi > nadi-$(date +%F).dump
```

Memulihkan ke instalasi kosong:

```bash
docker compose exec -T db pg_restore -U nadi -d nadi --clean --if-exists < nadi-2026-01-01.dump
```

Simpan juga `APP_KEY`. Tanpanya sesi tidak bisa dibaca dan semua orang harus masuk ulang; catatan Anda sendiri tidak terpengaruh.

## Lupa kata sandi

NADI tidak mengirim email. Dari server:

```bash
docker compose exec api php artisan nadi:reset-password email@anda
```

## Memeriksa

`docker compose ps` dan `docker compose logs -f api`. Log tidak memuat isi catatan atau jawaban AI.
