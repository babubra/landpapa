#!/bin/sh
set -e

echo "=== Проверка готовности WordPress ==="
cd /var/www/html

# Ожидание копирования файлов ядра WordPress в volume
TRIES=0
while [ ! -f /var/www/html/wp-includes/version.php ]; do
  TRIES=$((TRIES + 1))
  if [ "$TRIES" -gt 30 ]; then
    echo "Ошибка: файлы WordPress не появились в /var/www/html"
    exit 1
  fi
  echo "Ожидание инициализации /var/www/html..."
  sleep 2
done

if ! wp core is-installed 2>/dev/null; then
  echo "=== Установка WordPress ==="
  wp core install \
    --url="${WP_SITE_URL:-http://localhost:8080}" \
    --title="${WP_SITE_TITLE:-РКК Земля — Земельные участки в Калининграде}" \
    --admin_user="${WP_ADMIN_USER:-admin}" \
    --admin_password="${WP_ADMIN_PASSWORD:-Admin123}" \
    --admin_email="${WP_ADMIN_EMAIL:-admin@rkkland.ru}" \
    --skip-email

  echo "=== Установка русского языка ==="
  wp language core install ru_RU --activate || true
  wp option update timezone_string "Europe/Kaliningrad"
  wp option update date_format "d.m.Y"
  wp option update time_format "H:i"
  wp option update blogdescription "Продажа земельных участков в Калининградской области"
else
  echo "WordPress уже установлен."
fi

echo "=== Настройка ЧПУ ==="
wp rewrite structure '/news/%postname%/' --hard || true

echo "=== Активация плагина и темы rkk-land ==="
if wp plugin is-installed rkk-land 2>/dev/null; then
  wp plugin activate rkk-land
fi

if wp theme is-installed rkk-land 2>/dev/null; then
  wp theme activate rkk-land
fi

# Создание базовых страниц (идемпотентно)
ensure_page() {
  SLUG="$1"
  TITLE="$2"
  TEMPLATE="$3"
  EXISTING=$(wp post list --post_type=page --name="$SLUG" --field=ID --format=ids 2>/dev/null || true)
  if [ -z "$EXISTING" ]; then
    PAGE_ID=$(wp post create --post_type=page --post_status=publish --post_name="$SLUG" --post_title="$TITLE" --porcelain)
    echo "Создана страница: $TITLE (ID: $PAGE_ID)"
  else
    PAGE_ID="$EXISTING"
    echo "Страница уже существует: $TITLE (ID: $PAGE_ID)"
  fi
  if [ -n "$TEMPLATE" ]; then
    wp post meta update "$PAGE_ID" _wp_page_template "$TEMPLATE" >/dev/null
  fi
  echo "$PAGE_ID"
}

HOME_ID=$(wp post list --post_type=page --name=home --field=ID --format=ids 2>/dev/null || true)
if [ -z "$HOME_ID" ]; then
  HOME_ID=$(wp post create --post_type=page --post_status=publish --post_name=home --post_title="Главная" --porcelain)
fi

NEWS_ID=$(wp post list --post_type=page --name=news --field=ID --format=ids 2>/dev/null || true)
if [ -z "$NEWS_ID" ]; then
  NEWS_ID=$(wp post create --post_type=page --post_status=publish --post_name=news --post_title="Новости" --porcelain)
fi

MAP_ID=$(wp post list --post_type=page --name=map --field=ID --format=ids 2>/dev/null || true)
if [ -z "$MAP_ID" ]; then
  MAP_ID=$(wp post create --post_type=page --post_status=publish --post_name=map --post_title="Карта участков" --porcelain)
fi
wp post meta update "$MAP_ID" _wp_page_template "page-map.php" >/dev/null

ABOUT_ID=$(wp post list --post_type=page --name=about --field=ID --format=ids 2>/dev/null || true)
if [ -z "$ABOUT_ID" ]; then
  ABOUT_ID=$(wp post create --post_type=page --post_status=publish --post_name=about --post_title="О компании" --porcelain)
fi

CONTACTS_ID=$(wp post list --post_type=page --name=contacts --field=ID --format=ids 2>/dev/null || true)
if [ -z "$CONTACTS_ID" ]; then
  CONTACTS_ID=$(wp post create --post_type=page --post_status=publish --post_name=contacts --post_title="Контакты" --porcelain)
fi
wp post meta update "$CONTACTS_ID" _wp_page_template "page-contacts.php" >/dev/null

wp option update show_on_front page
wp option update page_on_front "$HOME_ID"
wp option update page_for_posts "$NEWS_ID"

# Удаляем дефолтные заглушки если есть
wp post delete 1 2 --force 2>/dev/null || true

wp rewrite flush --hard

echo "=== Инициализация WordPress завершена успешно ==="
echo "Сайт:    ${WP_SITE_URL:-http://localhost:8080}"
echo "Админка: ${WP_SITE_URL:-http://localhost:8080}/wp-admin/ (${WP_ADMIN_USER:-admin} / ${WP_ADMIN_PASSWORD:-Admin123})"
