<?php

declare(strict_types=1);

use WcMs\Auth;
use WcMs\Logging\SyncLogger;
use WcMs\MoySklad\MoySkladClient;
use WcMs\Queue\JobRepository;
use WcMs\Queue\Worker;
use WcMs\Repositories\FieldMappingRepository;
use WcMs\Repositories\ProductMappingRepository;
use WcMs\Repositories\SettingsRepository;
use WcMs\Repositories\SiteSettingsRepository;
use WcMs\Repositories\SiteStockWarehouseRepository;
use WcMs\Repositories\StatusMappingRepository;
use WcMs\Repositories\WebhookEventRepository;
use WcMs\Repositories\WooCommerceSiteRepository;
use WcMs\Woo\WooClient;

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$config = $app['config'];
$pdoFactory = $app['pdo'];
$flash = null;
$error = null;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mask_secret(?string $value): string
{
    $value = (string) $value;
    if ($value === '') {
        return '';
    }
    return strlen($value) <= 8 ? '********' : substr($value, 0, 4) . '...' . substr($value, -4);
}

function selected(string $actual, string $expected): string
{
    return $actual === $expected ? ' selected' : '';
}

function checked(bool $actual): string
{
    return $actual ? ' checked' : '';
}

/** @return list<array<string, string>> */
function parse_status_mapping_lines(string $text): array
{
    $rows = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        [$wcStatus, $href, $name] = array_pad(array_map('trim', explode('|', $line, 3)), 3, '');
        $rows[] = ['wc_status' => $wcStatus, 'ms_state_href' => $href, 'ms_state_name' => $name];
    }

    return $rows;
}

/** @return list<array<string, mixed>> */
function parse_field_mapping_lines(string $text): array
{
    $rows = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        [$source, $target, $rule, $enabled] = array_pad(array_map('trim', explode('|', $line, 4)), 4, '1');
        $rows[] = [
            'source_system' => 'woocommerce',
            'source_field' => $source,
            'target_system' => 'moysklad',
            'target_field' => $target,
            'transform_rule' => $rule === '' ? 'string' : $rule,
            'enabled' => $enabled !== '0',
        ];
    }

    return $rows;
}

/** @return list<array<string, string>> */
function parse_stock_warehouse_lines(string $text): array
{
    $rows = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        [$href, $name] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
        $rows[] = ['ms_store_href' => $href, 'ms_store_name' => $name];
    }

    return $rows;
}

$auth = new Auth($config);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if ($auth->login((string) ($_POST['password'] ?? ''))) {
        header('Location: admin.php');
        exit;
    }
    $error = 'Неверный пароль';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    $auth->logout();
    header('Location: admin.php');
    exit;
}

