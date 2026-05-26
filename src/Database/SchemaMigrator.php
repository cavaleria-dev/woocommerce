<?php

declare(strict_types=1);

namespace WcMs\Database;

use PDO;

final class SchemaMigrator
{
    public function __construct(private PDO $pdo)
    {
    }

    public function migrate(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return;
        }

        $this->addColumnIfMissing('product_mappings', 'ms_assortment_href', 'VARCHAR(500) NULL AFTER ms_external_code');
        $this->addColumnIfMissing('product_mappings', 'ms_assortment_type', "VARCHAR(40) NULL AFTER ms_assortment_href");
        $this->addColumnIfMissing('order_links', 'ms_customer_order_href', 'VARCHAR(500) NULL AFTER ms_customer_order_id');
        $this->addColumnIfMissing('site_settings', 'product_filter_attribute_href', 'VARCHAR(500) NULL AFTER product_match_wc_field');
        $this->addColumnIfMissing('site_settings', 'product_filter_operator', "VARCHAR(10) NOT NULL DEFAULT '=' AFTER product_filter_attribute_href");
        $this->addColumnIfMissing('site_settings', 'product_filter_flag_value', "VARCHAR(10) NOT NULL DEFAULT 'true' AFTER product_filter_operator");
        $this->addColumnIfMissing('site_settings', 'product_match_ms_attribute_href', 'VARCHAR(500) NULL AFTER product_filter_flag_value');
        $this->addColumnIfMissing('site_settings', 'product_match_wc_meta_key', 'VARCHAR(190) NULL AFTER product_match_ms_attribute_href');
        $this->addColumnIfMissing('site_settings', 'stock_safety_buffer', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER product_match_wc_meta_key');
        $this->createStockWarehouseTable();
    }

    private function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
        );
        $stmt->execute(['table_name' => $table, 'column_name' => $column]);
        if ((int) $stmt->fetchColumn() > 0) {
            return;
        }

        $this->pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
    }

    private function createStockWarehouseTable(): void
    {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS site_stock_warehouses (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id INT UNSIGNED NOT NULL,
                ms_store_href VARCHAR(500) NOT NULL,
                ms_store_name VARCHAR(190) NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY site_stock_warehouses_site_index (site_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }
}
