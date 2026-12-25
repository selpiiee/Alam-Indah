<?php
require __DIR__ . '/includes/bootstrap.php'; require_login();
$id = (int)($_GET['id'] ?? 0); $edit = $id > 0;
require_can($edit ? 'items.edit' : 'items.create');
if (isset($_GET['next_sku'])) { header('Content-Type: application/json'); echo json_encode(['sku' => next_sku((int)$_GET['next_sku'])]); exit; } // dipakai JS saat kategori dipilih

$it = $edit ? row("SELECT * FROM items WHERE id=? AND branch_id=?", [$id, bid()]) : null;
if ($edit && !$it) { flash('Barang tidak ditemukan di cabang ini.', 'err'); redirect('items.php'); }
$cats = rows("SELECT id,name,code FROM categories ORDER BY name");
$sups = rows("SELECT s.id, s.name, COALESCE(STRING_AGG(sc.category_id::text, ',' ORDER BY sc.category_id), '') cats FROM suppliers s LEFT JOIN supplier_categories sc ON sc.supplier_id=s.id GROUP BY s.id ORDER BY s.name");
$errors = [];
$v = $it ? ['sku' => $it['sku'], 'name' => $it['name'], 'category_id' => $it['category_id'], 'unit' => $it['unit'], 'description' => $it['description'],
    'supplier_id' => $it['supplier_id'], 'stock' => qty($it['stock']), 'min_stock' => qty($it['min_stock'])]
    : ['sku' => '', 'name' => '', 'category_id' => (int)($_GET['cat'] ?? 0) ?: '', 'unit' => 'Ton', 'description' => '', 'supplier_id' => (int)($_GET['sup'] ?? 0) ?: '', 'stock' => '0', 'min_stock' => ''];