if (!$auth->isAuthenticated()) {
    ?><!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>WC ↔ МойСклад</title>
    <style>
        body{font-family:Arial,sans-serif;max-width:420px;margin:80px auto;background:#f7f7f7;color:#222}
        form{background:#fff;border:1px solid #ddd;padding:24px}
        input,button{width:100%;box-sizing:border-box;padding:10px;margin-top:10px}
        .error{color:#9b1c1c}
    </style>
</head>
<body>
    <form method="post">
        <h1>WC ↔ МойСклад</h1>
        <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
        <input type="hidden" name="action" value="login">
        <input type="password" name="password" placeholder="Пароль администратора" required autofocus>
        <button type="submit">Войти</button>
    </form>
</body>
</html><?php
    exit;
}

try {
    $pdo = $pdoFactory();
    $settings = new SettingsRepository($pdo);
    $sites = new WooCommerceSiteRepository($pdo);
    $siteSettingsRepository = new SiteSettingsRepository($pdo);
    $stockWarehouseRepository = new SiteStockWarehouseRepository($pdo);
    $statusMappingRepository = new StatusMappingRepository($pdo);
    $fieldMappingRepository = new FieldMappingRepository($pdo);
    $productMappingRepository = new ProductMappingRepository($pdo);
    $events = new WebhookEventRepository($pdo);
    $logger = new SyncLogger($pdo);
    $jobRepository = new JobRepository($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $auth->verifyCsrf((string) ($_POST['_csrf'] ?? ''));
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'save_moysklad') {
            $values = ['moysklad_base_url' => trim((string) ($_POST['moysklad_base_url'] ?? ''))];
            $token = trim((string) ($_POST['moysklad_token'] ?? ''));
            if ($token !== '') {
                $values['moysklad_token'] = $token;
            }
            $settings->setMany($values);
            $flash = 'Настройки МойСклад сохранены';
        }

        if ($action === 'create_site') {
            $sites->create([
                'site_key' => (string) ($_POST['site_key'] ?? ''),
                'name' => (string) ($_POST['name'] ?? ''),
                'url' => (string) ($_POST['url'] ?? ''),
                'consumer_key' => (string) ($_POST['consumer_key'] ?? ''),
                'consumer_secret' => (string) ($_POST['consumer_secret'] ?? ''),
                'webhook_secret' => (string) ($_POST['webhook_secret'] ?? ''),
                'admin_note' => (string) ($_POST['admin_note'] ?? ''),
            ]);
            $flash = 'Сайт WooCommerce добавлен';
        }

        if ($action === 'update_site_connection') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            $sites->updateConnection($siteId, [
                'name' => (string) ($_POST['name'] ?? ''),
                'url' => (string) ($_POST['url'] ?? ''),
                'consumer_key' => (string) ($_POST['consumer_key'] ?? ''),
                'consumer_secret' => (string) ($_POST['consumer_secret'] ?? ''),
                'webhook_secret' => (string) ($_POST['webhook_secret'] ?? ''),
                'is_active' => isset($_POST['is_active']) ? 1 : 0,
                'admin_note' => (string) ($_POST['admin_note'] ?? ''),
            ]);
            $flash = 'Подключение сайта сохранено';
        }

        if ($action === 'save_site_settings') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            if ($sites->findById($siteId) === null) {
                throw new RuntimeException('Сайт не найден');
            }
            $siteSettingsRepository->save($siteId, [
                'product_match_ms_field' => (string) ($_POST['product_match_ms_field'] ?? ''),
                'product_match_wc_field' => (string) ($_POST['product_match_wc_field'] ?? ''),
                'product_filter_attribute_href' => (string) ($_POST['product_filter_attribute_href'] ?? ''),
                'product_filter_operator' => (string) ($_POST['product_filter_operator'] ?? '='),
                'product_filter_flag_value' => (string) ($_POST['product_filter_flag_value'] ?? 'true'),
                'product_match_ms_attribute_href' => (string) ($_POST['product_match_ms_attribute_href'] ?? ''),
                'product_match_wc_meta_key' => (string) ($_POST['product_match_wc_meta_key'] ?? ''),
                'stock_safety_buffer' => (string) ($_POST['stock_safety_buffer'] ?? '0'),
                'price_source' => (string) ($_POST['price_source'] ?? ''),
                'order_price_mode' => (string) ($_POST['order_price_mode'] ?? ''),
                'counterparty_match_mode' => (string) ($_POST['counterparty_match_mode'] ?? ''),
                'default_organization_href' => (string) ($_POST['default_organization_href'] ?? ''),
                'default_store_href' => (string) ($_POST['default_store_href'] ?? ''),
                'delivery_mode' => (string) ($_POST['delivery_mode'] ?? ''),
                'delivery_service_href' => (string) ($_POST['delivery_service_href'] ?? ''),
                'discount_mode' => (string) ($_POST['discount_mode'] ?? ''),
            ]);
            $flash = 'Правила сайта сохранены';
        }

        if ($action === 'save_stock_warehouses') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            if ($sites->findById($siteId) === null) {
                throw new RuntimeException('Сайт не найден');
            }
            $stockWarehouseRepository->replaceForSite($siteId, parse_stock_warehouse_lines((string) ($_POST['stock_warehouses'] ?? '')));
            $flash = 'Склады для остатков сохранены';
        }

        if ($action === 'enqueue_product_sync') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            if ($sites->findById($siteId) === null) {
                throw new RuntimeException('Сайт не найден');
            }
            $jobId = $jobRepository->enqueue('sync_products', ['site_id' => $siteId], 3);
            $flash = 'Задача сопоставления товаров поставлена в очередь #' . $jobId;
        }

        if ($action === 'enqueue_stock_sync') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            if ($sites->findById($siteId) === null) {
                throw new RuntimeException('Сайт не найден');
            }
            $jobId = $jobRepository->enqueue('sync_stocks', ['site_id' => $siteId], 3);
            $flash = 'Задача передачи остатков поставлена в очередь #' . $jobId;
        }

        if ($action === 'save_status_mappings') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            $statusMappingRepository->replaceForSite($siteId, parse_status_mapping_lines((string) ($_POST['status_mappings'] ?? '')));
            $flash = 'Сопоставления статусов сохранены';
        }

        if ($action === 'save_field_mappings') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            $fieldMappingRepository->replaceForSite($siteId, parse_field_mapping_lines((string) ($_POST['field_mappings'] ?? '')));
            $flash = 'Сопоставления полей сохранены';
        }

        if ($action === 'create_product_mapping') {
            $siteId = (int) ($_POST['site_id'] ?? 0);
            $productMappingRepository->saveManual($siteId, [
                'wc_product_id' => (string) ($_POST['wc_product_id'] ?? ''),
                'wc_variation_id' => (string) ($_POST['wc_variation_id'] ?? ''),
                'wc_name' => (string) ($_POST['wc_name'] ?? ''),
                'wc_sku' => (string) ($_POST['wc_sku'] ?? ''),
                'ms_name' => (string) ($_POST['ms_name'] ?? ''),
                'ms_article' => (string) ($_POST['ms_article'] ?? ''),
                'ms_code' => (string) ($_POST['ms_code'] ?? ''),
                'ms_external_code' => (string) ($_POST['ms_external_code'] ?? ''),
                'ms_assortment_href' => (string) ($_POST['ms_assortment_href'] ?? ''),
                'ms_assortment_type' => (string) ($_POST['ms_assortment_type'] ?? 'product'),
            ]);
            $flash = 'Ручное сопоставление товара сохранено';
        }

        if ($action === 'check_moysklad') {
            $client = new MoySkladClient(
                $settings->get('moysklad_base_url', $config->get('MOYSKLAD_BASE_URL', 'https://api.moysklad.ru/api/remap/1.2')),
                $settings->get('moysklad_token', $config->get('MOYSKLAD_TOKEN', '')),
                (int) $config->get('HTTP_TIMEOUT_SECONDS', '20')
            );
            $result = $client->check();
            $settings->setMany([
                'moysklad_last_check_status' => $result['ok'] ? 'success' : 'error',
                'moysklad_last_check_message' => $result['message'],
                'moysklad_last_check_at' => date('Y-m-d H:i:s'),
            ]);
            $logger->log(null, 'out', 'moysklad', null, 'check_connection', $result['ok'] ? 'success' : 'error', $result['message'], null, $result);
            $flash = $result['message'];
        }

        if ($action === 'check_woocommerce') {
            $site = $sites->findById((int) ($_POST['site_id'] ?? 0));
            if ($site === null) {
                throw new RuntimeException('Сайт не найден');
            }
            $client = WooClient::fromSite($site, (int) $config->get('HTTP_TIMEOUT_SECONDS', '20'));
            $result = $client->check();
            $sites->markCheckResult((int) $site['id'], $result['ok'], $result['message']);
            $logger->log((int) $site['id'], 'out', 'woocommerce', (string) $site['id'], 'check_connection', $result['ok'] ? 'success' : 'error', $result['message'], null, $result);
            $flash = $result['message'];
        }

        if ($action === 'run_worker_once') {
            $worker = new Worker($jobRepository, $logger, $pdo);
            $result = $worker->runOnce();
            $flash = $result['message'];
        }
    }

    $allSettings = $settings->all();
    $siteRows = $sites->all();
    $siteSettingsRows = [];
    $statusMappingRows = [];
    $fieldMappingRows = [];
    $productMappingRows = [];
    $stockWarehouseRows = [];
    foreach ($siteRows as $site) {
        $siteId = (int) $site['id'];
        $siteSettingsRows[$siteId] = $siteSettingsRepository->getForSite($siteId);
        $stockWarehouseRows[$siteId] = $stockWarehouseRepository->allForSite($siteId);
        $statusMappingRows[$siteId] = $statusMappingRepository->allForSite($siteId);
        $fieldMappingRows[$siteId] = $fieldMappingRepository->allForSite($siteId);
        $productMappingRows[$siteId] = $productMappingRepository->recentForSite($siteId);
    }
    $eventRows = $events->recent(15);
    $jobRows = $jobRepository->recent(15);
    $logRows = $logger->recent(20);
} catch (Throwable $exception) {
    $error = $exception->getMessage();
    $allSettings = [];
    $siteRows = [];
    $siteSettingsRows = [];
    $statusMappingRows = [];
    $fieldMappingRows = [];
    $productMappingRows = [];
    $stockWarehouseRows = [];
    $eventRows = [];
    $jobRows = [];
    $logRows = [];
}

