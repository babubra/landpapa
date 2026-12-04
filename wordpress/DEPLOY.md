# Руководство по развёртыванию и эксплуатации РКК Земля (WordPress в Docker)

Документ описывает актуальную архитектуру продакшен-сервера `https://rkkland.ru/`, правила выкладки обновлений, работу с кэшем, SSL, бэкапами и типовые команды обслуживания. **Чувствительные данные (пароли, токены, приватные ключи) в файле отсутствуют** — на сервере они хранятся исключительно в `/root/rkk-wordpress/wordpress/.env` (`chmod 600`) и в базе данных MariaDB.

---

## 1. Сервер и окружение

- **Хост:** `5.42.115.118` (SSH: `ssh root@5.42.115.118`, вход по SSH-ключу)
- **Ресурсы VPS:** `1 vCPU`, `1.9 GiB RAM` (+ `4.0 GiB Swap`), диск `29 GB` (после переезда занято ~`13 GB`, свободно ~`16 GB`)
- **ОС и стек:** Ubuntu Linux, Docker + Docker Compose v5 (`100% Docker-only` — PHP, MariaDB, Nginx и Node на хост не устанавливаются)
- **Каталог проекта на сервере:** `/root/rkk-wordpress` (рабочая папка стека — `/root/rkk-wordpress/wordpress`)
- **Git-репозиторий и ветка:** `https://github.com/babubra/landpapa`, ветка **`feat/wordpress`**
- **Домены:**
  - Основной сайт: `https://rkkland.ru/`
  - Админка WordPress: `https://rkkland.ru/wp-admin/` (логин `admin`, пароль хранится в `.env` → `WP_ADMIN_PASSWORD`)
  - `http://rkkland.ru/` и `https://www.rkkland.ru/` → `301` редирект на `https://rkkland.ru/`
  - Старый поддомен `admin.rkkland.ru` **выведен из эксплуатации** (в Nginx и SSL-сертификате не используется)
- **Сторонние сервисы на хосте (НЕ ТРОГАТЬ):**
  - `zabbix_agentd` на порту `10050`
  - системный сервис на `5.42.115.118:8443`
  - системный `nginx` на хосте выключен (`inactive`) — порты `80` и `443` полностью обслуживает Docker-контейнер `rkk_wp_nginx`.

---

## 2. Архитектура Docker-стека (`docker-compose.prod.yml`)

Все сервисы описаны в `wordpress/docker-compose.prod.yml` и работают в изолированной bridge-сети `rkk_wp_net`:

| Контейнер | Образ | Назначение и тюнинг под 1 vCPU / 1.9 GiB RAM |
| :--- | :--- | :--- |
| `rkk_wp_nginx` | `nginx:1.27-alpine` | Публичные порты `80`, `443`; HTTPS (HTTP/2, TLS 1.2/1.3, HSTS), FastCGI Cache (`256 MB`), отдача статики и файлов верификации |
| `rkk_wp_fpm` | `wordpress:php8.3-fpm-alpine` | WordPress `7.1.5` (`ru_RU`), PHP 8.3; лимиты загрузки `docker/php/uploads.ini` (`64M`) и пул PHP-FPM `docker/php/zz-rkk-pool.conf` (`pm.max_children = 8`, `pm.max_requests = 500`) |
| `rkk_wp_db` | `mariadb:11.4` | База данных WordPress; тюнинг `--innodb-buffer-pool-size=128M`, `--performance-schema=OFF`, `--max-connections=50` |
| `rkk_wp_redis` | `redis:7-alpine` | Объектный кэш (`--maxmemory 64mb --maxmemory-policy allkeys-lru`) |
| `rkk_wp_cli` *(профиль `tools`)* | `wordpress:cli-php8.3` | Разовый запуск команд WP-CLI от пользователя `82:82` (`www-data`) |
| `rkk_wp_certbot` *(профиль `ssl`)* | `certbot/certbot:latest` | Выпуск и автопродление сертификатов Let's Encrypt через webroot |

