# WooCommerce ↔ МойСклад

Простая изолированная PHP-интеграция WooCommerce с МойСклад для проекта Cavaleria. Проект работает без фреймворков, без Node.js, без Redis и без изменений vhost: код лежит отдельной папкой под существующим доменом `api.cavaleria.ru`.

## Документация

- [Описание проекта](docs/PROJECT.md)
- [Эксплуатация и деплой](docs/OPERATIONS.md)
- [Инструкция администратора](docs/ADMIN_GUIDE.md)

## Локальные проверки

```bash
composer install
composer validate
composer test
php bin/install.php --dry-run
```

Для локальной работы скопируйте `.env.example` в `.env` и заполните доступы к отдельной БД интеграции.

## Сервер

Проект кладется в отдельную папку:

```text
/home/bitrix/ext_www/api.cavaleria.ru/wc-ms
```

Публичные URL:

```text
https://api.cavaleria.ru/wc-ms/health.php
https://api.cavaleria.ru/wc-ms/admin.php
https://api.cavaleria.ru/wc-ms/webhook.php?site=<site_key>
```

Служебные папки закрыты через `.htaccess`. Корневые настройки `api.cavaleria.ru` не меняются. Cron запускает `bin/worker.php --once` каждую минуту.

## Что настраивается в админке

- подключение каждого WooCommerce-сайта: URL, ключи, секрет webhook, активность;
- фильтр товаров МойСклад по доп. полю-флажку: для каждого сайта указывается `href` поля и нужное значение `true/false`;
- поле сопоставления товара: МойСклад `article/code/external_code/name/barcode/attribute` → WooCommerce `sku/name/slug/meta`;
- склады МойСклад для остатков строками `store_href|название`; можно указать несколько складов, остаток берется суммарно по выбранным складам;
- резерв остатка, который вычитается перед отправкой в WooCommerce;
- источник цены в заказе: `line total` после скидок или `subtotal` до скидок;
- организация, склад и услуга доставки в МойСклад по `href`;
- сопоставление статусов строками `wc_status|ms_state_href|название`;
- сопоставление полей заказа строками `woo.path|ms_attribute_href|transform|enabled`.

Контрагент для заказа ищется в МойСклад по нормализованному телефону из `billing.phone`. Если совпадение не найдено, создается новый контрагент.

Заказы WooCommerce обрабатываются идемпотентно через `order_links`: повторный webhook обновляет связанный заказ покупателя МойСклад, а не создает дубль.

Сопоставление товаров запускается из админки задачей `sync_products`. Без настроенного доп. поля-флажка задача останавливается, чтобы случайно не сопоставлять весь каталог.

Передача остатков запускается задачей `sync_stocks`. Worker берет только уже сопоставленные товары, запрашивает отчет МойСклад с фильтром по флажку и выбранным складам, затем обновляет `manage_stock`, `stock_quantity` и `stock_status` в WooCommerce.

## Cron

После ручной проверки worker:

```bash
* * * * * php /home/bitrix/ext_www/api.cavaleria.ru/wc-ms/bin/worker.php --once >> /home/bitrix/ext_www/api.cavaleria.ru/wc-ms/storage/logs/cron.log 2>&1
```

## Команды

```bash
php bin/install.php
php bin/worker.php --once
```

`bin/install.php` идемпотентно создает таблицы и применяет простые миграции. Worker забирает одну задачу из таблицы `jobs`, пишет результат в `sync_logs` и при временной ошибке возвращает задачу в очередь до исчерпания попыток.
