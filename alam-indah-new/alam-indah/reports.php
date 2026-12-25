<?php
require __DIR__ . '/includes/bootstrap.php'; require_login();
$TABS = ['summary' => 'Ringkasan Stok', 'in' => 'Barang Masuk', 'out' => 'Barang Keluar', 'move' => 'Pergerakan', 'low' => 'Stok Menipis'];
$tab = $_GET['tab'] ?? 'summary'; if (!isset($TABS[$tab])) $tab = 'summary';
[$from, $to] = range_from_request(); $cat = (int)($_GET['cat'] ?? 0); $sup = (int)($_GET['sup'] ?? 0);
$iw = ($cat ? " AND i.category_id=$cat" : '') . ($sup ? " AND i.supplier_id=$sup" : '') . ' AND i.branch_id=' . bid(); // ints only → safe
$csv = ($_GET['export'] ?? '') === 'csv';

/* ---------- helpers ---------- */
function nice_step(float $max): float { $raw = max($max, 1) / 4; foreach ([1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000, 5000] as $s) if ($s >= $raw) return $s; return 10000; }
function short_cat(string $n): string { return match ($n) { 'Batu Candi & Paras' => 'Candi/Paras', 'Koral & Kerikil' => 'Koral', 'Batu Kali' => 'Batu Kali', default => preg_replace('/^Batu /', '', $n) }; }
function bar_chart(array $labels, array $series, string $cls): string {
    $series = array_map('array_values', $series); $flat = [1]; foreach ($series as $sv) foreach ($sv as $x) $flat[] = (float)$x;
    $max = max($flat); $step = nice_step($max); $top = $step * 4; $h = '<div class="chart" style="margin-bottom:28px">';
    for ($g = 0; $g <= 4; $g++) { $y = 8 + 196 * (1 - $g / 4); $h .= '<span class="grid-l" style="top:' . $y . 'px"></span><span class="y" style="top:' . $y . 'px">' . ($g * $step) . '</span>'; }
    $h .= '<div class="plot">';
    foreach ($labels as $i => $l) { $h .= '<div class="col">'; foreach ($series as $s) $h .= '<span class="bar ' . $cls . '" title="' . e($l) . ': ' . qty($s[$i]) . '" style="height:' . ($s[$i] / $top * 100) . '%"></span>'; $h .= '<span class="x">' . e($l) . '</span></div>'; }
    return $h . '</div></div>';
}
function line_chart(array $labels, array $a, array $b): string {
    $W = 900; $H = 240; $L = 40; $T = 12; $B = 30; $max = max(1, ...$a, ...$b); $step = nice_step($max); $top = $step * 4; $n = count($labels);
    $x = fn($i) => $L + ($n > 1 ? ($W - $L - 20) * $i / ($n - 1) : 0); $y = fn($v) => $T + ($H - $T - $B) * (1 - $v / $top);
    $s = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" style="width:100%;height:auto" role="img" aria-label="Tren pergerakan harian">';
    for ($g = 0; $g <= 4; $g++) $s .= '<line x1="' . $L . '" x2="' . ($W - 10) . '" y1="' . $y($g * $step) . '" y2="' . $y($g * $step) . '" stroke="#efefef"/><text x="' . ($L - 8) . '" y="' . ($y($g * $step) + 4) . '" text-anchor="end" font-size="12" fill="#5d789a">' . ($g * $step) . '</text>';
    foreach ([[$a, '#ff4f00'], [$b, '#334155']] as [$vals, $col]) {
        $pts = implode(' ', array_map(fn($i) => $x($i) . ',' . $y($vals[$i]), array_keys($vals)));
        $s .= '<polyline points="' . $pts . '" fill="none" stroke="' . $col . '" stroke-width="2" stroke-linejoin="round"/>';
        foreach ($vals as $i => $v) $s .= '<circle cx="' . $x($i) . '" cy="' . $y($v) . '" r="3" fill="#fff" stroke="' . $col . '" stroke-width="2"><title>' . e($labels[$i]) . ': ' . qty($v) . ' Ton</title></circle>';
    }
    foreach ($labels as $i => $l) $s .= '<text x="' . $x($i) . '" y="' . ($H - 8) . '" text-anchor="middle" font-size="12" fill="#5d789a">' . e($l) . '</text>';
    return $s . '</svg>';
}
$metric = fn($label, $val, $unit = '', $cls = '', $icon = '', $sub = '') => '<div class="card metric"><div class="card-head">' . $label . $icon . '</div><div class="m-val"><div class="m-row ' . $cls . '">' . $val . ($unit ? '<small>' . $unit . '</small>' : '') . '</div>' . ($sub ? '<div class="m-trend pos">' . $sub . '</div>' : '') . '</div></div>';

