<?php

declare(strict_types=1);

namespace WcMs\Woo;

use WcMs\Http\ApiRequestHeaders;

final class WooClient implements WooCatalogGateway
{
    public function __construct(
        private string $baseUrl,
        private string $consumerKey,
        private string $consumerSecret,
        private int $timeoutSeconds = 20
    ) {
        $this->baseUrl = rtrim($this->baseUrl, '/');
    }

    /** @param array<string, mixed> $site */
    public static function fromSite(array $site, int $timeoutSeconds = 20): self
    {
        return new self((string) $site['url'], (string) $site['consumer_key'], (string) $site['consumer_secret'], $timeoutSeconds);
    }

    /** @return array{ok: bool, status?: int, message: string, body?: string} */
    public function check(): array
    {
        if ($this->consumerKey === '' || $this->consumerSecret === '') {
            return ['ok' => false, 'message' => 'Не указаны ключи WooCommerce'];
        }

        return $this->request('GET', '/wp-json/wc/v3/system_status');
    }

    /** @return array<string, mixed> */
    public function getOrder(int $orderId): array
    {
        return $this->requestJson('GET', '/wp-json/wc/v3/orders/' . $orderId);
    }

    /** @return list<array<string, mixed>> */
    public function listCatalogItems(): array
    {
        $items = [];
        foreach ($this->collection('/wp-json/wc/v3/products') as $product) {
            $productId = (int) ($product['id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }

            $items[] = [
                'product_id' => $productId,
                'variation_id' => null,
                'name' => (string) ($product['name'] ?? ''),
                'sku' => (string) ($product['sku'] ?? ''),
                'slug' => (string) ($product['slug'] ?? ''),
                'meta_data' => is_array($product['meta_data'] ?? null) ? $product['meta_data'] : [],
            ];

            if (($product['type'] ?? '') !== 'variable') {
                continue;
            }

            foreach ($this->collection('/wp-json/wc/v3/products/' . $productId . '/variations') as $variation) {
                $variationId = (int) ($variation['id'] ?? 0);
                if ($variationId <= 0) {
                    continue;
                }

                $items[] = [
                    'product_id' => $productId,
                    'variation_id' => $variationId,
                    'name' => (string) ($variation['name'] ?? $product['name'] ?? ''),
                    'sku' => (string) ($variation['sku'] ?? ''),
                    'slug' => (string) ($variation['slug'] ?? ''),
                    'meta_data' => is_array($variation['meta_data'] ?? null) ? $variation['meta_data'] : [],
                ];
            }
        }

        return $items;
    }

    /** @return array<string, mixed> */
    public function updateStock(int $productId, ?int $variationId, int $quantity): array
    {
        $path = $variationId !== null && $variationId > 0
            ? '/wp-json/wc/v3/products/' . $productId . '/variations/' . $variationId
            : '/wp-json/wc/v3/products/' . $productId;

        return $this->requestJson('PUT', $path, [
            'manage_stock' => true,
            'stock_quantity' => $quantity,
            'stock_status' => $quantity > 0 ? 'instock' : 'outofstock',
        ]);
    }

    /** @return array{ok: bool, status?: int, message: string, body?: string} */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $separator = str_contains($path, '?') ? '&' : '?';
        $url = $this->baseUrl . $path . $separator . http_build_query([
            'consumer_key' => $this->consumerKey,
            'consumer_secret' => $this->consumerSecret,
        ]);

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => ApiRequestHeaders::wooCommerce($payload !== null),
        ]);
        if ($payload !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $body = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if ($body === false) {
            return ['ok' => false, 'status' => $status, 'message' => 'Ошибка HTTP WooCommerce: ' . $error];
        }

        if ($status >= 200 && $status < 300) {
            return ['ok' => true, 'status' => $status, 'message' => 'Подключение WooCommerce успешно', 'body' => (string) $body];
        }

        return ['ok' => false, 'status' => $status, 'message' => 'WooCommerce вернул HTTP ' . $status, 'body' => (string) $body];
    }

    /** @param array<string, mixed>|null $payload @return array<string, mixed> */
    private function requestJson(string $method, string $path, ?array $payload = null): array
    {
        $result = $this->request($method, $path, $payload);
        if (!$result['ok']) {
            throw new \RuntimeException($result['message']);
        }

        $json = json_decode((string) ($result['body'] ?? ''), true);
        if (!is_array($json)) {
            throw new \RuntimeException('WooCommerce вернул некорректный JSON');
        }

        return $json;
    }

    /** @return list<array<string, mixed>> */
    private function collection(string $path): array
    {
        $rows = [];
        $page = 1;
        $perPage = 100;

        do {
            $separator = str_contains($path, '?') ? '&' : '?';
            $pageRows = $this->requestJson('GET', $path . $separator . http_build_query(['per_page' => $perPage, 'page' => $page]));
            foreach ($pageRows as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $count = count($pageRows);
            $page++;
        } while ($count === $perPage);

        return $rows;
    }
}
