<?php
require __DIR__ . '/includes/bootstrap.php'; require_can('suppliers.manage');
$id = (int)($_GET['id'] ?? 0); $edit = $id > 0; $s = $edit ? row("SELECT * FROM suppliers WHERE id=?", [$id]) : null;
if ($edit && !$s) { flash('Supplier tidak ditemukan.', 'err'); redirect('suppliers.php'); }
$allCats = rows("SELECT id,name FROM categories ORDER BY name"); $picked = $edit ? array_map('intval', array_column(supplier_cats($id), 'id')) : [];
$v = $s ?: ['name' => '', 'city' => '', 'address' => '', 'contact_person' => '', 'phone' => '', 'email' => '', 'notes' => '']; $errors = [];
if (is_post()) {
    csrf_check(); foreach (['name', 'city', 'address', 'contact_person', 'phone', 'email', 'notes'] as $k) $v[$k] = trim($_POST[$k] ?? '');
    if ($v['name'] === '') $errors['name'] = 'Nama perusahaan wajib diisi'; elseif (val("SELECT COUNT(*) FROM suppliers WHERE LOWER(name)=LOWER(?) AND id<>?", [$v['name'], $id])) $errors['name'] = 'Nama pemasok sudah terdaftar';
    if ($v['city'] === '') $errors['city'] = 'Kota wajib diisi'; if ($v['address'] === '') $errors['address'] = 'Alamat wajib diisi';
    if ($v['contact_person'] === '') $errors['contact_person'] = 'Kontak person wajib diisi';
    if ($v['phone'] === '') $errors['phone'] = 'Telepon wajib diisi'; elseif (!preg_match('/^[0-9+()\s-]{6,30}$/', $v['phone'])) $errors['phone'] = 'Format telepon tidak valid';
    $picked = array_values(array_unique(array_map('intval', $_POST['cats'] ?? []))); $picked = array_values(array_intersect($picked, array_map('intval', array_column($allCats, 'id'))));
    if (!$picked) $errors['cats'] = 'Pilih minimal satu kategori yang dipasok';
    elseif ($edit) { // kategori tidak boleh dilepas bila masih ada barang pemasok ini di kategori tersebut
        $used = rows("SELECT DISTINCT c.id,c.name FROM items i JOIN categories c ON c.id=i.category_id WHERE i.supplier_id=?", [$id]);
        foreach ($used as $u) if (!in_array((int)$u['id'], $picked, true)) { $errors['cats'] = 'Kategori ' . $u['name'] . ' tidak dapat dilepas karena masih ada barang dari pemasok ini'; break; }
    }
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Format email tidak valid';
    if (!$errors) {
        $a = [$v['name'], $v['city'], $v['contact_person'], $v['phone'], $v['email'] ?: null, $v['address'], $v['notes'] ?: null];
        if ($edit) q("UPDATE suppliers SET name=?,city=?,contact_person=?,phone=?,email=?,address=?,notes=? WHERE id=?", [...$a, $id]);
        else { $id = (int)val("INSERT INTO suppliers(name,city,contact_person,phone,email,address,notes,since) VALUES (?,?,?,?,?,?,?,CURRENT_DATE) RETURNING id", $a); }
        q("DELETE FROM supplier_categories WHERE supplier_id=?", [$id]);
        foreach ($picked as $cid) q("INSERT INTO supplier_categories(supplier_id,category_id) VALUES (?,?)", [$id, $cid]);
        flash('Supplier “' . e($v['name']) . '” berhasil disimpan'); redirect("supplier_view.php?id=$id");
    }
}
$f = fn($k, $label, $req = false, $extra = '') => '<div class="field' . (isset($errors[$k]) ? ' has-error' : '') . '"><label>' . $label . ($req ? '<span class="req">*</span>' : '') . '</label><input class="input" name="' . $k . '" value="' . e($v[$k]) . '" placeholder="Isi di sini">' . (field_error($errors[$k] ?? null) ?: $extra) . '</div>';
$items = $edit ? rows("SELECT sku,name FROM items WHERE supplier_id=? ORDER BY name", [$id]) : [];
$title = $edit ? 'Edit Supplier' : 'Tambah Supplier';
render_header(['title' => $title, 'active' => 'suppliers']); ?>
<form method="post" novalidate><?= csrf_field() ?>
<div class="page-head"><div><h1 class="page-title"><?= $title ?></h1><p class="page-sub"><?= $edit ? 'Perbarui informasi dan kontak pemasok.' : 'Tambahkan pemasok baru. Kolom bertanda <span class="req">*</span> wajib diisi.' ?></p></div>
  <div class="head-actions"><a class="btn btn-secondary" href="<?= url($edit ? "supplier_view.php?id=$id" : 'suppliers.php') ?>">Batal</a><button class="btn btn-primary"><?= ico('check') ?><?= $edit ? 'Simpan Perubahan' : 'Simpan Supplier' ?></button></div></div>
<?php if ($errors) echo alert('err', 'Supplier belum dapat disimpan', 'Periksa ' . count($errors) . ' kolom yang ditandai di bawah, lalu coba simpan kembali.'); ?>
<div class="form-main"><div class="stack">
  <div class="card"><div class="card-head">Informasi Perusahaan</div><div class="form-grid"><?= $f('name', 'Nama Perusahaan', true) . $f('city', 'Kota', true) ?>
    <div class="field span2<?= isset($errors['address']) ? ' has-error' : '' ?>"><label>Alamat Lengkap<span class="req">*</span></label><textarea class="textarea" name="address" placeholder="Tulis keterangan..."><?= e($v['address']) ?></textarea><?= field_error($errors['address'] ?? null) ?></div></div></div>
  <div class="card"><div class="card-head">Kategori yang Dipasok<span class="small muted" style="font-weight:400">Bisa lebih dari satu</span></div><div class="card-body<?= isset($errors['cats']) ? ' has-error' : '' ?>">
    <div class="pick-grid"><?php foreach ($allCats as $c): ?><label class="pick"><input type="checkbox" name="cats[]" value="<?= $c['id'] ?>" <?= in_array((int)$c['id'], $picked, true) ? 'checked' : '' ?>><?= e($c['name']) ?></label><?php endforeach; ?></div>
    <div style="margin-top:8px"><?= field_error($errors['cats'] ?? null) ?: '<span class="hint">Kategori ini menentukan pemasok yang muncul saat menambah barang</span>' ?></div></div></div>
  <div class="card"><div class="card-head">Kontak</div><div class="form-grid"><?= $f('contact_person', 'Kontak Person', true) . $f('phone', 'Telepon', true) ?><div class="span2"><?= $f('email', 'Email', false, '<span class="hint">Digunakan untuk pemberitahuan pemesanan ulang</span>') ?></div></div></div>
</div><div class="stack">
<?php if ($edit): ?><div class="card"><div class="card-head">Barang yang Dipasok</div><div class="card-body stack" style="gap:10px">
  <?php foreach ($items as $r): ?><div style="display:flex;justify-content:space-between"><span><?= e($r['name']) ?></span><span class="small muted"><?= e($r['sku']) ?></span></div><?php endforeach; ?>
  <?= alert('info', 'Barang tidak dapat diubah di sini', 'Tetapkan pemasok pada formulir Edit Barang.') ?></div></div>
<?php else: ?><div class="card"><div class="card-head">Catatan</div><div class="card-body field"><label>Catatan Internal</label><textarea class="textarea" name="notes" placeholder="Tulis keterangan..."><?= e($v['notes']) ?></textarea></div></div><?php endif; ?>
</div></div></form>
<?php render_footer();
