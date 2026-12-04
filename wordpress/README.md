# РКК Земля (WordPress в Docker)

Полностью контейнеризированная версия платформы продажи земельных участков **РКК Земля (LandPapa)** на WordPress.
На хостовую систему (Windows) **не требуется** устанавливать PHP, Composer, Node.js, npm, PostgreSQL или MariaDB — всё работает в Docker.

## Быстрый старт (локально)

```powershell
cd wordpress
Copy-Item .env.example .env   # при первом запуске
docker compose up -d
docker compose --profile tools run --rm --entrypoint sh wpcli -c "tr -d '\r' < /scripts/init-wp.sh | sh"
```

- **Сайт:** http://localhost:8080
- **Админка:** http://localhost:8080/wp-admin/ (`admin` / `Admin123`)

## Сборка локальных ассетов (Leaflet, шрифты, Tailwind CSS 4)

```powershell
cd wordpress
docker compose --profile tools run --rm node sh -c "npm install && npm run build"
```

## Миграция БД и картинок со старого сервера (LandPapa)

1. На старом сервере (в `~/landpapa`):
   ```bash
   docker exec landpapa_db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --no-acl' | gzip > landpapa_db_backup.sql.gz
   docker exec landpapa_backend tar -czf - -C /app/uploads . > landpapa_uploads_backup.tar.gz
   ```
2. Скопируйте оба архива локально в `wordpress/migration/`.
3. Запустите миграцию (всё выполняется внутри Docker):
   ```powershell
   .\wordpress\scripts\migrate-from-backups.ps1
   ```

## Продакшен-развёртывание (Redis + Nginx FastCGI Cache + SSL + бэкапы)

```bash
cd wordpress
docker compose -f docker-compose.prod.yml up -d
./scripts/backup.sh
```
