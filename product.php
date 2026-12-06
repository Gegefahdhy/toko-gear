<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/layout.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
if ($slug === '') {
    http_response_code(404);
    exit('Produk tidak ditemukan.');
}

$stmt = $pdo->prepare('
    SELECT id, slug, nama, kategori, deskripsi, gambar
    FROM products
    WHERE slug = :slug AND aktif = 1
    LIMIT 1
');
$stmt->execute(['slug' => $slug]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    exit('Produk tidak ditemukan atau sedang tidak aktif.');
}

$varStmt = $pdo->prepare('
    SELECT id, sku, label, harga, stok
    FROM product_variants
    WHERE product_id = :pid
    ORDER BY id ASC
');
$varStmt->execute(['pid' => (int) $product['id']]);
$variants = $varStmt->fetchAll();

$firstAvailable = null;
foreach ($variants as $v) {
    if ((int) $v['stok'] > 0) {
        $firstAvailable = $v;
        break;
    }
}
$selectedVariant = $firstAvailable ?? ($variants[0] ?? null);

$variantsPayload = array_map(static function (array $v): array {
    return [
        'id'    => (int) $v['id'],
        'sku'   => (string) $v['sku'],
        'label' => (string) $v['label'],
        'harga' => (float) $v['harga'],
        'stok'  => (int) $v['stok'],
    ];
}, $variants);

$flashError = $_SESSION['cart_error'] ?? '';
$flashSuccess = $_SESSION['cart_success'] ?? '';
unset($_SESSION['cart_error'], $_SESSION['cart_success']);

$imgSrc = !empty($product['gambar'])
    ? '/toko-gear/assets/' . ltrim((string) $product['gambar'], '/')
    : '';

render_header($pdo, (string) $product['nama']);
?>
<div class="breadcrumb">
  <a href="/toko-gear/index.php">Katalog</a>
  <span>/</span>
  <span><?= e((string) $product['kategori']) ?></span>
  <span>/</span>
  <span><?= e((string) $product['nama']) ?></span>
</div>

<?php if ($flashError !== ''): ?>
  <div class="alert alert-error"><?= e($flashError) ?></div>
<?php endif; ?>
<?php if ($flashSuccess !== ''): ?>
  <div class="alert alert-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>

<div class="product-detail">
  <div class="detail-media">
    <?php if ($imgSrc !== ''): ?>
      <img src="<?= e($imgSrc) ?>" alt="<?= e((string) $product['nama']) ?>">
    <?php else: ?>
      <div class="thumb-placeholder large"><?= e((string) $product['kategori']) ?></div>
    <?php endif; ?>
  </div>

  <div class="detail-info">
    <span class="cat-tag"><?= e((string) $product['kategori']) ?></span>
    <h1><?= e((string) $product['nama']) ?></h1>

    <div class="detail-price tabular-num" id="variant-price">
      <?= $selectedVariant ? format_rupiah((float) $selectedVariant['harga']) : 'Rp0' ?>
    </div>

    <div class="meta-row">
      <span>SKU: <strong id="variant-sku"><?= $selectedVariant ? e((string) $selectedVariant['sku']) : '-' ?></strong></span>
      <span>Stok: <strong id="variant-stock" class="tabular-num"><?= $selectedVariant ? (int) $selectedVariant['stok'] : 0 ?></strong></span>
    </div>

    <p class="detail-desc"><?= nl2br(e((string) $product['deskripsi'])) ?></p>

    <?php if (!empty($variants)): ?>
      <form method="post" action="/toko-gear/cart/action.php" class="form-stack" id="add-to-cart-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="return_url" value="<?= e($_SERVER['REQUEST_URI'] ?? '/toko-gear/product.php?slug=' . urlencode($slug)) ?>">

        <div class="variant-group">
          <span class="field-label">Pilih Varian</span>
          <div class="variant-pills" id="variant-pills">
            <?php foreach ($variants as $idx => $v): ?>
              <?php
                $vId = (int) $v['id'];
                $vStok = (int) $v['stok'];
                $isChecked = $selectedVariant && (int) $selectedVariant['id'] === $vId;
              ?>
              <label class="variant-pill <?= $isChecked ? 'active' : '' ?> <?= $vStok <= 0 ? 'disabled' : '' ?>">
                <input
                  type="radio"
                  name="variant_id"
                  value="<?= $vId ?>"
                  <?= $isChecked ? 'checked' : '' ?>
                  <?= $vStok <= 0 ? 'disabled' : '' ?>
                >
                <span><?= e((string) $v['label']) ?><?= $vStok <= 0 ? ' (Habis)' : '' ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <label class="qty-field">
          <span>Jumlah</span>
          <input
            type="number"
            name="qty"
            id="variant-qty"
            min="1"
            max="<?= $selectedVariant && (int) $selectedVariant['stok'] > 0 ? (int) $selectedVariant['stok'] : 1 ?>"
            value="1"
            <?= (!$selectedVariant || (int) $selectedVariant['stok'] <= 0) ? 'disabled' : '' ?>
          >
        </label>

        <button
          type="submit"
          class="btn btn-primary"
          id="add-to-cart-btn"
          <?= (!$selectedVariant || (int) $selectedVariant['stok'] <= 0) ? 'disabled' : '' ?>
        >
          <?= (!$selectedVariant || (int) $selectedVariant['stok'] <= 0) ? 'Stok Varian Habis' : 'Tambah ke Keranjang' ?>
        </button>
      </form>
    <?php else: ?>
      <div class="alert alert-error">Varian belum tersedia untuk produk ini.</div>
    <?php endif; ?>
  </div>
</div>

<script id="variants-data" type="application/json"><?= json_encode($variantsPayload, JSON_UNESCAPED_UNICODE) ?></script>
<?php render_footer(); ?>