<?php
/** Barang Masuk / Barang Keluar wizard: 1 Pilih Barang → 2 Tinjau → 3 Konfirmasi. $type = 'in' | 'out'. */

function txn_cfg(string $type): array {
    $wh = branch()['name'];
    return $type === 'in' ? [
        'title' => 'Barang Masuk', 'sub' => "Catat penerimaan barang dari pemasok ke gudang $wh", 'active' => 'incoming', 'file' => 'incoming.php',
        'detail' => 'Detail Penerimaan', 'sum' => 'Ringkasan Penerimaan', 'items' => 'Barang Diterima', 'qty' => 'Jumlah Diterima', 'cur' => 'Stok Saat Ini', 'after' => 'Stok Setelah',
        'total' => 'Total diterima', 'confirm' => 'Konfirmasi Penerimaan', 'again' => 'Penerimaan Baru',
        'done' => 'Penerimaan berhasil dicatat', 'doneText' => 'Stok bertambah dan riwayat pergerakan tersimpan dengan nomor',
        'ask' => 'Konfirmasi penerimaan barang?', 'verb' => 'bertambah', 'incomplete' => ['Data penerimaan belum lengkap', 'Pilih pemasok dan isi jumlah diterima lebih dari 0 Ton sebelum melanjutkan.'],
    ] : [
        'title' => 'Barang Keluar', 'sub' => 'Catat pengeluaran barang untuk penjualan, proyek, atau penyesuaian', 'active' => 'outgoing', 'file' => 'outgoing.php',
        'detail' => 'Detail Pengeluaran', 'sum' => 'Ringkasan Pengeluaran', 'items' => 'Barang Dikeluarkan', 'qty' => 'Jumlah Keluar', 'cur' => 'Stok Tersedia', 'after' => 'Sisa Stok',
        'total' => 'Total dikeluarkan', 'confirm' => 'Konfirmasi Pengeluaran', 'again' => 'Pengeluaran Baru',
        'done' => 'Pengeluaran berhasil dicatat', 'doneText' => 'Stok berkurang dan riwayat pergerakan tersimpan dengan nomor',
        'ask' => 'Konfirmasi pengeluaran barang?', 'verb' => 'berkurang', 'incomplete' => ['Data pengeluaran belum lengkap', 'Lengkapi kolom bertanda merah sebelum melanjutkan.'],
    ];
}

function txn_steps(int $n): string {
    $h = '<div class="steps">';
    foreach (['Pilih Barang', 'Tinjau', 'Konfirmasi'] as $i => $l) {
        $k = $i + 1; $cls = $n > $k || $n === 3 ? 'done' : ($n === $k ? 'on' : '');
        $h .= ($i ? '<span class="step-line' . ($n > $k - 0 && $n >= $k ? ' on' : '') . '"></span>' : '') . '<span class="step ' . $cls . '"><span class="n">' . ($cls === 'done' ? ico('check', true) : $k) . '</span>' . $l . '</span>';
    }
    return $h . '</div>';
}

/** Pull posted/session values into a normalised structure. */
function txn_collect(string $type, array $src): array {
    $f = $type === 'in' ? ['supplier_id', 'delivery_note', 'trans_date', 'note'] : ['recipient', 'destination', 'trans_date', 'reason', 'note'];
    $v = []; foreach ($f as $k) $v[$k] = trim((string)($src[$k] ?? ''));
    if ($v['trans_date'] === '') $v['trans_date'] = date('Y-m-d');
    $lines = []; $ids = $src['item_id'] ?? []; $qs = $src['qty'] ?? [];
    foreach ($ids as $i => $iid) $lines[] = ['item_id' => (int)$iid, 'qty_raw' => trim((string)($qs[$i] ?? ''))];
    return [$v, $lines];
}