### Тома и примонтированные папки
- **Docker-тома:**
  - `wordpress_rkk_wp_db` — данные MariaDB (`/var/lib/mysql`)
  - `wordpress_rkk_wp_core` — ядро WordPress и `wp-content/uploads` (`/var/www/html`)
  - `wordpress_rkk_wp_nginx_cache` — дисковый FastCGI-кэш Nginx (`/var/cache/nginx`)
- **Bind-mounts из Git-репозитория (`/root/rkk-wordpress/wordpress`):**
  - `./wp-content/plugins/rkk-land` → плагин ядра (CPT, участки/полигоны ЕГРН, REST API, SEO-роутер, мигратор)
  - `./wp-content/themes/rkk-land` → тема оформления (шаблоны, `assets/dist/theme.css`, `assets/js/theme.js`, локальные шрифты и Leaflet)
  - `./docker/nginx/prod.conf` → боевой конфиг Nginx
  - `./docker/nginx/static` → статические файлы подтверждения поисковиков (`yandex_12ed315e2288b642.html`)
  - `./docker/php/uploads.ini` и `./docker/php/zz-rkk-pool.conf` → настройки PHP и PHP-FPM
- **Локальные серверные папки (в `.gitignore`, НЕ коммитятся в Git):**
  - `./.env` — боевые секреты (`chmod 600`)
  - `./certbot/conf` и `./certbot/www` — сертификаты Let's Encrypt и webroot ACME-challenge
  - `./backups` — ежедневные архивы БД и `uploads`
  - `./migration` — временная папка для импорта/дампов

---

## 3. Структура файла `.env` на продакшене

На сервере в `/root/rkk-wordpress/wordpress/.env` должны быть заданы следующие переменные (ориентир — `.env.example`):

```dotenv
DB_NAME=rkk_wordpress
DB_USER=rkk_wp
DB_PASSWORD=<сгенерированный_надежный_пароль>
DB_ROOT_PASSWORD=<сгенерированный_надежный_пароль>

WP_SITE_URL=https://rkkland.ru
WP_SITE_TITLE="РКК Земля — Земельные участки в Калининграде"
WP_ADMIN_USER=admin
WP_ADMIN_PASSWORD=<сгенерированный_надежный_пароль>
WP_ADMIN_EMAIL=admin@rkkland.ru
WP_DEBUG=false
```

---

## 4. Nginx, кэширование, аналитика и SEO

### Nginx (`docker/nginx/prod.conf`)
- **FastCGI Cache (`WP_CACHE`):** кэширует `200/301/302` ответы на 15 минут; заголовок ответа `X-FastCGI-Cache: HIT | MISS | BYPASS`.
- **Исключения кэша (`$skip_cache = 1`):** `POST`-запросы, непустой `query_string`, `/wp-admin/`, `/wp-login.php`, `/wp-json/`, `/xmlrpc.php`, `sitemap*.xml`, `robots.txt` и авторизованные пользователи WordPress.
- **ACME-challenge:** `location ^~ /.well-known/acme-challenge/` (модификатор `^~` обязателен, чтобы не перебивался правилом `location ~ /\. { deny all; }`).
- **HTTPS для PHP-FPM:** в `location ~ \.php$` явно передаются `fastcgi_param HTTPS on;` и `fastcgi_param HTTP_X_FORWARDED_PROTO https;`.
- **Защита:** закрыты `/.`, `/xmlrpc.php`, `/wp-config.php` и выполнение `.php` внутри `/wp-content/uploads/`.

### Аналитика и поисковые системы
- **Яндекс.Метрика:** ID `106326739` (хранится в настройках плагина `rkk_land_settings` → `yandex_metrika_id`, выводится в `functions.php` с `<noscript>`-пикселем и защитой `rkk_is_local_host()` — не стреляет на `localhost`).
- **Google Analytics (GA4):** ID `G-8CB089TX3Q` (`google_analytics_id`, выводится в `functions.php` с той же защитой от `localhost`).
- **Подтверждение Яндекс.Вебмастера:** файл `wordpress/docker/nginx/static/yandex_12ed315e2288b642.html` отдаётся напрямую Nginx по адресу `https://rkkland.ru/yandex_12ed315e2288b642.html`.
- **301-редиректы со старого Next.js сайта:** реализованы в `wp-content/plugins/rkk-land/includes/class-seo-router.php`.

