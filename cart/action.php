<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /toko-gear/cart/index.php');
    exit;
}

verify_csrf_or_fail();

$action = (string) ($_POST['action'] ?? '');
$returnUrl = (string) ($_POST['return_url'] ?? '/toko-gear/cart/index.php');
if (!str_starts_with($returnUrl, '/toko-gear/')) {
    $returnUrl = '/toko-gear/cart/index.php';
}

$user = current_user();
$userId = $user !== null ? (int) $user['id'] : null;
$guestToken = $userId === null ? guest_cart_token() : null;

$redirect = static function (string $url, string $msg = '', string $type = 'success'): never {
    if ($msg !== '') {
        $_SESSION[$type === 'error' ? 'cart_error' : 'cart_success'] = $msg;
    }
    header('Location: ' . $url);
    exit;
};

if ($action === 'add') {
    $variantId = (int) ($_POST['variant_id'] ?? 0);
    $qty = max(1, (int) ($_POST['qty'] ?? 1));

    if ($variantId <= 0) {
        $redirect($returnUrl, 'Pilih varian produk terlebih dahulu.', 'error');
    }

    $stmt = $pdo->prepare("
        SELECT pv.id, pv.stok, pv.label, p.nama, p.aktif
        FROM product_variants pv
        INNER JOIN products p ON p.id = pv.product_id
        WHERE pv.id = :vid
        LIMIT 1
    ");
    $stmt->execute(['vid' => $variantId]);
    $variant = $stmt->fetch();

    if (!$variant || (int) $variant['aktif'] !== 1) {
        $redirect($returnUrl, 'Varian produk tidak tersedia.', 'error');
    }

    $maxStok = (int) $variant['stok'];
    if ($maxStok <= 0) {
        $redirect($returnUrl, 'Stok varian ini sedang habis.', 'error');
    }

    if ($userId !== null) {
        $find = $pdo->prepare('SELECT id, qty FROM cart_items WHERE user_id = :uid AND variant_id = :vid LIMIT 1');
        $find->execute(['uid' => $userId, 'vid' => $variantId]);
    } else {
        $find = $pdo->prepare('SELECT id, qty FROM cart_items WHERE session_token = :tok AND user_id IS NULL AND variant_id = :vid LIMIT 1');
        $find->execute(['tok' => $guestToken, 'vid' => $variantId]);
    }
    $existing = $find->fetch();

    if ($existing) {
        $currentQty = (int) $existing['qty'];
        $targetQty = min($maxStok, $currentQty + $qty);
        $upd = $pdo->prepare('UPDATE cart_items SET qty = :qty WHERE id = :id');
        $upd->execute(['qty' => $targetQty, 'id' => (int) $existing['id']]);

        $note = $targetQty < ($currentQty + $qty)
            ? "Jumlah disesuaikan ke stok maksimal ({$maxStok}) untuk {$variant['nama']} ({$variant['label']})."
            : "Keranjang diperbarui: {$variant['nama']} ({$variant['label']}) ×{$targetQty}.";
        $redirect($returnUrl, $note, 'success');
    }

    $insQty = min($maxStok, $qty);
    $ins = $pdo->prepare('
        INSERT INTO cart_items (user_id, session_token, variant_id, qty)
        VALUES (:uid, :tok, :vid, :qty)
    ');
    $ins->execute([
        'uid' => $userId,
        'tok' => $guestToken,
        'vid' => $variantId,
        'qty' => $insQty,
    ]);

    $note = $insQty < $qty
        ? "Ditambahkan {$insQty} item (batas stok maksimal) ke keranjang."
        : "{$variant['nama']} ({$variant['label']}) ditambahkan ke keranjang.";
    $redirect($returnUrl, $note, 'success');
}

if ($action === 'update') {
    $itemId = (int) ($_POST['item_id'] ?? 0);
    $qty = (int) ($_POST['qty'] ?? 1);

    if ($itemId <= 0) {
        $redirect('/toko-gear/cart/index.php', 'Item keranjang tidak ditemukan.', 'error');
    }

    if ($userId !== null) {
        $q = $pdo->prepare('
            SELECT ci.id, ci.variant_id, pv.stok
            FROM cart_items ci
            INNER JOIN product_variants pv ON pv.id = ci.variant_id
            WHERE ci.id = :id AND ci.user_id = :uid
            LIMIT 1
        ');
        $q->execute(['id' => $itemId, 'uid' => $userId]);
    } else {
        $q = $pdo->prepare('
            SELECT ci.id, ci.variant_id, pv.stok
            FROM cart_items ci
            INNER JOIN product_variants pv ON pv.id = ci.variant_id
            WHERE ci.id = :id AND ci.session_token = :tok AND ci.user_id IS NULL
            LIMIT 1
        ');
        $q->execute(['id' => $itemId, 'tok' => $guestToken]);
    }
    $row = $q->fetch();

    if (!$row) {
        $redirect('/toko-gear/cart/index.php', 'Item keranjang tidak valid.', 'error');
    }

    if ($qty <= 0) {
        $del = $pdo->prepare('DELETE FROM cart_items WHERE id = :id');
        $del->execute(['id' => (int) $row['id']]);
        $redirect('/toko-gear/cart/index.php', 'Item dihapus dari keranjang.', 'success');
    }

    $maxStok = (int) $row['stok'];
    if ($maxStok <= 0) {
        $del = $pdo->prepare('DELETE FROM cart_items WHERE id = :id');
        $del->execute(['id' => (int) $row['id']]);
        $redirect('/toko-gear/cart/index.php', 'Varian kehabisan stok dan dihapus dari keranjang.', 'error');
    }

    $finalQty = min($maxStok, $qty);
    $upd = $pdo->prepare('UPDATE cart_items SET qty = :qty WHERE id = :id');
    $upd->execute(['qty' => $finalQty, 'id' => (int) $row['id']]);

    $msg = $finalQty < $qty
        ? "Jumlah dibatasi ke stok tersedia ({$finalQty})."
        : 'Jumlah item diperbarui.';
    $redirect('/toko-gear/cart/index.php', $msg, 'success');
}

if ($action === 'remove') {
    $itemId = (int) ($_POST['item_id'] ?? 0);
    if ($itemId > 0) {
        if ($userId !== null) {
            $del = $pdo->prepare('DELETE FROM cart_items WHERE id = :id AND user_id = :uid');
            $del->execute(['id' => $itemId, 'uid' => $userId]);
        } else {
            $del = $pdo->prepare('DELETE FROM cart_items WHERE id = :id AND session_token = :tok AND user_id IS NULL');
            $del->execute(['id' => $itemId, 'tok' => $guestToken]);
        }
    }
    $redirect('/toko-gear/cart/index.php', 'Item dihapus dari keranjang.', 'success');
}

$redirect('/toko-gear/cart/index.php');