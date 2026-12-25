<?php
require __DIR__ . '/includes/bootstrap.php'; require_login();
$id = (int)($_GET['id'] ?? 0);
$it = row("SELECT i.*, c.name cat, s.name sup, s.contact_person, s.phone, s.id sid, cu.name cby, uu.name uby FROM items i JOIN categories c ON c.id=i.category_id JOIN suppliers s ON s.id=i.supplier_id
           LEFT JOIN users cu ON cu.id=i.created_by LEFT JOIN users uu ON uu.id=i.updated_by WHERE i.id=? AND i.branch_id=?", [$id, bid()]);
if (!$it) { flash('Barang tidak ditemukan di cabang ini.', 'err'); redirect('items.php'); }
$hist = rows("SELECT t.reference,t.type,t.trans_date,x.qty_change,x.balance_after FROM stock_transaction_items x JOIN stock_transactions t ON t.id=x.transaction_id WHERE x.item_id=? ORDER BY t.created_at DESC LIMIT 3", [$id]);
$s = stock_status($it['stock'], $it['min_stock']); $mult = $it['min_stock'] > 0 ? $it['stock'] / $it['min_stock'] : 0;
$pct = $it['stock'] > 0 ? min(100, $it['min_stock'] / $it['stock'] * 100) : 0;
render_header(['title' => $it['name'], 'crumb' => 'Detail Barang', 'active' => 'items']); ?>
<div class="page-head"><div><h1 class="page-title"><?= e($it['name']) ?></h1><p class="page-sub"><?= e($it['sku']) ?> · <?= e($it['cat']) ?> · Pemasok: <?= e($it['sup']) ?></p></div>
  <div class="head-actions">
    <?php if (can('items.edit')): ?><a class="btn btn-secondary" href="<?= url('item_form.php?id=' . $id) ?>"><?= ico('pencil-simple') ?>Edit</a><?php endif; ?>
    <?php if (can('items.delete')): ?><form method="post" action="<?= url('item_delete.php') ?>" data-confirm data-title="Hapus <?= e($it['name']) ?>?" data-text="Barang beserta riwayat stoknya akan dihapus permanen dan tidak dapat dikembalikan. Stok saat ini <?= ton($it['stock']) ?>." data-ok="Hapus Barang"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-danger"><?= ico('trash') ?>Hapus</button></form><?php endif; ?>
    <?php if (can('txn.create')): ?><a class="btn btn-primary" href="<?= url('incoming.php?item=' . $id) ?>"><?= ico('plus-circle') ?>Catat Barang Masuk</a><?php endif; ?></div></div>
<div class="form-main">
  <div class="stack">
    <div class="card"><div class="card-head">Informasi Barang</div><dl class="kv-table">
      <?php foreach ([['SKU', e($it['sku'])], ['Nama Barang', e($it['name'])], ['Kategori', e($it['cat'])], ['Satuan', e($it['unit'])], ['Pemasok', e($it['sup'])],
        ['Dibuat', dt($it['created_at']) . ' oleh ' . e($it['cby'] ?? '—')], ['Terakhir diperbarui', dt($it['updated_at'], 'j M Y, H:i') . ' oleh ' . e($it['uby'] ?? '—')]] as [$k, $val]): ?>
        <div class="kv"><dt><?= $k ?></dt><dd><?= $val ?></dd></div><?php endforeach; ?></dl></div>
    <div class="card"><div class="card-head">Riwayat Stok Terakhir<a class="link-more" href="<?= url('history.php?item=' . $id) ?>">Lihat semua <?= ico('caret-right') ?></a></div>
      <?php if (!$hist): echo empty_state('arrows-clockwise', 'Belum ada riwayat', 'Pergerakan stok barang ini akan muncul di sini.'); else: ?>
      <div class="table-wrap"><table class="t"><thead><tr><th>Tanggal</th><th>Referensi</th><th>Tipe</th><th class="r">Jumlah</th><th class="r">Qty</th></tr></thead><tbody>
      <?php foreach ($hist as $h): ?><tr><td><?= dt($h['trans_date']) ?></td><td><?= e($h['reference']) ?></td><td><?= type_badge($h['type']) ?></td><td class="r <?= $h['qty_change'] > 0 ? 'pos' : 'warn' ?>"><?= signed_ton($h['qty_change']) ?></td><td class="r"><?= ton($h['balance_after']) ?></td></tr><?php endforeach; ?></tbody></table></div><div style="height:8px"></div><?php endif; ?></div>
  </div>
  <div class="stack">
    <div class="card"><div class="card-head">Status Stok</div><div class="card-body stack" style="gap:8px">
      <div style="display:flex;gap:8px;align-items:center"><span class="m-row" style="font-size:28px"><?= qty($it['stock']) ?><small style="font-size:16px">Ton</small></span><?= status_badge($s) ?></div>
      <div class="sbar<?= $s === 'habis' ? ' zero' : ($s === 'tersedia' ? ' good' : '') ?>" style="width:100%"><i style="width:<?= round($pct) ?>%"></i></div>
      <div style="display:flex;justify-content:space-between" class="small muted"><span>Minimum <?= ton($it['min_stock']) ?></span><b class="<?= $s === 'tersedia' ? 'pos' : 'warn' ?>"><?= number_format($mult, 1, ',', '.') ?>× batas minimum</b></div></div></div>
    <div class="card"><div class="card-head">Pemasok<a class="link-more" href="<?= url('supplier_view.php?id=' . $it['sid']) ?>">Lihat <?= ico('caret-right') ?></a></div>
      <div class="sup-row"><span class="av lg" style="width:36px;height:36px;font-size:12px"><?= e(company_initials($it['sup'])) ?></span><div><b style="color:var(--heading)"><?= e($it['sup']) ?></b><div class="small muted"><?= e($it['contact_person']) ?> · <?= e($it['phone']) ?></div></div></div></div>
  </div>
</div>
<?php render_footer();
