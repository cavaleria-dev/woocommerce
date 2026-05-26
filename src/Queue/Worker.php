<?php

declare(strict_types=1);

namespace WcMs\Queue;

use PDO;
use WcMs\Logging\SyncLogger;
use WcMs\MoySklad\MoySkladClient;
use WcMs\Repositories\ProductMappingRepository;
use WcMs\Repositories\SettingsRepository;
use WcMs\Repositories\SiteSettingsRepository;
use WcMs\Repositories\SiteStockWarehouseRepository;
use WcMs\Repositories\StockSyncLogRepository;
use WcMs\Repositories\WooCommerceSiteRepository;
use WcMs\Services\OrderSyncProcessor;
use WcMs\Services\ProductMatcher;
use WcMs\Services\StockSyncProcessor;
use WcMs\Woo\WooClient;

final class Worker
{
    public function __construct(private JobRepository $jobs, private SyncLogger $logger, private PDO $pdo)
    {
    }

    /** @return array{ok: bool, message: string} */
    public function runOnce(): array
    {
        $job = $this->jobs->claimNext();
        if ($job === null) {
            return ['ok' => true, 'message' => 'Нет задач в очереди'];
        }

        try {
            $this->process($job);
            $this->jobs->markSucceeded((int) $job['id']);

            return ['ok' => true, 'message' => 'Задача #' . $job['id'] . ' обработана'];
        } catch (\Throwable $exception) {
            $delay = min(300, max(0, (int) $job['attempts']) * 60);
            $this->jobs->markFailed((int) $job['id'], $exception->getMessage(), $delay);

            return ['ok' => false, 'message' => 'Ошибка задачи #' . $job['id'] . ': ' . $exception->getMessage()];
        }
    }

    /** @param array<string, mixed> $job */
    private function process(array $job): void
    {
        $payload = json_decode((string) $job['payload'], true);
        if (!is_array($payload)) {
            throw new \RuntimeException('Некорректный payload задачи');
        }

        if ($job['type'] === 'process_woo_order_webhook') {
            $eventId = (int) ($payload['event_id'] ?? 0);
            if ($eventId <= 0) {
                throw new \RuntimeException('В задаче не указан event_id');
            }
            (new OrderSyncProcessor($this->pdo, $this->logger))->processWebhookEvent($eventId);
            return;
        }

        if ($job['type'] === 'sync_products') {
            $siteId = (int) ($payload['site_id'] ?? 0);
            if ($siteId <= 0) {
                throw new \RuntimeException('В задаче не указан site_id');
            }
            $summary = $this->productMatcher($siteId)->sync($siteId, (new SiteSettingsRepository($this->pdo))->getForSite($siteId));
            $this->logger->log($siteId, 'out', 'product_mapping', (string) $siteId, 'sync_products', 'success', 'Сопоставление товаров завершено', null, $summary);
            return;
        }

        if ($job['type'] === 'sync_stocks') {
            $siteId = (int) ($payload['site_id'] ?? 0);
            if ($siteId <= 0) {
                throw new \RuntimeException('В задаче не указан site_id');
            }
            $summary = $this->stockSyncProcessor($siteId)->sync($siteId, (new SiteSettingsRepository($this->pdo))->getForSite($siteId));
            $this->logger->log($siteId, 'out', 'stock', (string) $siteId, 'sync_stocks', 'success', 'Передача остатков завершена', null, $summary);
            return;
        }

        throw new \RuntimeException('Неизвестный тип задачи: ' . $job['type']);
    }

    private function productMatcher(int $siteId): ProductMatcher
    {
        return new ProductMatcher(
            new ProductMappingRepository($this->pdo),
            $this->moySkladClient(),
            $this->wooClient($siteId)
        );
    }

    private function stockSyncProcessor(int $siteId): StockSyncProcessor
    {
        return new StockSyncProcessor(
            new ProductMappingRepository($this->pdo),
            new SiteStockWarehouseRepository($this->pdo),
            new StockSyncLogRepository($this->pdo),
            $this->moySkladClient(),
            $this->wooClient($siteId)
        );
    }

    private function moySkladClient(): MoySkladClient
    {
        $settings = new SettingsRepository($this->pdo);

        return new MoySkladClient(
            $settings->get('moysklad_base_url', 'https://api.moysklad.ru/api/remap/1.2'),
            $settings->get('moysklad_token', '')
        );
    }

    private function wooClient(int $siteId): WooClient
    {
        $site = (new WooCommerceSiteRepository($this->pdo))->findById($siteId);
        if ($site === null) {
            throw new \RuntimeException('Сайт WooCommerce не найден: ' . $siteId);
        }

        return WooClient::fromSite($site);
    }
}
