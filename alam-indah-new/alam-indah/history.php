<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

/* ---- drawer partial (loaded by fetch) ---- */
if (isset($_GET['drawer'])) {
  $r = row("SELECT x.*, t.reference,t.type,t.destination,t.recipient,t.reason,t.note,t.delivery_note,t.created_at,t.id tid, i.name,i.sku,i.id iid, u.name uname, s.name sname
              FROM stock_transaction_items x JOIN stock_transactions t ON t.id=x.transaction_id JOIN items i ON i.id=x.item_id JOIN users u ON u.id=t.created_by LEFT JOIN suppliers s ON s.id=t.supplier_id WHERE x.id=? AND t.branch_id=?", [(int)$_GET['drawer'], bid()]);
  if (!$r) {
    http_response_code(404);
    exit;
  }
  $aud = rows("SELECT a.*, u.name uname FROM audit_log a LEFT JOIN users u ON u.id=a.user_id WHERE a.transaction_id=? ORDER BY a.id DESC", [$r['tid']]);
  if (!$aud) $aud = [['action' => 'Stok diperbarui', 'detail' => $r['name'] . ': ' . qty($r['balance_before']) . ' → ' . qty($r['balance_after']) . ' Ton', 'uname' => $r['uname'], 'created_at' => $r['created_at']]];
  $kv = [['Barang', $r['name'] . ' (' . $r['sku'] . ')'], ['Jumlah', signed_ton($r['qty_change'])], ['Qty sebelum', ton($r['balance_before'])], ['Qty sesudah', ton($r['balance_after'])]];
  if ($r['type'] === 'in') {
    $kv[] = ['Pemasok', $r['sname']];
    $kv[] = ['No. Surat Jalan', $r['delivery_note']];
  }
  if ($r['destination']) $kv[] = ['Tujuan', $r['destination']];
  if ($r['recipient']) $kv[] = ['Penerima', $r['recipient']];
  if ($r['reason']) $kv[] = ['Alasan', $r['reason']];
  if ($r['note']) $kv[] = ['Catatan', $r['note']];
  $kv[] = ['Dicatat oleh', $r['uname']];
  $kv[] = ['Waktu', dt($r['created_at'], 'j M Y, H:i:s')]; ?>
  <div class="drawer" role="dialog" aria-modal="true">
    <div class="drawer-head">
      <div>
        <h2><?= e($r['reference']) ?></h2>
        <div style="margin-top:8px"><?= type_badge($r['type']) ?></div>
      </div><button class="icon-act" data-close aria-label="Tutup" style="font-size:20px"><?= ico('x') ?></button>
    </div>
    <dl><?php foreach ($kv as [$k, $v]): ?><div class="kv">
          <dt><?= $k ?></dt>
          <dd><?= e($v) ?></dd>
        </div><?php endforeach; ?></dl>
    <h4 style="margin:20px 0 12px;font-size:13px;font-weight:510;color:var(--heading)">Jejak Audit</h4>
    <ul class="audit" style="padding:0"><?php foreach ($aud as $a): ?><li>
          <div><b style="font-weight:510;color:var(--heading)"><?= e($a['action']) ?></b><small><?= e(trim(($a['uname'] ?? '') . ' · ' . $a['detail'], ' ·')) ?></small></div><span></span><small><?= dt($a['created_at'], 'H:i:s') ?></small>
        </li><?php endforeach; ?></ul>
    <div class="head-actions" style="margin-top:8px"><a class="btn btn-secondary" href="<?= url('item_view.php?id=' . $r['iid']) ?>"><?= ico('arrow-square-out') ?>Lihat Barang</a><button class="btn btn-tertiary" onclick="window.print()"><?= ico('printer') ?>Cetak Surat Jalan</button></div>
  </div>
<?php exit;
}

[$from, $to] = range_from_request();
$type = $_GET['type'] ?? 'all';
$qq = trim($_GET['q'] ?? '');
$uid = (int)($_GET['user'] ?? 0);
$iid = (int)($_GET['item'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$w = ['t.trans_date BETWEEN ? AND ?', 't.branch_id=?'];
$p = [$from, $to, bid()];
if ($qq !== '') {
  $w[] = '(t.reference ILIKE ? OR i.name ILIKE ? OR i.sku ILIKE ? OR s.name ILIKE ?)';
  array_push($p, "%$qq%", "%$qq%", "%$qq%", "%$qq%");
}
if ($uid) {
  $w[] = 't.created_by=?';
  $p[] = $uid;
}
if ($iid) {
  $w[] = 'x.item_id=?';
  $p[] = $iid;
}
$base = "FROM stock_transaction_items x JOIN stock_transactions t ON t.id=x.transaction_id JOIN items i ON i.id=x.item_id JOIN users u ON u.id=t.created_by LEFT JOIN suppliers s ON s.id=t.supplier_id WHERE " . implode(' AND ', $w);
$c = row("SELECT COUNT(*) a, COUNT(*) FILTER (WHERE t.type='in') m, COUNT(*) FILTER (WHERE t.type='out') k, COUNT(*) FILTER (WHERE t.type='adjust') p $base", $p);
$cw = $type !== 'all' && in_array($type, ['in', 'out', 'adjust']) ? " AND t.type='$type'" : '';
$ORD = ['time' => 't.created_at', 'ref' => 't.reference', 'item' => 'i.name', 'qty' => 'x.qty_change', 'bal' => 'x.balance_after', 'user' => 'u.name'];
$ob = order_by($ORD, 'time-desc');
if (($_GET['export'] ?? '') === 'csv') csv_download(
  'riwayat-stok.csv',
  ['Waktu', 'Referensi', 'Tipe', 'Barang', 'SKU', 'Jumlah', 'Qty', 'Pengguna'],
  array_map(fn($r) => [$r['created_at'], $r['reference'], $r['type'], $r['name'], $r['sku'], $r['qty_change'], $r['balance_after'], $r['uname']], rows("SELECT t.created_at,t.reference,t.type,i.name,i.sku,x.qty_change,x.balance_after,u.name uname $base$cw ORDER BY $ob", $p))
);
$total = (int)val("SELECT COUNT(*) $base$cw", $p);
$data = rows("SELECT x.id xid,t.reference,t.type,t.created_at,i.name,i.sku,x.qty_change,x.balance_after,u.name uname $base$cw ORDER BY $ob LIMIT 10 OFFSET " . (($page - 1) * 10), $p);
$users = rows("SELECT id,name FROM users ORDER BY name");
$itemsL = rows("SELECT id,name FROM items WHERE branch_id=? ORDER BY name", [bid()]);
$qs = fn(array $o) => '?' . http_build_query(array_filter(array_merge($_GET, $o, ['page' => null]), fn($v) => $v !== null && $v !== ''));
$tab = fn($k, $l, $n) => '<a class="tab' . ($type === $k ? ' on' : '') . '" href="' . e($qs(['type' => $k === 'all' ? null : $k])) . '">' . $l . ' (' . $n . ')</a>';
$filtered = $qq !== '' || $uid || $iid;
render_header(['title' => 'Riwayat Stok', 'active' => 'history', 'export' => $qs(['export' => 'csv'])]); ?>
<div class="page-head">
  <div>
    <h1 class="page-title">Riwayat Stok</h1>
    <p class="page-sub">Catatan seluruh pergerakan barang masuk, keluar, dan penyesuaian</p>
  </div>
  <div class="head-actions"><a class="btn btn-secondary" href="<?= e($qs(['export' => 'csv'])) ?>"><?= ico('export') ?>Export</a></div>
</div>
<div class="tabs"><?= $tab('all', 'Semua', $c['a']) . $tab('in', 'Masuk', $c['m']) . $tab('out', 'Keluar', $c['k']) . $tab('adjust', 'Penyesuaian', $c['p']) ?></div>
<div class="card">
  <form class="toolbar" method="get"><input type="hidden" name="type" value="<?= e($type === 'all' ? '' : $type) ?>"><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>">
    <label class="search"><?= ico('magnifying-glass') ?><input name="q" value="<?= e($qq) ?>" placeholder="Cari referensi atau nama barang..." aria-label="Cari"></label><?= date_picker($from, $to) ?>
    <label class="chip"><select name="user" data-auto-submit>
        <option value="0">Semua Pengguna</option><?php foreach ($users as $r): ?><option value="<?= $r['id'] ?>" <?= $uid == $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
      </select><?= ico('caret-down', false, 'caret') ?></label>
    <label class="chip"><select name="item" data-auto-submit>
        <option value="0">Semua Barang</option><?php foreach ($itemsL as $r): ?><option value="<?= $r['id'] ?>" <?= $iid == $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
      </select><?= ico('caret-down', false, 'caret') ?></label>
    <span class="grow"></span><a class="btn btn-secondary btn-sm" href="<?= url('history.php') ?>"><?= ico('x') ?>Reset Filter</a>
  </form>
  <div class="table-wrap">
    <table class="t">
      <thead>
        <tr>
          <th><?= sort_link('Tanggal & Waktu', 'time') ?></th>
          <th><?= sort_link('Referensi', 'ref') ?></th>
          <th>Tipe</th>
          <th><?= sort_link('Barang', 'item') ?></th>
          <th class="r"><?= sort_link('Jumlah', 'qty') ?></th>
          <th class="r"><?= sort_link('Qty', 'bal') ?></th>
          <th><?= sort_link('Pengguna', 'user') ?></th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data as $r): ?><tr class="click" data-drawer="<?= $r['xid'] ?>">
            <td><?= dt($r['created_at'], 'j M, H:i') ?></td>
            <td><?= e($r['reference']) ?></td>
            <td><?= type_badge($r['type']) ?></td>
            <td><?= item_cell($r) ?></td>
            <td class="r <?= $r['qty_change'] > 0 ? 'pos' : 'warn' ?>"><?= signed_ton($r['qty_change']) ?></td>
            <td class="r"><?= ton($r['balance_after']) ?></td>
            <td><span class="who"><span class="av"><?= e(initials($r['uname'])) ?></span><?= e(explode(' ', $r['uname'])[0]) ?></span></td>
            <td><span class="icon-act"><?= ico('eye') ?></span></td>
          </tr><?php endforeach; ?></tbody>
    </table>
  </div>
  <?= $data ? pagination($total, $page, 10, 'transaksi') : empty_state('magnifying-glass', 'Transaksi tidak ditemukan', $qq !== '' ? 'Tidak ada transaksi dengan referensi “' . e($qq) . '” pada periode ini. Perluas rentang tanggal atau reset filter.' : 'Tidak ada transaksi pada periode ini. Perluas rentang tanggal atau reset filter.', 'Hapus Filter', url('history.php')) ?>
</div>
<?php render_footer();
