<?php
require __DIR__ . '/includes/bootstrap.php'; require_login();
$id = (int)($_GET['id'] ?? 0); $s = row("SELECT * FROM suppliers WHERE id=?", [$id]);
if (!$s) { flash('Supplier tidak ditemukan.', 'err'); redirect('suppliers.php'); }
$items = rows("SELECT * FROM items WHERE supplier_id=? AND branch_id=? ORDER BY name", [$id, bid()]); $cats = supplier_cats($id);
$stock = array_sum(array_column($items, 'stock'));
$last = row("SELECT t.reference,t.created_at,x.qty_change,i.name FROM stock_transactions t JOIN stock_transaction_items x ON x.transaction_id=t.id JOIN items i ON i.id=x.item_id WHERE t.type='in' AND t.supplier_id=? AND t.branch_id=? ORDER BY t.created_at DESC LIMIT 1", [$id, bid()]);
render_header(['title' => $s['name'], 'crumb' => 'Detail Supplier', 'active' => 'suppliers']); ?>
<div class="page-head"><div><h1 class="page-title"><?= e($s['name']) ?></h1><p class="page-sub"><?= e($s['city']) ?> · Pemasok sejak <?= dt($s['since'] ?: $s['created_at'], 'M Y') ?></p></div>
  <div class="head-actions"><?php if (can('suppliers.manage')): ?><a class="btn btn-secondary" href="<?= url('supplier_form.php?id=' . $id) ?>"><?= ico('pencil-simple') ?>Edit</a><?php endif; ?>
  <?php if (can('txn.create')): ?><a class="btn btn-primary" href="<?= url('incoming.php?sup=' . $id) ?>"><?= ico('plus-circle') ?>Catat Barang Masuk</a><?php endif; ?></div></div>
<div class="form-main"><div class="stack">
  <div class="card"><div class="card-head">Informasi Pemasok</div><dl class="kv-table">
    <?php foreach ([['Nama Perusahaan', $s['name']], ['Kontak Person', $s['contact_person']], ['Telepon', $s['phone']], ['Email', $s['email']], ['Alamat', $s['address']], ['Kota', $s['city']]] as [$k, $v]): ?><div class="kv"><dt><?= $k ?></dt><dd><?= e($v ?: '—') ?></dd></div><?php endforeach; ?><div class="kv"><dt>Kategori yang Dipasok</dt><dd><?php if (!$cats) echo '—'; else { echo '<span class="cat-chips">'; foreach ($cats as $c) echo '<span class="badge b-neu">' . e($c['name']) . '</span>'; echo '</span>'; } ?></dd></div></dl></div>
  <div class="card"><div class="card-head">Barang dari Pemasok Ini</div>
    <?php if (!$items): echo empty_state('cube', 'Belum ada barang', 'Pemasok ini belum memiliki barang terdaftar.'); else: ?>
    <div class="table-wrap"><table class="t"><thead><tr><th>Barang</th><th class="r">Stok</th><th class="r">Minimum</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($items as $r): $st = stock_status($r['stock'], $r['min_stock']); ?><tr class="click" data-href="<?= url('item_view.php?id=' . $r['id']) ?>"><td><?= item_cell($r) ?></td><td class="r"><?= ton($r['stock']) ?></td><td class="r"><?= ton($r['min_stock']) ?></td><td><?= status_badge($st) ?></td></tr><?php endforeach; ?></tbody></table></div><div style="height:8px"></div><?php endif; ?></div>
</div><div class="stack">
  <div class="card metric"><div class="card-head">Total Stok dari Pemasok</div><div class="m-val"><div class="m-row"><?= qty($stock) ?><small>Ton</small></div></div></div>
  <div class="card metric"><div class="card-head">Jumlah Barang</div><div class="m-val"><div class="m-row"><?= count($items) ?><small>SKU</small></div></div></div>
  <div class="card"><div class="card-head">Penerimaan Terakhir<a class="link-more" href="<?= url('history.php?q=' . urlencode($s['name'])) ?>">Riwayat <?= ico('caret-right') ?></a></div>
    <?php if ($last): ?><div class="sup-row"><span class="act-ico" style="background:var(--ok-bg);color:var(--ok-fg)"><?= ico('arrow-circle-down', true) ?></span><div><b style="color:var(--heading);font-weight:510"><?= e($last['name']) ?> · <?= signed_ton($last['qty_change']) ?></b><div class="small muted"><?= e($last['reference']) ?> · <?= dt($last['created_at'], 'j M Y H:i') ?></div></div></div>
    <?php else: ?><div class="sup-row muted">Belum ada penerimaan.</div><?php endif; ?></div>
</div></div>
<?php render_footer();