if (is_post()) {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = trim($_POST[$k] ?? ($k === 'stock' && $edit ? $v['stock'] : ($k === 'sku' ? $v['sku'] : '')));
    $catId = (int)$v['category_id']; $supId = (int)$v['supplier_id'];
    if ($v['name'] === '') $errors['name'] = 'Nama barang wajib diisi';
    if (!val("SELECT COUNT(*) FROM categories WHERE id=?", [$catId])) $errors['category_id'] = 'Pilih kategori barang';
    if (!val("SELECT COUNT(*) FROM suppliers WHERE id=?", [$supId])) $errors['supplier_id'] = 'Pilih pemasok';
    elseif ($catId && val("SELECT COUNT(*) FROM supplier_categories WHERE supplier_id=?", [$supId]) && !val("SELECT COUNT(*) FROM supplier_categories WHERE supplier_id=? AND category_id=?", [$supId, $catId]))
        $errors['supplier_id'] = 'Pemasok ini tidak memasok kategori tersebut';
    if (mb_strlen($v['description']) > 250) $errors['description'] = 'Maksimal 250 karakter';
    $min = parse_num($v['min_stock']); if ($min === null) $errors['min_stock'] = 'Batas minimum stok wajib diisi'; elseif ($min < 0) $errors['min_stock'] = 'Minimum stok tidak boleh negatif';
    $stock = $edit ? (float)$it['stock'] : parse_num($v['stock']);
    if (!$edit) { if ($stock === null) $errors['stock'] = 'Stok awal wajib diisi'; elseif ($stock < 0) $errors['stock'] = 'Stok awal tidak boleh negatif'; }
    if (!$errors) {
        $pdo = db(); $pdo->beginTransaction();
        try {
            if ($edit) {
                q("UPDATE items SET name=?,category_id=?,supplier_id=?,unit=?,min_stock=?,description=?,updated_by=?,updated_at=NOW() WHERE id=? AND branch_id=?",
                  [$v['name'], $catId, $supId, $v['unit'], $min, $v['description'] ?: null, user()['id'], $id, bid()]);
            } else {
                q("SELECT pg_advisory_xact_lock(7001)");               // cegah SKU kembar bila dua orang menyimpan bersamaan
                $sku = next_sku($catId);
                $nid = (int)val("INSERT INTO items(sku,name,category_id,supplier_id,branch_id,unit,stock,min_stock,description,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?) RETURNING id",
                  [$sku, $v['name'], $catId, $supId, bid(), $v['unit'], $stock, $min, $v['description'] ?: null, user()['id'], user()['id']]);
                if ($stock > 0) { // stok awal otomatis tercatat di Riwayat Stok
                    $tid = (int)val("INSERT INTO stock_transactions(reference,type,branch_id,reason,note,trans_date,created_by) VALUES (?,'adjust',?,'Stok awal','Stok awal barang baru',CURRENT_DATE,?) RETURNING id", [next_reference('adjust', date('Y-m-d')), bid(), user()['id']]);
                    q("INSERT INTO stock_transaction_items(transaction_id,item_id,qty_change,balance_before,balance_after) VALUES (?,?,?,0,?)", [$tid, $nid, $stock, $stock]);
                    audit($tid, 'Stok awal dicatat', $v['name'] . ': 0 → ' . qty($stock) . ' Ton');
                }
            }
            $pdo->commit(); flash('Barang “' . e($v['name']) . '” berhasil disimpan'); redirect($edit ? "item_view.php?id=$id" : 'items.php');
        } catch (PDOException $ex) { $pdo->rollBack(); $errors['_'] = 'Database menolak data: ' . $ex->getMessage(); }
    }
}
// SKU yang ditampilkan: barang lama → SKU-nya; barang baru → pratinjau dari kategori terpilih
$skuShow = $edit ? $it['sku'] : ((int)$v['category_id'] ? (next_sku((int)$v['category_id']) ?? '') : '');
$fe = fn($k) => $errors[$k] ?? null; $cls = fn($k) => isset($errors[$k]) ? ' has-error' : '';
$title = $edit ? 'Edit Barang' : 'Tambah Barang';
render_header(['title' => $title, 'active' => 'items']); ?>
<form method="post" novalidate id="f"><?= csrf_field() ?>
<div class="page-head"><div><h1 class="page-title"><?= $title ?></h1><p class="page-sub"><?= $edit ? 'Perbarui informasi barang. Perubahan stok dilakukan melalui transaksi.' : 'Pilih kategori lebih dulu, SKU terisi otomatis. Kolom bertanda <span class="req">*</span> wajib diisi.' ?></p></div>
  <div class="head-actions"><a class="btn btn-secondary" href="<?= url($edit ? "item_view.php?id=$id" : 'items.php') ?>">Batal</a><button class="btn btn-primary"><?= ico('check') ?><?= $edit ? 'Simpan Perubahan' : 'Simpan Barang' ?></button></div></div>
