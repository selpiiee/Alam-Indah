<?php
require __DIR__ . '/includes/bootstrap.php'; require_login();
$me = row("SELECT * FROM users WHERE id=?", [user()['id']]); $force = !empty(user()['must_change']); $errors = []; $v = ['name' => $me['name'], 'phone' => (string)$me['phone']];
if (is_post()) {
    csrf_check(); $v = ['name' => trim($_POST['name'] ?? ''), 'phone' => trim($_POST['phone'] ?? '')]; $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $conf = $_POST['confirm'] ?? '';
    if ($v['name'] === '') $errors['name'] = 'Nama wajib diisi';
    if ($new !== '' || $force) {
        if (!password_verify($cur, $me['password_hash'])) $errors['current'] = 'Kata sandi saat ini salah';
        if (strlen($new) < 8) $errors['new'] = 'Kata sandi baru minimal 8 karakter'; elseif ($new !== $conf) $errors['confirm'] = 'Konfirmasi kata sandi tidak cocok'; elseif ($new === $cur) $errors['new'] = 'Gunakan kata sandi yang berbeda';
    }
    if (!$errors) {
        q("UPDATE users SET name=?, phone=? WHERE id=?", [$v['name'], $v['phone'] ?: null, $me['id']]); $_SESSION['user']['name'] = $v['name'];
        if ($new !== '') { q("UPDATE users SET password_hash=?, must_change_password=FALSE WHERE id=?", [password_hash($new, PASSWORD_DEFAULT), $me['id']]); $_SESSION['user']['must_change'] = false; session_regenerate_id(true); }
        flash('Profil berhasil diperbarui'); redirect('overview.php');
    }
}
$fe = fn($k) => field_error($errors[$k] ?? null); $cls = fn($k) => isset($errors[$k]) ? ' has-error' : '';
render_header(['title' => 'Pengaturan', 'active' => 'profile']); ?>
<form method="post" novalidate><?= csrf_field() ?><div class="page-head"><div><h1 class="page-title">Pengaturan Akun</h1><p class="page-sub">Perbarui profil dan kata sandi Anda</p></div><div class="head-actions"><button class="btn btn-primary"><?= ico('check') ?>Simpan Perubahan</button></div></div>
<?php if ($force): echo alert('warn', 'Ganti kata sandi sementara', 'Demi keamanan, buat kata sandi baru sebelum melanjutkan.'); endif; ?>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));max-width:900px">
  <div class="card"><div class="card-head">Profil</div><div class="form-grid" style="grid-template-columns:1fr">
    <div class="field<?= $cls('name') ?>"><label>Nama Lengkap<span class="req">*</span></label><input class="input" name="name" value="<?= e($v['name']) ?>"><?= $fe('name') ?></div>
    <div class="field"><label>Email</label><input class="input" value="<?= e($me['email']) ?>" disabled></div>
    <div class="field"><label>Telepon</label><input class="input" name="phone" value="<?= e($v['phone']) ?>"></div>
    <div class="field"><label>Peran</label><div><?= role_badge($me['role']) ?></div></div></div></div>
  <div class="card"><div class="card-head">Ubah Kata Sandi</div><div class="form-grid" style="grid-template-columns:1fr">
    <div class="field<?= $cls('current') ?>"><label>Kata Sandi Saat Ini</label><input class="input" type="password" name="current" autocomplete="current-password"><?= $fe('current') ?></div>
    <div class="field<?= $cls('new') ?>"><label>Kata Sandi Baru</label><input class="input" type="password" name="new" autocomplete="new-password"><?= $fe('new') ?: '<span class="hint">Minimal 8 karakter</span>' ?></div>
    <div class="field<?= $cls('confirm') ?>"><label>Konfirmasi Kata Sandi Baru</label><input class="input" type="password" name="confirm" autocomplete="new-password"><?= $fe('confirm') ?></div></div></div></div></form>
<?php render_footer();
