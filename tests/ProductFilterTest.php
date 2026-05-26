<?php

declare(strict_types=1);

namespace WcMs\Tests;

use WcMs\Services\ProductFilter;

final class ProductFilterTest extends TestCase
{
    public function testRequiresAttributeHrefAndValue(): void
    {
        try {
            ProductFilter::fromSiteSettings([
                'product_filter_attribute_href' => '',
                'product_filter_flag_value' => 'true',
            ]);
        } catch (\RuntimeException $exception) {
            $this->assertSame('Укажите доп. поле МойСклад для отбора товаров', $exception->getMessage());
            return;
        }

        throw new \RuntimeException('Expected ProductFilter to reject empty attribute href');
    }

    public function testBuildsMoySkladFilterTerm(): void
    {
        $filter = ProductFilter::fromSiteSettings([
            'product_filter_attribute_href' => 'https://api.moysklad.ru/api/remap/1.2/entity/product/metadata/attributes/site',
            'product_filter_operator' => '=',
            'product_filter_flag_value' => 'true',
        ]);

        $this->assertSame(
            'https://api.moysklad.ru/api/remap/1.2/entity/product/metadata/attributes/site=true',
            $filter->toFilterTerm()
        );
    }

    public function testRejectsUnsafeOperator(): void
    {
        try {
            ProductFilter::fromSiteSettings([
                'product_filter_attribute_href' => 'https://attr',
                'product_filter_operator' => ' OR ',
                'product_filter_flag_value' => 'true',
            ]);
        } catch (\RuntimeException $exception) {
            $this->assertSame('Некорректный оператор фильтра товаров МойСклад', $exception->getMessage());
            return;
        }

        throw new \RuntimeException('Expected ProductFilter to reject unsafe operator');
    }

    public function testBuildsFalseFlagFilter(): void
    {
        $filter = ProductFilter::fromSiteSettings([
            'product_filter_attribute_href' => 'https://attr',
            'product_filter_operator' => '=',
            'product_filter_flag_value' => '0',
        ]);

        $this->assertSame('https://attr=false', $filter->toFilterTerm());
    }
}
