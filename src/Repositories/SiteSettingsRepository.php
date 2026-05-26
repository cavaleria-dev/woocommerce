<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class SiteSettingsRepository
{
    /** @var array<string, string> */
    private array $defaults = [
        'product_match_ms_field' => 'article',
        'product_match_wc_field' => 'sku',
        'product_filter_attribute_href' => '',
        'product_filter_operator' => '=',
        'product_filter_flag_value' => 'true',
        'product_match_ms_attribute_href' => '',
        'product_match_wc_meta_key' => '',
        'stock_safety_buffer' => '0',
        'price_source' => 'woo_line_total',
        'order_price_mode' => 'line_total',
        'counterparty_match_mode' => 'phone',
        'default_organization_href' => '',
        'default_store_href' => '',
        'delivery_mode' => 'comment_only',
        'delivery_service_href' => '',
        'discount_mode' => 'line_total',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, mixed> */
    public function getForSite(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM site_settings WHERE site_id = :site_id LIMIT 1');
        $stmt->execute(['site_id' => $siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return array_merge($this->defaults, $row ?: ['site_id' => $siteId]);
    }

    /** @param array<string, mixed> $data */
    public function save(int $siteId, array $data): void
    {
        $values = $this->sanitize($data);
        $now = date('Y-m-d H:i:s');
        $exists = $this->exists($siteId);

        if ($exists) {
            $stmt = $this->pdo->prepare(
                'UPDATE site_settings SET
                product_match_ms_field = :product_match_ms_field,
                product_match_wc_field = :product_match_wc_field,
                product_filter_attribute_href = :product_filter_attribute_href,
                product_filter_operator = :product_filter_operator,
                product_filter_flag_value = :product_filter_flag_value,
                product_match_ms_attribute_href = :product_match_ms_attribute_href,
                product_match_wc_meta_key = :product_match_wc_meta_key,
                stock_safety_buffer = :stock_safety_buffer,
                price_source = :price_source,
                order_price_mode = :order_price_mode,
                counterparty_match_mode = :counterparty_match_mode,
                default_organization_href = :default_organization_href,
                default_store_href = :default_store_href,
                delivery_mode = :delivery_mode,
                delivery_service_href = :delivery_service_href,
                discount_mode = :discount_mode,
                updated_at = :updated_at
                WHERE site_id = :site_id'
            );
            $stmt->execute(array_merge($values, ['site_id' => $siteId, 'updated_at' => $now]));
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO site_settings
            (site_id, product_match_ms_field, product_match_wc_field, product_filter_attribute_href, product_filter_operator, product_filter_flag_value,
             product_match_ms_attribute_href, product_match_wc_meta_key, stock_safety_buffer, price_source, order_price_mode, counterparty_match_mode,
             default_organization_href, default_store_href, delivery_mode, delivery_service_href, discount_mode, created_at, updated_at)
            VALUES
            (:site_id, :product_match_ms_field, :product_match_wc_field, :product_filter_attribute_href, :product_filter_operator, :product_filter_flag_value,
             :product_match_ms_attribute_href, :product_match_wc_meta_key, :stock_safety_buffer, :price_source, :order_price_mode, :counterparty_match_mode,
             :default_organization_href, :default_store_href, :delivery_mode, :delivery_service_href, :discount_mode, :created_at, :updated_at)'
        );
        $stmt->execute(array_merge($values, ['site_id' => $siteId, 'created_at' => $now, 'updated_at' => $now]));
    }

    private function exists(int $siteId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM site_settings WHERE site_id = :site_id LIMIT 1');
        $stmt->execute(['site_id' => $siteId]);

        return $stmt->fetchColumn() !== false;
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function sanitize(array $data): array
    {
        $values = [];
        foreach ($this->defaults as $key => $default) {
            $values[$key] = trim((string) ($data[$key] ?? $default));
        }

        $allowedMsFields = ['name', 'article', 'code', 'external_code', 'barcode', 'attribute'];
        $allowedWcFields = ['sku', 'name', 'slug', 'meta'];
        $allowedFilterOperators = ['=', '!='];
        $allowedPriceSources = ['woo_line_total', 'woo_subtotal'];
        $allowedDeliveryModes = ['comment_only', 'service_position'];
        $allowedDiscountModes = ['line_total', 'comment_only'];

        $values['product_match_ms_field'] = in_array($values['product_match_ms_field'], $allowedMsFields, true) ? $values['product_match_ms_field'] : 'article';
        $values['product_match_wc_field'] = in_array($values['product_match_wc_field'], $allowedWcFields, true) ? $values['product_match_wc_field'] : 'sku';
        $values['product_filter_operator'] = in_array($values['product_filter_operator'], $allowedFilterOperators, true) ? $values['product_filter_operator'] : '=';
        $values['product_filter_flag_value'] = in_array(mb_strtolower($values['product_filter_flag_value']), ['1', 'true', 'yes', 'on', 'да'], true) ? 'true' : 'false';
        $values['stock_safety_buffer'] = (string) max(0, (int) $values['stock_safety_buffer']);
        $values['price_source'] = in_array($values['price_source'], $allowedPriceSources, true) ? $values['price_source'] : 'woo_line_total';
        $values['order_price_mode'] = 'line_total';
        $values['counterparty_match_mode'] = 'phone';
        $values['delivery_mode'] = in_array($values['delivery_mode'], $allowedDeliveryModes, true) ? $values['delivery_mode'] : 'comment_only';
        $values['discount_mode'] = in_array($values['discount_mode'], $allowedDiscountModes, true) ? $values['discount_mode'] : 'line_total';

        return $values;
    }
}
