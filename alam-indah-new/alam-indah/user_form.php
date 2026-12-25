<?php
require __DIR__ . '/includes/bootstrap.php'; require_can('users.manage');
$id = (int)($_GET['id'] ?? 0); $edit = $id > 0; $u = $edit ? row("SELECT * FROM users WHERE id=?", [$id]) : null;
if ($edit && !$u) { flash('Pengguna tidak ditemukan.', 'err'); redirect('users.php'); }
$v = $u ? ['name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'], 'role' => $u['role'], 'is_active' => $u['is_active'] ? '1' : '0', 'branch_id' => (string)$u['branch_id'], 'password' => ''] : ['name' => '', 'email' => '', 'phone' => '', 'role' => '', 'is_active' => '1', 'branch_id' => (string)bid(), 'password' => '']; $errors = [];
if (is_post()) {
    csrf_check(); foreach ($v as $k => $_) $v[$k] = trim($_POST[$k] ?? '');
    if ($v['name'] === '') $errors['name'] = 'Nama lengkap wajib diisi';
    if ($v['email'] === '') $errors['email'] = 'Email wajib diisi'; elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Format email tidak valid'; elseif (val("SELECT COUNT(*) FROM users WHERE LOWER(email)=LOWER(?) AND id<>?", [$v['email'], $id])) $errors['email'] = 'Email sudah digunakan';
    if (!isset(ROLE_LABEL[$v['role']])) $errors['role'] = 'Pilih peran';
    if (!val("SELECT COUNT(*) FROM branches WHERE id=? AND is_active", [(int)$v['branch_id']])) $errors['branch_id'] = 'Pilih cabang kerja';
    if (!$edit && strlen($v['password']) < 8) $errors['password'] = 'Kata sandi minimal 8 karakter'; if ($edit && $v['password'] !== '' && strlen($v['password']) < 8) $errors['password'] = 'Kata sandi minimal 8 karakter';
    if ($edit && $id === user()['id'] && ($v['role'] !== $u['role'] || $v['is_active'] !== '1')) $errors['role'] = 'Anda tidak dapat mengubah peran atau menonaktifkan akun sendiri';
    if ($edit && $u['role'] === 'super_admin' && ($v['role'] !== 'super_admin' || $v['is_active'] !== '1') && (int)val("SELECT COUNT(*) FROM users WHERE role='super_admin' AND is_active AND id<>?", [$id]) < 1) $errors['role'] = 'Harus ada minimal satu Super Admin aktif';
    if (!$errors) {
        if ($edit) { q("UPDATE users SET name=?,email=?,phone=?,role=?,is_active=?,branch_id=? WHERE id=?", [$v['name'], $v['email'], $v['phone'] ?: null, $v['role'], $v['is_active'] === '1' ? 't' : 'f', (int)$v['branch_id'], $id]); if ($v['password'] !== '') q("UPDATE users SET password_hash=?, must_change_password=TRUE WHERE id=?", [password_hash($v['password'], PASSWORD_DEFAULT), $id]); }
        else q("INSERT INTO users(name,email,phone,password_hash,role,is_active,must_change_password,branch_id) VALUES (?,?,?,?,?,TRUE,TRUE,?)", [$v['name'], $v['email'], $v['phone'] ?: null, password_hash($v['password'], PASSWORD_DEFAULT), $v['role'], (int)$v['branch_id']]);
        flash('Pengguna “' . e($v['name']) . '” berhasil disimpan'); redirect('users.php');
    }
}
$cls = fn($k) => isset($errors[$k]) ? ' has-error' : ''; $fe = fn($k) => field_error($errors[$k] ?? null);
$title = $edit ? 'Edit Pengguna' : 'Tambah Pengguna';
$permMap = ['super_admin' => ['label' => 'Super Admin', 'perms' => ['Data Barang' => 'full', 'Barang Masuk' => 'full', 'Barang Keluar' => 'full', 'Laporan' => 'full', 'Pengguna' => 'full', 'Pindah Cabang' => 'full']],
            'admin' => ['label' => 'Admin', 'perms' => ['Data Barang' => 'edit', 'Barang Masuk' => 'full', 'Barang Keluar' => 'full', 'Laporan' => 'view', 'Pengguna' => 'none', 'Pindah Cabang' => 'none']],
            'staff' => ['label' => 'Staff', 'perms' => ['Data Barang' => 'view', 'Barang Masuk' => 'none', 'Barang Keluar' => 'none', 'Laporan' => 'view', 'Pengguna' => 'none', 'Pindah Cabang' => 'none']]];
