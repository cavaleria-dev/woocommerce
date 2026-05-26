CREATE TABLE IF NOT EXISTS settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    value LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY settings_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS woocommerce_sites (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_key VARCHAR(80) NOT NULL,
    name VARCHAR(190) NOT NULL,
    url VARCHAR(500) NOT NULL,
    consumer_key VARCHAR(255) NOT NULL,
    consumer_secret VARCHAR(255) NOT NULL,
    webhook_secret VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_success_at DATETIME NULL,
    last_error_at DATETIME NULL,
    last_error TEXT NULL,
    admin_note TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY woocommerce_sites_site_key_unique (site_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NULL,
    topic VARCHAR(120) NOT NULL,
    wc_order_id BIGINT UNSIGNED NULL,
    payload LONGTEXT NOT NULL,
    headers LONGTEXT NOT NULL,
    status VARCHAR(40) NOT NULL,
    error_message TEXT NULL,
    processed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY webhook_events_site_id_index (site_id),
    KEY webhook_events_status_index (status),
    KEY webhook_events_wc_order_id_index (wc_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    type VARCHAR(120) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'queued',
    payload LONGTEXT NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
    available_at DATETIME NOT NULL,
    reserved_at DATETIME NULL,
    processed_at DATETIME NULL,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY jobs_status_available_index (status, available_at),
    KEY jobs_type_index (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NULL,
    direction VARCHAR(40) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id VARCHAR(120) NULL,
    operation VARCHAR(120) NOT NULL,
    status VARCHAR(40) NOT NULL,
    message TEXT NOT NULL,
    request_payload LONGTEXT NULL,
    response_payload LONGTEXT NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY sync_logs_site_id_index (site_id),
    KEY sync_logs_status_index (status),
    KEY sync_logs_created_at_index (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_mappings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NOT NULL,
    ms_product_id VARCHAR(120) NULL,
    ms_variant_id VARCHAR(120) NULL,
    ms_name VARCHAR(500) NULL,
    ms_article VARCHAR(255) NULL,
    ms_code VARCHAR(255) NULL,
    ms_external_code VARCHAR(255) NULL,
    ms_assortment_href VARCHAR(500) NULL,
    ms_assortment_type VARCHAR(40) NULL,
    wc_product_id BIGINT UNSIGNED NULL,
    wc_variation_id BIGINT UNSIGNED NULL,
    wc_name VARCHAR(500) NULL,
    wc_sku VARCHAR(255) NULL,
    match_key VARCHAR(255) NULL,
    match_status VARCHAR(40) NOT NULL DEFAULT 'not_found',
    last_exported_stock DECIMAL(14, 4) NULL,
    last_stock_synced_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY product_mappings_site_status_index (site_id, match_status),
    KEY product_mappings_match_key_index (match_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_links (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NOT NULL,
    wc_order_id BIGINT UNSIGNED NOT NULL,
    wc_order_number VARCHAR(120) NULL,
    ms_customer_order_id VARCHAR(120) NULL,
    ms_customer_order_href VARCHAR(500) NULL,
    last_wc_status VARCHAR(80) NULL,
    last_ms_status_id VARCHAR(120) NULL,
    sync_status VARCHAR(40) NOT NULL DEFAULT 'new',
    last_synced_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY order_links_site_order_unique (site_id, wc_order_id),
    KEY order_links_sync_status_index (sync_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NOT NULL,
    product_match_ms_field VARCHAR(40) NOT NULL DEFAULT 'article',
    product_match_wc_field VARCHAR(40) NOT NULL DEFAULT 'sku',
    product_filter_attribute_href VARCHAR(500) NULL,
    product_filter_operator VARCHAR(10) NOT NULL DEFAULT '=',
    product_filter_flag_value VARCHAR(10) NOT NULL DEFAULT 'true',
    product_match_ms_attribute_href VARCHAR(500) NULL,
    product_match_wc_meta_key VARCHAR(190) NULL,
    stock_safety_buffer INT UNSIGNED NOT NULL DEFAULT 0,
    price_source VARCHAR(40) NOT NULL DEFAULT 'woo_line_total',
    order_price_mode VARCHAR(40) NOT NULL DEFAULT 'line_total',
    counterparty_match_mode VARCHAR(40) NOT NULL DEFAULT 'phone',
    default_organization_href VARCHAR(500) NULL,
    default_store_href VARCHAR(500) NULL,
    delivery_mode VARCHAR(40) NOT NULL DEFAULT 'comment_only',
    delivery_service_href VARCHAR(500) NULL,
    discount_mode VARCHAR(40) NOT NULL DEFAULT 'line_total',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY site_settings_site_id_unique (site_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_stock_warehouses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NOT NULL,
    ms_store_href VARCHAR(500) NOT NULL,
    ms_store_name VARCHAR(190) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY site_stock_warehouses_site_index (site_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS status_mappings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NOT NULL,
    wc_status VARCHAR(80) NOT NULL,
    ms_state_href VARCHAR(500) NOT NULL,
    ms_state_name VARCHAR(190) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY status_mappings_site_wc_unique (site_id, wc_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS field_mappings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NOT NULL,
    source_system VARCHAR(40) NOT NULL DEFAULT 'woocommerce',
    source_field VARCHAR(190) NOT NULL,
    target_system VARCHAR(40) NOT NULL DEFAULT 'moysklad',
    target_field VARCHAR(500) NOT NULL,
    transform_rule VARCHAR(80) NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY field_mappings_site_enabled_index (site_id, enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_sync_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id INT UNSIGNED NOT NULL,
    ms_product_id VARCHAR(120) NULL,
    ms_variant_id VARCHAR(120) NULL,
    wc_product_id BIGINT UNSIGNED NULL,
    wc_variation_id BIGINT UNSIGNED NULL,
    previous_quantity DECIMAL(14, 4) NULL,
    new_quantity DECIMAL(14, 4) NULL,
    status VARCHAR(40) NOT NULL,
    error_message TEXT NULL,
    synced_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY stock_sync_logs_site_status_index (site_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (name, value, created_at, updated_at)
VALUES
('moysklad_base_url', 'https://api.moysklad.ru/api/remap/1.2', NOW(), NOW()),
('moysklad_token', '', NOW(), NOW());