/* ---------- data per tab ---------- */
$title = 'Laporan ' . $TABS[$tab]; $sub = ''; $body = ''; $head = []; $csvRows = [];
$snap = "per " . dt($to, 'j F Y');
$days = []; for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) $days[] = date('Y-m-d', $d);

if ($tab === 'summary') {
    $items = rows("SELECT i.*, c.name cat FROM items i JOIN categories c ON c.id=i.category_id WHERE TRUE $iw ORDER BY i.stock DESC, i.name");
    $cats = []; foreach ($items as $r) { $c = &$cats[$r['cat']]; $c['n'] = ($c['n'] ?? 0) + 1; $c['stock'] = ($c['stock'] ?? 0) + $r['stock']; unset($c); }
    $totStock = array_sum(array_column($items, 'stock')); $attn = count(array_filter($items, fn($r) => $r['stock'] < $r['min_stock']));
}
if ($tab === 'summary') {
    $sub = "Posisi stok per kategori $snap"; uasort($cats, fn($a, $b) => $b['stock'] <=> $a['stock']);
    $body = '<div class="grid g4">' . $metric('Total Stok', qty($totStock), 'Ton') . $metric('Jumlah Kategori', count($cats), 'kategori') . $metric('Jumlah SKU Aktif', count($items), 'SKU') . $metric('Perlu Perhatian', $attn, 'barang', $attn ? 'err' : '', $attn ? ico('warning', true, 'neg') : '') . '</div>';
    $body .= '<div class="card"><div class="card-head">Stok per Kategori (Ton)</div><div class="card-body">' . bar_chart(array_map('short_cat', array_keys($cats)), [array_column($cats, 'stock')], 'o') . '</div></div>';
    $body .= '<div class="card"><div class="card-head">Rincian per Kategori</div><div class="table-wrap"><table class="t"><thead><tr><th>Kategori</th><th class="r">Jumlah Barang</th><th class="r">Total Stok</th><th class="r">Porsi Stok</th></tr></thead><tbody>';
    $head = ['Kategori', 'Jumlah Barang', 'Total Stok (Ton)', 'Porsi (%)'];
    foreach ($cats as $n => $c) { $pct = $totStock ? $c['stock'] / $totStock * 100 : 0; $body .= '<tr><td>' . e($n) . '</td><td class="r">' . $c['n'] . ' barang</td><td class="r">' . ton($c['stock']) . '</td><td class="r">' . number_format($pct, 1, ',', '.') . '%</td></tr>'; $csvRows[] = [$n, $c['n'], $c['stock'], round($pct, 1)]; }
    $body .= '</tbody></table></div><div style="height:8px"></div></div>';
} elseif ($tab === 'in' || $tab === 'out') {
    $in = $tab === 'in'; $t = $in ? 'in' : 'out';
    $L = rows("SELECT t.trans_date,t.reference,t.destination,s.name sup,i.name,i.sku,x.qty_change,u.name uname FROM stock_transaction_items x JOIN stock_transactions t ON t.id=x.transaction_id JOIN items i ON i.id=x.item_id JOIN users u ON u.id=t.created_by LEFT JOIN suppliers s ON s.id=t.supplier_id
              WHERE t.type=? AND t.trans_date BETWEEN ? AND ? $iw ORDER BY t.trans_date, t.reference", [$t, $from, $to]);
    $sum = array_sum(array_map(fn($r) => abs($r['qty_change']), $L)); $nTxn = count(array_unique(array_column($L, 'reference')));
    $dist = count(array_unique(array_column($L, $in ? 'sup' : 'destination')));
    $sub = ($in ? 'Penerimaan barang dari pemasok, ' : 'Pengeluaran barang untuk penjualan dan proyek, ') . range_label($from, $to);
    $body = '<div class="grid g4">' . $metric($in ? 'Total Barang Masuk' : 'Total Barang Keluar', qty($sum), 'Ton') . $metric('Jumlah Transaksi', $nTxn, 'transaksi') . $metric($in ? 'Pemasok Aktif' : 'Tujuan Pengiriman', $dist, $in ? 'pemasok' : 'tujuan') . $metric('Rata-rata per Transaksi', $nTxn ? qty(round($sum / $nTxn, 1)) : '0', 'Ton') . '</div>';
    $per = array_fill_keys($days, 0); foreach ($L as $r) $per[$r['trans_date']] += abs($r['qty_change']);
    $body .= '<div class="card"><div class="card-head">' . ($in ? 'Barang Masuk' : 'Barang Keluar') . ' Harian (Ton)</div><div class="card-body"><div class="legend"><span><i class="dot" style="background:' . ($in ? 'var(--brand)' : '#334155') . '"></i>' . ($in ? 'Barang Masuk' : 'Barang Keluar') . ' <b>' . qty($sum) . ' Ton</b></span></div>'
           . bar_chart(array_map(fn($d) => dt($d, 'j M'), $days), [array_values($per)], $in ? 'o' : 's') . '</div></div>';
    $body .= '<div class="card"><div class="card-head">' . ($in ? 'Daftar Penerimaan' : 'Daftar Pengeluaran') . '</div>';
    if (!$L) $body .= empty_state('tray', 'Tidak ada data', 'Tidak ada transaksi pada periode dan filter ini.');
    else { $body .= '<div class="table-wrap"><table class="t"><thead><tr><th>Tanggal</th><th>Referensi</th><th>Barang</th><th class="r">Jumlah</th><th>' . ($in ? 'Pemasok' : 'Tujuan') . '</th><th>Pengguna</th></tr></thead><tbody>';
        foreach ($L as $r) { $body .= '<tr><td>' . dt($r['trans_date']) . '</td><td>' . e($r['reference']) . '</td><td>' . item_cell($r) . '</td><td class="r ' . ($in ? 'pos' : '') . '">' . signed_ton($r['qty_change']) . '</td><td>' . e($in ? $r['sup'] : $r['destination']) . '</td><td><span class="who"><span class="av">' . e(initials($r['uname'])) . '</span>' . e($r['uname']) . '</span></td></tr>';
            $csvRows[] = [$r['trans_date'], $r['reference'], $r['sku'], $r['name'], $r['qty_change'], $in ? $r['sup'] : $r['destination'], $r['uname']]; }
        $body .= '</tbody></table></div><div style="height:8px"></div>'; }
    $body .= '</div>'; $head = ['Tanggal', 'Referensi', 'SKU', 'Barang', 'Jumlah (Ton)', $in ? 'Pemasok' : 'Tujuan', 'Pengguna'];
} elseif ($tab === 'move') {
    $R = rows("SELECT t.trans_date d, t.type, SUM(x.qty_change) q FROM stock_transaction_items x JOIN stock_transactions t ON t.id=x.transaction_id JOIN items i ON i.id=x.item_id WHERE t.trans_date BETWEEN ? AND ? $iw GROUP BY 1,2", [$from, $to]);
    $D = []; foreach ($days as $d) $D[$d] = ['in' => 0, 'out' => 0, 'adjust' => 0]; foreach ($R as $r) $D[$r['d']][$r['type']] += (float)$r['q'];
    $cur = (float)val("SELECT COALESCE(SUM(i.stock),0) FROM items i WHERE TRUE $iw"); $after = (float)val("SELECT COALESCE(SUM(x.qty_change),0) FROM stock_transaction_items x JOIN stock_transactions t ON t.id=x.transaction_id JOIN items i ON i.id=x.item_id WHERE t.trans_date > ? $iw", [$to]);
    $end = $cur - $after; $net = array_sum(array_map(fn($x) => array_sum($x), $D)); $start = $end - $net; $inT = array_sum(array_column($D, 'in')); $outT = -array_sum(array_column($D, 'out')); $adj = array_sum(array_column($D, 'adjust'));
    $sub = 'Tren barang masuk dan keluar, ' . range_label($from, $to);
    $body = '<div class="grid g4">' . $metric('Stok Awal', qty($start), 'Ton') . $metric('Masuk', '+' . qty($inT), 'Ton') . $metric('Keluar', '−' . qty($outT), 'Ton') . $metric('Stok Akhir', qty($end), 'Ton', '', '', ico('trend-up') . ($net >= 0 ? '+' : '−') . qty(abs($net)) . ' Ton' . ($adj ? ' (termasuk ' . ($adj > 0 ? '+' : '−') . qty(abs($adj)) . ' penyesuaian)' : '')) . '</div>';
    $body .= '<div class="card"><div class="card-head">Tren Pergerakan Harian (Ton)</div><div class="card-body"><div class="legend"><span><i class="dot" style="background:var(--brand)"></i>Masuk <b>' . qty($inT) . ' Ton</b></span><span><i class="dot" style="background:#334155"></i>Keluar <b>' . qty($outT) . ' Ton</b></span></div>'
           . line_chart(array_map(fn($d) => dt($d, 'j M'), $days), array_values(array_column($D, 'in')), array_map(fn($x) => -$x['out'], array_values($D))) . '</div></div>';
    $body .= '<div class="card"><div class="card-head">Rekap Harian</div><div class="table-wrap"><table class="t"><thead><tr><th>Tanggal</th><th class="r">Masuk</th><th class="r">Keluar</th><th class="r">Penyesuaian</th><th class="r">Net</th><th class="r">Stok Akhir</th></tr></thead><tbody>';
    $bal = $start; $head = ['Tanggal', 'Masuk', 'Keluar', 'Penyesuaian', 'Net', 'Stok Akhir'];
    foreach ($D as $d => $x) { $n = $x['in'] + $x['out'] + $x['adjust']; $bal += $n; $f = fn($v, $c = '') => $v == 0 ? '<td class="r muted">—</td>' : '<td class="r ' . $c . '">' . signed_ton($v) . '</td>';
        $body .= '<tr><td>' . dt($d) . '</td>' . $f($x['in'], 'pos') . $f($x['out']) . $f($x['adjust']) . '<td class="r">' . ($n == 0 ? '0 Ton' : signed_ton($n)) . '</td><td class="r">' . ton($bal) . '</td></tr>'; $csvRows[] = [$d, $x['in'], $x['out'], $x['adjust'], $n, $bal]; }
    $body .= '</tbody></table></div><div style="height:8px"></div></div>';
} else { // low
    $L = rows("SELECT i.*, s.name sup FROM items i JOIN suppliers s ON s.id=i.supplier_id WHERE i.stock<i.min_stock $iw ORDER BY i.stock/NULLIF(i.min_stock,0), i.name");
    $hab = count(array_filter($L, fn($r) => $r['stock'] <= 0)); $def = array_sum(array_map(fn($r) => $r['min_stock'] - $r['stock'], $L)); $sub = "Barang di bawah batas minimum $snap";
    $body = '<div class="grid g4">' . $metric('Perlu Perhatian', count($L), 'barang', count($L) ? 'err' : '', count($L) ? ico('warning', true, 'neg') : '') . $metric('Menipis', count($L) - $hab, 'barang', 'warn', ico('warning', true, 'warn')) . $metric('Habis', $hab, 'barang', $hab ? 'err' : '', $hab ? ico('warning', true, 'neg') : '') . $metric('Total Kekurangan', qty($def), 'Ton') . '</div>';
    $body .= '<div class="card"><div class="card-head">Daftar Barang Perlu Restock</div>';
    if (!$L) $body .= empty_state('tray', 'Semua stok aman', 'Tidak ada barang di bawah batas minimum.');
    else { $body .= '<div class="table-wrap"><table class="t"><thead><tr><th>Barang</th><th class="r">Stok</th><th class="r">Minimum</th><th class="r">Kekurangan</th><th>Pemasok</th><th>Tingkat</th></tr></thead><tbody>'; $head = ['SKU', 'Barang', 'Stok', 'Minimum', 'Kekurangan', 'Pemasok', 'Tingkat'];
        foreach ($L as $r) { $body .= '<tr><td>' . item_cell($r) . '</td><td class="r ' . ($r['stock'] <= 0 ? 'neg' : 'warn') . '">' . ton($r['stock']) . '</td><td class="r">' . ton($r['min_stock']) . '</td><td class="r neg">' . signed_ton($r['stock'] - $r['min_stock']) . '</td><td>' . e($r['sup']) . '</td><td>' . severity_badge(severity($r['stock'], $r['min_stock'])) . '</td></tr>';
            $csvRows[] = [$r['sku'], $r['name'], $r['stock'], $r['min_stock'], $r['stock'] - $r['min_stock'], $r['sup'], severity($r['stock'], $r['min_stock'])]; }
        $body .= '</tbody></table></div><div style="height:8px"></div>'; }
    $body .= '</div>';
}
if ($csv) csv_download('laporan-' . $tab . '.csv', $head ?: ['Data'], $csvRows);

$cats2 = rows("SELECT id,name FROM categories ORDER BY name"); $sups2 = rows("SELECT id,name FROM suppliers ORDER BY name");
$qs = fn(array $o) => '?' . http_build_query(array_filter(array_merge($_GET, $o), fn($v) => $v !== null && $v !== ''));
$snapshotTab = in_array($tab, ['summary', 'value', 'low']);
render_header(['title' => 'Laporan', 'active' => 'reports', 'export' => $qs(['export' => 'csv'])]); ?>
<div class="page-head"><div><h1 class="page-title"><?= e($title) ?></h1><p class="page-sub"><?= e($sub) ?></p></div>
  <div class="head-actions"><a class="btn btn-secondary" href="<?= e($qs(['export' => 'csv'])) ?>"><?= ico('download-simple') ?>Export CSV</a><button class="btn btn-primary" onclick="window.print()"><?= ico('file-pdf') ?>Export PDF</button></div></div>
<div class="tabs"><?php foreach ($TABS as $k => $l): ?><a class="tab<?= $tab === $k ? ' on' : '' ?>" href="<?= e($qs(['tab' => $k, 'export' => null])) ?>"><?= $l ?></a><?php endforeach; ?></div>
<form class="head-actions" method="get" style="margin-top:-8px"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>">
  <?php if (!$snapshotTab): ?><?= date_picker($from, $to) ?><?php endif; ?>
  <label class="chip"><select name="cat" data-auto-submit><option value="0">Semua Kategori</option><?php foreach ($cats2 as $r): ?><option value="<?= $r['id'] ?>" <?= $cat == $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label>
  <label class="chip"><select name="sup" data-auto-submit><option value="0">Semua Pemasok</option><?php foreach ($sups2 as $r): ?><option value="<?= $r['id'] ?>" <?= $sup == $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label>
  <span class="grow" style="flex:1"></span><a class="btn btn-secondary btn-sm" href="<?= url('reports.php?tab=' . $tab) ?>"><?= ico('x') ?>Reset</a></form>
<?= $body ?>
<?php render_footer();
