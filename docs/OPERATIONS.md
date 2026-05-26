# Эксплуатация и деплой

## Сервер

Боевой путь проекта:

```text
/home/bitrix/ext_www/api.cavaleria.ru/wc-ms
```

Публичные URL:

```text
https://api.cavaleria.ru/wc-ms/health.php
https://api.cavaleria.ru/wc-ms/admin.php
https://api.cavaleria.ru/wc-ms/webhook.php?site=<site_key>
```

Проект не требует правок vhost, nginx/apache restart, supervisor или daemon-процессов. Корень `api.cavaleria.ru` не должен меняться при деплое.

## Конфигурация

Рабочая конфигурация хранится в `.env` на сервере и не коммитится.

Важные переменные:

- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`;
- `ADMIN_PASSWORD_HASH`: hash пароля админки;
- `MOYSKLAD_BASE_URL`: обычно `https://api.moysklad.ru/api/remap/1.2`;
- `MOYSKLAD_TOKEN`: токен МойСклад;
- `JOB_MAX_ATTEMPTS`: число попыток задачи;
- `HTTP_TIMEOUT_SECONDS`: timeout HTTP-запросов к API.

Админский пароль хранится только вне репозитория. В `.env` должен попадать только hash.

## Установка и миграции

Из папки проекта:

```bash
composer dump-autoload --no-dev --optimize
php bin/install.php
```

`bin/install.php` можно запускать повторно: он создает отсутствующие таблицы и применяет простые миграции через `SchemaMigrator`.

Проверка без подключения к БД:

```bash
php bin/install.php --dry-run
```

## Cron worker

Cron запускает одну задачу за один проход:

```cron
* * * * * php /home/bitrix/ext_www/api.cavaleria.ru/wc-ms/bin/worker.php --once >> /home/bitrix/ext_www/api.cavaleria.ru/wc-ms/storage/logs/cron.log 2>&1
```

Ручной запуск:

```bash
cd /home/bitrix/ext_www/api.cavaleria.ru/wc-ms
php bin/worker.php --once
```

Если задач нет, worker пишет сообщение `Нет задач в очереди`.

## Smoke-проверки после деплоя

Проверить health:

```bash
curl -k https://api.cavaleria.ru/wc-ms/health.php
```

Ожидается JSON с `ok: true`, версией PHP и `database.ok: true`.

Проверить, что служебные файлы закрыты:

```bash
curl -k -I https://api.cavaleria.ru/wc-ms/.env
curl -k -I https://api.cavaleria.ru/wc-ms/src/Config.php
```

Ожидается `403`.

Проверить, что корень домена не сломан:

```bash
curl -k -I https://api.cavaleria.ru/
```

Корень должен продолжать отдавать существующую страницу проекта.

Проверить очередь:

```bash
mysql wc_moysklad -e "SELECT status, type, COUNT(*) FROM jobs GROUP BY status, type;"
```

## Проверка webhook

Webhook URL для сайта показывается в админке:

```text
https://api.cavaleria.ru/wc-ms/webhook.php?site=<site_key>
```

Ошибки:

- `missing_site`: не передан query-параметр `site`;
- `site_not_found`: нет активного сайта с таким ключом;
- `invalid_signature`: подпись WooCommerce не совпала с webhook secret.

Все принятые и отклоненные события сохраняются в `webhook_events`.

## Troubleshooting

Health возвращает 500:

- проверить `.env`;
- проверить доступность MySQL;
- проверить права пользователя БД;
- открыть последние ошибки web-сервера и PHP.

МойСклад возвращает HTTP 415:

- проверить, что запросы отправляют `Accept-Encoding: gzip`;
- для `POST` и `PUT` проверить `Content-Type: application/json` без дополнительных charset-параметров;
- не отправлять `Accept: application/json`: текущий API МойСклад может вернуть 400 на этот заголовок;
- для `GET` не отправлять `Content-Type`;
- после правки запустить проверку подключения к МойСклад в админке.

Webhook возвращает `invalid_signature`:

- сверить webhook secret в WooCommerce и админке интеграции;
- убедиться, что WooCommerce отправляет `X-WC-Webhook-Signature`;
- пересоздать webhook после изменения секрета.

Задачи зависают в `queued`:

- вручную запустить `php bin/worker.php --once`;
- проверить cron;
- проверить `storage/logs/cron.log`;
- проверить поле `available_at` в таблице `jobs`.

Сопоставление товаров не запускается:

- проверить, что в настройках сайта указан href доп. поля-флажка МойСклад;
- проверить значение флага `true/false`;
- убедиться, что в МойСклад товары действительно помечены этим флагом.

Остатки не передаются:

- проверить, что товары сопоставлены в `product_mappings`;
- проверить, что для сайта указаны склады в `site_stock_warehouses`;
- проверить токен МойСклад и права на отчет остатков;
- проверить consumer key/secret WooCommerce и права на редактирование товаров.
