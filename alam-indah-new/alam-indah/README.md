# Alam Indah — Inventory Management System

HTML · CSS · JavaScript · PHP (PDO) · PostgreSQL. Built from the 50 Figma screens. Icons: [Phosphor](https://phosphoricons.com) (bundled locally in `assets/vendor/phosphor`).

## Setup on Laragon

1. **Copy** this folder to `C:\laragon\www\alam-indah`.
2. **PostgreSQL**: start it from Laragon. Enable the PHP extensions `pdo_pgsql` and `pgsql`
   (Laragon → Menu → PHP → Extensions), then restart Laragon.
3. **Create the database** (pgAdmin or `psql`):
   ```
   psql -U postgres -c "CREATE DATABASE alam_indah;"
   psql -U postgres -d alam_indah -f database/schema.sql
   psql -U postgres -d alam_indah -f database/seed.sql
   ```
4. **Edit `config/config.php`** with your PostgreSQL user/password.
5. Open `http://alam-indah.test` (Laragon auto virtual host) or `http://localhost/alam-indah`.

### Upgrade dari versi sebelumnya (database sudah berisi data)
**Jangan** jalankan `schema.sql` lagi (itu menghapus data). Cukup:
1. Timpa semua file project dengan versi baru, **kecuali `config/config.php`** (password database Anda).
2. Jalankan migrasi sekali (aman diulang, data lama tidak hilang):
   ```
   psql -U postgres -d alam_indah -f database/migration_002_branches_and_supplier_categories.sql
   ```
   Hasilnya: semua barang, transaksi, dan pengguna lama masuk ke cabang **Kota Malang**; kategori yang dipasok tiap supplier terisi otomatis dari barang yang sudah ada.

### Demo accounts (password for all: `password123`)
| Role | Email |
|---|---|
| Super Admin | rina@alamindah.co.id |
| Admin | budi@alamindah.co.id |
| Staff | siti@alamindah.co.id |

## Cabang (Kota Malang, Berau, Balikpapan)
- Barang, stok, transaksi, riwayat, dan laporan dicatat **per cabang**. Kategori dan supplier dipakai bersama.
- **Super Admin** berpindah cabang lewat menu di kiri atas (nama perusahaan/cabang). **Admin & Staff terkunci** pada *Cabang Kerja* yang diatur di data pengguna.
- Cabang baru dibuat di *Pengaturan Gudang*.

## Perubahan v2
- **SKU otomatis**: pilih kategori dulu, SKU terbentuk dari kode kategori (mis. Andesit → `BA-AND-010`). Awalan `BA-` diatur di `SKU_PREFIX` (`includes/bootstrap.php`).
- **Supplier memasok banyak kategori**; daftar pemasok di *Tambah Barang* menyesuaikan kategori yang dipilih.
- **Harga disembunyikan** (fokus inventory): tidak ada harga/nilai rupiah di tampilan, tab Valuasi dihapus. Kolom `price_per_ton` tetap ada di database untuk nanti.
- "Saldo" diganti **Qty** (detail barang, Riwayat Stok) dan **Stok Akhir** (laporan Pergerakan).
- Dropdown filter dan form memakai komponen bergaya sendiri (bukan daftar bawaan browser).
- Kolom search kiri khusus **nama barang**, dengan saran otomatis.

## Roles & permissions
Defined in one place: `PERMS` in `includes/bootstrap.php`. Enforced **server-side** on every page (`require_can()`); the UI also hides controls the role cannot use.

| Role | Can do |
|---|---|
| **Super Admin** | Everything: delete data, categories & suppliers, users, warehouse settings, all transactions and reports |
| **Admin** | **Add and edit stock items**, and record Barang Masuk / Barang Keluar. Can view everything else. No delete, no users/settings |
| **Staff** | Spectator: view-only on all data pages and reports. No create/edit/delete, no transaction forms |

Assumption to confirm: Admin may record Barang Masuk/Keluar (they change stock). To restrict Admin to item records only, remove `'txn.create'` from the `admin` list.

## Screen → route map (Figma → page)
| Figma screens | Route |
|---|---|
| Sign in | `login.php` |
| Overview | `overview.php` |
| Data Barang: list, delete confirm, saved toast, empty, error, loading | `items.php` (`?state=loading` / `?state=error` preview the states) |
| Data Barang: add (+ validation errors) / edit / detail | `item_form.php` / `item_form.php?id=` / `item_view.php?id=` |
| Kategori: list, add/edit modal (+ duplicate error), "cannot delete" modal, detail | `categories.php`, `category_view.php?id=` |
| Supplier: list, detail, add, edit | `suppliers.php`, `supplier_view.php`, `supplier_form.php` |
| Barang Masuk: step 1 (+ errors), review, confirm modal, success | `incoming.php` |
| Barang Keluar: step 1 (+ over-stock error), review, confirm modal, success | `outgoing.php` |
| Riwayat Stok: list, detail drawer + audit trail, empty search | `history.php` |
| Stok Menipis: list, all-safe empty state | `low_stock.php` |
| Laporan: 5 tabs + date-range picker | `reports.php?tab=summary\|in\|out\|move\|low` |
| Pengguna: list, add, edit (+ role permission preview) | `users.php`, `user_form.php` |

Pages not in the reviewed Figma frames (built in the same style): `warehouse.php` (Pengaturan Gudang), `profile.php` (Pengaturan / change password).

## Notes
- Stock changes only happen through transactions (`stock_transactions` + `stock_transaction_items`) inside a DB transaction with row locks; every change keeps before/after balances and an audit trail.
- Reference numbers follow the design: `IN-2610-019`, `OUT-2610-024`, `ADJ-2610-004` (prefix-YYMM-sequence).
- Report/dashboard default window = 7 days ending at the **latest transaction date** (the seed data is dated 13–19 Oct 2026). Pick another range with the date picker.
- "Export" = CSV download on list pages/reports. "Export PDF" / "Cetak" use the browser print dialog (print stylesheet included).
- `assets/img/logo.svg` is a **placeholder**. Export the real logo from Figma and overwrite it.
- Fonts (Inter, Geist) load from Google Fonts with system fallbacks, so the app still works offline.
