<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function format_rupiah(float|int|string $amount): string
{
    return 'Rp' . number_format((float) $amount, 0, ',', '.');
}

function cart_item_count(PDO $pdo): int
{
    $user = current_user();
    if ($user !== null) {
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(qty), 0) FROM cart_items WHERE user_id = :uid');
        $stmt->execute(['uid' => (int) $user['id']]);
        return (int) $stmt->fetchColumn();
    }

    $token = guest_cart_token();
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(qty), 0) FROM cart_items WHERE session_token = :token AND user_id IS NULL');
    $stmt->execute(['token' => $token]);
    return (int) $stmt->fetchColumn();
}

function render_header(PDO $pdo, string $pageTitle = 'Toko Gear'): void
{
    $user = current_user();
    $count = cart_item_count($pdo);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title><?= e($pageTitle) ?> — Toko Gear</title>
      <link rel="stylesheet" href="/toko-gear/assets/style.css">
    </head>
    <body>
      <header class="topbar">
        <div class="container topbar-inner">
          <a class="brand" href="/toko-gear/index.php">TOKO GEAR</a>
          <nav class="nav-links">
            <a href="/toko-gear/index.php">Katalog</a>
            <?php if ($user !== null): ?>
              <a href="/toko-gear/orders/index.php">Pesanan Saya</a>
              <?php if (is_admin()): ?>
                <a href="/toko-gear/admin/products.php">Admin Produk</a>
                <a href="/toko-gear/admin/orders.php">Admin Order</a>
              <?php endif; ?>
            <?php endif; ?>
            <a class="cart-link" href="/toko-gear/cart/index.php">
              Keranjang <span class="badge"><?= $count ?></span>
            </a>
            <?php if ($user !== null): ?>
              <span class="user-pill"><?= e((string) $user['nama']) ?></span>
              <a href="/toko-gear/auth/logout.php">Keluar</a>
            <?php else: ?>
              <a href="/toko-gear/auth/login.php">Masuk</a>
            <?php endif; ?>
          </nav>
        </div>
      </header>
      <main class="container main-content">
    <?php
}

function render_footer(): void
{
    ?>
      </main>
      <footer class="footer">
        <div class="container">
          <span>Toko Gear — Desk Setup &amp; Peripherals</span>
        </div>
      </footer>
      <script src="/toko-gear/assets/app.js"></script>
    </body>
    </html>
    <?php
}