<?php if ($errors): ?><?= alert('err', 'Barang belum dapat disimpan', isset($errors['_']) ? e($errors['_']) : 'Periksa ' . count($errors) . ' kolom yang ditandai di bawah, lalu coba simpan kembali.') ?><?php endif; ?>
<div class="form-main">
  <div class="stack">
    <div class="card"><div class="card-head">Informasi Barang</div><div class="form-grid">
      <div class="field<?= $cls('category_id') ?>"><label for="category_id">Kategori<span class="req">*</span></label><select class="select" id="category_id" name="category_id"><option value="">Pilih kategori</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (string)$v['category_id'] === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e(trim($c['code'])) ?>)</option><?php endforeach; ?></select><?= field_error($fe('category_id')) ?></div>
      <div class="field"><label for="sku">SKU / Kode Barang</label><input class="input sku-ro" id="sku" value="<?= e($skuShow) ?>" placeholder="Pilih kategori dulu" readonly <?= $edit ? 'data-lock="1"' : '' ?>><span class="hint"><?= $edit ? 'SKU tidak berubah walau kategori diganti' : 'Dibuat otomatis dari kode kategori' ?></span></div>
      <div class="field<?= $cls('name') ?>"><label for="name">Nama Barang<span class="req">*</span></label><input class="input" id="name" name="name" value="<?= e($v['name']) ?>" placeholder="Isi di sini"><?= field_error($fe('name')) ?></div>
      <div class="field"><label for="unit">Satuan<span class="req">*</span></label><select class="select" id="unit" name="unit"><?php foreach (['Ton', 'Kg', 'm³'] as $u): ?><option <?= $v['unit'] === $u ? 'selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select></div>
      <div class="field span2<?= $cls('description') ?>"><label for="description">Deskripsi</label><textarea class="textarea" id="description" name="description" maxlength="260" placeholder="Tulis keterangan..."><?= e($v['description']) ?></textarea><?= field_error($fe('description')) ?: '<span class="hint">Opsional. Maksimal 250 karakter.</span>' ?></div>
    </div></div>
    <div class="card"><div class="card-head">Pemasok</div><div class="form-grid">
      <div class="field span2<?= $cls('supplier_id') ?>"><label for="supplier_id">Pemasok<span class="req">*</span></label><select class="select" id="supplier_id" name="supplier_id"><option value="">Pilih pemasok</option><?php foreach ($sups as $s): ?><option value="<?= $s['id'] ?>" data-cats="<?= e($s['cats']) ?>" <?= (string)$v['supplier_id'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><?= field_error($fe('supplier_id')) ?: '<span class="hint">Daftar pemasok menyesuaikan kategori yang dipilih</span>' ?></div>
    </div></div>
  </div>
  <div class="stack">
    <div class="card"><div class="card-head"><?= $edit ? 'Stok' : 'Stok Awal' ?></div><div class="form-grid" style="grid-template-columns:1fr">
      <div class="field<?= $cls('stock') ?>"><label for="stock"><?= $edit ? 'Stok saat ini' : 'Stok Awal' ?><?= $edit ? '' : '<span class="req">*</span>' ?></label><div class="suffix"><input class="input" id="stock" name="stock" value="<?= e($v['stock']) ?>" placeholder="Isi di sini" <?= $edit ? 'disabled' : '' ?>><em>Ton</em></div><?= field_error($fe('stock')) ?: ($edit ? '<span class="hint">Ubah stok lewat Barang Masuk / Barang Keluar</span>' : '') ?></div>
      <div class="field<?= $cls('min_stock') ?>"><label for="min_stock">Batas Minimum Stok<span class="req">*</span></label><div class="suffix"><input class="input" id="min_stock" name="min_stock" value="<?= e($v['min_stock']) ?>" placeholder="Isi di sini"><em>Ton</em></div><?= field_error($fe('min_stock')) ?: '<span class="hint">Peringatan muncul saat stok di bawah angka ini</span>' ?></div>
    </div></div>
    <?= alert('info', $edit ? 'Stok dikunci pada formulir ini' : 'Stok awal tercatat otomatis', 'Setiap perubahan jumlah stok tercatat pada Riwayat Stok beserta nomor referensi dan pengguna.') ?>
  </div>
</div></form>
<script>
(() => {
  const cat = document.getElementById('category_id'), sku = document.getElementById('sku'), sup = document.getElementById('supplier_id');
  // pemasok hanya yang memasok kategori terpilih (pemasok tanpa kategori tetap tampil)
  const filter = () => {
    const c = cat.value;
    [...sup.options].forEach((o) => { if (!o.value) return; const cs = o.dataset.cats ? o.dataset.cats.split(',') : []; const ok = !c || !cs.length || cs.includes(c); o.hidden = !ok; o.disabled = !ok; });
    if (sup.selectedOptions[0]?.disabled) sup.value = '';
    sup._ddSync?.();
  };
  const gen = async () => {
    if (sku.dataset.lock) return; if (!cat.value) { sku.value = ''; return; }
    try { const d = await (await fetch('item_form.php?next_sku=' + encodeURIComponent(cat.value), { credentials: 'same-origin' })).json(); sku.value = d.sku || ''; } catch (e) {}
  };
  cat.addEventListener('change', () => { filter(); gen(); }); filter();
})();
</script>
<?php render_footer();
