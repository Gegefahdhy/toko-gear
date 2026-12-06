<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /toko-gear/orders/index.php');
    exit;
}

verify_csrf_or_fail();

$user = current_user();
$userId = (int) $user['id'];
$orderId = (int) ($_POST['order_id'] ?? 0);

$stmt = $pdo->prepare('SELECT id, kode_order, user_id, status, bukti_bayar FROM orders WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $orderId]);
$order = $stmt->fetch();

if (!$order || (int) $order['user_id'] !== $userId) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

$redirectOrder = '/toko-gear/orders/detail.php?kode=' . urlencode((string) $order['kode_order']);

if ((string) $order['status'] !== 'pending') {
    $_SESSION['order_error'] = 'Bukti pembayaran hanya bisa diunggah saat status pesanan pending.';
    header('Location: ' . $redirectOrder);
    exit;
}

if (empty($_FILES['bukti_bayar']) || !is_array($_FILES['bukti_bayar'])) {
    $_SESSION['order_error'] = 'Pilih file bukti pembayaran terlebih dahulu.';
    header('Location: ' . $redirectOrder);
    exit;
}

$file = $_FILES['bukti_bayar'];
if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $_SESSION['order_error'] = 'Upload file gagal. Coba pilih file gambar lain.';
    header('Location: ' . $redirectOrder);
    exit;
}

$maxBytes = 2 * 1024 * 1024;
if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > $maxBytes) {
    $_SESSION['order_error'] = 'Ukuran file maksimal 2 MB.';
    header('Location: ' . $redirectOrder);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file((string) $file['tmp_name']);
$allowedMime = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

if (!is_string($mime) || !isset($allowedMime[$mime])) {
    $_SESSION['order_error'] = 'Format file harus JPG, PNG, atau WEBP.';
    header('Location: ' . $redirectOrder);
    exit;
}

$uploadDir = __DIR__ . '/../uploads/proofs';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
    $_SESSION['order_error'] = 'Folder penyimpanan bukti bayar tidak dapat dibuat.';
    header('Location: ' . $redirectOrder);
    exit;
}

$ext = $allowedMime[$mime];
$filename = 'proof_' . $orderId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
$destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

if (!move_uploaded_file((string) $file['tmp_name'], $destPath)) {
    $_SESSION['order_error'] = 'Gagal menyimpan file bukti bayar.';
    header('Location: ' . $redirectOrder);
    exit;
}

if (!empty($order['bukti_bayar'])) {
    $oldFile = $uploadDir . DIRECTORY_SEPARATOR . basename((string) $order['bukti_bayar']);
    if (is_file($oldFile)) {
        @unlink($oldFile);
    }
}

$upd = $pdo->prepare('UPDATE orders SET bukti_bayar = :bukti WHERE id = :id');
$upd->execute([
    'bukti' => $filename,
    'id'    => $orderId,
]);

$_SESSION['order_success'] = 'Bukti pembayaran berhasil diunggah. Menunggu verifikasi admin.';
header('Location: ' . $redirectOrder);
exit;