### Форма обратной связи и уведомления
- Эндпоинт: `POST https://rkkland.ru/wp-json/rkk/v1/leads` (сохраняет заявку в WordPress как CPT `rkk_lead`, защищён honeypot и rate-limit 5 заявок / 10 мин с IP).
- **Статус уведомлений:** токен Telegram (`tg_bot_token`) временно очищен в настройках БД (из-за недоступности Telegram API / прокси с контейнера), благодаря чему форма отвечает мгновенно (~`85 мс`). В дальнейшем планируется настроить отправку уведомлений о новых заявках на e-mail.

---

## 5. Как деплоить обновления кода (стандартный цикл)

### Шаг 1. Локально (на Windows, 100% Docker-only)
Если менялись стили или шаблоны темы с классами Tailwind CSS 4 — обязательно пересоберите `assets/dist/theme.css` через Docker-контейнер `node`:

```powershell
cd c:\Users\babubra\Projects\RkkLand\wordpress
docker compose --profile tools run --rm node sh -c "npm run build"
```

> **Важно:** `wordpress/wp-content/themes/rkk-land/assets/dist/theme.css` разблокирован в корневом `.gitignore` и хранится в Git, чтобы на продакшен-сервере не запускать Node.js. Перед коммитом убедитесь, что обновлённый `theme.css` попал в `git add`.

Зафиксируйте изменения и отправьте в ветку `feat/wordpress`:

```powershell
git status -s
git add <файлы>
git commit -m "Описание изменений на русском"
git push origin feat/wordpress
```

### Шаг 2. На продакшен-сервере (`5.42.115.118`)

```bash
ssh root@5.42.115.118
cd /root/rkk-wordpress
git pull origin feat/wordpress
```

#### Если менялись только PHP / CSS / JS файлы темы или плагина:
Перезапуск контейнеров не требуется (код примонтирован через bind-mount), но **нужно сбросить кэш Nginx и WordPress**:

```bash
cd /root/rkk-wordpress/wordpress

# 1. Очистка FastCGI-кэша Nginx
docker exec rkk_wp_nginx sh -c 'rm -rf /var/cache/nginx/wp/*'

# 2. Очистка транзиентов WordPress и сброс правил ЧПУ (если менялся Seo_Router)
docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli transient delete --all
docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli rewrite flush --hard

# 3. Проверка ответа сайта
curl -sSI https://rkkland.ru/ | grep -iE "^(HTTP/|x-fastcgi-cache)"
```

#### Если менялся `docker/nginx/prod.conf`:
```bash
docker exec rkk_wp_nginx nginx -t && docker exec rkk_wp_nginx nginx -s reload
```

#### Если менялись `docker-compose.prod.yml` или `docker/php/*.conf|ini`:
```bash
cd /root/rkk-wordpress/wordpress
docker compose -f docker-compose.prod.yml up -d
```

#### Если менялись `.sh`-скрипты (при редактировании на Windows):
```bash
sed -i 's/\r$//' /root/rkk-wordpress/wordpress/scripts/*.sh
chmod +x /root/rkk-wordpress/wordpress/scripts/*.sh
```

---

## 6. Типовые команды обслуживания (WP-CLI, логи, кэш, мониторинг)

Все команды выполняются из `/root/rkk-wordpress/wordpress`:

```bash
# Состояние контейнеров и ресурсов
docker ps --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
free -h && df -h /

# Логи Nginx и PHP-FPM
docker logs --tail 50 rkk_wp_nginx
docker logs --tail 50 rkk_wp_fpm

# Запуск любой команды WP-CLI
docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli core version
docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli plugin list

# Смена пароля администратора WordPress
docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli user update admin --user_pass="НОВЫЙ_ПАРОЛЬ"

# Сброс FastCGI-кэша Nginx вручную
docker exec rkk_wp_nginx sh -c 'rm -rf /var/cache/nginx/wp/*'
```

---

## 7. Автоматизация на сервере (Cron: SSL и бэкапы)

