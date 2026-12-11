<?php
declare(strict_types=1);
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO(
            getenv('DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=inventory;charset=utf8mb4',
            getenv('DB_USER') ?: 'inventory',
            getenv('DB_PASSWORD') ?: '',
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]
        );
    }
    return $pdo;
}
if (PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode','1');
    session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','samesite'=>'Lax']);
    session_start();
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'self'; img-src ".csp_image_sources()."; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
}
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
// Image sources for Content-Security-Policy: the app itself plus the private
// S3 bucket host (product thumbnails are presigned S3 URLs). When S3 is not
// configured, only 'self' is allowed.
function csp_image_sources(): string {
    $bucket=getenv('S3_BUCKET')?:'';
    if ($bucket==='') return "'self'";
    $region=getenv('S3_REGION')?:'us-east-1';
    $host=$region==='us-east-1' ? $bucket.'.s3.amazonaws.com' : $bucket.'.s3.'.$region.'.amazonaws.com';
    return "'self' https://".$host;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function verify_csrf(): void {
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid CSRF token'); }
}
function user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $q=db()->prepare('SELECT id,email,role FROM users WHERE id=? AND active=1');
    $q->execute([$_SESSION['uid']]);
    return $q->fetch() ?: null;
}
function require_user(): array {
    $u=user();
    if (!$u) { header('Location: /?page=login'); exit; }
    return $u;
}
function require_admin(array $u): void {
    if ($u['role'] !== 'admin') { http_response_code(403); exit('Administrator access required'); }
}
function redirect(string $page='catalog'): never { header('Location: /?page='.$page); exit; }
function adjust_stock(PDO $pdo, int $id, int $uid, int $delta, string $reason): void {
    if (!$delta || abs($delta)>1000000 || trim($reason)==='' || strlen($reason)>200) throw new InvalidArgumentException('Enter a valid quantity change and reason.');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT quantity FROM products WHERE id=? AND active=1 FOR UPDATE');
        $q->execute([$id]); $row=$q->fetch();
        if (!$row || $row['quantity']+$delta<0 || $row['quantity']+$delta>2147483647) throw new InvalidArgumentException('Product unavailable or invalid resulting stock.');
        $pdo->prepare('UPDATE products SET quantity=quantity+? WHERE id=?')->execute([$delta,$id]);
        $pdo->prepare('INSERT INTO stock_movements(product_id,user_id,delta,reason) VALUES(?,?,?,?)')->execute([$id,$uid,$delta,$reason]);
        $pdo->commit();
    } catch(Throwable $ex) { $pdo->rollBack(); throw $ex; }
}
