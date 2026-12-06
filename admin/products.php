<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();

$error = '';
$success = '';

function make_slug(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'produk-' . time();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_fail();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_product') {
            $nama = trim((string) ($_POST['nama'] ?? ''));
            $kategori = trim((string) ($_POST['kategori'] ?? ''));
            $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));
            $vLabel = trim((string) ($_POST['variant_label'] ?? 'Standar'));
            $vSku = strtoupper(trim((string) ($_POST['variant_sku'] ?? '')));
            $vHarga = (float) ($_POST['variant_harga'] ?? 0);
            $vStok = max(0, (int) ($_POST['variant_stok'] ?? 0));

            if ($nama === '' || $kategori === '' || $vSku === '' || $vHarga <= 0) {
                throw new RuntimeException('Nama produk, kategori, SKU varian, dan harga (> 0) wajib diisi.');
            }

            $baseSlug = make_slug($nama);
            $slug = $baseSlug;
            $suffix = 2;
            $checkSlug = $pdo->prepare('SELECT id FROM products WHERE slug = :s LIMIT 1');
            while (true) {
                $checkSlug->execute(['s' => $slug]);
                if (!$checkSlug->fetch()) {
                    break;
                }
                $slug = $baseSlug . '-' . $suffix++;
            }

            $pdo->beginTransaction();

            $insP = $pdo->prepare("
                INSERT INTO products (slug, nama, kategori, deskripsi, aktif)
                VALUES (:slug, :nama, :kategori, :deskripsi, 1)
            ");
            $insP->execute([
                'slug'      => $slug,
                'nama'      => $nama,
                'kategori'  => $kategori,
                'deskripsi' => $deskripsi,
            ]);
            $pid = (int) $pdo->lastInsertId();

            $insV = $pdo->prepare("
                INSERT INTO product_variants (product_id, sku, label, harga, stok)
                VALUES (:pid, :sku, :label, :harga, :stok)
            ");
            $insV->execute([
                'pid'   => $pid,
                'sku'   => $vSku,
                'label' => $vLabel !== '' ? $vLabel : 'Standar',
                'harga' => $vHarga,
                'stok'  => $vStok,
            ]);

            $pdo->commit();
            $success = "Produk '{$nama}' berhasil ditambahkan.";
        } elseif ($action === 'add_variant') {
            $pid = (int) ($_POST['product_id'] ?? 0);
            $vLabel = trim((string) ($_POST['label'] ?? ''));
            $vSku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
            $vHarga = (float) ($_POST['harga'] ?? 0);
            $vStok = max(0, (int) ($_POST['stok'] ?? 0));

            if ($pid <= 0 || $vLabel === '' || $vSku === '' || $vHarga <= 0) {
                throw new RuntimeException('Lengkapi data varian baru dengan benar.');
            }

            $insV = $pdo->prepare("
                INSERT INTO product_variants (product_id, sku, label, harga, stok)
                VALUES (:pid, :sku, :label, :harga, :stok)
            ");
            $insV->execute([
                'pid'   => $pid,
                'sku'   => $vSku,
                'label' => $vLabel,
                'harga' => $vHarga,
                'stok'  => $vStok,
            ]);
            $success = "Varian '{$vLabel}' berhasil ditambahkan.";
        } elseif ($action === 'update_variant') {
            $vid = (int) ($_POST['variant_id'] ?? 0);
            $vHarga = (float) ($_POST['harga'] ?? 0);
            $vStok = max(0, (int) ($_POST['stok'] ?? 0));

            if ($vid <= 0 || $vHarga <= 0) {
                throw new RuntimeException('Harga varian harus lebih dari 0.');
            }

            $updV = $pdo->prepare('UPDATE product_variants SET harga = :harga, stok = :stok WHERE id = :id');
            $updV->execute([
                'harga' => $vHarga,
                'stok'  => $vStok,
                'id'    => $vid,
            ]);
            $success = 'Harga dan stok varian diperbarui.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

$products = $pdo->query('SELECT id, slug, nama, kategori, aktif FROM products ORDER BY id DESC')->fetchAll();
$variantsStmt = $pdo->query('SELECT id, product_id, sku, label, harga, stok FROM product_variants ORDER BY id ASC');
$variantsByProduct = [];
foreach ($variantsStmt->fetchAll() as $v) {
    $variantsByProduct[(int) $v['product_id']][] = $v;
}

render_header($pdo, 'Admin Produk');
?>
<h1>Admin — Produk &amp; Varian</h1>

<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
  <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>

<div class="cart-layout" style="margin-bottom:28px;">
  <form method="post" class="panel-box form-stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create_product">
    <h2>Tambah Produk Baru</h2>
    <label><span>Nama Produk</span><input type="text" name="nama" required></label>
    <label><span>Kategori</span><input type="text" name="kategori" placeholder="Keyboard, Audio, Deskmat" required></label>
    <label><span>Deskripsi</span><textarea name="deskripsi" rows="2"></textarea></label>
    <label><span>Label Varian Awal</span><input type="text" name="variant_label" value="Standar" required></label>
    <label><span>SKU Varian Awal</span><input type="text" name="variant_sku" placeholder="KB-75-BLK" required></label>
    <label><span>Harga (Rp)</span><input type="number" name="variant_harga" min="1" step="100" required></label>
    <label><span>Stok Awal</span><input type="number" name="variant_stok" min="0" value="10" required></label>
    <button type="submit" class="btn btn-primary">Simpan Produk</button>
  </form>

  <form method="post" class="panel-box form-stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_variant">
    <h2>Tambah Varian ke Produk</h2>
    <label>
      <span>Pilih Produk</span>
      <select name="product_id" required>
        <?php foreach ($products as $p): ?>
          <option value="<?= (int) $p['id'] ?>"><?= e((string) $p['nama']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><span>Label Varian</span><input type="text" name="label" placeholder="Tactile / Putih" required></label>
    <label><span>SKU</span><input type="text" name="sku" placeholder="KB-75-WHT-TAC" required></label>
    <label><span>Harga (Rp)</span><input type="number" name="harga" min="1" step="100" required></label>
    <label><span>Stok</span><input type="number" name="stok" min="0" value="10" required></label>
    <button type="submit" class="btn btn-secondary">Tambah Varian</button>
  </form>
</div>

<?php foreach ($products as $p): ?>
  <?php $pVars = $variantsByProduct[(int) $p['id']] ?? []; ?>
  <section class="panel-box" style="margin-bottom:18px;">
    <div class="panel-head">
      <div>
        <h2 style="margin:0;"><?= e((string) $p['nama']) ?></h2>
        <span class="muted small-text"><?= e((string) $p['kategori']) ?> · slug: <code><?= e((string) $p['slug']) ?></code></span>
      </div>
      <a class="btn btn-secondary btn-sm" href="/toko-gear/product.php?slug=<?= urlencode((string) $p['slug']) ?>">Lihat Halaman</a>
    </div>

    <table class="data-table">
      <thead>
        <tr>
          <th>SKU</th>
          <th>Varian</th>
          <th>Harga (Rp)</th>
          <th>Stok</th>
          <th>Simpan</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pVars as $v): ?>
          <tr>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update_variant">
              <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
              <td><code><?= e((string) $v['sku']) ?></code></td>
              <td><?= e((string) $v['label']) ?></td>
              <td><input type="number" name="harga" min="1" step="100" value="<?= (int) (float) $v['harga'] ?>" style="max-width:140px;"></td>
              <td><input type="number" name="stok" min="0" value="<?= (int) $v['stok'] ?>" style="max-width:90px;"></td>
              <td><button type="submit" class="btn btn-secondary btn-sm">Update</button></td>
            </form>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>
<?php endforeach; ?>
<?php render_footer(); ?>