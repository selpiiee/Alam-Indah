-- Migrasi v2 — jalankan SEKALI pada database yang sudah berisi data (tidak menghapus data):
--   psql -U postgres -d alam_indah -f database/migration_002_branches_and_supplier_categories.sql
-- Aman dijalankan ulang (idempotent).
--
-- Isi:
--  1. Tabel cabang (branches): Kota Malang, Berau, Balikpapan
--  2. Pengguna, barang, dan transaksi kini punya cabang (data lama otomatis masuk "Kota Malang")
--  3. Supplier bisa memasok lebih dari satu kategori (supplier_categories),
--     terisi otomatis dari barang yang sudah ada

BEGIN;

CREATE TABLE IF NOT EXISTS branches (
    id         SERIAL PRIMARY KEY,
    name       VARCHAR(80) NOT NULL UNIQUE,
    city       VARCHAR(80) NOT NULL,
    address    TEXT,
    phone      VARCHAR(30),
    is_active  BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

INSERT INTO branches (id, name, city, address) VALUES
    (1, 'Kota Malang', 'Malang',     COALESCE((SELECT value FROM settings WHERE key = 'address'), 'Malang, Jawa Timur')),
    (2, 'Berau',       'Berau',      'Berau, Kalimantan Timur'),
    (3, 'Balikpapan',  'Balikpapan', 'Balikpapan, Kalimantan Timur')
ON CONFLICT (id) DO NOTHING;
SELECT setval('branches_id_seq', GREATEST((SELECT MAX(id) FROM branches), 3));

ALTER TABLE users              ADD COLUMN IF NOT EXISTS branch_id INT NOT NULL DEFAULT 1 REFERENCES branches(id);
ALTER TABLE items              ADD COLUMN IF NOT EXISTS branch_id INT NOT NULL DEFAULT 1 REFERENCES branches(id);
ALTER TABLE stock_transactions ADD COLUMN IF NOT EXISTS branch_id INT NOT NULL DEFAULT 1 REFERENCES branches(id);
CREATE INDEX IF NOT EXISTS idx_items_branch ON items(branch_id);
CREATE INDEX IF NOT EXISTS idx_txn_branch   ON stock_transactions(branch_id);

CREATE TABLE IF NOT EXISTS supplier_categories (
    supplier_id INT NOT NULL REFERENCES suppliers(id)  ON DELETE CASCADE,
    category_id INT NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
    PRIMARY KEY (supplier_id, category_id)
);
INSERT INTO supplier_categories (supplier_id, category_id)
    SELECT DISTINCT supplier_id, category_id FROM items
ON CONFLICT DO NOTHING;

-- Harga disembunyikan dulu (fokus inventory). Kolom tetap ada untuk pengembangan berikutnya.
ALTER TABLE items ALTER COLUMN price_per_ton SET DEFAULT 0;

COMMIT;
