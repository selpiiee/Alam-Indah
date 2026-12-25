<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

$CONFIG = require __DIR__ . '/../config/config.php';
define('BASE', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/'));

/* ---------------- database ---------------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    global $CONFIG; $c = $CONFIG['db'];
    $pdo = new PDO("pgsql:host={$c['host']};port={$c['port']};dbname={$c['name']}", $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }

/* ---------------- escaping, urls, flash, csrf ---------------- */
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function url(string $path = ''): string { return BASE . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . (str_starts_with($path, 'http') || str_starts_with($path, '/') ? $path : url($path))); exit; }
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = ['m' => $msg, 't' => $type]; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf() . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) { http_response_code(419); exit('Sesi kedaluwarsa. Muat ulang halaman.'); }
}
function is_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function old(string $k, $default = '') { return $_POST[$k] ?? $default; }
function ico(string $name, bool $fill = false, string $cls = ''): string {
    return '<i class="' . ($fill ? 'ph-fill' : 'ph') . ' ph-' . $name . ($cls ? " $cls" : '') . '"></i>';
}

/* ---------------- roles & permissions ---------------- */
const ROLE_LABEL = ['super_admin' => 'Super Admin', 'admin' => 'Admin', 'staff' => 'Staff'];
const PERMS = [
    'super_admin' => ['*'],                                              // everything
    'admin'       => ['items.create', 'items.edit', 'txn.create'],       // add & edit stock only
    'staff'       => [],                                                 // spectator: view only
];
function user(): ?array { return $_SESSION['user'] ?? null; }
function can(string $perm): bool {
    $list = PERMS[user()['role'] ?? ''] ?? [];
    return in_array('*', $list, true) || in_array($perm, $list, true);
}
function require_login(): void {
    if (!user()) { $_SESSION['back'] = $_SERVER['REQUEST_URI']; redirect('login.php'); }
    if (!can_switch_branch()) $_SESSION['branch_id'] = (int)(user()['branch_id'] ?? 1); // Admin & Staff: cabang terkunci
    if (!empty(user()['must_change']) && basename($_SERVER['SCRIPT_NAME']) !== 'profile.php') redirect('profile.php?force=1');
}
function require_can(string $perm): void {
    require_login();
    if (!can($perm)) { http_response_code(403); render_forbidden(); exit; }
}

