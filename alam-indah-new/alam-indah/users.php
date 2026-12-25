<?php
require __DIR__ . '/includes/bootstrap.php'; require_can('users.manage');
if (is_post() && ($_POST['do'] ?? '') === 'delete') {
    csrf_check(); $id = (int)$_POST['id']; $u = row("SELECT * FROM users WHERE id=?", [$id]);
    if (!$u) flash('Pengguna tidak ditemukan.', 'err');
    elseif ($id === user()['id']) flash('Anda tidak dapat menghapus akun sendiri.', 'err');
    elseif ($u['role'] === 'super_admin' && (int)val("SELECT COUNT(*) FROM users WHERE role='super_admin' AND is_active") <= 1) flash('Super Admin terakhir tidak dapat dihapus.', 'err');
    elseif (val("SELECT (SELECT COUNT(*) FROM stock_transactions WHERE created_by=?) + (SELECT COUNT(*) FROM items WHERE created_by=? OR updated_by=?)", [$id, $id, $id])) flash('Pengguna memiliki riwayat transaksi. Nonaktifkan akun sebagai gantinya.', 'err');
    else { q("DELETE FROM audit_log WHERE user_id=?", [$id]); q("DELETE FROM users WHERE id=?", [$id]); flash('Pengguna “' . e($u['name']) . '” berhasil dihapus.'); }
    redirect('users.php');
}
$st = $_GET['status'] ?? 'all'; $qq = trim($_GET['q'] ?? ''); $role = $_GET['role'] ?? ''; $br = (int)($_GET['br'] ?? 0); $page = max(1, (int)($_GET['page'] ?? 1));
$w = ['TRUE']; $p = []; if ($qq !== '') { $w[] = '(u.name ILIKE ? OR u.email ILIKE ?)'; array_push($p, "%$qq%", "%$qq%"); } if (isset(ROLE_LABEL[$role])) { $w[] = 'u.role=?'; $p[] = $role; } if ($br) { $w[] = 'u.branch_id=?'; $p[] = $br; }
$c = row("SELECT COUNT(*) a, COUNT(*) FILTER (WHERE u.is_active) t, COUNT(*) FILTER (WHERE NOT u.is_active) n FROM users u WHERE " . implode(' AND ', $w), $p);
$cw = $st === 'aktif' ? ' AND u.is_active' : ($st === 'nonaktif' ? ' AND NOT u.is_active' : '');
$ORD = ['name' => 'u.name', 'email' => 'u.email', 'last' => 'u.last_login_at']; $ob = order_by($ORD, 'name-asc');
$total = (int)val("SELECT COUNT(*) FROM users u WHERE " . implode(' AND ', $w) . $cw, $p);
$data = rows("SELECT u.*, b.name branch_name FROM users u JOIN branches b ON b.id=u.branch_id WHERE " . implode(' AND ', $w) . "$cw ORDER BY $ob LIMIT 10 OFFSET " . (($page - 1) * 10), $p);
$qs = fn(array $o) => '?' . http_build_query(array_filter(array_merge($_GET, $o, ['page' => null]), fn($v) => $v !== null && $v !== ''));
$tab = fn($k, $l, $n) => '<a class="tab' . ($st === $k ? ' on' : '') . '" href="' . e($qs(['status' => $k === 'all' ? null : $k])) . '">' . $l . ' (' . $n . ')</a>';
$matrix = [['Data Barang', 'Penuh', 'Tambah & Ubah', 'Lihat'], ['Kategori & Supplier', 'Penuh', 'Lihat', 'Lihat'], ['Barang Masuk', 'Penuh', 'Penuh', '—'], ['Barang Keluar', 'Penuh', 'Penuh', '—'], ['Riwayat & Stok Menipis', 'Penuh', 'Lihat', 'Lihat'], ['Laporan', 'Penuh', 'Lihat', 'Lihat'], ['Hapus Data', 'Ya', '—', '—'], ['Pindah Cabang', 'Ya', '—', '—'], ['Pengguna & Gudang', 'Penuh', '—', '—']];
render_header(['title' => 'Pengguna', 'active' => 'users']); ?>
<div class="page-head"><div><h1 class="page-title">Pengguna</h1><p class="page-sub">Kelola akun dan akses pengguna gudang</p></div>
  <div class="head-actions"><button class="btn btn-secondary" data-open="m-roles"><?= ico('shield-check') ?>Peran &amp; Izin</button><a class="btn btn-primary" href="<?= url('user_form.php') ?>"><?= ico('user-plus') ?>Tambah Pengguna</a></div></div>
