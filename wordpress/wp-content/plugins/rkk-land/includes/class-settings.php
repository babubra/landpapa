<?php
/**
 * Менеджер настроек РКК Земля (полный перенос ключей из backend/app/seed.py).
 */

declare(strict_types=1);

namespace RkkLand;

if (!defined('ABSPATH')) {
    exit;
}

class Settings
{
    public const OPTION_KEY = 'rkk_land_settings';

    /**
     * Значения по умолчанию 1-в-1 с исходным проектом.
     */
    public static function defaults(): array
    {
        return [
            // NSPD
            'nspd_proxy'      => '',
            'nspd_timeout'    => '30',
            'nspd_user_agent' => '',

            // DaData
            'dadata_api_key'  => '',

            // Сайт и контакты
            'site_title'               => 'РКК Лэнд — Земельные участки в Калининградской области',
            'site_name'                => 'РКК Лэнд',
            'site_subtitle'            => 'Земельные участки',
            'site_description'         => 'Продажа земельных участков в Калининградской области',
            'site_keywords'            => 'земельные участки, калининград, ижс, купить землю',
            'site_phone'               => '+7 (4012) 12-34-56',
            'site_email'               => 'info@rkkland.ru',
            'site_address'             => 'г. Калининград, ул. Брамса, 40',
            'site_work_hours_weekdays' => 'Пн–Пт: 9:00 – 18:00',
            'site_work_hours_weekend'  => 'Сб: 10:00 – 16:00, Вс: выходной',
            'site_logo'                => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 733 1093"><path d="M 369.0 1091.5 L 234.5 901.0 L 110.5 690.0 L 68.5 603.0 L 34.5 517.0 L 12.5 438.0 L 4.5 375.0 L 8.5 309.0 L 26.5 239.0 L 57.5 175.0 L 100.5 118.0 L 151.0 72.5 L 219.0 32.5 L 268.0 14.5 L 342.0 1.5 L 415.0 3.5 L 496.0 23.5 L 556.0 52.5 L 608.0 90.5 L 662.5 150.0 L 699.5 213.0 L 719.5 268.0 L 731.5 338.0 L 729.5 407.0 L 715.5 474.0 L 692.5 544.0 L 654.5 633.0 L 600.5 738.0 L 536.5 847.0 L 451.5 977.0 L 369.0 1091.5 Z" fill="currentColor"/><circle cx="368.5" cy="367.5" r="181.0" fill="#ff3948"/></svg>',

            // Главная страница
            'hero_title'        => 'Земельные участки в Калининградской области',
            'hero_subtitle'     => 'Найдите идеальный участок для строительства дома, ведения хозяйства или инвестиций',
            'hero_image'        => '',
            'placeholder_image' => '',
            'seo_homepage_text' => '',

            // Telegram
            'tg_bot_token'      => '',
            'tg_chat_id'        => '',
            'telegram_bot_name' => '',
            'tg_proxy_type'     => 'http',
            'tg_proxy_host'     => '',
            'tg_proxy_port'     => '',
            'tg_proxy_user'     => '',
            'tg_proxy_password' => '',

            // Уведомления о заявках по Email (SMTP)
            'email_notify_enabled'    => '0',
            'email_notify_recipients' => '',
            'smtp_host'               => 'smtp.yandex.ru',
            'smtp_port'               => '465',
            'smtp_encryption'         => 'ssl',
            'smtp_user'               => '',
            'smtp_password'           => '',
            'smtp_from_name'          => 'РКК Земля',
            'smtp_from_email'         => '',

            // Страницы и карта контактов
            'contacts_map_iframe' => '<iframe src="https://yandex.ru/map-widget/v1/?um=constructor%3A3b2e50185e134c71df3b8434922b7f9d9a3b537c084a4b0df8f6c51701efd9ed&amp;source=constructor" width="100%" height="400" frameborder="0"></iframe>',
            'privacy_policy'      => '',

            // SEO-шаблоны
            'seo_catalog_title'                => '',
            'seo_catalog_h1'                   => 'Каталог земельных участков Калининградской области',
            'seo_catalog_description'          => '',
            'seo_map_title'                    => 'Карта земельных участков Калининградской области',
            'seo_map_description'              => '',
            'seo_geo_title_template'           => 'Участки {location} | РКК земля',
            'seo_geo_description_template'     => 'Земельные участки {location}. Актуальные предложения по продаже земли с проверенными документами.',
            'seo_geo_h1_template'              => 'Участки {location}',
            'seo_listing_title_template'       => '{title} — {area} {location} | РКК земля',
            'seo_listing_description_template' => '{title}. Площадь {area}, цена {price}. {location}. Кадастровый номер: {cadastral}.',

            // Соцсети и аналитика
            'org_vk_url'          => '',
            'org_telegram_url'    => '',
            'org_max_url'         => '',
            'yandex_metrika_id'   => '',
            'google_analytics_id' => '',

            // Ускоренная индексация (IndexNow для Яндекса и Bing)
            'indexnow_enabled'    => '1',
            'indexnow_key'        => '',

            // XML-фиды (Яндекс.Директ / Недвижимость, Авито, Циан)
            'feeds_enabled'        => '1',
            'feeds_mode'           => 'plots',
            'feeds_limit'          => '0',
            'feeds_agent_category' => 'агентство',

            // Юридические реквизиты (коммерческие факторы Яндекса)
            'company_legal_name'  => '',
            'company_inn'         => '',
            'company_ogrn'        => '',
        ];
    }

    public static function all(): array
    {
        $saved = get_option(self::OPTION_KEY, []);
        if (!is_array($saved)) {
            $saved = [];
        }
        return array_merge(self::defaults(), $saved);
    }

    public static function get(string $key, string $fallback = ''): string
    {
        $all = self::all();
        if (isset($all[$key]) && $all[$key] !== '') {
            return (string) $all[$key];
        }
        return $fallback;
    }

    public static function update(array $values): array
    {
        $current  = self::all();
        $defaults = self::defaults();
        foreach ($values as $key => $value) {
            if (array_key_exists($key, $defaults)) {
                $current[$key] = is_string($value) ? trim($value) : (string) $value;
            }
        }
        update_option(self::OPTION_KEY, $current, false);
        return $current;
    }
}