/** Validate; returns [errors, enrichedLines]. errors keys: top, fields, rows[idx], blocked(bool) */
function txn_validate(string $type, array $v, array $lines): array {
    $E = ['fields' => [], 'rows' => [], 'top' => null]; $out = []; $seen = [];
    if ($type === 'in') {
        if (!val("SELECT COUNT(*) FROM suppliers WHERE id=?", [(int)$v['supplier_id']])) $E['fields']['supplier_id'] = 'Pemasok wajib dipilih';
        if ($v['delivery_note'] === '') $E['fields']['delivery_note'] = 'No. surat jalan wajib diisi';
    } else {
        if ($v['recipient'] === '') $E['fields']['recipient'] = 'Penerima wajib diisi';
        if ($v['destination'] === '') $E['fields']['destination'] = 'Tujuan pengiriman wajib diisi';
        if ($v['reason'] === '') $E['fields']['reason'] = 'Alasan wajib dipilih';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['trans_date'])) $E['fields']['trans_date'] = 'Tanggal tidak valid';
    $valid = array_filter($lines, fn($l) => $l['item_id'] > 0 || $l['qty_raw'] !== '');
    if (!$valid) $E['top'] = ['Belum ada barang', 'Tambahkan minimal satu barang sebelum melanjutkan.'];
    foreach ($lines as $i => $l) {
        if ($l['item_id'] <= 0 && $l['qty_raw'] === '') continue;
        $it = $l['item_id'] ? row("SELECT * FROM items WHERE id=? AND branch_id=?", [$l['item_id'], bid()]) : null; $qty = parse_num($l['qty_raw']);
        if (!$it) { $E['rows'][$i] = 'Pilih barang'; continue; }
        if (isset($seen[$it['id']])) { $E['rows'][$i] = 'Barang sudah ada pada daftar'; continue; } $seen[$it['id']] = true;
        if ($qty === null || $qty <= 0) $E['rows'][$i] = 'Jumlah harus lebih dari 0';
        elseif ($type === 'out' && $qty > (float)$it['stock']) {
            $E['rows'][$i] = 'Maksimal ' . ton($it['stock']) . ' (stok tersedia)';
            $E['top'] ??= ['Jumlah melebihi stok tersedia', e($it['name']) . ' hanya tersedia ' . ton($it['stock']) . '. Kurangi jumlah keluar atau pisahkan menjadi beberapa pengeluaran.'];
        }
        $out[$i] = ['item' => $it, 'qty' => $qty ?? 0, 'chg' => $type === 'in' ? ($qty ?? 0) : -($qty ?? 0)];
    }
    if (($E['fields'] || $E['rows']) && !$E['top']) $E['top'] = txn_cfg($type)['incomplete'];
    $E['blocked'] = (bool)($E['fields'] || $E['rows'] || $E['top']);
    return [$E, $out];
}

function txn_impact(string $type, array $out): string {
    if (!$out) return '';
    if ($type === 'in') {
        foreach ($out as $l) { $after = $l['item']['stock'] + $l['chg'];
            if ($l['item']['stock'] < $l['item']['min_stock'] && $after >= $l['item']['min_stock'])
                return alert('ok', 'Stok kembali aman', 'Setelah penerimaan, ' . e($l['item']['name']) . ' menjadi ' . ton($after) . ', di atas batas minimum ' . ton($l['item']['min_stock']) . '.'); }
        return alert('info', 'Stok akan bertambah', 'Pastikan jumlah sesuai dengan surat jalan pemasok.');
    }
    foreach ($out as $l) { $after = $l['item']['stock'] + $l['chg'];
        if ($after < $l['item']['min_stock']) return alert('warn', 'Stok akan di bawah minimum', e($l['item']['name']) . ' tersisa ' . ton(max(0, $after)) . ', di bawah batas minimum ' . ton($l['item']['min_stock']) . '. Pertimbangkan penerimaan stok.'); }
    $l = reset($out); return alert('info', 'Stok tetap di atas minimum', 'Sisa ' . ton($l['item']['stock'] + $l['chg']) . ' masih di atas batas minimum ' . ton($l['item']['min_stock']) . '.');
}

