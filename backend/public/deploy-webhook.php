<?php
/**
 * GitHub webhook → production deploy for THIS site only.
 *
 * aaPanel PHP often disables exec/shell_exec/proc_open. This endpoint only
 * validates the GitHub HMAC and drops a trigger file; a root cron for THIS
 * project runs deploy.sh when the trigger exists.
 *
 * Setup:
 * 1) On server create /www/wwwroot2/maliheidari_app/.deploy.env with:
 *      DEPLOY_WEBHOOK_SECRET=long-random-secret
 * 2) Cron (root), only this project:
 *      * * * * * /www/wwwroot2/maliheidari_app/deploy-cron.sh
 * 3) GitHub → Settings → Webhooks → Add webhook
 *      Payload URL: https://<your-api-host>/deploy-webhook.php
 *      Content type: application/json
 *      Secret: same as DEPLOY_WEBHOOK_SECRET
 *      Events: Just the push event (branch main)
 * 4) Site document root must be backend/public (or alias this file).
 * 5) open_basedir for the API site must include /www/wwwroot2/maliheidari_app/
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
if (!is_file($deploy)) {
    http_response_code(500);
    echo "deploy.sh missing\n";
    exit;
}

// Trigger file consumed by deploy-cron.sh (root cron). No shell exec from PHP.
$trigger = $root . '/deploy.trigger';
$ok = @file_put_contents(
    $trigger,
    json_encode([
        'queued_at' => gmdate('c'),
        'ref' => $ref,
        'after' => is_array($payload) ? ($payload['after'] ?? null) : null,
    ], JSON_UNESCAPED_SLASHES) . "\n"
);

if ($ok === false) {
    http_response_code(500);
    echo "failed to queue deploy\n";
    exit;
}

http_response_code(202);
echo "deploy queued\n";
