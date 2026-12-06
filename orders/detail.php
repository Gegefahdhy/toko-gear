<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$user = current_user();
$userId = (int) $user['id'];
$kode = trim((string) ($_GET['kode'] ?? ''));

if ($kode === '') {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

$stmt = $pdo->prepare('SELECT * FROM orders WHERE kode_order = :kode LIMIT 1');
$stmt->execute(['kode' => $kode]);
$order = $stmt->fetch();

if (!$order || ((int) $order['user_id'] !== $userId && !is_admin())) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

$itemStmt = $pdo->prepare('
    SELECT product_name, variant_label, unit_price, qty
    FROM order_items
    WHERE order_id = :oid
    ORDER BY id ASC
');
$itemStmt->execute(['oid' => (int) $order['id']]);
$items = $itemStmt->fetchAll();

$createdNotice = isset($_GET['created']) && $_GET['created'] === '1';
$flashError = $_SESSION['order_error'] ?? '';
$flashSuccess = $_SESSION['order_success'] ?? '';
unset($_SESSION['order_error'], $_SESSION['order_success']);

$statusLabel = [
    'pending'   => 'Menunggu Pembayaran',
    'paid'      => 'Terbayar',
    'packed'    => 'Dikemas',
    'shipped'   => 'Dikirim',
    'done'      => 'Selesai',
    'cancelled' => 'Dibatalkan',
];
$st = (string) $order['status'];

render_header($pdo, 'Order ' . (string) $order['kode_order']);
?>
<div class="breadcrumb">
  <a href="/toko-gear/orders/index.php">Pesanan Saya</a>
  <span>/</span>
  <span><?= e((string) $order['kode_order']) ?></span>
</div>

<?php if ($createdNotice): ?>
  <div class="alert alert-success">Pesanan berhasil dibuat dan stok varian sudah dikunci.</div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
  <div class="alert alert-error"><?= e($flashError) ?></div>
<?php endif; ?>
<?php if ($flashSuccess !== ''): ?>
  <div class="alert alert-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>

<div class="detail-grid">
  <div class="panel-box">
    <div class="panel-head">
      <div>
        <h1 style="margin:0 0 4px;"><?= e((string) $order['kode_order']) ?></h1>
        <div class="muted small-text">Dibuat: <?= e((string) $order['created_at']) ?></div>
      </div>
      <span class="status-badge status-<?= e($st) ?>"><?= e($statusLabel[$st] ?? $st) ?></span>
    </div>

    <div class="info-block">
      <div><strong>Penerima:</strong> <?= e((string) $order['penerima']) ?> (<?= e((string) $order['telepon']) ?>)</div>
      <div><strong>Alamat:</strong> <?= nl2br(e((string) $order['alamat'])) ?></div>
      <div><strong>Metode Pembayaran:</strong> <?= e(strtoupper((string) $order['metode_bayar'])) ?></div>
      <?php if (!empty($order['resi'])): ?>
        <div><strong>Nomor Resi:</strong> <code><?= e((string) $order['resi']) ?></code></div>
      <?php endif; ?>
    </div>

    <h2>Rincian Item</h2>
    <table class="data-table">
      <thead>
        <tr>
          <th>Produk &amp; Varian</th>
          <th>Harga Satuan</th>
          <th>Qty</th>
          <th>Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <?php $line = (float) $it['unit_price'] * (int) $it['qty']; ?>
          <tr>
            <td>
              <strong><?= e((string) $it['product_name']) ?></strong><br>
              <span class="muted small-text"><?= e((string) $it['variant_label']) ?></span>
            </td>
            <td class="tabular-num"><?= format_rupiah((float) $it['unit_price']) ?></td>
            <td class="tabular-num"><?= (int) $it['qty'] ?></td>
            <td class="tabular-num"><strong><?= format_rupiah($line) ?></strong></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="total-box">
      <div class="summary-row"><span>Subtotal</span><span class="tabular-num"><?= format_rupiah((float) $order['subtotal']) ?></span></div>
      <div class="summary-row"><span>Ongkir</span><span class="tabular-num"><?= format_rupiah((float) $order['ongkir']) ?></span></div>
      <div class="summary-row summary-total"><span>Total</span><strong class="tabular-num"><?= format_rupiah((float) $order['total']) ?></strong></div>
    </div>
  </div>

  <aside class="panel-box">
    <h2>Bukti Pembayaran</h2>
    <?php if (!empty($order['bukti_bayar'])): ?>
      <p class="small-text muted">File terunggah: <code><?= e(basename((string) $order['bukti_bayar'])) ?></code></p>
      <img
        class="proof-preview"
        src="/toko-gear/uploads/proofs/<?= rawurlencode(basename((string) $order['bukti_bayar'])) ?>"
        alt="Bukti Pembayaran"
      >
    <?php else: ?>
      <p class="muted small-text">Belum ada bukti pembayaran yang diunggah.</p>
    <?php endif; ?>

    <?php if ($st === 'pending' && (int) $order['user_id'] === $userId): ?>
      <form method="post" action="/toko-gear/checkout/upload_proof.php" enctype="multipart/form-data" class="form-stack" style="margin-top:14px;">
        <?= csrf_field() ?>
        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
        <label>
          <span>Unggah Bukti (JPG, PNG, WEBP · maks 2 MB)</span>
          <input type="file" name="bukti_bayar" accept="image/jpeg,image/png,image/webp" required>
        </label>
        <button type="submit" class="btn btn-primary">Kirim Bukti Bayar</button>
      </form>
    <?php endif; ?>
  </aside>
</div>
<?php render_footer(); ?>