<div class="tabs"><?= $tab('all', 'Semua', $c['a']) . $tab('aktif', 'Aktif', $c['t']) . $tab('nonaktif', 'Nonaktif', $c['n']) ?></div>
<div class="card"><form class="toolbar" method="get"><input type="hidden" name="status" value="<?= e($st === 'all' ? '' : $st) ?>">
  <label class="search"><?= ico('magnifying-glass') ?><input name="q" value="<?= e($qq) ?>" placeholder="Cari nama atau email..." aria-label="Cari pengguna"></label>
  <label class="chip"><select name="role" data-auto-submit><option value="">Semua Peran</option><?php foreach (ROLE_LABEL as $k => $l): ?><option value="<?= $k ?>" <?= $role === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label>
  <label class="chip"><select name="br" data-auto-submit><option value="0">Semua Cabang</option><?php foreach (branches() as $b): ?><option value="<?= $b['id'] ?>" <?= $br === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label></form>
  <div class="table-wrap"><table class="t"><thead><tr><th><?= sort_link('Pengguna', 'name') ?></th><th><?= sort_link('Email', 'email') ?></th><th>Peran</th><th>Cabang</th><th>Status</th><th><?= sort_link('Terakhir Aktif', 'last') ?></th><th>Aksi</th></tr></thead><tbody>
  <?php foreach ($data as $r): ?><tr><td><span class="who"><span class="av lg"><?= e(initials($r['name'])) ?></span><?= e($r['name']) ?><?= $r['id'] == user()['id'] ? ' <span class="small muted">(Anda)</span>' : '' ?></span></td><td><?= e($r['email']) ?></td><td><?= role_badge($r['role']) ?></td><td><?= e($r['branch_name']) ?></td>
    <td><?= $r['is_active'] ? '<span class="badge b-ok">Aktif ' . ico('check-circle', true) . '</span>' : '<span class="badge b-neu">Nonaktif ' . ico('minus-circle', true) . '</span>' ?></td><td><?= $r['last_login_at'] ? dt($r['last_login_at'], 'j M Y, H:i') : '—' ?></td>
    <td><span style="display:flex;gap:10px"><a class="icon-act" href="<?= url('user_form.php?id=' . $r['id']) ?>" aria-label="Lihat"><?= ico('eye') ?></a><a class="icon-act" href="<?= url('user_form.php?id=' . $r['id']) ?>" aria-label="Edit"><?= ico('pencil-simple') ?></a>
    <?php if ($r['id'] != user()['id']): ?><form method="post" data-confirm data-title="Hapus pengguna <?= e($r['name']) ?>?" data-text="Akun akan dihapus permanen. Jika pengguna memiliki riwayat transaksi, nonaktifkan akun sebagai gantinya." data-ok="Hapus Pengguna"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="icon-act del" aria-label="Hapus"><?= ico('trash') ?></button></form><?php endif; ?></span></td></tr><?php endforeach; ?></tbody></table></div>
  <?= $data ? pagination($total, $page, 10, 'pengguna') : empty_state('magnifying-glass', 'Pengguna tidak ditemukan', 'Tidak ada pengguna yang cocok dengan filter.', 'Hapus Filter', url('users.php')) ?></div>
<div class="overlay" id="m-roles" hidden><div class="modal" style="width:min(640px,100%)"><h3 style="font-size:16px">Peran &amp; Izin</h3><p class="d">Hak akses ditegakkan oleh sistem pada setiap halaman dan aksi.</p>
  <div class="table-wrap" style="padding:0"><table class="t compact" style="min-width:0"><thead><tr><th>Fitur</th><th>Super Admin</th><th>Admin</th><th>Staff</th></tr></thead><tbody><?php foreach ($matrix as $m): ?><tr><td><?= $m[0] ?></td><?php for ($i = 1; $i < 4; $i++): ?><td><?= $m[$i] === '—' ? '<span class="muted">—</span>' : '<span class="badge ' . ($m[$i] === 'Lihat' ? 'b-neu' : ($m[$i] === 'Tambah & Ubah' ? 'b-info' : 'b-ok')) . '">' . $m[$i] . '</span>' ?></td><?php endfor; ?></tr><?php endforeach; ?></tbody></table></div>
  <div class="acts"><button class="btn btn-secondary" data-close>Tutup</button></div></div></div>
<?php render_footer();
