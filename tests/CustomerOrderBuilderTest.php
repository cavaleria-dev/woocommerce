<?php

declare(strict_types=1);

namespace WcMs\Tests;

use WcMs\Services\CustomerOrderBuilder;

final class CustomerOrderBuilderTest extends TestCase
{
    public function testBuildsCustomerOrderPayloadFromMappingsStatusFieldsAndPriceSource(): void
    {
        $builder = new CustomerOrderBuilder();
        $order = [
            'id' => 123,
            'number' => 'WC-123',
            'status' => 'processing',
            'customer_note' => 'Позвонить заранее',
            'billing' => ['email' => 'client@example.ru'],
            'line_items' => [
                ['product_id' => 50, 'variation_id' => 0, 'name' => 'Boots', 'quantity' => 2, 'total' => '3000.00', 'subtotal' => '3600.00'],
            ],
            'shipping_lines' => [
                ['method_title' => 'СДЭК', 'total' => '500.00'],
            ],
        ];
        $siteSettings = [
            'price_source' => 'woo_line_total',
            'default_organization_href' => 'https://organization/1',
            'default_store_href' => 'https://store/1',
            'delivery_mode' => 'service_position',
            'delivery_service_href' => 'https://service/delivery',
        ];
        $agent = ['meta' => ['href' => 'https://agent/1', 'type' => 'counterparty']];
        $productMappings = [
            ['wc_product_id' => 50, 'wc_variation_id' => null, 'ms_assortment_href' => 'https://product/1', 'ms_assortment_type' => 'product'],
        ];
        $statusHref = 'https://state/processing';
        $fieldMappings = [
            ['source_field' => 'billing.email', 'target_field' => 'https://attr/email', 'transform_rule' => 'string'],
            ['source_field' => 'customer_note', 'target_field' => 'https://attr/comment', 'transform_rule' => 'string'],
        ];

        $payload = $builder->build($order, $siteSettings, $agent, $productMappings, $statusHref, $fieldMappings);

        $this->assertSame('WC #WC-123', $payload['name']);
        $this->assertSame('https://organization/1', $payload['organization']['meta']['href']);
        $this->assertSame('https://agent/1', $payload['agent']['meta']['href']);
        $this->assertSame('https://state/processing', $payload['state']['meta']['href']);
        $this->assertSame(150000, $payload['positions'][0]['price']);
        $this->assertSame(50000, $payload['positions'][1]['price']);
        $this->assertSame('https://service/delivery', $payload['positions'][1]['assortment']['meta']['href']);
        $this->assertSame('client@example.ru', $payload['attributes'][0]['value']);
        $this->assertSame('Позвонить заранее', $payload['attributes'][1]['value']);
    }
}
