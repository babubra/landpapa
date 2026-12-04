# Автоматическая миграция БД (PostgreSQL/PostGIS) и картинок (uploads) в WordPress
# Все операции выполняются строго внутри Docker-контейнеров.
# Перед запуском положите файлы в wordpress/migration/:
#   - landpapa_db_backup.sql.gz (или landpapa_db_backup.sql)
#   - landpapa_uploads_backup.tar.gz (опционально, для переноса всех картинок)

$ErrorActionPreference = "Stop"
$WpRoot = Split-Path -Parent $PSScriptRoot
$ComposeFile = Join-Path $WpRoot "docker-compose.yml"
$MigrationDir = Join-Path $WpRoot "migration"

$DbGz = Join-Path $MigrationDir "landpapa_db_backup.sql.gz"
$DbSql = Join-Path $MigrationDir "landpapa_db_backup.sql"
$UploadsTar = Join-Path $MigrationDir "landpapa_uploads_backup.tar.gz"

if (-not (Test-Path $DbGz) -and -not (Test-Path $DbSql)) {
    Write-Error "Не найден дамп БД в $MigrationDir (ожидается landpapa_db_backup.sql.gz или landpapa_db_backup.sql)"
}

Write-Host "1/5. Запуск временного контейнера PostGIS (ожидание healthy)..." -ForegroundColor Cyan
docker compose -f $ComposeFile --profile migration rm -sf legacy_pg 2>$null | Out-Null
docker compose -f $ComposeFile --profile migration up -d --wait legacy_pg
if ($LASTEXITCODE -ne 0) { throw "Не удалось запустить контейнер legacy_pg" }

# Дополнительно проверяем реальное подключение по TCP/сокету
for ($i = 0; $i -lt 20; $i++) {
    docker exec rkk_legacy_pg psql -U postgres -d legacy_landpapa -c "SELECT 1;" 2>$null | Out-Null
    if ($LASTEXITCODE -eq 0) { break }
    Start-Sleep -Seconds 2
}

Write-Host "2/5. Загрузка дампа и экспорт таблиц + GeoJSON полигонов в export.json..." -ForegroundColor Cyan
if (Test-Path $DbGz) {
    docker exec rkk_legacy_pg sh -c "gunzip -c /migration/landpapa_db_backup.sql.gz | psql -U postgres -d legacy_landpapa -q"
} else {
    docker exec rkk_legacy_pg sh -c "psql -U postgres -d legacy_landpapa -q -f /migration/landpapa_db_backup.sql"
}
docker exec rkk_legacy_pg sh -c "psql -U postgres -d legacy_landpapa -t -A -f /scripts/export-legacy-pg.sql > /migration/export.json"
if ($LASTEXITCODE -ne 0) { throw "Ошибка экспорта таблиц из PostgreSQL" }

$ExportFile = Join-Path $MigrationDir "export.json"
if (-not (Test-Path $ExportFile) -or (Get-Item $ExportFile).Length -lt 50) {
    throw "Файл export.json не создан или пуст"
}
Write-Host ("Экспорт готов: export.json ({0:N1} КБ)" -f ((Get-Item $ExportFile).Length / 1KB)) -ForegroundColor Green

Write-Host "3/5. Распаковка архива картинок (если передан)..." -ForegroundColor Cyan
if (Test-Path $UploadsTar) {
    docker exec rkk_legacy_pg sh -c "mkdir -p /migration/uploads && tar -xzf /migration/landpapa_uploads_backup.tar.gz -C /migration/uploads"
    if ($LASTEXITCODE -ne 0) { throw "Ошибка распаковки архива uploads" }
} else {
    Write-Host "Архив landpapa_uploads_backup.tar.gz не найден — перенос картинок пропущен." -ForegroundColor Yellow
}

Write-Host "4/5. Импорт всех данных и Медиатеки в WordPress через WP-CLI..." -ForegroundColor Cyan
docker compose -f $ComposeFile --profile tools run --rm -e WP_CLI_PHP_ARGS="-d memory_limit=512M" wpcli rkk import-legacy /migration/export.json /migration/uploads
if ($LASTEXITCODE -ne 0) { throw "Ошибка WP-CLI импорта" }

Write-Host "5/5. Остановка и удаление временного контейнера PostGIS..." -ForegroundColor Cyan
docker compose -f $ComposeFile --profile migration rm -sf legacy_pg

Write-Host "Готово! Миграция успешно завершена." -ForegroundColor Green
