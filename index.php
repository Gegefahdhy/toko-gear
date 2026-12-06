<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/layout.php';

$kategori = trim((string) ($_GET['kategori'] ?? ''));
$cari = trim((string) ($_GET['q'] ?? ''));
$sort = (string) ($_GET['sort'] ?? 'terbaru');

$catStmt = $pdo->query("
    SELECT DISTINCT kategori
    FROM products
    WHERE aktif = 1
    ORDER BY kategori ASC
");
$categories = $catStmt->fetchAll(PDO::FETCH_COLUMN);

$where = ['p.aktif = 1'];
$params = [];

if ($kategori !== '') {
    $where[] = 'p.kategori = :kategori';
    $params['kategori'] = $kategori;
}

if ($cari !== '') {
    $where[] = '(p.nama LIKE :q OR p.deskripsi LIKE :q OR pv.label LIKE :q)';
    $params['q'] = '%' . $cari . '%';
}

$orderBy = match ($sort) {
    'harga_asc'  => 'min_harga ASC, p.id DESC',
    'harga_desc' => 'min_harga DESC, p.id DESC',
    default      => 'p.id DESC',
};

$sql = "
    SELECT
        p.id,
        p.slug,
        p.nama,
        p.kategori,
        p.deskripsi,
        p.gambar,
        COALESCE(MIN(pv.harga), 0) AS min_harga,
        COALESCE(MAX(pv.harga), 0) AS max_harga,
        COALESCE(SUM(pv.stok), 0) AS total_stok
    FROM products p
    LEFT JOIN product_variants pv ON pv.product_id = p.id
    WHERE " . implode(' AND ', $where) . "
    GROUP BY p.id, p.slug, p.nama, p.kategori, p.deskripsi, p.gambar
    ORDER BY {$orderBy}
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

render_header($pdo, 'Katalog Produk');
?>
<section class="hero">
  <div>
    <p class="eyebrow">DESK SETUP &amp; AUDIO PERIPHERALS</p>
    <h1>Gear presisi untuk kerja dan main tanpa distraksi.</h1>
  </div>
  <p class="hero-copy">Setiap produk punya varian switch, warna, atau edisi dengan stok real-time per varian.</p>
</section>

<form method="get" class="filter-bar">
  <input
    type="search"
    name="q"
    value="<?= e($cari) ?>"
    placeholder="Cari keyboard, switch, IEM, deskmat..."
    aria-label="Cari produk"
  >
  <select name="kategori" aria-label="Filter kategori">
    <option value="">Semua Kategori</option>
    <?php foreach ($categories as $cat): ?>
      <option value="<?= e((string) $cat) ?>" <?= $kategori === $cat ? 'selected' : '' ?>>
        <?= e((string) $cat) ?>
      </option>
    <?php endforeach; ?>
  </select>
  <select name="sort" aria-label="Urutkan produk">
    <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
    <option value="harga_asc" <?= $sort === 'harga_asc' ? 'selected' : '' ?>>Harga: Terendah ke Tertinggi</option>
    <option value="harga_desc" <?= $sort === 'harga_desc' ? 'selected' : '' ?>>Harga: Tertinggi ke Terendah</option>
  </select>
  <button type="submit" class="btn btn-secondary">Terapkan</button>
  <?php if ($kategori !== '' || $cari !== '' || $sort !== 'terbaru'): ?>
    <a class="btn-link" href="/toko-gear/index.php">Reset</a>
  <?php endif; ?>
</form>

<?php if (empty($products)): ?>
  <div class="empty-state">
    <h2>Produk tidak ditemukan</h2>
    <p class="muted">Coba ubah kata kunci pencarian atau pilih kategori lain.</p>
  </div>
<?php else: ?>
  <div class="product-grid">
    <?php foreach ($products as $prod): ?>
      <?php
        $minHarga = (float) $prod['min_harga'];
        $maxHarga = (float) $prod['max_harga'];
        $totalStok = (int) $prod['total_stok'];
        $imgSrc = !empty($prod['gambar'])
            ? '/toko-gear/assets/' . ltrim((string) $prod['gambar'], '/')
            : '';
      ?>
      <article class="product-card">
        <a class="thumb-box" href="/toko-gear/product.php?slug=<?= urlencode((string) $prod['slug']) ?>">
          <?php if ($imgSrc !== ''): ?>
            <img src="<?= e($imgSrc) ?>" alt="<?= e((string) $prod['nama']) ?>">
          <?php else: ?>
            <div class="thumb-placeholder"><?= e((string) $prod['kategori']) ?></div>
          <?php endif; ?>
        </a>
        <div class="card-body">
          <span class="cat-tag"><?= e((string) $prod['kategori']) ?></span>
          <h2>
            <a href="/toko-gear/product.php?slug=<?= urlencode((string) $prod['slug']) ?>">
              <?= e((string) $prod['nama']) ?>
            </a>
          </h2>
          <p class="card-desc"><?= e((string) $prod['deskripsi']) ?></p>
          <div class="card-footer">
            <div class="price-block">
              <strong class="tabular-num">
                <?= format_rupiah($minHarga) ?>
                <?php if ($maxHarga > $minHarga): ?>
                  <span class="price-range">– <?= format_rupiah($maxHarga) ?></span>
                <?php endif; ?>
              </strong>
              <span class="stock-note <?= $totalStok > 0 ? 'in-stock' : 'out-stock' ?>">
                <?= $totalStok > 0 ? "Stok: {$totalStok}" : 'Stok habis' ?>
              </span>
            </div>
            <a class="btn btn-primary btn-sm" href="/toko-gear/product.php?slug=<?= urlencode((string) $prod['slug']) ?>">
              Pilih Varian
            </a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php render_footer(); ?>