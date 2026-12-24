# Database

PostgreSQL 15 atau lebih baru (memakai `SET NULL (kolom)` dan `NULLS NOT DISTINCT`). Migrasi di `apps/api/database/migrations`, delapan berkas menurut domain.

- **Id** UUIDv7, terurut waktu.
- **Kepemilikan** setiap tabel pribadi punya `user_id`. Rujukan antar catatan memakai foreign key ganda `(user_id, x_id)`, sehingga PostgreSQL menolak hubungan ke data pengguna lain walaupun kode lupa memeriksa.
- **Uang** `bigint` satuan terkecil (`amount_minor`) dengan kode mata uang. IDR tanpa desimal; lihat `config/money.php`.
- **Saldo** tidak disimpan: saldo awal + pemasukan − pengeluaran ± transfer, dihitung saat dibaca.
- **Bentuk transaksi** dijaga `CHECK`: transfer wajib punya akun tujuan yang berbeda dan tanpa kategori.
- **Pencarian memori** kolom `tsvector` yang dibuat otomatis dengan indeks GIN. Konfigurasi `simple`, jadi tidak mengenali imbuhan Indonesia; pencarian awalan menutupi sebagian kebutuhan itu.
- **Versi** kolom `version` pada tugas dan memori untuk mendeteksi perubahan bersamaan.
- **Pengulangan** `tasks.recurs_from_id` unik, jadi satu tugas hanya punya satu penerus. Hari yang dimaksud disimpan terpisah agar "tiap tanggal 31" kembali ke 31 setelah Februari.
- **Impor** `financial_transactions.import_ref` (sidik jari baris mutasi) unik per pengguna, jadi baris yang sama tidak bisa tersimpan dua kali.
- **Penghapusan** permanen, kecuali transaksi yang ditandai terhapus untuk jejak audit. Menghapus akun menghapus semuanya.
- **Waktu** disimpan UTC; tanggal kalender disimpan sebagai `date`. Batas hari mengikuti zona waktu pengguna.

| Kelompok | Tabel |
|---|---|
| Identitas | users, user_settings, sessions, audit_logs, push_subscriptions, notification_log |
| Life Graph | life_nodes, life_relationships, life_events, life_areas |
| Perencanaan | goals, projects, project_milestones, tasks, calendar_events |
| Keuangan | financial_accounts, financial_categories, financial_transactions, recurring_transactions, budgets |
| Memori dan pertumbuhan | memories, memory_tags, memory_tag_relations, decisions, routines, habits, habit_logs, skills |
| Tangkapan dan kecerdasan | captures, ai_conversations, ai_messages, ai_action_proposals, simulation_scenarios, sync_operations |
