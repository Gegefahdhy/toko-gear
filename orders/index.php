<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$user = current_user();
$userId = (int) $user['id'];

$stmt = $pdo->prepare("
    SELECT
        o.id,
        o.kode_order,
        o.metode_bayar,
        o.bukti_bayar,
        o.total,
        o.status,
        o.resi,
        o.created_at,
        COUNT(oi.id) AS jumlah_item
    FROM orders o
    LEFT JOIN order_items oi ON oi.order_id = o.id
    WHERE o.user_id = :uid
    GROUP BY o.id, o.kode_order, o.metode_bayar, o.bukti_bayar, o.total, o.status, o.resi, o.created_at
    ORDER BY o.id DESC
");
$stmt->execute(['uid' => $userId]);
$orders = $stmt->fetchAll();

$statusLabel = [
    'pending'   => 'Menunggu Pembayaran',
    'paid'      => 'Terbayar',
    'packed'    => 'Dikemas',
    'shipped'   => 'Dikirim',
    'done'      => 'Selesai',
    'cancelled' => 'Dibatalkan',
];

render_header($pdo, 'Pesanan Saya');
?>
<h1>Pesanan Saya</h1>

<?php if (empty($orders)): ?>
  <div class="empty-state">
    <h2>Belum ada pesanan</h2>
    <p class="muted">Pesanan yang kamu buat akan muncul di halaman ini.</p>
    <a class="btn btn-primary" href="/toko-gear/index.php">Mulai Belanja</a>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Kode Order</th>
          <th>Tanggal</th>
          <th>Item</th>
          <th>Metode</th>
          <th>Total</th>
          <th>Status</th>
          <th>Resi</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $ord): ?>
          <?php $st = (string) $ord['status']; ?>
          <tr>
            <td><strong><?= e((string) $ord['kode_order']) ?></strong></td>
            <td class="small-text muted"><?= e((string) $ord['created_at']) ?></td>
            <td class="tabular-num"><?= (int) $ord['jumlah_item'] ?> jenis</td>
            <td><?= e(strtoupper((string) $ord['metode_bayar'])) ?></td>
            <td class="tabular-num"><strong><?= format_rupiah((float) $ord['total']) ?></strong></td>
            <td><span class="status-badge status-<?= e($st) ?>"><?= e($statusLabel[$st] ?? $st) ?></span></td>
            <td class="small-text"><?= !empty($ord['resi']) ? e((string) $ord['resi']) : '<span class="muted">-</span>' ?></td>
            <td>
              <a class="btn btn-secondary btn-sm" href="/toko-gear/orders/detail.php?kode=<?= urlencode((string) $ord['kode_order']) ?>">
                Detail
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php render_footer(); ?>