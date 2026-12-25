<?php
require __DIR__ . '/includes/bootstrap.php'; require_login();
$qq = trim($_GET['q'] ?? ''); $city = $_GET['city'] ?? ''; $cat = (int)($_GET['cat'] ?? 0); $page = max(1, (int)($_GET['page'] ?? 1));
$ORD = ['name' => 's.name', 'city' => 's.city', 'contact' => 's.contact_person', 'phone' => 's.phone', 'email' => 's.email', 'n' => 'n'];
$w = ['TRUE']; $p = [];
if ($qq !== '') { $w[] = '(s.name ILIKE ? OR s.contact_person ILIKE ? OR s.email ILIKE ? OR s.phone ILIKE ?)'; array_push($p, "%$qq%", "%$qq%", "%$qq%", "%$qq%"); }
if ($city !== '') { $w[] = 's.city=?'; $p[] = $city; }
if ($cat) { $w[] = 'EXISTS (SELECT 1 FROM supplier_categories sc WHERE sc.supplier_id=s.id AND sc.category_id=?)'; $p[] = $cat; }
$base = "SELECT s.*, COUNT(i.id) n, (SELECT STRING_AGG(c.name, '|' ORDER BY c.name) FROM supplier_categories sc JOIN categories c ON c.id=sc.category_id WHERE sc.supplier_id=s.id) cats FROM suppliers s LEFT JOIN items i ON i.supplier_id=s.id AND i.branch_id=" . bid() . " WHERE " . implode(' AND ', $w) . " GROUP BY s.id";
$ob = order_by($ORD, 'name-asc');
if (($_GET['export'] ?? '') === 'csv') csv_download('supplier.csv', ['Pemasok', 'Kota', 'Kontak', 'Telepon', 'Email', 'Barang'], array_map(fn($r) => [$r['name'], $r['city'], $r['contact_person'], $r['phone'], $r['email'], $r['n']], rows("$base ORDER BY $ob", $p)));
$total = count(rows($base, $p)); $data = rows("$base ORDER BY $ob LIMIT 10 OFFSET " . (($page - 1) * 10), $p);
$catsAll = rows("SELECT id,name FROM categories ORDER BY name"); $cities = array_column(rows("SELECT DISTINCT city FROM suppliers ORDER BY city"), 'city'); $exp = '?' . http_build_query(array_merge($_GET, ['export' => 'csv']));
render_header(['title' => 'Supplier', 'active' => 'suppliers', 'export' => $exp]); ?>
<div class="page-head"><div><h1 class="page-title">Supplier</h1><p class="page-sub">Direktori pemasok batu alam beserta kontak dan barang yang dipasok</p></div>
  <div class="head-actions"><a class="btn btn-secondary" href="<?= e($exp) ?>"><?= ico('export') ?>Export</a><?php if (can('suppliers.manage')): ?><a class="btn btn-primary" href="<?= url('supplier_form.php') ?>"><?= ico('plus') ?>Tambah Supplier</a><?php endif; ?></div></div>
<div class="card">
  <form class="toolbar" method="get"><label class="search"><?= ico('magnifying-glass') ?><input name="q" value="<?= e($qq) ?>" placeholder="Cari pemasok atau kontak..." aria-label="Cari pemasok"></label>
    <label class="chip"><select name="cat" data-auto-submit><option value="0">Semua Kategori</option><?php foreach ($catsAll as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label>
    <label class="chip"><select name="city" data-auto-submit><option value="">Semua Kota</option><?php foreach ($cities as $c): ?><option <?= $city === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select><?= ico('caret-down', false, 'caret') ?></label></form>
  <div class="table-wrap"><table class="t"><thead><tr><th><?= sort_link('Pemasok', 'name') ?></th><th>Kategori</th><th><?= sort_link('Kota', 'city') ?></th><th><?= sort_link('Kontak Person', 'contact') ?></th><th><?= sort_link('Telepon', 'phone') ?></th><th><?= sort_link('Email', 'email') ?></th><th class="r"><?= sort_link('Barang', 'n') ?></th><th>Aksi</th></tr></thead><tbody>
  <?php foreach ($data as $r): ?><tr class="click" data-href="<?= url('supplier_view.php?id=' . $r['id']) ?>"><td><span class="who"><span class="av lg"><?= e(company_initials($r['name'])) ?></span><?= e($r['name']) ?></span></td><td><?php $cl = array_filter(explode('|', (string)$r['cats'])); if (!$cl) echo '<span class="muted">—</span>'; else { echo '<span class="cat-chips">'; foreach (array_slice($cl, 0, 2) as $cn) echo '<span class="badge b-neu">' . e($cn) . '</span>'; if (count($cl) > 2) echo '<span class="badge b-neu">+' . (count($cl) - 2) . '</span>'; echo '</span>'; } ?></td><td><?= e($r['city']) ?></td><td><?= e($r['contact_person']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($r['email']) ?></td><td class="r"><?= $r['n'] ?> barang</td>
    <td><span style="display:flex;gap:10px"><a class="icon-act" href="<?= url('supplier_view.php?id=' . $r['id']) ?>" aria-label="Lihat"><?= ico('eye') ?></a><?php if (can('suppliers.manage')): ?><a class="icon-act" href="<?= url('supplier_form.php?id=' . $r['id']) ?>" aria-label="Edit"><?= ico('pencil-simple') ?></a><?php endif; ?></span></td></tr><?php endforeach; ?></tbody></table></div>
  <?= $data ? pagination($total, $page, 10, 'supplier') : empty_state('magnifying-glass', 'Supplier tidak ditemukan', 'Tidak ada pemasok yang cocok dengan pencarian atau filter.', 'Hapus Filter', url('suppliers.php')) ?></div>
<?php render_footer();