function txn_commit(string $type, array $v, array $out): int {
    $pdo = db(); $pdo->beginTransaction();
    try {
        $ref = next_reference($type, $v['trans_date']); $uid = user()['id'];
        $tid = (int)val("INSERT INTO stock_transactions(reference,type,branch_id,supplier_id,delivery_note,destination,recipient,reason,note,trans_date,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?) RETURNING id",
            [$ref, $type, bid(), $type === 'in' ? (int)$v['supplier_id'] : null, $v['delivery_note'] ?? null, $v['destination'] ?? null, $v['recipient'] ?? null, $v['reason'] ?? null, $v['note'] ?: null, $v['trans_date'], $uid]);
        audit($tid, 'Draf dibuat', $type === 'in' ? 'No. surat jalan ' . $v['delivery_note'] : 'Tujuan dan penerima diisi');
        $log = [];
        foreach ($out as $l) {
            $it = row("SELECT id,name,stock FROM items WHERE id=? AND branch_id=? FOR UPDATE", [$l['item']['id'], bid()]); $new = (float)$it['stock'] + $l['chg'];
            if ($new < 0) throw new RuntimeException('Stok ' . $it['name'] . ' tidak mencukupi (tersedia ' . ton($it['stock']) . '). Muat ulang dan periksa kembali.');
            q("UPDATE items SET stock=?, updated_by=?, updated_at=NOW() WHERE id=?", [$new, $uid, $it['id']]);
            q("INSERT INTO stock_transaction_items(transaction_id,item_id,qty_change,balance_before,balance_after) VALUES (?,?,?,?,?)", [$tid, $it['id'], $l['chg'], $it['stock'], $new]);
            $log[] = $it['name'] . ': ' . qty($it['stock']) . ' → ' . qty($new) . ' Ton';
        }
        audit($tid, 'Transaksi dikonfirmasi', txn_cfg($type)['confirm']); foreach ($log as $d) audit($tid, 'Stok diperbarui', $d);
        $pdo->commit(); return $tid;
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
}

function txn_page(string $type): void {
    $c = txn_cfg($type); $file = $c['file']; $SK = "txn_$type";
    $step = $_GET['step'] ?? '1';

    /* ---------- POST actions ---------- */
    if (is_post()) {
        csrf_check(); $act = $_POST['act'] ?? '';
        if ($act === 'cancel') { unset($_SESSION[$SK], $_SESSION[$SK . '_draft']); redirect('overview.php'); }
        [$v, $lines] = txn_collect($type, $_POST);
        if ($act === 'draft') { $_SESSION[$SK . '_draft'] = $_POST; flash('Draf disimpan. Anda dapat melanjutkannya nanti.'); redirect($file); }
        if ($act === 'review') {
            [$E, $out] = txn_validate($type, $v, $lines);
            if (!$E['blocked']) { $_SESSION[$SK] = $_POST; redirect("$file?step=review"); }
            $step = '1'; $show = [$v, $lines, $E, $out];
        }
        if ($act === 'confirm') {
            [$v, $lines] = txn_collect($type, $_SESSION[$SK] ?? []);
            [$E, $out] = txn_validate($type, $v, $lines);
            if ($E['blocked'] || !$out) { flash('Data transaksi berubah atau tidak valid. Periksa kembali.', 'err'); redirect($file); }
            try { $tid = txn_commit($type, $v, $out); unset($_SESSION[$SK], $_SESSION[$SK . '_draft']); redirect("$file?step=done&id=$tid"); }
            catch (RuntimeException $ex) { flash(e($ex->getMessage()), 'err'); redirect($file); }
            catch (PDOException $ex) { flash('Gagal menyimpan transaksi: ' . e($ex->getMessage()), 'err'); redirect($file); }
        }
    }

    /* ---------- Step 3: success ---------- */
    if ($step === 'done') {
        $t = row("SELECT t.*, u.name uname, s.name sname FROM stock_transactions t JOIN users u ON u.id=t.created_by LEFT JOIN suppliers s ON s.id=t.supplier_id WHERE t.id=? AND t.type=? AND t.branch_id=?", [(int)($_GET['id'] ?? 0), $type, bid()]);
        if (!$t) redirect($file);
        $ls = rows("SELECT x.*, i.name, i.sku, i.min_stock FROM stock_transaction_items x JOIN items i ON i.id=x.item_id WHERE x.transaction_id=? ORDER BY x.id", [$t['id']]);
        render_header(['title' => $c['title'], 'active' => $c['active']]); txn_head($c); echo txn_steps(3); ?>
<div class="grid" style="grid-template-columns:minmax(0,420px) minmax(0,1fr);align-items:start">
  <div class="card success-card"><span class="ok-ico"><?= ico('check-circle', true) ?></span><h3 style="font-size:15px;font-weight:590;color:var(--heading)"><?= $c['done'] ?></h3>
    <p class="muted" style="margin:6px 0 16px;font-size:13px"><?= $c['doneText'] ?> <?= e($t['reference']) ?>.</p>
    <div class="head-actions" style="justify-content:flex-end"><a class="btn btn-secondary" href="<?= url($file) ?>"><?= $c['again'] ?></a><a class="btn btn-primary" href="<?= url('history.php?q=' . urlencode($t['reference'])) ?>">Lihat Riwayat</a></div></div>
  <div class="card"><div class="card-head">Perubahan Stok</div>
    <div class="table-wrap"><table class="t compact"><thead><tr><th>Barang</th><th class="r">Sebelum</th><th class="r">Perubahan</th><th class="r">Sesudah</th></tr></thead><tbody>
    <?php foreach ($ls as $l): ?><tr><td><?= item_cell($l) ?></td><td class="r"><?= ton($l['balance_before']) ?></td><td class="r <?= $l['qty_change'] > 0 ? 'pos' : '' ?>"><?= signed_ton($l['qty_change']) ?></td><td class="r"><?= ton($l['balance_after']) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <div class="kv-table" style="padding-top:8px">
      <?php foreach ($ls as $l): $b = stock_status($l['balance_before'], $l['min_stock']); $a = stock_status($l['balance_after'], $l['min_stock']); ?>
      <div class="kv" style="grid-template-columns:140px 1fr;border-bottom:0;padding:8px 0"><dt>Status stok:</dt><dd style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><?= $b === $a ? status_badge($a) : status_badge($b) . ico('arrow-right') . status_badge($a) ?><?= $type === 'out' ? '<span class="small muted" style="font-weight:400">(sisa ' . ton($l['balance_after']) . ', minimum ' . ton($l['min_stock']) . ')</span>' : '' ?></dd></div><?php endforeach; ?>
      <div class="kv"><dt>No. Referensi</dt><dd><?= e($t['reference']) ?></dd></div>
      <div class="kv"><dt>Dicatat oleh</dt><dd><?= e($t['uname']) ?> · <?= dt($t['created_at'], 'j M Y, H:i') ?></dd></div>
      <div class="kv"><dt><?= $type === 'in' ? 'Pemasok' : 'Tujuan Pengiriman' ?></dt><dd><?= e($type === 'in' ? $t['sname'] : $t['destination']) ?></dd></div></div></div>
</div><?php render_footer(); return;
    }

    /* ---------- Step 2: review ---------- */
    if ($step === 'review') {
        if (empty($_SESSION[$SK])) redirect($file);
        [$v, $lines] = txn_collect($type, $_SESSION[$SK]); [$E, $out] = txn_validate($type, $v, $lines);
        if ($E['blocked']) redirect($file);
        $ref = next_reference($type, $v['trans_date']); $first = reset($out); $tot = array_sum(array_column($out, 'qty'));
        $sup = $type === 'in' ? val("SELECT name FROM suppliers WHERE id=?", [(int)$v['supplier_id']]) : '';
        $kv = $type === 'in' ? [['No. Referensi', $ref], ['Pemasok', $sup], ['No. Surat Jalan Pemasok', $v['delivery_note']], ['Tanggal Terima', dt($v['trans_date'])], ['Catatan', $v['note'] ?: '—']]
            : [['No. Referensi', $ref], ['Tujuan Pengiriman', $v['destination']], ['Penerima', $v['recipient']], ['Tanggal Keluar', dt($v['trans_date'])], ['Alasan', $v['reason']], ['Catatan', $v['note'] ?: '—']];
        render_header(['title' => $c['title'], 'active' => $c['active']]); txn_head($c); echo txn_steps(2); ?>
<div class="form-main"><div class="stack">
  <div class="card"><div class="card-head">Detail Transaksi</div><dl class="kv-table"><?php foreach ($kv as [$k, $val]): ?><div class="kv"><dt><?= $k ?></dt><dd><?= e($val) ?></dd></div><?php endforeach; ?></dl></div>
  <div class="card"><div class="card-head">Rincian Barang</div><div class="table-wrap"><table class="t"><thead><tr><th>Barang</th><th class="r"><?= $c['cur'] ?></th><th class="r">Perubahan</th><th class="r"><?= $c['after'] ?></th></tr></thead><tbody>
    <?php foreach ($out as $l): ?><tr><td><?= item_cell($l['item']) ?></td><td class="r"><?= ton($l['item']['stock']) ?></td><td class="r <?= $l['chg'] > 0 ? 'pos' : '' ?>"><?= signed_ton($l['chg']) ?></td><td class="r"><?= ton($l['item']['stock'] + $l['chg']) ?></td></tr><?php endforeach; ?></tbody></table></div><div style="height:8px"></div></div>
</div><div class="stack">
  <div class="card"><div class="card-head"><?= $c['sum'] ?></div><div class="sum"><div class="kv"><dt>Jumlah item</dt><dd><?= count($out) ?> barang</dd></div><div class="kv"><dt><?= $c['total'] ?></dt><dd><?= ton($tot) ?></dd></div>
    <div class="kv"><dt><?= $type === 'in' ? 'Pemasok' : 'Tujuan Pengiriman' ?></dt><dd><?= e($type === 'in' ? $sup : $v['destination']) ?></dd></div><div class="kv"><dt>Tanggal</dt><dd><?= dt($v['trans_date']) ?></dd></div></div></div>
  <?= txn_impact($type, $out) ?>
  <form method="post" class="head-actions" style="justify-content:flex-end" id="cf"><?= csrf_field() ?><input type="hidden" name="act" value="confirm">
    <a class="btn btn-secondary" href="<?= url($file) ?>"><?= ico('arrow-left') ?>Kembali</a><button type="button" class="btn btn-primary" data-open="m-confirm"><?= ico('check') ?><?= $c['confirm'] ?></button></form>
</div></div>
<div class="overlay" id="m-confirm" hidden><div class="modal"><div class="m-ico m-blue"><?= ico('info', true) ?></div><h3><?= $c['ask'] ?></h3>
  <p class="d">Stok <?= e($first['item']['name']) ?> <?= $c['verb'] ?> <?= ton($first['qty']) ?> (<?= qty($first['item']['stock']) ?> → <?= ton($first['item']['stock'] + $first['chg']) ?>)<?= count($out) > 1 ? ' dan ' . (count($out) - 1) . ' barang lainnya' : '' ?>. Transaksi <?= e($ref) ?> tidak dapat diubah setelah dikonfirmasi.</p>
  <div class="acts"><button type="button" class="btn btn-secondary" data-close>Periksa Lagi</button><button type="submit" form="cf" class="btn btn-primary"><?= $c['confirm'] ?></button></div></div></div>
<?php render_footer(); return;
    }

    /* ---------- Step 1: form ---------- */
    if (!isset($show)) {
        $src = $_SESSION[$SK] ?? $_SESSION[$SK . '_draft'] ?? [];
        if (!$src && ($_GET['item'] ?? '')) $src['item_id'] = [(int)$_GET['item']];
        if (!$src && ($_GET['sup'] ?? '')) $src['supplier_id'] = (int)$_GET['sup'];
        [$v, $lines] = txn_collect($type, $src); $E = ['fields' => [], 'rows' => [], 'top' => null, 'blocked' => false];
        [, $out] = txn_validate($type, $v, $lines); $E['blocked'] = false;
        $show = [$v, $lines, $E, $out];
    }
    [$v, $lines, $E, $out] = $show; if (!$lines) $lines = [['item_id' => 0, 'qty_raw' => '']];
    $all = rows("SELECT i.id,i.name,i.sku,i.stock,i.min_stock FROM items i WHERE i.branch_id=? ORDER BY i.name", [bid()]);
    $json = json_encode(array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'sku' => $r['sku'], 'stock' => (float)$r['stock'], 'min' => (float)$r['min_stock']], $all));
    $sups = rows("SELECT id,name FROM suppliers ORDER BY name"); $ref = next_reference($type, $v['trans_date']);
    $fe = fn($k) => $E['fields'][$k] ?? null; $cls = fn($k) => isset($E['fields'][$k]) ? ' has-error' : '';
    $tot = array_sum(array_column($out, 'qty')); $nItems = count($out);
    $inp = fn($k, $label) => '<div class="field' . $cls($k) . '"><label>' . $label . '<span class="req">*</span></label><input class="input" name="' . $k . '" value="' . e($v[$k]) . '" placeholder="Isi di sini">' . field_error($fe($k)) . '</div>';
    render_header(['title' => $c['title'], 'active' => $c['active']]); txn_head($c); echo txn_steps(1); ?>
