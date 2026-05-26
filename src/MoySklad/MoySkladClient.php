<?php

declare(strict_types=1);

namespace WcMs\MoySklad;

use WcMs\Support\PhoneNormalizer;

final class MoySkladClient implements MoySkladGateway, MoySkladCatalogGateway
{
    public function __construct(private string $baseUrl, private string $token, private int $timeoutSeconds = 20)
    {
        $this->baseUrl = rtrim($this->baseUrl, '/');
    }

    /** @return array{ok: bool, status?: int, message: string, body?: string} */
    public function check(): array
    {
        if ($this->token === '') {
            return ['ok' => false, 'message' => 'Не указан токен МойСклад'];
        }

        return $this->request('GET', '/entity/organization?limit=1');
    }

    /** @return list<array<string, mixed>> */
    public function findCounterpartiesByPhone(string $phone): array
    {
        $phone = PhoneNormalizer::normalize($phone);
        if ($phone === '') {
            return [];
        }

        $result = $this->requestJson('GET', '/entity/counterparty?limit=100&search=' . rawurlencode($phone));
        if (!$result['ok']) {
            throw new \RuntimeException($result['message']);
        }

        return $result['json']['rows'] ?? [];
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function createCounterparty(array $payload): array
    {
        $result = $this->requestJson('POST', '/entity/counterparty', $payload);
        if (!$result['ok']) {
            throw new \RuntimeException($result['message']);
        }

        return $result['json'];
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function createCustomerOrder(array $payload): array
    {
        $result = $this->requestJson('POST', '/entity/customerorder', $payload);
        if (!$result['ok']) {
            throw new \RuntimeException($result['message']);
        }

        return $result['json'];
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function updateCustomerOrder(string $href, array $payload): array
    {
        $path = str_starts_with($href, $this->baseUrl) ? substr($href, strlen($this->baseUrl)) : $href;
        $result = $this->requestJson('PUT', $path, $payload);
        if (!$result['ok']) {
            throw new \RuntimeException($result['message']);
        }

        return $result['json'];
    }

    /** @param array<string, string> $filter @return list<array<string, mixed>> */
    public function listAssortmentsByProductFilter(array $filter): array
    {
        return $this->stockReportRows([
            $filter['term'] ?? '',
            'stockMode=all',
            'quantityMode=all',
        ]);
    }

    /** @param array<string, string> $filter @param list<string> $storeHrefs @return list<array<string, mixed>> */
    public function listStockByProductFilterAndStores(array $filter, array $storeHrefs): array
    {
        $terms = [$filter['term'] ?? ''];
        foreach ($storeHrefs as $storeHref) {
            $storeHref = trim($storeHref);
            if ($storeHref !== '') {
                $terms[] = 'store=' . $storeHref;
            }
        }
        $terms[] = 'stockMode=all';
        $terms[] = 'quantityMode=all';

        return $this->stockReportRows($terms);
    }

    /** @param list<string> $filterTerms @return list<array<string, mixed>> */
    private function stockReportRows(array $filterTerms): array
    {
        $rows = [];
        $limit = 1000;
        $offset = 0;
        $filterTerms = array_values(array_filter($filterTerms, static fn (string $term): bool => trim($term) !== ''));

        do {
            $query = http_build_query([
                'limit' => $limit,
                'offset' => $offset,
                'groupBy' => 'variant',
                'filter' => implode(';', $filterTerms),
            ]);
            $result = $this->requestJson('GET', '/report/stock/all?' . $query);
            if (!$result['ok']) {
                throw new \RuntimeException($result['message']);
            }

            $pageRows = $result['json']['rows'] ?? [];
            if (!is_array($pageRows)) {
                $pageRows = [];
            }
            foreach ($pageRows as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $count = count($pageRows);
            $offset += $limit;
        } while ($count === $limit);

        return $rows;
    }

    /** @return array{ok: bool, status?: int, message: string, body?: string} */
    private function request(string $method, string $path): array
    {
        $curl = curl_init($this->baseUrl . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->token,
                'Accept: application/json;charset=utf-8',
                'Content-Type: application/json;charset=utf-8',
            ],
        ]);

        $body = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if ($body === false) {
            return ['ok' => false, 'status' => $status, 'message' => 'Ошибка HTTP МойСклад: ' . $error];
        }

        if ($status >= 200 && $status < 300) {
            return ['ok' => true, 'status' => $status, 'message' => 'Подключение к МойСклад успешно', 'body' => (string) $body];
        }

        return ['ok' => false, 'status' => $status, 'message' => 'МойСклад вернул HTTP ' . $status, 'body' => (string) $body];
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{ok: bool, status: int, message: string, json: array<string, mixed>, body: string}
     */
    private function requestJson(string $method, string $path, ?array $payload = null): array
    {
        $url = str_starts_with($path, 'http') ? $path : $this->baseUrl . $path;
        $curl = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Accept: application/json;charset=utf-8',
            'Content-Type: application/json;charset=utf-8',
        ];
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($payload !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $body = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if ($body === false) {
            return ['ok' => false, 'status' => $status, 'message' => 'Ошибка HTTP МойСклад: ' . $error, 'json' => [], 'body' => ''];
        }

        $json = json_decode((string) $body, true);
        $json = is_array($json) ? $json : [];
        if ($status >= 200 && $status < 300) {
            return ['ok' => true, 'status' => $status, 'message' => 'OK', 'json' => $json, 'body' => (string) $body];
        }

        $message = $json['errors'][0]['error'] ?? ('МойСклад вернул HTTP ' . $status);

        return ['ok' => false, 'status' => $status, 'message' => (string) $message, 'json' => $json, 'body' => (string) $body];
    }
}