render_header(['title' => $title, 'active' => 'users']); ?>
<form method="post" novalidate><?= csrf_field() ?>
<div class="page-head"><div><h1 class="page-title"><?= $title ?></h1><p class="page-sub"><?= $edit ? 'Perbarui data akun dan peran pengguna.' : 'Buat akun baru dan tetapkan peran. Kolom bertanda <span class="req">*</span> wajib diisi.' ?></p></div>
  <div class="head-actions"><a class="btn btn-secondary" href="<?= url('users.php') ?>">Batal</a><button class="btn btn-primary"><?= ico('check') ?><?= $edit ? 'Simpan Perubahan' : 'Simpan Pengguna' ?></button></div></div>
<div class="form-main"><div class="card"><div class="card-head">Data Akun</div><div class="form-grid">
  <div class="field<?= $cls('name') ?>"><label>Nama Lengkap<span class="req">*</span></label><input class="input" name="name" value="<?= e($v['name']) ?>" placeholder="Isi di sini"><?= $fe('name') ?></div>
  <div class="field<?= $cls('email') ?>"><label>Email<span class="req">*</span></label><input class="input" name="email" type="email" value="<?= e($v['email']) ?>" placeholder="Isi di sini"><?= $fe('email') ?></div>
  <div class="field"><label>Telepon</label><input class="input" name="phone" value="<?= e($v['phone']) ?>" placeholder="Isi di sini"></div>
  <div class="field<?= $cls('role') ?>"><label>Peran<span class="req">*</span></label><select class="select" name="role" data-perm-preview><option value="">Pilih peran</option><?php foreach (ROLE_LABEL as $k => $l): ?><option value="<?= $k ?>" <?= $v['role'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?= $fe('role') ?></div>
  <div class="field<?= $cls('branch_id') ?>"><label>Cabang Kerja<span class="req">*</span></label><select class="select" name="branch_id"><option value="">Pilih cabang</option><?php foreach (branches() as $b): ?><option value="<?= $b['id'] ?>" <?= (string)$v['branch_id'] === (string)$b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select><?= $fe('branch_id') ?: '<span class="hint">Admin &amp; Staff hanya bekerja di cabang ini. Super Admin bisa berpindah cabang.</span>' ?></div>
  <?php if ($edit): ?><div class="field"><label>Status<span class="req">*</span></label><select class="select" name="is_active"><option value="1" <?= $v['is_active'] === '1' ? 'selected' : '' ?>>Aktif</option><option value="0" <?= $v['is_active'] === '0' ? 'selected' : '' ?>>Nonaktif</option></select></div><?php endif; ?>
  <div class="field span2<?= $cls('password') ?>"><label><?= $edit ? 'Atur Ulang Kata Sandi' : 'Kata Sandi Sementara<span class="req">*</span>' ?></label><input class="input" name="password" type="password" autocomplete="new-password" value="" placeholder="<?= $edit ? 'Kosongkan jika tidak diubah' : 'Isi di sini' ?>"><?= $fe('password') ?: '<span class="hint">Pengguna diminta mengganti saat login pertama</span>' ?></div>
</div></div>
<div class="stack"><div class="card"><div class="card-head" id="perm-title">Izin Peran</div><div class="perm-card" id="perm-list"></div></div>
  <?= alert('info', 'Pratinjau izin', 'Daftar izin mengikuti peran yang dipilih dan ditegakkan oleh sistem pada setiap halaman, bukan hanya pada tampilan.') ?></div></div>
<script type="application/json" id="perm-map"><?= json_encode($permMap) ?></script></form>
<?php render_footer();
