-- Экспорт всех таблиц LandPapa (PostgreSQL + PostGIS) в единый JSON для WP-CLI мигратора.
-- Запуск внутри контейнера legacy_pg:
--   psql -U postgres -d legacy_landpapa -t -A -f /scripts/export-legacy-pg.sql > /migration/export.json

SELECT json_build_object(
  'exported_at', now(),
  'settings', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (SELECT key, value, description FROM settings ORDER BY key) t
  ), '[]'::json),
  'references', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (SELECT id, type, code, name, description, sort_order FROM "references" ORDER BY id) t
  ), '[]'::json),
  'locations', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (
      SELECT id, parent_id, name, slug, fias_id, type::text AS type, settlement_type, sort_order, name_locative, description
      FROM locations
      ORDER BY id
    ) t
  ), '[]'::json),
  'realtors', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (SELECT id, name, phone, email, is_active, created_at FROM realtors ORDER BY id) t
  ), '[]'::json),
  'owners', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (SELECT id, name, phone, email, notes, created_at FROM owners ORDER BY id) t
  ), '[]'::json),
  'listings', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (
      SELECT id, slug, title, description, realtor_id, is_published, is_featured, title_auto,
             location_id, settlement_id, meta_title, meta_description, created_at, updated_at
      FROM listings
      ORDER BY id
    ) t
  ), '[]'::json),
  'plots', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (
      SELECT id, listing_id, cadastral_number, land_use_id, land_category_id, area, address,
             CASE WHEN polygon IS NOT NULL THEN ST_AsGeoJSON(polygon)::json ELSE NULL END AS polygon_geojson,
             CASE WHEN centroid IS NOT NULL THEN ST_Y(centroid) ELSE NULL END AS centroid_lat,
             CASE WHEN centroid IS NOT NULL THEN ST_X(centroid) ELSE NULL END AS centroid_lng,
             price_public, price_per_sotka, price_private, price_per_sotka_private,
             status::text AS status, owner_id, comment, created_at, updated_at
      FROM plots
      ORDER BY id
    ) t
  ), '[]'::json),
  'news', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (
      SELECT id, slug, title, excerpt, content, meta_title, meta_description,
             is_published, published_at, views_count, created_at, updated_at
      FROM news
      ORDER BY id
    ) t
  ), '[]'::json),
  'images', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (
      SELECT id, entity_type, entity_id, url, thumbnail_url, original_filename,
             mime_type, alt, title, is_main, sort_order, created_at
      FROM images
      ORDER BY entity_type, entity_id, sort_order, id
    ) t
  ), '[]'::json),
  'leads', COALESCE((
    SELECT json_agg(row_to_json(t))
    FROM (
      SELECT id, name, phone, comment, source_url, ip_address, user_agent, status, created_at
      FROM leads
      ORDER BY id
    ) t
  ), '[]'::json)
)::text;
