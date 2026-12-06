<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function current_user(): ?array
{
    if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
        return null;
    }
    return $_SESSION['user'];
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

function require_login(string $redirectTo = '/toko-gear/auth/login.php'): void
{
    if (!is_logged_in()) {
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '/toko-gear/index.php';
        header('Location: ' . $redirectTo);
        exit;
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        exit('Akses ditolak: khusus akun admin.');
    }
}

function guest_cart_token(): string
{
    $cookieName = 'tokogear_cart';
    if (!empty($_COOKIE[$cookieName]) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE[$cookieName])) {
        return $_COOKIE[$cookieName];
    }

    $token = bin2hex(random_bytes(32));
    setcookie($cookieName, $token, [
        'expires'  => time() + 60 * 60 * 24 * 14,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[$cookieName] = $token;
    return $token;
}

function merge_guest_cart_into_user(PDO $pdo, int $userId, string $guestToken): void
{
    if ($guestToken === '') {
        return;
    }

    $stmt = $pdo->prepare('
        SELECT id, variant_id, qty
        FROM cart_items
        WHERE session_token = :token AND user_id IS NULL
    ');
    $stmt->execute(['token' => $guestToken]);
    $guestItems = $stmt->fetchAll();

    foreach ($guestItems as $item) {
        $variantId = (int) $item['variant_id'];
        $guestQty  = (int) $item['qty'];

        $stockStmt = $pdo->prepare('SELECT stok FROM product_variants WHERE id = :id LIMIT 1');
        $stockStmt->execute(['id' => $variantId]);
        $maxStock = (int) ($stockStmt->fetchColumn() ?: 0);

        if ($maxStock <= 0) {
            continue;
        }

        $existingStmt = $pdo->prepare('
            SELECT id, qty FROM cart_items
            WHERE user_id = :uid AND variant_id = :vid
            LIMIT 1
        ');
        $existingStmt->execute(['uid' => $userId, 'vid' => $variantId]);
        $existing = $existingStmt->fetch();

        if ($existing) {
            $newQty = min($maxStock, (int) $existing['qty'] + $guestQty);
            $upd = $pdo->prepare('UPDATE cart_items SET qty = :qty WHERE id = :id');
            $upd->execute(['qty' => $newQty, 'id' => (int) $existing['id']]);
        } else {
            $insQty = min($maxStock, $guestQty);
            $ins = $pdo->prepare('
                INSERT INTO cart_items (user_id, session_token, variant_id, qty)
                VALUES (:uid, NULL, :vid, :qty)
            ');
            $ins->execute(['uid' => $userId, 'vid' => $variantId, 'qty' => $insQty]);
        }
    }

    $del = $pdo->prepare('DELETE FROM cart_items WHERE session_token = :token AND user_id IS NULL');
    $del->execute(['token' => $guestToken]);
}