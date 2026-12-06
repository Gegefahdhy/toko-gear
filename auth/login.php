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
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_fail();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare('
            SELECT id, nama, email, password, role
            FROM users
            WHERE email = :email
            LIMIT 1
        ');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password'])) {
            $error = 'Email atau password salah.';
        } else {
            $guestToken = guest_cart_token();
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'    => (int) $user['id'],
                'nama'  => (string) $user['nama'],
                'email' => (string) $user['email'],
                'role'  => (string) $user['role'],
            ];

            merge_guest_cart_into_user($pdo, (int) $user['id'], $guestToken);

            $target = $_SESSION['intended_url'] ?? '/toko-gear/index.php';
            unset($_SESSION['intended_url']);
            if (!is_string($target) || !str_starts_with($target, '/toko-gear/')) {
                $target = '/toko-gear/index.php';
            }

            header('Location: ' . $target);
            exit;
        }
    }
}

render_header($pdo, 'Masuk');
?>
<div class="auth-card">
  <h1>Masuk</h1>
  <p class="muted">Akses keranjang tersimpan, checkout, dan riwayat transaksi.</p>

  <?php if ($error !== ''): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" class="form-stack">
    <?= csrf_field() ?>
    <label>
      <span>Email</span>
      <input type="email" name="email" value="<?= e($email) ?>" required>
    </label>
    <label>
      <span>Password</span>
      <input type="password" name="password" required>
    </label>
    <button type="submit" class="btn btn-primary">Masuk</button>
  </form>

  <p class="auth-switch">Belum punya akun? <a href="/toko-gear/auth/register.php">Daftar akun baru</a></p>
</div>
<?php render_footer(); ?>