/* ---------------- formatting (Indonesian) ---------------- */
const BULAN = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const BULAN_FULL = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
function qty($n): string { $n = (float)$n; return number_format($n, floor($n) == $n ? 0 : 1, ',', '.'); }
function ton($n): string { return qty($n) . ' Ton'; }
function signed_ton($n): string { $n = (float)$n; return ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . qty(abs($n)) . ' Ton'; }
function rp($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function rp_short(float $n): array { // [value, unit]
    if ($n >= 1e9) return [number_format($n / 1e9, 2, ',', '.'), 'Miliar'];
    if ($n >= 1e6) return [number_format($n / 1e6, $n < 1e7 ? 2 : 1, ',', '.'), 'Juta'];
    return [number_format($n, 0, ',', '.'), ''];
}
function dt($v, string $fmt = 'j M Y'): string {
    if (!$v) return '—';
    $d = new DateTime($v);
    $out = '';
    foreach (str_split($fmt) as $ch) {
        $out .= $ch === 'M' ? BULAN[(int)$d->format('n')] : ($ch === 'F' ? BULAN_FULL[(int)$d->format('n')] : $d->format($ch));
    }
    return $out;
}
function initials(string $name): string {
    $p = preg_split('/\s+/', trim($name)); $s = '';
    foreach (array_slice($p, 0, 2) as $w) $s .= mb_strtoupper(mb_substr($w, 0, 1));
    return $s;
}
function company_initials(string $name): string { // "CV Karya Batu Mandiri" -> KB
    $p = array_values(array_filter(preg_split('/\s+/', $name), fn($w) => !in_array(strtoupper($w), ['CV', 'PT', 'UD'])));
    return initials(implode(' ', $p));
}

/* ---------------- stock domain ---------------- */
function stock_status($stock, $min): string { $stock = (float)$stock; return $stock <= 0 ? 'habis' : ($stock < (float)$min ? 'menipis' : 'tersedia'); }
function status_badge(string $s): string {
    return match ($s) {
        'tersedia' => '<span class="badge b-ok">Tersedia ' . ico('check-circle', true) . '</span>',
        'menipis'  => '<span class="badge b-warn">Menipis ' . ico('warning', true) . '</span>',
        default    => '<span class="badge b-err">Habis ' . ico('x-circle', true) . '</span>',
    };
}
function severity($stock, $min): string {
    $stock = (float)$stock; $min = (float)$min;
    if ($stock <= 0) return 'kritis';
    $r = $min > 0 ? $stock / $min : 1;
    return $r < 0.5 ? 'tinggi' : ($r < 0.9 ? 'sedang' : 'rendah');
}
function severity_badge(string $s): string {
    return match ($s) {
        'kritis' => '<span class="badge b-crit">Kritis ' . ico('x-circle', true) . '</span>',
        'tinggi' => '<span class="badge b-high">Tinggi ' . ico('warning', true) . '</span>',
        'sedang' => '<span class="badge b-warn">Sedang ' . ico('warning-circle', true) . '</span>',
        default  => '<span class="badge b-neu">Rendah ' . ico('info', true) . '</span>',
    };
}
function stock_cell($stock, $min): string {
    $pct = (float)$min > 0 ? min(100, (float)$stock / (float)$min * 100) : 100;
    return '<div class="stock-cell"><b>' . qty($stock) . ' / ' . ton($min) . '</b><div class="sbar' . ((float)$stock <= 0 ? ' zero' : '') . '"><i style="width:' . round($pct) . '%"></i></div></div>';
}
function type_badge(string $t): string {
    return match ($t) {
        'in'  => '<span class="badge b-ok">Masuk ' . ico('arrow-circle-down', true) . '</span>',
        'out' => '<span class="badge b-warn">Keluar ' . ico('arrow-circle-up', true) . '</span>',
        default => '<span class="badge b-neu">Penyesuaian ' . ico('sliders-horizontal', true) . '</span>',
    };
}
function role_badge(string $r): string {
    return $r === 'super_admin' ? '<span class="badge b-info">Super Admin ' . ico('shield-check', true) . '</span>'
         : ($r === 'admin' ? '<span class="badge b-neu">Admin ' . ico('user-gear', true) . '</span>'
         : '<span class="badge b-neu">Staff ' . ico('eye', true) . '</span>');
}
function low_stock_count(): int { return (int)val("SELECT COUNT(*) FROM items WHERE branch_id=? AND stock < min_stock", [bid()]); }

/* ---------------- cabang (branch) ----------------
 * Barang, stok, dan transaksi dicatat per cabang. Super Admin boleh berpindah cabang (menu kiri atas);
 * Admin & Staff terkunci pada cabang kerja yang ditetapkan di data pengguna. */
function bid(): int { return (int)($_SESSION['branch_id'] ?? 1); }
function branches(): array { static $b = null; return $b ??= rows("SELECT * FROM branches WHERE is_active ORDER BY id"); }
function branch(?int $id = null): array { foreach (branches() as $b) if ((int)$b['id'] === ($id ?? bid())) return $b; return branches()[0] ?? ['id' => 1, 'name' => 'Kota Malang', 'city' => 'Malang']; }
function can_switch_branch(): bool { return (user()['role'] ?? '') === 'super_admin'; }
/** SKU otomatis dari kode kategori, mis. kategori Andesit (AND) → BA-AND-010 */
const SKU_PREFIX = 'BA-';
function next_sku(int $categoryId): ?string {
    $code = val("SELECT code FROM categories WHERE id=?", [$categoryId]); if (!$code) return null; $code = strtoupper(trim($code));
    $max = val("SELECT MAX(SUBSTRING(sku FROM '[0-9]+$')::int) FROM items WHERE sku LIKE ?", [SKU_PREFIX . $code . '-%']);
    return SKU_PREFIX . $code . '-' . str_pad((string)((int)$max + 1), 3, '0', STR_PAD_LEFT);
}
/** Kategori yang dipasok satu supplier */
function supplier_cats(int $supplierId): array { return rows("SELECT c.id,c.name FROM supplier_categories sc JOIN categories c ON c.id=sc.category_id WHERE sc.supplier_id=? ORDER BY c.name", [$supplierId]); }
function item_cell(array $r): string {
    return '<div class="cell-prod"><span class="thumb">' . ico('cube', true) . '</span><span><b>' . e($r['name']) . '</b><small>' . e($r['sku']) . '</small></span></div>';
}
function next_reference(string $type, string $date): string {
    $prefix = ['in' => 'IN', 'out' => 'OUT', 'adjust' => 'ADJ'][$type] . '-' . date('ym', strtotime($date)) . '-';
    $max = val("SELECT MAX(SUBSTRING(reference FROM '[0-9]+$')::int) FROM stock_transactions WHERE reference LIKE ?", [$prefix . '%']);
    return $prefix . str_pad((string)((int)$max + 1), 3, '0', STR_PAD_LEFT);
}
/** Default report window = 7 days ending on the latest transaction date (falls back to today). */
function default_range(): array {
    $to = val("SELECT MAX(trans_date) FROM stock_transactions WHERE branch_id=?", [bid()]) ?: date('Y-m-d');
    return [date('Y-m-d', strtotime("$to -6 days")), $to];
}
function range_from_request(): array {
    [$f, $t] = default_range();
    $from = $_GET['from'] ?? $f; $to = $_GET['to'] ?? $t;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = $f;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = $t;
    if ($from > $to) [$from, $to] = [$to, $from];
    return [$from, $to];
}
function range_label(string $from, string $to): string {
    return dt($from, 'j M') . ' – ' . dt($to, 'j M Y');
}
function pagination(int $total, int $page, int $per, string $label): string {
    $pages = max(1, (int)ceil($total / $per)); $from = $total ? ($page - 1) * $per + 1 : 0; $to = min($total, $page * $per);
    $qs = $_GET; $link = function (int $p) use ($qs) { $qs['page'] = $p; return '?' . http_build_query($qs); };
    $h = '<div class="t-foot"><span>' . ($pages > 1 || $total ? "Menampilkan {$from}–{$to} dari {$total} {$label}" : "Menampilkan 0 dari 0 {$label}") . '</span><div class="pager">';
    $h .= $page > 1 ? '<a href="' . $link($page - 1) . '" aria-label="Sebelumnya">' . ico('caret-left') . '</a>' : '<span class="off">' . ico('caret-left') . '</span>';
    for ($i = 1; $i <= $pages; $i++) $h .= $i === $page ? "<span class=\"on\">$i</span>" : '<a href="' . $link($i) . "\">$i</a>";
    $h .= $page < $pages ? '<a href="' . $link($page + 1) . '" aria-label="Berikutnya">' . ico('caret-right') . '</a>' : '<span class="off">' . ico('caret-right') . '</span>';
    return $h . '</div></div>';
}
function sort_link(string $label, string $key): string {
    [$ck, $cd] = array_pad(explode('-', $_GET['o'] ?? ''), 2, 'asc');
    $qs = $_GET; $qs['o'] = $key . '-' . (($ck === $key && $cd === 'asc') ? 'desc' : 'asc'); unset($qs['page']);
    return '<a href="?' . e(http_build_query($qs)) . '">' . e($label) . ico('caret-up-down') . '</a>';
}
/** Whitelisted ORDER BY from ?o=key-dir. $map: key => SQL expression. */
function order_by(array $map, string $default): string {
    [$k, $d] = array_pad(explode('-', $_GET['o'] ?? $default), 2, 'asc');
    if (!isset($map[$k])) [$k, $d] = array_pad(explode('-', $default), 2, 'asc');
    return $map[$k] . ($d === 'desc' ? ' DESC' : ' ASC') . ', 1';
}
function parse_num(string $s): ?float {
    $s = trim($s); if ($s === '' || !preg_match('/^-?[\d.,]+$/', $s)) return null;
    if (str_contains($s, ',')) $s = str_replace(',', '.', str_replace('.', '', $s));
    elseif (substr_count($s, '.') > 1) $s = str_replace('.', '', $s);
    return is_numeric($s) ? (float)$s : null;
}
function parse_money(string $s): ?float { $d = preg_replace('/[^\d]/', '', $s); return $d === '' ? null : (float)$d; }
function csv_download(string $file, array $head, array $data): never {
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=\"$file\"");
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $head, ';');
    foreach ($data as $r) fputcsv($o, $r, ';'); exit;
}
function audit(?int $txn, string $action, string $detail = ''): void {
    q("INSERT INTO audit_log(transaction_id,user_id,action,detail) VALUES (?,?,?,?)", [$txn, user()['id'] ?? null, $action, $detail]);
}

require __DIR__ . '/layout.php';
