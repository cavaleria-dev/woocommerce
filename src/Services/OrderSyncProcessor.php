<?php

declare(strict_types=1);

namespace WcMs\Services;

use PDO;
use WcMs\Logging\SyncLogger;
use WcMs\MoySklad\MoySkladGateway;
use WcMs\MoySklad\MoySkladClient;
use WcMs\Repositories\FieldMappingRepository;
use WcMs\Repositories\OrderLinkRepository;
use WcMs\Repositories\ProductMappingRepository;
use WcMs\Repositories\SettingsRepository;
use WcMs\Repositories\SiteSettingsRepository;
use WcMs\Repositories\StatusMappingRepository;
use WcMs\Repositories\WebhookEventRepository;
use WcMs\Repositories\WooCommerceSiteRepository;
use WcMs\Woo\WooClient;

final class OrderSyncProcessor
{
    public function __construct(private PDO $pdo, private SyncLogger $logger, private int $timeoutSeconds = 20, private ?MoySkladGateway $moySkladOverride = null)
    {
    }

    public function processWebhookEvent(int $eventId): void
    {
        $events = new WebhookEventRepository($this->pdo);
        $sites = new WooCommerceSiteRepository($this->pdo);
        $globalSettings = new SettingsRepository($this->pdo);
        $siteSettingsRepository = new SiteSettingsRepository($this->pdo);
        $statusMappings = new StatusMappingRepository($this->pdo);
        $fieldMappings = new FieldMappingRepository($this->pdo);
        $productMappings = new ProductMappingRepository($this->pdo);
        $orderLinks = new OrderLinkRepository($this->pdo);

        $event = $events->findById($eventId);
        if ($event === null) {
            throw new \RuntimeException('Webhook event не найден: ' . $eventId);
        }
        $site = $sites->findById((int) $event['site_id']);
        if ($site === null) {
            throw new \RuntimeException('Сайт WooCommerce не найден для event #' . $eventId);
        }

        $order = json_decode((string) $event['payload'], true);
        if (!is_array($order) || empty($order['line_items'])) {
            $orderId = (int) ($event['wc_order_id'] ?? 0);
            if ($orderId <= 0) {
                throw new \RuntimeException('Webhook не содержит полный заказ или wc_order_id');
            }
            $order = WooClient::fromSite($site, $this->timeoutSeconds)->getOrder($orderId);
        }

        $siteId = (int) $site['id'];
        $moySklad = $this->moySkladOverride ?? new MoySkladClient(
            $globalSettings->get('moysklad_base_url', 'https://api.moysklad.ru/api/remap/1.2'),
            $globalSettings->get('moysklad_token', ''),
            $this->timeoutSeconds
        );

        $agent = (new CounterpartyResolver($moySklad))->resolve($order);
        $siteSettings = $siteSettingsRepository->getForSite($siteId);
        $statusHref = $statusMappings->findStateHref($siteId, (string) ($order['status'] ?? ''));
        $payload = (new CustomerOrderBuilder())->build(
            $order,
            $siteSettings,
            $agent,
            $productMappings->allMatchedForSite($siteId),
            $statusHref,
            $fieldMappings->enabledForSite($siteId)
        );

        $existing = $orderLinks->find($siteId, (int) $order['id']);
        $msOrder = !empty($existing['ms_customer_order_href'])
            ? $moySklad->updateCustomerOrder((string) $existing['ms_customer_order_href'], $payload)
            : $moySklad->createCustomerOrder($payload);

        $orderLinks->saveSynced($siteId, $order, $msOrder);
        $events->markProcessed($eventId);
        $this->logger->log(
            $siteId,
            'in',
            'woo_order',
            (string) $order['id'],
            !empty($existing['ms_customer_order_href']) ? 'update_customer_order' : 'create_customer_order',
            'success',
            'Заказ WooCommerce синхронизирован с МойСклад',
            $payload,
            $msOrder
        );
    }
}
