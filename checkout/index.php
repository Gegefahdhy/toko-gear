<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$user = current_user();
$userId = (int) $user['id'];

$cartStmt = $pdo->prepare("
    SELECT
        ci.id AS item_id,
        ci.qty,
        pv.id AS variant_id,
        pv.label AS variant_label,
        pv.harga,
        pv.stok,
        p.nama AS product_name,
        p.aktif
    FROM cart_items ci
    INNER JOIN product_variants pv ON pv.id = ci.variant_id
    INNER JOIN products p ON p.id = pv.product_id
    WHERE ci.user_id = :uid
    ORDER BY ci.id ASC
");
$cartStmt->execute(['uid' => $userId]);
$cartItems = $cartStmt->fetchAll();

if (empty($cartItems)) {
    header('Location: /toko-gear/cart/index.php');
    exit;
}

$ongkirFlat = 15000.0;
$subtotalPreview = 0.0;
foreach ($cartItems as $it) {
    $subtotalPreview += (float) $it['harga'] * (int) $it['qty'];
}

$error = '';
$penerima = (string) ($user['nama'] ?? '');
$telepon = '';
$alamat = '';
$metodeBayar = 'transfer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_fail();

    $penerima = trim((string) ($_POST['penerima'] ?? ''));
    $telepon = trim((string) ($_POST['telepon'] ?? ''));
    $alamat = trim((string) ($_POST['alamat'] ?? ''));
    $metodeBayar = (string) ($_POST['metode_bayar'] ?? 'transfer');

    if (!in_array($metodeBayar, ['transfer', 'qris', 'cod'], true)) {
        $metodeBayar = 'transfer';
    }

    if ($penerima === '' || $telepon === '' || $alamat === '') {
        $error = 'Nama penerima, nomor telepon, dan alamat pengiriman wajib diisi.';
    } else {
        try {
            $pdo->beginTransaction();

            $lockedStmt = $pdo->prepare("
                SELECT
                    ci.id AS cart_id,
                    ci.qty,
                    pv.id AS variant_id,
                    pv.label AS variant_label,
                    pv.harga AS unit_price,
                    pv.stok,
                    p.nama AS product_name,
                    p.aktif
                FROM cart_items ci
                INNER JOIN product_variants pv ON pv.id = ci.variant_id
                INNER JOIN products p ON p.id = pv.product_id
                WHERE ci.user_id = :uid
                FOR UPDATE
            ");
            $lockedStmt->execute(['uid' => $userId]);
            $lockedItems = $lockedStmt->fetchAll();

            if (empty($lockedItems)) {
                throw new RuntimeException('Keranjang kosong.');
            }

            $subtotal = 0.0;
            foreach ($lockedItems as $row) {
                $qty = (int) $row['qty'];
                $stok = (int) $row['stok'];
                $aktif = (int) $row['aktif'] === 1;

                if (!$aktif) {
                    throw new RuntimeException("Produk '{$row['product_name']}' sudah tidak aktif.");
                }
                if ($qty <= 0 || $stok < $qty) {
                    throw new RuntimeException(
                        "Stok tidak cukup untuk '{$row['product_name']}' ({$row['variant_label']}). Sisa stok: {$stok}."
                    );
                }

                $subtotal += (float) $row['unit_price'] * $qty;
            }

            $total = $subtotal + $ongkirFlat;
            $kodeOrder = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $insOrder = $pdo->prepare("
                INSERT INTO orders (
                    kode_order, user_id, penerima, telepon, alamat,
                    metode_bayar, subtotal, ongkir, total, status
                ) VALUES (
                    :kode, :uid, :penerima, :telepon, :alamat,
                    :metode, :subtotal, :ongkir, :total, 'pending'
                )
            ");
            $insOrder->execute([
                'kode'     => $kodeOrder,
                'uid'      => $userId,
                'penerima' => $penerima,
                'telepon'  => $telepon,
                'alamat'   => $alamat,
                'metode'   => $metodeBayar,
                'subtotal' => $subtotal,
                'ongkir'   => $ongkirFlat,
                'total'    => $total,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare("
                INSERT INTO order_items (
                    order_id, variant_id, product_name, variant_label, unit_price, qty
                ) VALUES (
                    :oid, :vid, :pname, :vlabel, :uprice, :qty
                )
            ");
            $decStock = $pdo->prepare("
                UPDATE product_variants
                SET stok = stok - :qty_dec
                WHERE id = :vid AND stok >= :qty_min
            ");

            foreach ($lockedItems as $row) {
                $qty = (int) $row['qty'];
                $vid = (int) $row['variant_id'];

                $insItem->execute([
                    'oid'    => $orderId,
                    'vid'    => $vid,
                    'pname'  => (string) $row['product_name'],
                    'vlabel' => (string) $row['variant_label'],
                    'uprice' => (float) $row['unit_price'],
                    'qty'    => $qty,
                ]);

                $decStock->execute([
                    'qty_dec' => $qty,
                    'vid'     => $vid,
                    'qty_min' => $qty,
                ]);
                if ($decStock->rowCount() === 0) {
                    throw new RuntimeException("Gagal memotong stok untuk '{$row['product_name']}'.");
                }
            }

            $clearCart = $pdo->prepare('DELETE FROM cart_items WHERE user_id = :uid');
            $clearCart->execute(['uid' => $userId]);

            $pdo->commit();

            header('Location: /toko-gear/orders/detail.php?kode=' . urlencode($kodeOrder) . '&created=1');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    }
}

render_header($pdo, 'Checkout');
?>
<h1>Checkout</h1>

<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="cart-layout">
  <form method="post" class="checkout-form form-stack">
    <?= csrf_field() ?>
    <h2>Alamat &amp; Pengiriman</h2>

    <label>
      <span>Nama Penerima</span>
      <input type="text" name="penerima" value="<?= e($penerima) ?>" required>
    </label>

    <label>
      <span>Nomor Telepon / WhatsApp</span>
      <input type="text" name="telepon" value="<?= e($telepon) ?>" required>
    </label>

    <label>
      <span>Alamat Lengkap</span>
      <textarea name="alamat" rows="3" required><?= e($alamat) ?></textarea>
    </label>

    <div class="variant-group">
      <span class="field-label">Metode Pembayaran</span>
      <div class="variant-pills">
        <?php foreach (['transfer' => 'Transfer Bank', 'qris' => 'QRIS', 'cod' => 'COD'] as $val => $lbl): ?>
          <label class="variant-pill <?= $metodeBayar === $val ? 'active' : '' ?>">
            <input type="radio" name="metode_bayar" value="<?= $val ?>" <?= $metodeBayar === $val ? 'checked' : '' ?>>
            <span><?= $lbl ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Buat Pesanan</button>
  </form>

  <aside class="summary-card">
    <h2>Item Dipesan</h2>
    <div class="summary-items">
      <?php foreach ($cartItems as $it): ?>
        <div class="summary-item">
          <div>
            <div><strong><?= e((string) $it['product_name']) ?></strong></div>
            <div class="muted small-text"><?= e((string) $it['variant_label']) ?> × <?= (int) $it['qty'] ?></div>
          </div>
          <span class="tabular-num"><?= format_rupiah((float) $it['harga'] * (int) $it['qty']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="summary-row">
      <span>Subtotal</span>
      <span class="tabular-num"><?= format_rupiah($subtotalPreview) ?></span>
    </div>
    <div class="summary-row">
      <span>Ongkir</span>
      <span class="tabular-num"><?= format_rupiah($ongkirFlat) ?></span>
    </div>
    <div class="summary-row summary-total">
      <span>Total Bayar</span>
      <strong class="tabular-num"><?= format_rupiah($subtotalPreview + $ongkirFlat) ?></strong>
    </div>
  </aside>
</div>
<?php render_footer(); ?>