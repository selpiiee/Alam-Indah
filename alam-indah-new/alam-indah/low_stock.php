<?php
require __DIR__ . '/includes/bootstrap.php'; require_login();
$st = $_GET['status'] ?? 'all'; $qq = trim($_GET['q'] ?? ''); $cat = (int)($_GET['cat'] ?? 0); $sup = (int)($_GET['sup'] ?? 0); $o = $_GET['o'] ?? 'sev'; $page = max(1, (int)($_GET['page'] ?? 1));
$w = ['i.branch_id=?', 'i.stock < i.min_stock']; $p = [bid()];
if ($qq !== '') { $w[] = '(i.name ILIKE ? OR i.sku ILIKE ?)'; array_push($p, "%$qq%", "%$qq%"); } if ($cat) { $w[] = 'i.category_id=?'; $p[] = $cat; } if ($sup) { $w[] = 'i.supplier_id=?'; $p[] = $sup; }
$base = "FROM items i JOIN suppliers s ON s.id=i.supplier_id WHERE " . implode(' AND ', $w);
$k = row("SELECT COUNT(*) n, COUNT(*) FILTER (WHERE i.stock<=0) h, COUNT(*) FILTER (WHERE i.stock>0) m, COALESCE(SUM(i.min_stock-i.stock),0) d $base", $p);
$cw = $st === 'habis' ? ' AND i.stock<=0' : ($st === 'menipis' ? ' AND i.stock>0' : '');
$ob = ['sev' => 'i.stock/NULLIF(i.min_stock,0) ASC', 'short' => '(i.min_stock-i.stock) DESC', 'name' => 'i.name ASC'][$o] ?? 'i.stock/NULLIF(i.min_stock,0) ASC';
$total = (int)val("SELECT COUNT(*) $base$cw", $p); $data = rows("SELECT i.*, s.name sup $base$cw ORDER BY $ob, i.name LIMIT 10 OFFSET " . (($page - 1) * 10), $p);
if (($_GET['export'] ?? '') === 'csv') csv_download('stok-menipis.csv', ['SKU', 'Barang', 'Stok', 'Minimum', 'Kekurangan', 'Pemasok'], array_map(fn($r) => [$r['sku'], $r['name'], $r['stock'], $r['min_stock'], $r['stock'] - $r['min_stock'], $r['sup']], rows("SELECT i.*, s.name sup $base$cw ORDER BY $ob", $p)));
$cats = rows("SELECT id,name FROM categories ORDER BY name"); $sups = rows("SELECT id,name FROM suppliers ORDER BY name");
$qs = fn(array $x) => '?' . http_build_query(array_filter(array_merge($_GET, $x, ['page' => null]), fn($v) => $v !== null && $v !== ''));
$tab = fn($key, $l, $n) => '<a class="tab' . ($st === $key ? ' on' : '') . '" href="' . e($qs(['status' => $key === 'all' ? null : $key])) . '">' . $l . ' (' . $n . ')</a>';
$m = fn($label, $val, $unit, $cls = '', $icon = '') => '<div class="card metric"><div class="card-head">' . $label . $icon . '</div><div class="m-val"><div class="m-row ' . $cls . '">' . $val . '<small>' . $unit . '</small></div></div></div>';
render_header(['title' => 'Stok Menipis', 'active' => 'lowstock', 'export' => $qs(['export' => 'csv'])]); ?>
<div class="page-head"><div><h1 class="page-title">Stok Menipis</h1><p class="page-sub"><?= $k['n'] ? 'Barang di bawah batas minimum dan barang yang sudah habis' : 'Semua barang berada di atas batas minimum stok' ?></p></div>
  <div class="head-actions"><a class="btn btn-secondary" href="<?= e($qs(['export' => 'csv'])) ?>"><?= ico('export') ?>Export</a><?php if (can('txn.create')): ?><a class="btn btn-primary" href="<?= url('incoming.php') ?>"><?= ico('plus-circle') ?>Catat Barang Masuk</a><?php endif; ?></div></div>
<div class="grid g4"><?= $m('Perlu Perhatian', $k['n'], 'barang', $k['n'] ? 'err' : '', $k['n'] ? ico('warning', true, 'neg') : '') . $m('Stok Menipis', $k['m'], 'barang', $k['m'] ? 'warn' : '', $k['m'] ? ico('warning', true, 'warn') : '') . $m('Stok Habis', $k['h'], 'barang', $k['h'] ? 'err' : '', $k['h'] ? ico('warning', true, 'neg') : '') . $m('Total Kekurangan', qty($k['d']), 'Ton') ?></div>
<div class="tabs"><?= $tab('all', 'Semua', $k['n']) . $tab('habis', 'Habis', $k['h']) . $tab('menipis', 'Menipis', $k['m']) ?></div>
<div class="card"><form class="toolbar" method="get"><input type="hidden" name="status" value="<?= e($st === 'all' ? '' : $st) ?>">
  <label class="search"><?= ico('magnifying-glass') ?><input name="q" value="<?= e($qq) ?>" placeholder="Cari barang atau SKU..." aria-label="Cari"></label>
  <label class="chip"><select name="cat" data-auto-submit><option value="0">Semua Kategori</option><?php foreach ($cats as $r): ?><option value="<?= $r['id'] ?>" <?= $cat == $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label>
  <label class="chip"><select name="sup" data-auto-submit><option value="0">Semua Pemasok</option><?php foreach ($sups as $r): ?><option value="<?= $r['id'] ?>" <?= $sup == $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label>
  <label class="chip"><select name="o" data-auto-submit><?php foreach (['sev' => 'Tingkat Keparahan', 'short' => 'Kekurangan terbesar', 'name' => 'Nama A–Z'] as $a => $l): ?><option value="<?= $a ?>" <?= $o === $a ? 'selected' : '' ?>>Urutkan: <?= $l ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label></form>
  <div class="table-wrap"><table class="t"><thead><tr><th>Barang</th><th>Stok / Minimum</th><th class="r">Kekurangan</th><th>Pemasok</th><th>Tingkat</th><th>Aksi</th></tr></thead><tbody>
  <?php foreach ($data as $r): ?><tr><td><?= item_cell($r) ?></td><td style="padding-top:8px;padding-bottom:8px"><?= stock_cell($r['stock'], $r['min_stock']) ?></td><td class="r neg"><?= signed_ton($r['stock'] - $r['min_stock']) ?></td><td><?= e($r['sup']) ?></td><td><?= severity_badge(severity($r['stock'], $r['min_stock'])) ?></td>
    <td><span style="display:flex;gap:6px"><a class="btn btn-secondary btn-sm" href="<?= url('item_view.php?id=' . $r['id']) ?>">Lihat</a><?php if (can('txn.create')): ?><a class="btn btn-primary btn-sm" href="<?= url('incoming.php?item=' . $r['id'] . '&sup=' . $r['supplier_id']) ?>"><?= ico('plus-circle') ?>Isi Ulang</a><?php endif; ?></span></td></tr><?php endforeach; ?></tbody></table></div>
  <?= $data ? pagination($total, $page, 10, 'barang') : empty_state('tray', $k['n'] || $qq || $cat || $sup ? 'Tidak ada hasil' : 'Semua stok aman', $k['n'] || $qq || $cat || $sup ? 'Tidak ada barang menipis yang cocok dengan filter.' : 'Tidak ada barang di bawah batas minimum. Peringatan akan muncul di sini saat stok menipis.') ?></div>
<?php render_footer();
