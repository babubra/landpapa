#!/bin/sh
# Ежедневный бэкап базы MariaDB и папки wp-content/uploads из Docker-контейнеров.
# Запуск на продакшен-сервере: ./scripts/backup.sh
set -e

BACKUP_DIR="${BACKUP_DIR:-./backups}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP=$(date +"%Y%m%d_%H%M%S")

mkdir -p "$BACKUP_DIR"

echo "=== Бэкап MariaDB ($STAMP) ==="
docker exec rkk_wp_db sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" --single-transaction' \
  | gzip > "${BACKUP_DIR}/wp_db_${STAMP}.sql.gz"

echo "=== Бэкап wp-content/uploads ($STAMP) ==="
docker exec rkk_wp_fpm tar -czf - -C /var/www/html/wp-content uploads \
  > "${BACKUP_DIR}/wp_uploads_${STAMP}.tar.gz"

echo "=== Очистка бэкапов старше ${KEEP_DAYS} дней ==="
find "$BACKUP_DIR" -type f -mtime +"$KEEP_DAYS" -name "wp_*" -delete

echo "Готово: ${BACKUP_DIR}/wp_db_${STAMP}.sql.gz и wp_uploads_${STAMP}.tar.gz"
