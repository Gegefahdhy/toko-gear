<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

if (is_logged_in()) {
    header('Location: /toko-gear/index.php');
    exit;
}

$error = '';
$nama = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_fail();

    $nama = trim((string) ($_POST['nama'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($nama === '' || $email === '' || $password === '') {
        $error = 'Semua field wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } else {
        $check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $check->execute(['email' => $email]);
        if ($check->fetch()) {
            $error = 'Email sudah terdaftar. Silakan masuk.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare('
                INSERT INTO users (nama, email, password, role)
                VALUES (:nama, :email, :password, \'customer\')
            ');
            $ins->execute([
                'nama'     => $nama,
                'email'    => $email,
                'password' => $hash,
            ]);

            $userId = (int) $pdo->lastInsertId();
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'    => $userId,
                'nama'  => $nama,
                'email' => $email,
                'role'  => 'customer',
            ];

            merge_guest_cart_into_user($pdo, $userId, guest_cart_token());
            header('Location: /toko-gear/index.php');
            exit;
        }
    }
}

render_header($pdo, 'Daftar Akun');
?>
<div class="auth-card">
  <h1>Daftar Akun</h1>
  <p class="muted">Buat akun pelanggan untuk menyimpan riwayat pesanan dan melacak status pengiriman.</p>

  <?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" class="form-stack">
    <?= csrf_field() ?>
    <label>
      <span>Nama Lengkap</span>
      <input type="text" name="nama" value="<?= e($nama) ?>" required>
    </label>
    <label>
      <span>Email</span>
      <input type="email" name="email" value="<?= e($email) ?>" required>
    </label>
    <label>
      <span>Password (min. 6 karakter)</span>
      <input type="password" name="password" required>
    </label>
    <button type="submit" class="btn btn-primary">Daftar Sekarang</button>
  </form>

  <p class="auth-switch">Sudah punya akun? <a href="/toko-gear/auth/login.php">Masuk di sini</a></p>
</div>
<?php render_footer(); ?>