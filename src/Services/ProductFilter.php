<?php

declare(strict_types=1);

namespace WcMs\Services;

final class ProductFilter
{
    private function __construct(private string $attributeHref, private string $operator, private bool $flagValue)
    {
    }

    /** @param array<string, mixed> $settings */
    public static function fromSiteSettings(array $settings): self
    {
        $attributeHref = trim((string) ($settings['product_filter_attribute_href'] ?? ''));
        if ($attributeHref === '') {
            throw new \RuntimeException('Укажите доп. поле МойСклад для отбора товаров');
        }

        $operator = trim((string) ($settings['product_filter_operator'] ?? '='));
        if (!in_array($operator, ['=', '!='], true)) {
            throw new \RuntimeException('Некорректный оператор фильтра товаров МойСклад');
        }

        $value = $settings['product_filter_flag_value'] ?? $settings['product_filter_value'] ?? 'true';

        return new self($attributeHref, $operator, self::toBool($value));
    }

    public function toFilterTerm(): string
    {
        return $this->attributeHref . $this->operator . ($this->flagValue ? 'true' : 'false');
    }

    /** @return array<string, string> */
    public function toGatewayFilter(): array
    {
        return ['term' => $this->toFilterTerm()];
    }

    private static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = mb_strtolower(trim((string) $value));

        return in_array($value, ['1', 'true', 'yes', 'on', 'да'], true);
    }
}