<form method="post" novalidate data-wizard="<?= $type ?>"><?= csrf_field() ?>
<script type="application/json" id="items-data"><?= $json ?></script>
<?php if ($E['top']): ?><?= alert('err', $E['top'][0], $E['top'][1]) ?><?php endif; ?>
<div class="form-main"><div class="stack">
  <div class="card"><div class="card-head"><?= $c['detail'] ?></div><div class="form-grid">
    <div class="field"><label>No. Referensi Transaksi</label><input class="input" value="<?= e($ref) ?>" disabled><span class="hint">Dibuat otomatis oleh sistem</span></div>
    <?php if ($type === 'in'): ?>
      <?= $inp('delivery_note', 'No. Surat Jalan Pemasok') ?>
      <div class="field<?= $cls('supplier_id') ?>"><label>Pemasok<span class="req">*</span></label><select class="select" name="supplier_id"><option value="">Pilih pemasok</option><?php foreach ($sups as $s): ?><option value="<?= $s['id'] ?>" <?= (string)$v['supplier_id'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><?= field_error($fe('supplier_id')) ?></div>
      <div class="field<?= $cls('trans_date') ?>"><label>Tanggal Terima<span class="req">*</span></label><input class="input" type="date" name="trans_date" value="<?= e($v['trans_date']) ?>"><?= field_error($fe('trans_date')) ?></div>
    <?php else: ?>
      <?= $inp('recipient', 'Penerima') . $inp('destination', 'Tujuan Pengiriman') ?>
      <div class="field<?= $cls('trans_date') ?>"><label>Tanggal Keluar<span class="req">*</span></label><input class="input" type="date" name="trans_date" value="<?= e($v['trans_date']) ?>"><?= field_error($fe('trans_date')) ?></div>
      <div class="field span2<?= $cls('reason') ?>"><label>Alasan Pengeluaran<span class="req">*</span></label><select class="select" name="reason"><option value="">Pilih alasan</option><?php foreach (['Penjualan', 'Proyek', 'Penyesuaian', 'Rusak / Retur', 'Lainnya'] as $r): ?><option <?= $v['reason'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select><?= field_error($fe('reason')) ?></div>
    <?php endif; ?>
    <div class="field span2"><label>Catatan</label><textarea class="textarea" name="note" placeholder="Tulis keterangan..."><?= e($v['note']) ?></textarea></div>
  </div></div>
  <div class="card"><div class="card-head"><?= $c['items'] ?></div>
    <div class="table-wrap"><table class="t"><thead><tr><th>Barang</th><th class="r"><?= $c['cur'] ?></th><th class="r"><?= $c['qty'] ?></th><th class="r"><?= $c['after'] ?></th><th></th></tr></thead><tbody id="rows">
    <?php foreach ($lines as $i => $l): $it = $l['item_id'] ? row("SELECT * FROM items WHERE id=? AND branch_id=?", [$l['item_id'], bid()]) : null; $bad = isset($E['rows'][$i]); ?>
      <tr class="irow" <?= $bad ? 'data-touched="1"' : '' ?>><td><input type="hidden" name="item_id[]" value="<?= $it['id'] ?? '' ?>"><div class="disp"><?php if ($it): echo item_cell($it); else: ?><select class="select pick" style="min-width:210px;padding:7px 30px 7px 10px;min-height:36px"><option value="">Pilih barang</option><?php foreach ($all as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['sku']) ?>)</option><?php endforeach; ?></select><?php endif; ?></div></td>
        <td class="r cur">—</td><td class="r"><div class="row-input<?= $bad ? ' bad' : '' ?>"><input name="qty[]" inputmode="decimal" value="<?= e($l['qty_raw']) ?>" placeholder="0"><span>Ton</span></div></td><td class="r after">—</td>
        <td><button type="button" class="icon-act del" aria-label="Hapus baris"><?= ico('trash') ?></button></td></tr>
      <?php if ($bad): ?><tr class="row-hint"><td colspan="5" style="height:auto;padding:0 16px 8px"><?= field_error($E['rows'][$i]) ?></td></tr><?php endif; ?>
    <?php endforeach; ?></tbody></table></div>
    <div style="padding:0 16px 16px"><button type="button" class="btn btn-secondary" id="add-row"><?= ico('plus') ?>Tambah Barang</button></div>
    <template id="row-tpl"><tr class="irow"><td><input type="hidden" name="item_id[]"><div class="disp"><select class="select pick" style="min-width:210px;padding:7px 30px 7px 10px;min-height:36px"><option value="">Pilih barang</option><?php foreach ($all as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['sku']) ?>)</option><?php endforeach; ?></select></div></td>
      <td class="r cur">—</td><td class="r"><div class="row-input"><input name="qty[]" inputmode="decimal" placeholder="0"><span>Ton</span></div></td><td class="r after">—</td><td><button type="button" class="icon-act del" aria-label="Hapus baris"><?= ico('trash') ?></button></td></tr></template>
  </div>