$csrf = $auth->csrfToken();
?><!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>WC ↔ МойСклад</title>
    <style>
        body{font-family:Arial,sans-serif;margin:0;background:#f4f5f7;color:#222}
        header{background:#222;color:#fff;padding:14px 24px;display:flex;justify-content:space-between;align-items:center}
        main{padding:20px;max-width:1280px;margin:0 auto}
        section{background:#fff;border:1px solid #ddd;margin:0 0 18px;padding:18px}
        h1,h2{margin-top:0}
        label{display:block;font-weight:700;margin:10px 0 4px}
        input,textarea,button,select{font:inherit;padding:8px;box-sizing:border-box}
        input,textarea,select{width:100%}
        button{cursor:pointer}
        table{width:100%;border-collapse:collapse;font-size:14px}
        th,td{border-bottom:1px solid #ddd;padding:8px;text-align:left;vertical-align:top}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}
        .flash{background:#e8f7ee;border:1px solid #9ed2ad;padding:10px;margin-bottom:16px}
        .error{background:#fde8e8;border:1px solid #e0a0a0;padding:10px;margin-bottom:16px}
        .muted{color:#666}
        .actions{display:flex;gap:8px;align-items:center}
    </style>
</head>
<body>
<header>
    <strong>WC ↔ МойСклад</strong>
    <form method="post">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="logout">
        <button type="submit">Выйти</button>
    </form>
</header>
<main>
    <?php if ($flash): ?><div class="flash"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>

    <section>
        <h1>Состояние</h1>
        <p>PHP <?= e(PHP_VERSION) ?> · <?= e(date('Y-m-d H:i:s')) ?></p>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="run_worker_once">
            <button type="submit">Обработать одну задачу</button>
        </form>
    </section>

    <section>
        <h2>МойСклад</h2>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="save_moysklad">
            <label>Base URL</label>
            <input name="moysklad_base_url" value="<?= e($allSettings['moysklad_base_url'] ?? 'https://api.moysklad.ru/api/remap/1.2') ?>">
            <label>Токен</label>
            <input name="moysklad_token" type="password" placeholder="<?= e(mask_secret($allSettings['moysklad_token'] ?? '')) ?>">
            <button type="submit">Сохранить</button>
        </form>
        <form method="post" style="margin-top:10px">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="check_moysklad">
            <button type="submit">Проверить подключение к МойСклад</button>
        </form>
        <p class="muted"><?= e($allSettings['moysklad_last_check_at'] ?? '') ?> <?= e($allSettings['moysklad_last_check_message'] ?? '') ?></p>
    </section>

    <section>
        <h2>WooCommerce сайты</h2>
        <table>
            <thead><tr><th>ID</th><th>Ключ</th><th>Название</th><th>URL</th><th>Статус</th><th>Действия</th></tr></thead>
            <tbody>
            <?php foreach ($siteRows as $site): ?>
                <tr>
                    <td><?= e($site['id']) ?></td>
                    <td><?= e($site['site_key']) ?></td>
                    <td><?= e($site['name']) ?></td>
                    <td><?= e($site['url']) ?></td>
                    <td><?= e($site['last_error'] ?: $site['last_success_at']) ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="check_woocommerce">
                            <input type="hidden" name="site_id" value="<?= e($site['id']) ?>">
                            <button type="submit">Проверить</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h3>Добавить сайт</h3>
        <form method="post" class="grid">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="create_site">
            <div><label>Ключ для webhook URL</label><input name="site_key" placeholder="site-1" required></div>
            <div><label>Название</label><input name="name" required></div>
            <div><label>URL</label><input name="url" placeholder="https://example.ru" required></div>
            <div><label>Consumer key</label><input name="consumer_key" required></div>
            <div><label>Consumer secret</label><input name="consumer_secret" required></div>
            <div><label>Webhook secret</label><input name="webhook_secret" required></div>
            <div><label>Комментарий</label><textarea name="admin_note"></textarea></div>
            <div><label>&nbsp;</label><button type="submit">Добавить</button></div>
        </form>
    </section>

    <?php foreach ($siteRows as $site): ?>
        <?php
        $siteId = (int) $site['id'];
        $rules = $siteSettingsRows[$siteId] ?? [];
        $statusText = implode("\n", array_map(
            static fn (array $row): string => $row['wc_status'] . '|' . $row['ms_state_href'] . '|' . $row['ms_state_name'],
            $statusMappingRows[$siteId] ?? []
        ));
        $fieldText = implode("\n", array_map(
            static fn (array $row): string => $row['source_field'] . '|' . $row['target_field'] . '|' . ($row['transform_rule'] ?? 'string') . '|' . ((int) $row['enabled'] === 1 ? '1' : '0'),
            $fieldMappingRows[$siteId] ?? []
        ));
        $warehouseText = implode("\n", array_map(
            static fn (array $row): string => $row['ms_store_href'] . '|' . ($row['ms_store_name'] ?? ''),
            $stockWarehouseRows[$siteId] ?? []
        ));
        ?>
        <section>
            <h2>Настройки: <?= e($site['name']) ?></h2>
            <p class="muted">Webhook URL: https://api.cavaleria.ru/wc-ms/webhook.php?site=<?= e($site['site_key']) ?></p>

            <h3>Подключение сайта</h3>
            <form method="post" class="grid">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="update_site_connection">
                <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                <div><label>Активен</label><input type="checkbox" name="is_active" value="1"<?= checked((int) $site['is_active'] === 1) ?>></div>
                <div><label>Название</label><input name="name" value="<?= e($site['name']) ?>" required></div>
                <div><label>URL</label><input name="url" value="<?= e($site['url']) ?>" required></div>
                <div><label>Consumer key</label><input name="consumer_key" placeholder="<?= e(mask_secret($site['consumer_key'])) ?>"></div>
                <div><label>Consumer secret</label><input name="consumer_secret" type="password" placeholder="<?= e(mask_secret($site['consumer_secret'])) ?>"></div>
                <div><label>Webhook secret</label><input name="webhook_secret" type="password" placeholder="<?= e(mask_secret($site['webhook_secret'])) ?>"></div>
                <div><label>Комментарий</label><textarea name="admin_note"><?= e($site['admin_note']) ?></textarea></div>
                <div><label>&nbsp;</label><button type="submit">Сохранить подключение</button></div>
            </form>

            <h3>Откуда брать данные</h3>
            <form method="post" class="grid">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_site_settings">
                <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                <div>
                    <label>Поле МойСклад для товара</label>
                    <select name="product_match_ms_field">
                        <option value="article"<?= selected((string) $rules['product_match_ms_field'], 'article') ?>>Артикул</option>
                        <option value="code"<?= selected((string) $rules['product_match_ms_field'], 'code') ?>>Код</option>
                        <option value="external_code"<?= selected((string) $rules['product_match_ms_field'], 'external_code') ?>>Внешний код</option>
                        <option value="name"<?= selected((string) $rules['product_match_ms_field'], 'name') ?>>Название</option>
                        <option value="barcode"<?= selected((string) $rules['product_match_ms_field'], 'barcode') ?>>Штрихкод</option>
                        <option value="attribute"<?= selected((string) $rules['product_match_ms_field'], 'attribute') ?>>Доп. поле</option>
                    </select>
                </div>
                <div>
                    <label>Поле WooCommerce для товара</label>
                    <select name="product_match_wc_field">
                        <option value="sku"<?= selected((string) $rules['product_match_wc_field'], 'sku') ?>>SKU</option>
                        <option value="name"<?= selected((string) $rules['product_match_wc_field'], 'name') ?>>Название</option>
                        <option value="slug"<?= selected((string) $rules['product_match_wc_field'], 'slug') ?>>Slug</option>
                        <option value="meta"<?= selected((string) $rules['product_match_wc_field'], 'meta') ?>>Meta field</option>
                    </select>
                </div>
                <div><label>Доп. поле-флажок МойСклад для этого сайта</label><input name="product_filter_attribute_href" value="<?= e($rules['product_filter_attribute_href'] ?? '') ?>" placeholder="https://api.moysklad.ru/api/remap/1.2/entity/product/metadata/attributes/..."></div>
                <div>
                    <label>Значение флажка для отбора</label>
                    <select name="product_filter_flag_value">
                        <option value="true"<?= selected((string) $rules['product_filter_flag_value'], 'true') ?>>Включен</option>
                        <option value="false"<?= selected((string) $rules['product_filter_flag_value'], 'false') ?>>Выключен</option>
                    </select>
                </div>
                <div>
                    <label>Оператор флажка</label>
                    <select name="product_filter_operator">
                        <option value="="<?= selected((string) $rules['product_filter_operator'], '=') ?>>Равно</option>
                        <option value="!="<?= selected((string) $rules['product_filter_operator'], '!=') ?>>Не равно</option>
                    </select>
                </div>
                <div><label>Доп. поле МойСклад для сопоставления</label><input name="product_match_ms_attribute_href" value="<?= e($rules['product_match_ms_attribute_href'] ?? '') ?>" placeholder="только если выбрано поле МойСклад: Доп. поле"></div>
                <div><label>Meta key WooCommerce для сопоставления</label><input name="product_match_wc_meta_key" value="<?= e($rules['product_match_wc_meta_key'] ?? '') ?>" placeholder="только если выбрано поле WooCommerce: Meta field"></div>
                <div><label>Резерв, вычитать из остатка</label><input name="stock_safety_buffer" type="number" min="0" step="1" value="<?= e($rules['stock_safety_buffer'] ?? '0') ?>"></div>
                <div>
                    <label>Цена в заказе</label>
                    <select name="price_source">
                        <option value="woo_line_total"<?= selected((string) $rules['price_source'], 'woo_line_total') ?>>Woo line total после скидок</option>
                        <option value="woo_subtotal"<?= selected((string) $rules['price_source'], 'woo_subtotal') ?>>Woo subtotal до скидок</option>
                    </select>
                </div>
                <div>
                    <label>Контрагент</label>
                    <select name="counterparty_match_mode">
                        <option value="phone"<?= selected((string) $rules['counterparty_match_mode'], 'phone') ?>>Искать по телефону</option>
                    </select>
                </div>
                <div><label>Организация МойСклад href</label><input name="default_organization_href" value="<?= e($rules['default_organization_href'] ?? '') ?>"></div>
                <div><label>Склад МойСклад href</label><input name="default_store_href" value="<?= e($rules['default_store_href'] ?? '') ?>"></div>
                <div>
                    <label>Доставка</label>
                    <select name="delivery_mode">
                        <option value="comment_only"<?= selected((string) $rules['delivery_mode'], 'comment_only') ?>>Только в комментарий</option>
                        <option value="service_position"<?= selected((string) $rules['delivery_mode'], 'service_position') ?>>Отдельной услугой</option>
                    </select>
                </div>
                <div><label>Услуга доставки href</label><input name="delivery_service_href" value="<?= e($rules['delivery_service_href'] ?? '') ?>"></div>
                <div>
                    <label>Скидки</label>
                    <select name="discount_mode">
                        <option value="line_total"<?= selected((string) $rules['discount_mode'], 'line_total') ?>>Учитывать в цене строки</option>
                        <option value="comment_only"<?= selected((string) $rules['discount_mode'], 'comment_only') ?>>Только в комментарий</option>
                    </select>
                </div>
                <input type="hidden" name="order_price_mode" value="line_total">
                <div><label>&nbsp;</label><button type="submit">Сохранить правила</button></div>
            </form>

            <h3>Остатки WooCommerce</h3>
            <form method="post">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_stock_warehouses">
                <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                <label>Склады МойСклад для передачи остатков, формат: store_href|название</label>
                <textarea name="stock_warehouses" rows="4" placeholder="https://api.moysklad.ru/api/remap/1.2/entity/store/...|Основной склад"><?= e($warehouseText) ?></textarea>
                <button type="submit">Сохранить склады</button>
            </form>
            <div class="actions" style="margin-top:10px">
                <form method="post">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="enqueue_product_sync">
                    <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                    <button type="submit">Сопоставить товары</button>
                </form>
                <form method="post">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="enqueue_stock_sync">
                    <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                    <button type="submit">Передать остатки</button>
                </form>
            </div>

            <h3>Сопоставления статусов</h3>
            <form method="post">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_status_mappings">
                <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                <label>Формат: wc_status|ms_state_href|название</label>
                <textarea name="status_mappings" rows="5" placeholder="processing|https://api.moysklad.ru/api/remap/1.2/entity/customerorder/metadata/states/...|В обработке"><?= e($statusText) ?></textarea>
                <button type="submit">Сохранить статусы</button>
            </form>

            <h3>Сопоставления полей заказа</h3>
            <form method="post">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_field_mappings">
                <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                <label>Формат: woo.path|ms_attribute_href|transform|enabled</label>
                <textarea name="field_mappings" rows="5" placeholder="billing.email|https://api.moysklad.ru/api/remap/1.2/entity/customerorder/metadata/attributes/...|string|1"><?= e($fieldText) ?></textarea>
                <button type="submit">Сохранить поля</button>
            </form>

            <h3>Ручные сопоставления товаров</h3>
            <table>
                <thead><tr><th>Woo product</th><th>Variation</th><th>SKU</th><th>МойСклад</th><th>Тип</th><th>Статус</th></tr></thead>
                <tbody>
                <?php foreach (($productMappingRows[$siteId] ?? []) as $mapping): ?>
                    <tr>
                        <td><?= e($mapping['wc_product_id']) ?> <?= e($mapping['wc_name']) ?></td>
                        <td><?= e($mapping['wc_variation_id']) ?></td>
                        <td><?= e($mapping['wc_sku']) ?></td>
                        <td><?= e($mapping['ms_name'] ?: $mapping['ms_assortment_href']) ?></td>
                        <td><?= e($mapping['ms_assortment_type']) ?></td>
                        <td><?= e($mapping['match_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post" class="grid">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="create_product_mapping">
                <input type="hidden" name="site_id" value="<?= e($siteId) ?>">
                <div><label>Woo product_id</label><input name="wc_product_id" required></div>
                <div><label>Woo variation_id</label><input name="wc_variation_id" placeholder="пусто для simple"></div>
                <div><label>Woo название</label><input name="wc_name"></div>
                <div><label>Woo SKU</label><input name="wc_sku"></div>
                <div><label>МойСклад название</label><input name="ms_name"></div>
                <div><label>МойСклад артикул</label><input name="ms_article"></div>
                <div><label>МойСклад код</label><input name="ms_code"></div>
                <div><label>МойСклад внешний код</label><input name="ms_external_code"></div>
                <div><label>МойСклад href товара/модификации</label><input name="ms_assortment_href" required></div>
                <div>
                    <label>Тип МойСклад</label>
                    <select name="ms_assortment_type">
                        <option value="product">Товар</option>
                        <option value="variant">Модификация</option>
                        <option value="service">Услуга</option>
                    </select>
                </div>
                <div><label>&nbsp;</label><button type="submit">Добавить сопоставление</button></div>
            </form>
        </section>
    <?php endforeach; ?>

    <section>
        <h2>Последние webhook события</h2>
        <table>
            <thead><tr><th>ID</th><th>Сайт</th><th>Topic</th><th>Order</th><th>Статус</th><th>Ошибка</th><th>Дата</th></tr></thead>
            <tbody>
            <?php foreach ($eventRows as $row): ?>
                <tr><td><?= e($row['id']) ?></td><td><?= e($row['site_id']) ?></td><td><?= e($row['topic']) ?></td><td><?= e($row['wc_order_id']) ?></td><td><?= e($row['status']) ?></td><td><?= e($row['error_message']) ?></td><td><?= e($row['created_at']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section>
        <h2>Очередь</h2>
        <table>
            <thead><tr><th>ID</th><th>Тип</th><th>Статус</th><th>Попытки</th><th>Доступна</th><th>Ошибка</th></tr></thead>
            <tbody>
            <?php foreach ($jobRows as $row): ?>
                <tr><td><?= e($row['id']) ?></td><td><?= e($row['type']) ?></td><td><?= e($row['status']) ?></td><td><?= e($row['attempts']) ?>/<?= e($row['max_attempts']) ?></td><td><?= e($row['available_at']) ?></td><td><?= e($row['last_error']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section>
        <h2>Логи</h2>
        <table>
            <thead><tr><th>Дата</th><th>Сайт</th><th>Направление</th><th>Сущность</th><th>Операция</th><th>Статус</th><th>Сообщение</th></tr></thead>
            <tbody>
            <?php foreach ($logRows as $row): ?>
                <tr><td><?= e($row['created_at']) ?></td><td><?= e($row['site_id']) ?></td><td><?= e($row['direction']) ?></td><td><?= e($row['entity_type']) ?></td><td><?= e($row['operation']) ?></td><td><?= e($row['status']) ?></td><td><?= e($row['message']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</main>
</body>
</html>
