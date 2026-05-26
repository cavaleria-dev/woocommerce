<?php

declare(strict_types=1);

namespace WcMs\MoySklad;

interface MoySkladCatalogGateway
{
    /** @param array<string, string> $filter @return list<array<string, mixed>> */
    public function listAssortmentsByProductFilter(array $filter): array;

    /** @param array<string, string> $filter @param list<string> $storeHrefs @return list<array<string, mixed>> */
    public function listStockByProductFilterAndStores(array $filter, array $storeHrefs): array;
}
