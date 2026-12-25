<?php
require __DIR__ . '/includes/bootstrap.php'; require_can('warehouse.manage');
$cur = branch(); $errors = []; $addErr = [];
$set = []; foreach (rows("SELECT key,value FROM settings") as $r) $set[$r['key']] = $r['value'];
$v = ['name' => $cur['name'], 'city' => $cur['city'], 'address' => (string)$cur['address'], 'phone' => (string)$cur['phone'], 'company' => $set['company'] ?? 'Alam Indah', 'default_min_stock' => $set['default_min_stock'] ?? '25'];
$new = ['name' => '', 'city' => '', 'address' => ''];

if (is_post()) {
    csrf_check();
    if (($_POST['do'] ?? '') === 'add') {                       // tambah cabang baru
        foreach ($new as $k => $_) $new[$k] = trim($_POST[$k] ?? '');
        if ($new['name'] === '') $addErr['name'] = 'Nama cabang wajib diisi'; elseif (val("SELECT COUNT(*) FROM branches WHERE LOWER(name)=LOWER(?)", [$new['name']])) $addErr['name'] = 'Nama cabang sudah ada';
        if ($new['city'] === '') $addErr['city'] = 'Kota wajib diisi';
        if (!$addErr) { $nid = (int)val("INSERT INTO branches(name,city,address) VALUES (?,?,?) RETURNING id", [$new['name'], $new['city'], $new['address'] ?: null]); $_SESSION['branch_id'] = $nid; flash('Cabang “' . e($new['name']) . '” ditambahkan. Anda sekarang berada di cabang ini.'); redirect('warehouse.php'); }
    } else {                                                    // simpan pengaturan cabang aktif
        foreach ($v as $k => $_) $v[$k] = trim($_POST[$k] ?? '');
        if ($v['name'] === '') $errors['name'] = 'Nama cabang wajib diisi'; elseif (val("SELECT COUNT(*) FROM branches WHERE LOWER(name)=LOWER(?) AND id<>?", [$v['name'], $cur['id']])) $errors['name'] = 'Nama cabang sudah ada';
        if ($v['city'] === '') $errors['city'] = 'Kota wajib diisi';
        if ($v['company'] === '') $errors['company'] = 'Nama perusahaan wajib diisi';
        $m = parse_num($v['default_min_stock']); if ($m === null || $m < 0) $errors['default_min_stock'] = 'Masukkan angka 0 atau lebih';
        if (!$errors) {
            q("UPDATE branches SET name=?, city=?, address=?, phone=? WHERE id=?", [$v['name'], $v['city'], $v['address'] ?: null, $v['phone'] ?: null, $cur['id']]);
            foreach (['company', 'default_min_stock'] as $k) q("INSERT INTO settings(key,value) VALUES (?,?) ON CONFLICT (key) DO UPDATE SET value=EXCLUDED.value", [$k, $v[$k]]);
            flash('Pengaturan cabang berhasil disimpan'); redirect('warehouse.php');
        }
    }
}
$stats = rows("SELECT b.id,b.name,b.city,(SELECT COUNT(*) FROM items i WHERE i.branch_id=b.id) n_items,(SELECT COUNT(*) FROM users u WHERE u.branch_id=b.id AND u.is_active) n_users FROM branches b WHERE b.is_active ORDER BY b.id");
$f = fn($k, $label, $val, $err) => '<div class="field' . (isset($err[$k]) ? ' has-error' : '') . '"><label>' . $label . '</label><input class="input" name="' . $k . '" value="' . e($val) . '">' . field_error($err[$k] ?? null) . '</div>';
render_header(['title' => 'Pengaturan Gudang', 'active' => 'warehouse']); ?>
<form method="post" novalidate><?= csrf_field() ?>
<div class="page-head"><div><h1 class="page-title">Pengaturan Gudang</h1><p class="page-sub">Cabang aktif: <b style="color:var(--heading)"><?= e($cur['name']) ?></b>. Ganti cabang lewat menu kiri atas.</p></div>
  <div class="head-actions"><button class="btn btn-primary"><?= ico('check') ?>Simpan Perubahan</button></div></div>
<?php if ($errors) echo alert('err', 'Pengaturan belum dapat disimpan', 'Periksa kolom yang ditandai di bawah.'); ?>
<div class="stack" style="max-width:720px">
  <div class="card"><div class="card-head">Cabang Ini</div><div class="form-grid">
    <?= $f('name', 'Nama Cabang', $v['name'], $errors) . $f('city', 'Kota', $v['city'], $errors) ?>
    <div class="span2"><?= $f('address', 'Alamat', $v['address'], $errors) ?></div><div class="span2"><?= $f('phone', 'Telepon', $v['phone'], $errors) ?></div></div></div>
  <div class="card"><div class="card-head">Umum (semua cabang)</div><div class="form-grid">
    <?= $f('company', 'Nama Perusahaan', $v['company'], $errors) . $f('default_min_stock', 'Batas Minimum Stok Default (Ton)', $v['default_min_stock'], $errors) ?></div></div>
</div></form>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(340px,1fr));align-items:start;max-width:1000px">
  <div class="card"><div class="card-head">Semua Cabang</div><div class="table-wrap"><table class="t compact" style="min-width:0"><thead><tr><th>Cabang</th><th class="r">Barang</th><th class="r">Pengguna</th></tr></thead><tbody>
    <?php foreach ($stats as $b): ?><tr><td><b style="font-weight:510"><?= e($b['name']) ?></b> <?= (int)$b['id'] === bid() ? '<span class="badge b-info">Aktif</span>' : '' ?><div class="small muted" style="font-weight:400"><?= e($b['city']) ?></div></td><td class="r"><?= $b['n_items'] ?></td><td class="r"><?= $b['n_users'] ?></td></tr><?php endforeach; ?></tbody></table></div><div style="height:8px"></div></div>
  <form method="post" novalidate class="card"><?= csrf_field() ?><input type="hidden" name="do" value="add"><div class="card-head">Tambah Cabang</div><div class="form-grid" style="grid-template-columns:1fr">
    <?= $f('name', 'Nama Cabang', $new['name'], $addErr) . $f('city', 'Kota', $new['city'], $addErr) . $f('address', 'Alamat', $new['address'], []) ?>
    <div><button class="btn btn-secondary"><?= ico('plus') ?>Tambah Cabang</button></div></div></form>
</div>
<?php render_footer();