Настроен системный `crontab` пользователя `root` (`crontab -l`):

1. **Автопродление SSL Let's Encrypt** — каждый понедельник и четверг в `03:30`:
   ```cron
   30 3 * * 1,4 cd /root/rkk-wordpress/wordpress && docker compose -f docker-compose.prod.yml --profile ssl run --rm certbot renew --non-interactive --quiet && docker exec rkk_wp_nginx nginx -s reload >> /var/log/rkk-ssl-renew.log 2>&1
   ```
   - Конфиг продления: `/root/rkk-wordpress/wordpress/certbot/conf/renewal/rkkland.ru.conf` (webroot `/var/www/certbot`, домены `rkkland.ru` и `www.rkkland.ru`).
   - Проверка срока действия сертификата:
     ```bash
     echo | openssl s_client -servername rkkland.ru -connect 127.0.0.1:443 2>/dev/null | openssl x509 -noout -subject -dates
     ```

2. **Ежедневный бэкап БД и медиафайлов** — каждый день в `04:00` (хранение 7 дней):
   ```cron
   0 4 * * * cd /root/rkk-wordpress/wordpress && KEEP_DAYS=7 ./scripts/backup.sh >> /var/log/rkk-backup.log 2>&1
   ```
   - Скрипт сохраняет `wp_db_YYYYMMDD_HHMMSS.sql.gz` (~1 МБ) и `wp_uploads_YYYYMMDD_HHMMSS.tar.gz` (~606 МБ) в `/root/rkk-wordpress/wordpress/backups/`.
   - *Примечание по диску:* 7 копий `uploads` занимают ~4.2 ГБ. При росте медиатеки можно уменьшить `KEEP_DAYS` до `3–5` или разделить расписание (БД ежедневно, `uploads` раз в неделю).

### Восстановление из бэкапа
```bash
cd /root/rkk-wordpress/wordpress

# 1. Восстановление MariaDB
gunzip -c backups/wp_db_YYYYMMDD_HHMMSS.sql.gz | docker exec -i rkk_wp_db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'

# 2. Восстановление wp-content/uploads
docker exec -i rkk_wp_fpm tar -xzf - -C /var/www/html/wp-content < backups/wp_uploads_YYYYMMDD_HHMMSS.tar.gz
docker exec rkk_wp_fpm chown -R www-data:www-data /var/www/html/wp-content/uploads

# 3. Сброс кэша
docker exec rkk_wp_nginx sh -c 'rm -rf /var/cache/nginx/wp/*'
docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli transient delete --all
docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli rewrite flush --hard
```

---

## 8. Развёртывание с нуля на новом сервере (Disaster Recovery)

1. Установить Docker и Docker Compose plugin, клонировать ветку `feat/wordpress` в `/root/rkk-wordpress`.
2. Создать `/root/rkk-wordpress/wordpress/.env` (см. раздел 3) с `chmod 600` и директории `certbot/conf`, `certbot/www`, `backups`, `migration`.
3. Поместить сертификаты в `certbot/conf` (или временно поднять HTTP-конфиг и выпустить сертификат через `docker compose -f docker-compose.prod.yml --profile ssl run --rm certbot certonly --webroot -w /var/www/certbot -d rkkland.ru -d www.rkkland.ru`).
4. Поднять `db`, `redis`, `wordpress`: `docker compose -f docker-compose.prod.yml up -d --wait db redis wordpress`.
5. Восстановить `wp_db_*.sql.gz` и `wp_uploads_*.tar.gz` (см. раздел 7). Если дамп снят с локальной среды — выполнить замену URL:
   ```bash
   docker compose -f docker-compose.prod.yml --profile tools run --rm wpcli search-replace 'http://localhost:8080' 'https://rkkland.ru' --all-tables --precise
   ```
6. Запустить `nginx`: `docker compose -f docker-compose.prod.yml up -d nginx`.
7. Добавить cron-задачи из раздела 7 и проверить `https://rkkland.ru/`, `/catalog/`, `/map/`, `/yandex_12ed315e2288b642.html` и отправку формы обратной связи.
