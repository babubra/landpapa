<?php
/**
 * Уведомления о заявках на электронную почту через SMTP (встроенный PHPMailer WordPress).
 * Поддерживает несколько адресов получателей и тестовую отправку из админки.
 */

declare(strict_types=1);

namespace RkkLand\Services;

use RkkLand\Settings;
use WP_Error;

if (!defined('ABSPATH')) {
    exit;
}

class Email_Notifier
{
    /**
     * Разобрать строку с несколькими адресами получателей (через перенос строки, запятую или точку с запятой).
     *
     * @return string[]
     */
    public static function parse_recipients(string $raw): array
    {
        $parts = preg_split('/[\r\n,;\s]+/', trim($raw)) ?: [];
        $valid = [];
        foreach ($parts as $part) {
            $email = sanitize_email(trim($part));
            if ($email !== '' && is_email($email) && !in_array($email, $valid, true)) {
                $valid[] = $email;
            }
        }
        return $valid;
    }

    /**
     * Сформировать HTML-письмо о новой заявке с сайта.
     */
    public static function format_lead_html(array $lead): string
    {
        $site_name = esc_html(Settings::get('site_name', 'РКК Земля'));
        $name      = !empty($lead['name']) ? esc_html((string) $lead['name']) : 'Не указано';
        $phone_raw = trim((string) ($lead['phone'] ?? ''));
        $phone_esc = esc_html($phone_raw);
        $phone_tel = esc_attr((string) preg_replace('/[^\d+]/', '', $phone_raw));
        $comment   = !empty($lead['comment']) ? nl2br(esc_html((string) $lead['comment'])) : '<span style="color:#94a3b8;">—</span>';
        $source    = trim((string) ($lead['source_url'] ?? ''));
        $lead_id   = (int) ($lead['id'] ?? 0);
        $date_str  = esc_html(wp_date('d.m.Y H:i'));

        $source_html = $source !== ''
            ? '<a href="' . esc_url($source) . '" style="color:#4d7c0f;text-decoration:underline;word-break:break-all;">' . esc_html($source) . '</a>'
            : '<span style="color:#94a3b8;">Не указан</span>';

        $admin_btn = '';
        if ($lead_id > 0) {
            $edit_url  = esc_url(admin_url('post.php?post=' . $lead_id . '&action=edit'));
            $admin_btn = '<div style="margin-top:22px;">'
                . '<a href="' . $edit_url . '" style="display:inline-block;background:#90b329;color:#ffffff;font-weight:600;font-size:14px;padding:11px 20px;border-radius:8px;text-decoration:none;">Открыть заявку #' . $lead_id . ' в админке</a>'
                . '</div>';
        }

        return '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"></head>'
            . '<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">'
            . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">'
            . '<div style="background:#1e293b;padding:20px 24px;border-bottom:4px solid #90b329;">'
            . '<div style="font-size:12px;text-transform:uppercase;letter-spacing:0.06em;color:#a8c94a;font-weight:700;">' . $site_name . '</div>'
            . '<h1 style="margin:6px 0 0;font-size:20px;color:#ffffff;font-weight:700;">Новая заявка с сайта</h1>'
            . '</div>'
            . '<div style="padding:24px;">'
            . '<table style="width:100%;border-collapse:collapse;font-size:15px;">'
            . '<tr><td style="padding:10px 0;border-bottom:1px solid #f1f5f9;color:#64748b;width:140px;vertical-align:top;">Имя</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-weight:600;">' . $name . '</td></tr>'
            . '<tr><td style="padding:10px 0;border-bottom:1px solid #f1f5f9;color:#64748b;vertical-align:top;">Телефон</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-weight:700;font-size:16px;">'
            . ($phone_tel !== '' ? '<a href="tel:' . $phone_tel . '" style="color:#1e293b;text-decoration:none;">' . $phone_esc . '</a>' : $phone_esc)
            . '</td></tr>'
            . '<tr><td style="padding:10px 0;border-bottom:1px solid #f1f5f9;color:#64748b;vertical-align:top;">Комментарий</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #f1f5f9;line-height:1.5;">' . $comment . '</td></tr>'
            . '<tr><td style="padding:10px 0;border-bottom:1px solid #f1f5f9;color:#64748b;vertical-align:top;">Страница</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:13px;">' . $source_html . '</td></tr>'
            . '<tr><td style="padding:10px 0;color:#64748b;vertical-align:top;">Дата и время</td>'
            . '<td style="padding:10px 0;font-size:13px;color:#475569;">' . $date_str . '</td></tr>'
            . '</table>'
            . $admin_btn
            . '</div></div></body></html>';
    }

    /**
     * Отправить уведомление о заявке, если Email-оповещения включены в настройках.
     */
    public static function send_lead_notification(array $lead): array
    {
        if (Settings::get('email_notify_enabled', '0') !== '1') {
            return [
                'success'    => false,
                'skipped'    => true,
                'recipients' => [],
                'error'      => 'Уведомления по Email отключены в настройках',
                'elapsed_ms' => 0.0,
            ];
        }

        $name    = trim((string) ($lead['name'] ?? ''));
        $phone   = trim((string) ($lead['phone'] ?? ''));
        $subject = sprintf(
            'Новая заявка с сайта %s: %s (%s)',
            Settings::get('site_name', 'РКК Земля'),
            $name !== '' ? $name : 'Клиент',
            $phone
        );

        return self::send_html($subject, self::format_lead_html($lead));
    }

