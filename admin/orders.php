<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();

$allowedTransitions = [
    'pending'   => ['paid', 'cancelled'],
    'paid'      => ['packed', 'cancelled'],
    'packed'    => ['shipped'],
    'shipped'   => ['done'],
    'done'      => [],
    'cancelled' => [],
];

$statusLabel = [
    'pending'   => 'Menunggu Pembayaran',
    'paid'      => 'Terbayar',
    'packed'    => 'Dikemas',
    'shipped'   => 'Dikirim',
    'done'      => 'Selesai',
    'cancelled' => 'Dibatalkan',
];

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_fail();

    $orderId = (int) ($_POST['order_id'] ?? 0);
    $nextStatus = (string) ($_POST['status'] ?? '');
    $resi = trim((string) ($_POST['resi'] ?? ''));

    try {
        $pdo->beginTransaction();

        $ordStmt = $pdo->prepare('SELECT id, kode_order, status FROM orders WHERE id = :id FOR UPDATE');
        $ordStmt->execute(['id' => $orderId]);
        $order = $ordStmt->fetch();

        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        $currentStatus = (string) $order['status'];
        $canMove = in_array($nextStatus, $allowedTransitions[$currentStatus] ?? [], true);

        if (!$canMove) {
            throw new RuntimeException("Transisi status dari '{$currentStatus}' ke '{$nextStatus}' tidak diizinkan.");
        }

        if ($nextStatus === 'cancelled' && in_array($currentStatus, ['pending', 'paid'], true)) {
            $itemsStmt = $pdo->prepare('SELECT variant_id, qty FROM order_items WHERE order_id = :oid');
            $itemsStmt->execute(['oid' => $orderId]);
            $restoreStmt = $pdo->prepare('UPDATE product_variants SET stok = stok + :qty WHERE id = :vid');

            foreach ($itemsStmt->fetchAll() as $it) {
                if (!empty($it['variant_id'])) {
                    $restoreStmt->execute([
                        'qty' => (int) $it['qty'],
                        'vid' => (int) $it['variant_id'],
                    ]);
                }
            }
        }

        $resiValue = $resi !== '' ? $resi : null;
        $upd = $pdo->prepare('UPDATE orders SET status = :status, resi = COALESCE(:resi, resi) WHERE id = :id');
        $upd->execute([
            'status' => $nextStatus,
            'resi'   => $resiValue,
            'id'     => $orderId,
        ]);

        $pdo->commit();
        $success = "Status pesanan {$order['kode_order']} diubah menjadi {$statusLabel[$nextStatus]}.";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}

$orders = $pdo->query("
    SELECT o.*, u.nama AS customer_nama, u.email AS customer_email
    FROM orders o
    INNER JOIN users u ON u.id = o.user_id
    ORDER BY o.id DESC
")->fetchAll();

render_header($pdo, 'Admin Pesanan');
?>
<h1>Admin — Kelola Pesanan</h1>

<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
  <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>

<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Kode</th>
        <th>Customer</th>
        <th>Total &amp; Bayar</th>
        <th>Bukti</th>
        <th>Status Saat Ini</th>
        <th>Update Status &amp; Resi</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($orders as $ord): ?>
        <?php
          $cur = (string) $ord['status'];
          $nextList = $allowedTransitions[$cur] ?? [];
        ?>
        <tr>
          <td>
            <a href="/toko-gear/orders/detail.php?kode=<?= urlencode((string) $ord['kode_order']) ?>">
              <strong><?= e((string) $ord['kode_order']) ?></strong>
            </a>
          </td>
          <td class="small-text">
            <strong><?= e((string) $ord['customer_nama']) ?></strong><br>
            <span class="muted"><?= e((string) $ord['penerima']) ?> · <?= e((string) $ord['telepon']) ?></span>
          </td>
          <td class="small-text tabular-num">
            <strong><?= format_rupiah((float) $ord['total']) ?></strong><br>
            <span class="muted"><?= e(strtoupper((string) $ord['metode_bayar'])) ?></span>
          </td>
          <td class="small-text">
            <?php if (!empty($ord['bukti_bayar'])): ?>
              <a class="btn-link" href="/toko-gear/uploads/proofs/<?= rawurlencode(basename((string) $ord['bukti_bayar'])) ?>" target="_blank" rel="noopener">
                Lihat Bukti
              </a>
            <?php else: ?>
              <span class="muted">Belum ada</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="status-badge status-<?= e($cur) ?>"><?= e($statusLabel[$cur] ?? $cur) ?></span>
          </td>
          <td>
            <?php if (!empty($nextList)): ?>
              <form method="post" class="inline-order-form">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= (int) $ord['id'] ?>">
                <select name="status" required>
                  <?php foreach ($nextList as $nx): ?>
                    <option value="<?= e($nx) ?>"><?= e($statusLabel[$nx] ?? $nx) ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="text" name="resi" value="<?= e((string) ($ord['resi'] ?? '')) ?>" placeholder="No. Resi" style="max-width:130px;">
                <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
              </form>
            <?php else: ?>
              <span class="muted small-text">Status final</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php render_footer(); ?>