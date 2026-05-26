<?php

declare(strict_types=1);

use WcMs\Http\JsonResponse;
use WcMs\Queue\JobRepository;
use WcMs\Repositories\WebhookEventRepository;
use WcMs\Repositories\WooCommerceSiteRepository;
use WcMs\Woo\WebhookVerifier;

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$pdoFactory = $app['pdo'];
$pdo = $pdoFactory();

$siteKey = trim((string) ($_GET['site'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

if ($siteKey === '') {
    JsonResponse::send(['ok' => false, 'error' => 'missing_site'], 400);
}

$siteRepository = new WooCommerceSiteRepository($pdo);
$site = $siteRepository->findActiveByKey($siteKey);
if ($site === null) {
    JsonResponse::send(['ok' => false, 'error' => 'site_not_found'], 404);
}

$payload = (string) file_get_contents('php://input');
$headers = function_exists('getallheaders') ? getallheaders() : [];
$signature = (string) ($_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'] ?? ($headers['X-WC-Webhook-Signature'] ?? ''));
$topic = (string) ($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC'] ?? ($headers['X-WC-Webhook-Topic'] ?? 'unknown'));
$decoded = json_decode($payload, true);
$orderId = is_array($decoded) && isset($decoded['id']) ? (int) $decoded['id'] : null;

$eventRepository = new WebhookEventRepository($pdo);

if (!WebhookVerifier::isValid($payload, (string) $site['webhook_secret'], $signature)) {
    $eventRepository->create((int) $site['id'], $topic, $orderId, $headers, $payload, 'rejected', 'Invalid WooCommerce signature');
    JsonResponse::send(['ok' => false, 'error' => 'invalid_signature'], 401);
}

$eventId = $eventRepository->create((int) $site['id'], $topic, $orderId, $headers, $payload, 'accepted');
$jobRepository = new JobRepository($pdo);
$jobRepository->enqueue('process_woo_order_webhook', ['event_id' => $eventId], (int) ($app['config']->get('JOB_MAX_ATTEMPTS', '3')));

JsonResponse::send(['ok' => true]);
