# API

Alamat dasar `/api/v1`. JSON, `snake_case`, autentikasi cookie sesi.

**Memulai dari klien.** `GET /sanctum/csrf-cookie`, lalu kirim cookie `XSRF-TOKEN` kembali sebagai header `X-XSRF-TOKEN` pada setiap penulisan. Origin harus terdaftar di `SANCTUM_STATEFUL_DOMAINS`.

**Jawaban.** `{"data": …, "meta": {…}}`. Daftar berhalaman menerima `page` dan `per_page` (maks. 100). Penghapusan menjawab 204.

**Galat.** `{"error": {"code", "message", "details"}}`. Kode: `UNAUTHENTICATED` 401, `FORBIDDEN` 403, `NOT_FOUND` 404 (juga untuk milik orang lain), `VERSION_CONFLICT` 409 (dengan `current`), `CONFLICT` 409, `IDEMPOTENCY_MISMATCH` 409, `VALIDATION_FAILED` 422, `RATE_LIMITED` 429, `AI_UNAVAILABLE` 503.

**Uang.** `amount_minor` bilangan bulat satuan terkecil; IDR 25000 berarti Rp25.000.

**Versi.** Kirim `version` saat mengubah tugas atau memori untuk mendeteksi perubahan bersamaan.

**Idempotensi.** `POST finance/transactions` menerima header `Idempotency-Key` (UUID). `POST sync` menerima `{"operations": [{"key", "type", "payload"}]}` dan menjawab `done`, `duplicate`, `failed`, atau `conflict` (dengan `current`) per operasi. Jenis `capture.create` memakai payload tangkapan; `task.update` memakai `{"id", "changes", "base", "changed_at"}`, dengan `base` berisi nilai lama setiap kolom di `changes`.

**Impor mutasi bank.** `POST finance/import/preview` menerima `{"account_id", "content", "columns"?}`; `content` adalah isi berkas CSV (maks. 1 MB) dan `columns` memetakan `date`, `description`, `amount`, `direction`, `debit`, `credit` ke nomor kolom bila tebakan server keliru. Tidak ada yang disimpan. Setiap baris berstatus `new`, `similar` (mirip transaksi yang sudah dicatat), atau `imported`. `POST finance/import` menerima isi yang sama ditambah `rows: [{"ref", "category_id"?, "transfer_account_id"?}]` (maks. 1.000 baris). Server membaca ulang berkasnya, jadi tanggal dan jumlah tidak diambil dari klien, dan `ref` yang sudah pernah masuk dilewati.

**Filter utama.** `tasks`: `scope` (open, overdue, today, upcoming), `status`, `priority`, `project_id`, `goal_id`, `due_from`, `due_to`, `q`, `sort`. `finance/transactions`: `type`, `account_id`, `category_id`, `from`, `to`, `q`, `sort`. `memories`: `q`, `type`, `tag`, `favorite`, `archived`. `timeline`: `from`, `to`, `type`.

Aturan setiap kolom ada di `*Request.php` modulnya.

## Endpoint

### account

- `DELETE account`
- `GET account/export`

### ai

- `GET ai/briefing`
- `POST ai/briefing`
- `POST ai/chat`
- `GET ai/conversations`
- `GET ai/conversations/{conversation}`
- `DELETE ai/conversations/{conversation}`
- `POST ai/conversations/{conversation}/messages`
- `GET ai/proposals`
- `POST ai/proposals/{proposal}/approve`
- `POST ai/proposals/{proposal}/reject`

### auth

- `POST auth/login`
- `POST auth/logout`
- `GET auth/me`
- `PATCH auth/me`
- `PUT auth/password`
- `POST auth/register`
- `GET auth/status`

### calendar

- `GET calendar`
- `POST calendar`
- `GET calendar/{event}`
- `PATCH calendar/{event}`
- `DELETE calendar/{event}`

### captures

- `GET captures`
- `POST captures`
- `GET captures/{capture}`
- `DELETE captures/{capture}`
- `POST captures/{capture}/dismiss`
- `POST captures/{capture}/interpret`

### dashboard

- `GET dashboard`
- `GET dashboard/review`

### finance

- `GET finance/recurring`
- `POST finance/recurring`
- `PATCH finance/recurring/{recurring}`
- `DELETE finance/recurring/{recurring}`
- `POST finance/recurring/{recurring}/record` mencatat jatuh tempo `due_date`; 409 bila sudah diproses
- `POST finance/recurring/{recurring}/skip`
- `POST finance/import/preview`
- `POST finance/import`
- `GET finance/accounts`
- `POST finance/accounts`
- `PATCH finance/accounts/{account}`
- `DELETE finance/accounts/{account}`
- `GET finance/budgets`
- `POST finance/budgets`
- `DELETE finance/budgets/{budget}`
- `GET finance/categories`
- `POST finance/categories`
- `DELETE finance/categories/{category}`
- `GET finance/summary`
- `GET finance/transactions`
- `POST finance/transactions`
- `GET finance/transactions/{transaction}`
- `PATCH finance/transactions/{transaction}`
- `DELETE finance/transactions/{transaction}`

### goals

- `GET goals`
- `POST goals`
- `GET goals/{goal}`
- `PATCH goals/{goal}`
- `DELETE goals/{goal}`

### habits

- `GET habits`
- `POST habits`
- `PATCH habits/{habit}`
- `DELETE habits/{habit}`
- `PUT habits/{habit}/log`

### intelligence

- `GET intelligence/impact`
- `GET intelligence/scenarios`
- `DELETE intelligence/scenarios/{scenario}`
- `POST intelligence/simulate`

### life-areas

- `GET life-areas`

### memories

- `GET memories`
- `POST memories`
- `GET memories/{memory}`
- `PATCH memories/{memory}`
- `DELETE memories/{memory}`

### milestones

- `PATCH milestones/{milestone}`
- `DELETE milestones/{milestone}`

### nodes

- `GET nodes/{node}/context`

### projects

- `GET projects`
- `POST projects`
- `GET projects/{project}`
- `PATCH projects/{project}`
- `DELETE projects/{project}`
- `POST projects/{project}/milestones`

### relationships

- `POST relationships`
- `DELETE relationships/{relationship}`

### routines

- `GET routines`
- `POST routines`
- `PATCH routines/{routine}`
- `DELETE routines/{routine}`

### search

- `GET search`

### settings

- `GET settings`
- `PATCH settings`

### skills

- `GET skills`
- `POST skills`
- `PATCH skills/{skill}`
- `DELETE skills/{skill}`

### sync

- `POST sync`

### tags

- `GET tags`

### tasks

- `GET tasks`
- `POST tasks`
- `GET tasks/{task}`
- `PATCH tasks/{task}`
- `DELETE tasks/{task}`

### push

- `GET push/subscriptions` perangkat, kunci publik, dan status penjadwal
- `POST push/subscriptions`
- `DELETE push/subscriptions/{subscription}`
- `POST push/subscriptions/{subscription}/test`

### timeline

- `GET timeline`