</div><div class="stack">
  <div class="card"><div class="card-head"><?= $c['sum'] ?></div><div class="sum"><div class="kv"><dt>Jumlah item</dt><dd id="sum-count"><?= $nItems ?> barang</dd></div><div class="kv"><dt><?= $c['total'] ?></dt><dd id="sum-total"><?= ton($tot) ?></dd></div>
    <div class="kv"><dt><?= $type === 'in' ? 'Pemasok' : 'Tujuan Pengiriman' ?></dt><dd data-mirror="<?= $type === 'in' ? 'supplier_id' : 'destination' ?>">—</dd></div><div class="kv"><dt>Tanggal</dt><dd data-mirror="trans_date"><?= dt($v['trans_date']) ?></dd></div></div></div>
  <?php if ($E['blocked']): ?><?= alert('warn', 'Tinjau tidak tersedia', 'Perbaiki kolom bertanda merah untuk melanjutkan ke tahap tinjau.') ?><?php else: ?><?= txn_impact($type, $out) ?><?php endif; ?>
  <div class="head-actions" style="justify-content:flex-end"><button class="btn btn-secondary" name="act" value="draft" type="submit">Simpan Draf</button>
    <button class="btn btn-primary<?= $E['blocked'] ? ' disabled' : '' ?>" name="act" value="review" type="submit" <?= $E['blocked'] ? 'disabled' : '' ?>><?= ico('arrow-right') ?>Lanjut ke Tinjau</button></div>
</div></div></form>
<?php render_footer();
}

function txn_head(array $c): void {
    echo '<div class="page-head"><div><h1 class="page-title">' . $c['title'] . '</h1><p class="page-sub">' . e($c['sub']) . '</p></div>
      <form method="post">' . csrf_field() . '<input type="hidden" name="act" value="cancel"><button class="btn btn-secondary">Batal</button></form></div>';
}
