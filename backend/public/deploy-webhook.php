<?php
/**
 * GitHub webhook → production deploy for THIS site only.
 *
 * Setup:
 * 1) On server create /www/wwwroot2/maliheidari_app/.deploy.env with:
 *      DEPLOY_WEBHOOK_SECRET=long-random-secret
 * 2) GitHub → Settings → Webhooks → Add webhook
 *      Payload URL: https://<your-api-host>/deploy-webhook.php
 *      Content type: application/json
 *      Secret: same as DEPLOY_WEBHOOK_SECRET
 *      Events: Just the push event (branch main)
 * 3) Site document root must be backend/public (or alias this file).
 *
 * Secret stays on the server — never commit .deploy.env.
 */

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$root = realpath(dirname(__DIR__, 2)); // /www/wwwroot2/maliheidari_app
$allowed = '/www/wwwroot2/maliheidari_app';

if ($root === false || $root !== $allowed) {
    http_response_code(500);
    echo "misconfigured root\n";
    exit;
}

$envFile = $root . '/.deploy.env';
$secret = '';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'DEPLOY_WEBHOOK_SECRET=')) {
            $secret = trim(substr($line, strlen('DEPLOY_WEBHOOK_SECRET=')), " \t\"'");
        }
    }
}

if ($secret === '' || strlen($secret) < 16) {
    http_response_code(503);
    echo "webhook secret not configured\n";
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$sig = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
$expected = 'sha256=' . hash_hmac('sha256', $raw, $secret);

if ($sig === '' || !hash_equals($expected, $sig)) {
    http_response_code(403);
    echo "invalid signature\n";
    exit;
}

$event = $_SERVER['HTTP_X_GITHUB_EVENT'] ?? '';
if ($event === 'ping') {
    http_response_code(200);
    echo "pong\n";
    exit;
}

if ($event !== 'push') {
    http_response_code(200);
    echo "ignored event\n";
    exit;
}

$payload = json_decode($raw, true);
$ref = is_array($payload) ? ($payload['ref'] ?? '') : '';
if ($ref !== 'refs/heads/main') {
    http_response_code(200);
    echo "ignored ref\n";
    exit;
}

$deploy = $root . '/deploy.sh';
$log = $root . '/deploy.log';
if (!is_executable($deploy)) {
    @chmod($deploy, 0755);
}
if (!is_file($deploy)) {
    http_response_code(500);
    echo "deploy.sh missing\n";
    exit;
}

// Run via passwordless sudo (aaPanel www cannot restart php-fpm alone).
// Sudoers (server-only): /etc/sudoers.d/maliheidari_app_deploy
//   www ALL=(root) NOPASSWD: /www/wwwroot2/maliheidari_app/deploy.sh
// deploy.sh holds deploy.lock itself.
$cmd = 'sudo -n ' . escapeshellarg($deploy)
    . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
exec($cmd);

http_response_code(202);
echo "deploy queued\n";
