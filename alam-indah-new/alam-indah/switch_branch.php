<?php
// Ganti cabang aktif — hanya Super Admin.
require __DIR__ . '/includes/bootstrap.php'; require_login();
if (!is_post()) redirect('overview.php'); csrf_check();
if (!can_switch_branch()) { http_response_code(403); render_forbidden(); exit; }
$b = row("SELECT * FROM branches WHERE id=? AND is_active", [(int)($_POST['branch_id'] ?? 0)]);
if ($b) { $_SESSION['branch_id'] = (int)$b['id']; flash('Beralih ke cabang ' . e($b['name'])); }
$back = $_POST['back'] ?? ''; // kembali ke halaman yang sama bila aman (path lokal, bukan halaman detail milik cabang lain)
$page = basename(parse_url($back, PHP_URL_PATH) ?: '');
$safe = ['overview.php', 'items.php', 'categories.php', 'suppliers.php', 'history.php', 'low_stock.php', 'reports.php', 'users.php', 'incoming.php', 'outgoing.php'];
redirect(in_array($page, $safe, true) ? $page : 'overview.php');