    /**
     * Отправить тестовое письмо на все настроенные адреса получателей.
     */
    public static function send_test(): array
    {
        $site_name = Settings::get('site_name', 'РКК Земля');
        $subject   = 'Тест уведомлений о заявках — ' . $site_name;
        $html      = self::format_lead_html([
            'id'         => 0,
            'name'       => 'Тестовая проверка связи',
            'phone'      => Settings::get('site_phone', '+7 (909) 793-93-11'),
            'comment'    => 'Если вы видите это письмо — отправка уведомлений о заявках через SMTP работает корректно!',
            'source_url' => home_url('/'),
        ]);

        return self::send_html($subject, $html);
    }

    /**
     * Отправить HTML-письмо через настроенный SMTP-сервер.
     *
     * @param string[]|null $recipients
     * @return array{success:bool, recipients:string[], error:?string, elapsed_ms:float}
     */
    public static function send_html(string $subject, string $html_body, ?array $recipients = null): array
    {
        $start = microtime(true);

        $to = $recipients ?? self::parse_recipients(Settings::get('email_notify_recipients', ''));
        if ($to === []) {
            return [
                'success'    => false,
                'recipients' => [],
                'error'      => 'Не указано ни одного корректного email-адреса получателя',
                'elapsed_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        }

        $host = trim(Settings::get('smtp_host', ''));
        $port = (int) Settings::get('smtp_port', '465');
        $enc  = strtolower(trim(Settings::get('smtp_encryption', 'ssl')));
        $user = trim(Settings::get('smtp_user', ''));
        $pass = Settings::get('smtp_password', '');

        if ($host === '') {
            return [
                'success'    => false,
                'recipients' => $to,
                'error'      => 'Не задан SMTP-сервер (например, smtp.yandex.ru)',
                'elapsed_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        }

        if ($user === '' || $pass === '') {
            return [
                'success'    => false,
                'recipients' => $to,
                'error'      => 'Не задан SMTP логин (почта отправителя) или пароль приложения',
                'elapsed_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
        }

        $from_email = sanitize_email(trim(Settings::get('smtp_from_email', '')));
        if ($from_email === '' || !is_email($from_email)) {
            $from_email = sanitize_email($user);
        }
        $from_name = trim(Settings::get('smtp_from_name', '')) ?: Settings::get('site_name', 'РКК Земля');

        $mail_error = null;

        $filter_from_email = static fn (): string => $from_email;
        $filter_from_name  = static fn (): string => $from_name;

        $configure = static function ($phpmailer) use ($host, $port, $enc, $user, $pass, $from_email, $from_name): void {
            $phpmailer->isSMTP();
            $phpmailer->Host     = $host;
            $phpmailer->Port     = $port > 0 ? $port : 465;
            $phpmailer->SMTPAuth = true;
            $phpmailer->Username = $user;
            $phpmailer->Password = $pass;
            $phpmailer->Timeout  = 15;
            $phpmailer->CharSet  = 'UTF-8';

            if ($enc === 'ssl') {
                $phpmailer->SMTPSecure  = 'ssl';
                $phpmailer->SMTPAutoTLS = false;
            } elseif ($enc === 'tls') {
                $phpmailer->SMTPSecure  = 'tls';
                $phpmailer->SMTPAutoTLS = true;
            } else {
                $phpmailer->SMTPSecure  = '';
                $phpmailer->SMTPAutoTLS = false;
            }

            if ($from_email !== '' && is_email($from_email)) {
                $phpmailer->setFrom($from_email, $from_name, false);
                $phpmailer->Sender = $from_email;
            }
        };

        $on_failed = static function (WP_Error $error) use (&$mail_error): void {
            $mail_error = $error->get_error_message();
        };

        add_filter('wp_mail_from', $filter_from_email, 999);
        add_filter('wp_mail_from_name', $filter_from_name, 999);
        add_action('phpmailer_init', $configure, 999);
        add_action('wp_mail_failed', $on_failed, 10, 1);

        try {
            $sent = wp_mail(
                $to,
                $subject,
                $html_body,
                ['Content-Type: text/html; charset=UTF-8']
            );
        } catch (\Throwable $e) {
            $sent       = false;
            $mail_error = $e->getMessage();
        } finally {
            remove_filter('wp_mail_from', $filter_from_email, 999);
            remove_filter('wp_mail_from_name', $filter_from_name, 999);
            remove_action('phpmailer_init', $configure, 999);
            remove_action('wp_mail_failed', $on_failed, 10);
        }

        if (!$sent && $mail_error) {
            error_log('[RKK Email_Notifier] Ошибка отправки: ' . $mail_error);
        }

        return [
            'success'    => (bool) $sent,
            'recipients' => $to,
            'error'      => $sent ? null : ($mail_error ?: 'Не удалось отправить письмо через SMTP'),
            'elapsed_ms' => round((microtime(true) - $start) * 1000, 1),
        ];
    }
}
