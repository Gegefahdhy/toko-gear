<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

$user = current_user();
if ($user !== null) {
    $stmt = $pdo->prepare("
        SELECT
            ci.id AS item_id,
            ci.qty,
            pv.id AS variant_id,
            pv.sku,
            pv.label AS variant_label,
            pv.harga,
            pv.stok,
            p.nama AS product_name,
            p.slug,
            p.aktif
        FROM cart_items ci
        INNER JOIN product_variants pv ON pv.id = ci.variant_id
        INNER JOIN products p ON p.id = pv.product_id
        WHERE ci.user_id = :uid
        ORDER BY ci.id ASC
    ");
    $stmt->execute(['uid' => (int) $user['id']]);
} else {
    $token = guest_cart_token();
    $stmt = $pdo->prepare("
        SELECT
            ci.id AS item_id,
            ci.qty,
            pv.id AS variant_id,
            pv.sku,
            pv.label AS variant_label,
            pv.harga,
            pv.stok,
            p.nama AS product_name,
            p.slug,
            p.aktif
        FROM cart_items ci
        INNER JOIN product_variants pv ON pv.id = ci.variant_id
        INNER JOIN products p ON p.id = pv.product_id
        WHERE ci.session_token = :tok AND ci.user_id IS NULL
        ORDER BY ci.id ASC
    ");
    $stmt->execute(['tok' => $token]);
}

$items = $stmt->fetchAll();

$subtotal = 0.0;
$hasStockIssue = false;
foreach ($items as $it) {
    $stok = (int) $it['stok'];
    $qty = (int) $it['qty'];
    $aktif = (int) $it['aktif'] === 1;
    if (!$aktif || $stok <= 0 || $qty > $stok) {
        $hasStockIssue = true;
    }
    $subtotal += (float) $it['harga'] * $qty;
}

$flashError = $_SESSION['cart_error'] ?? '';
$flashSuccess = $_SESSION['cart_success'] ?? '';
unset($_SESSION['cart_error'], $_SESSION['cart_success']);

render_header($pdo, 'Keranjang Belanja');
?>
<h1>Keranjang Belanja</h1>

<?php if ($flashError !== ''): ?>
  <div class="alert alert-error"><?= e($flashError) ?></div>
<?php endif; ?>
<?php if ($flashSuccess !== ''): ?>
  <div class="alert alert-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>

<?php if (empty($items)): ?>
  <div class="empty-state">
    <h2>Keranjang masih kosong</h2>
    <p class="muted">Pilih produk dan varian di katalog untuk mulai belanja.</p>
    <a class="btn btn-primary" href="/toko-gear/index.php">Jelajahi Katalog</a>
  </div>
<?php else: ?>
  <div class="cart-layout">
    <div class="cart-list">
      <?php foreach ($items as $it): ?>
        <?php
          $stok = (int) $it['stok'];
          $qty = (int) $it['qty'];
          $harga = (float) $it['harga'];
          $lineTotal = $harga * $qty;
          $aktif = (int) $it['aktif'] === 1;
        ?>
        <div class="cart-row">
          <div class="cart-row-main">
            <a class="cart-title" href="/toko-gear/product.php?slug=<?= urlencode((string) $it['slug']) ?>">
              <?= e((string) $it['product_name']) ?>
            </a>
            <div class="muted small-text">
              Varian: <strong><?= e((string) $it['variant_label']) ?></strong> · SKU: <?= e((string) $it['sku']) ?>
            </div>
            <div class="small-text tabular-num">
              Harga satuan: <?= format_rupiah($harga) ?> ·
              <span class="<?= ($aktif && $stok >= $qty && $stok > 0) ? 'in-stock' : 'out-stock' ?>">
                <?= !$aktif ? 'Produk nonaktif' : ($stok <= 0 ? 'Stok habis' : "Tersedia: {$stok}") ?>
              </span>
            </div>
          </div>

          <div class="cart-row-actions">
            <form method="post" action="/toko-gear/cart/action.php" class="inline-qty-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="item_id" value="<?= (int) $it['item_id'] ?>">
              <input
                type="number"
                name="qty"
                min="0"
                max="<?= max(1, $stok) ?>"
                value="<?= $qty ?>"
                aria-label="Jumlah"
              >
              <button type="submit" class="btn btn-secondary btn-sm">Ubah</button>
            </form>

            <div class="line-total tabular-num"><?= format_rupiah($lineTotal) ?></div>

            <form method="post" action="/toko-gear/cart/action.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="remove">
              <input type="hidden" name="item_id" value="<?= (int) $it['item_id'] ?>">
              <button type="submit" class="btn-link danger-link">Hapus</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <aside class="summary-card">
      <h2>Ringkasan Pesanan</h2>
      <div class="summary-row">
        <span>Subtotal</span>
        <strong class="tabular-num"><?= format_rupiah($subtotal) ?></strong>
      </div>
      <p class="muted small-text">Ongkos kirim dihitung saat proses checkout.</p>

      <?php if ($hasStockIssue): ?>
        <div class="alert alert-error small-text">
          Ada item dengan stok kurang/habis atau nonaktif. Sesuaikan jumlah atau hapus item tersebut sebelum checkout.
        </div>
        <button type="button" class="btn btn-primary full-width" disabled>Lanjut ke Checkout</button>
      <?php else: ?>
        <a class="btn btn-primary full-width" href="/toko-gear/checkout/index.php">Lanjut ke Checkout</a>
      <?php endif; ?>
    </aside>
  </div>
<?php endif; ?>
<?php render_footer(); ?>