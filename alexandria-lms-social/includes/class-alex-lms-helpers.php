<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Helpers
{
    public static function options(): array
    {
        return get_option('alex_lms_options', []);
    }

    public static function option(string $key, $default = null)
    {
        $options = self::options();
        return $options[$key] ?? $default;
    }

    public static function tables(): array
    {
        return get_option(ALEX_LMS_TABLES_OPTION, Alex_LMS_Activator::table_names());
    }

    public static function nonce_field(string $action = ALEX_LMS_NONCE_ACTION): string
    {
        return wp_nonce_field($action, 'alex_nonce', true, false);
    }

    public static function verify_nonce(string $field = 'alex_nonce', string $action = ALEX_LMS_NONCE_ACTION): bool
    {
        return isset($_REQUEST[$field]) && wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST[$field])), $action);
    }

    public static function current_user_role(): string
    {
        $user = wp_get_current_user();
        if (! $user || empty($user->roles)) {
            return 'guest';
        }
        return (string) $user->roles[0];
    }

    public static function user_is_instructor(int $user_id = 0): bool
    {
        $user = $user_id ? get_user_by('id', $user_id) : wp_get_current_user();
        return $user && in_array('alex_instructor', (array) $user->roles, true);
    }

    public static function user_display_name(int $user_id): string
    {
        $user = get_user_by('id', $user_id);
        if (! $user) {
            return __('Unknown user', 'alexandria-lms-social');
        }
        return $user->display_name ?: $user->user_login;
    }

    public static function avatar_html(int $user_id, int $size = 64, string $class = 'alex-user-avatar'): string
    {
        return get_avatar($user_id, $size, '', self::user_display_name($user_id), ['class' => $class]);
    }

    public static function log(string $action, ?int $user_id = null, ?string $target_type = null, ?int $target_id = null, array $context = []): void
    {
        global $wpdb;
        $t = self::tables();
        $wpdb->insert($t['logs'], [
            'user_id'     => $user_id ?: get_current_user_id(),
            'action'      => $action,
            'target_type' => $target_type,
            'target_id'   => $target_id,
            'context'     => wp_json_encode($context),
            'ip_address'  => self::user_ip(),
            'created_at'  => current_time('mysql'),
        ]);
    }

    public static function security_event(string $event_type, array $context = [], ?int $user_id = null): void
    {
        global $wpdb;
        $t = self::tables();
        $wpdb->insert($t['security_events'], [
            'user_id'     => $user_id ?: get_current_user_id(),
            'ip_address'  => self::user_ip(),
            'event_type'  => $event_type,
            'context'     => wp_json_encode($context),
            'created_at'  => current_time('mysql'),
        ]);
    }

    public static function notify(int $user_id, string $type, string $title, string $message = '', ?string $entity_type = null, ?int $entity_id = null): void
    {
        global $wpdb;
        $t = self::tables();
        $wpdb->insert($t['notifications'], [
            'user_id'     => $user_id,
            'type'        => $type,
            'title'       => $title,
            'message'     => $message,
            'entity_type' => $entity_type,
            'entity_id'   => $entity_id,
            'created_at'  => current_time('mysql'),
        ]);
    }

    public static function user_ip(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            if (! empty($_SERVER[$key])) {
                $value = sanitize_text_field(wp_unslash($_SERVER[$key]));
                return trim(explode(',', $value)[0]);
            }
        }
        return '0.0.0.0';
    }

    public static function sanitize_textarea(string $value): string
    {
        return trim(wp_kses_post(wp_unslash($value)));
    }

    public static function render_stars(float $rating): string
    {
        $rating = max(0, min(5, $rating));
        $html = '<span class="alex-rating alex-rating--' . esc_attr((string) round($rating)) . '">';
        for ($i = 1; $i <= 5; $i++) {
            $html .= '<span class="alex-rating__star">' . ($i <= round($rating) ? '★' : '☆') . '</span>';
        }
        $html .= '</span>';
        return $html;
    }

    public static function percent(float $value, float $total): float
    {
        if ($total <= 0) {
            return 0;
        }
        return round(($value / $total) * 100, 2);
    }

    public static function money(float $amount): string
    {
        $currency = self::option('default_currency', 'USD');
        return sprintf('%s %s', number_format_i18n($amount, 2), esc_html($currency));
    }

    public static function profanity_found(string $text): bool
    {
        $badWords = preg_split('/\r\n|\r|\n/', (string) self::option('bad_words', ''), -1, PREG_SPLIT_NO_EMPTY);
        $text = mb_strtolower($text);
        foreach ($badWords as $word) {
            $word = trim(mb_strtolower($word));
            if ($word !== '' && str_contains($text, $word)) {
                return true;
            }
        }
        return false;
    }

    public static function trust_status(int $user_id): array
    {
        $user = get_user_by('id', $user_id);
        if (! $user) {
            return ['key' => 'guest', 'label' => 'Гость'];
        }
        $registered = strtotime($user->user_registered ?: current_time('mysql'));
        $days = floor((time() - $registered) / DAY_IN_SECONDS);
        if ($days >= (int) self::option('trust_trusted_days', 90)) {
            return ['key' => 'trusted', 'label' => '⭐ Доверенный'];
        }
        if ($days >= (int) self::option('trust_newbie_days', 10)) {
            return ['key' => 'regular', 'label' => '🏅 Обычный'];
        }
        return ['key' => 'newbie', 'label' => '🔰 Новичок'];
    }

    public static function can_leave_review(int $user_id, int $course_id): bool
    {
        $progress = Alex_LMS_Courses::get_progress($user_id, $course_id);
        $required = (float) self::option('review_progress_required', 50);
        $contactVerified = get_user_meta($user_id, 'alex_email_verified', true) || get_user_meta($user_id, 'alex_phone_verified', true);
        if (self::option('require_phone_for_reviews', 0)) {
            $contactVerified = (bool) get_user_meta($user_id, 'alex_phone_verified', true);
        }
        return $progress >= $required && $contactVerified;
    }

    public static function json_response(bool $success, string $message = '', array $data = []): void
    {
        wp_send_json([
            'success' => $success,
            'message' => $message,
            'data'    => $data,
        ]);
    }

    public static function get_upload_attachment_id(string $field): int
    {
        if (empty($_FILES[$field]['name'])) {
            return 0;
        }
        if (! function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }
        $attachment_id = media_handle_upload($field, 0);
        return is_wp_error($attachment_id) ? 0 : (int) $attachment_id;
    }

    public static function redirect_back(array $args = []): void
    {
        $url = wp_get_referer() ?: home_url('/');
        if (! empty($args)) {
            $url = add_query_arg($args, $url);
        }
        wp_safe_redirect($url);
        exit;
    }

    public static function flash(string $message, string $type = 'success'): void
    {
        if (! session_id() && ! headers_sent()) {
            session_start();
        }
        $_SESSION['alex_flash'][] = [
            'message' => $message,
            'type'    => $type,
        ];
    }

    public static function flash_messages(): string
    {
        if (! session_id() && ! headers_sent()) {
            session_start();
        }
        $messages = $_SESSION['alex_flash'] ?? [];
        unset($_SESSION['alex_flash']);
        if (empty($messages)) {
            return '';
        }
        $html = '<div class="alex-flashes">';
        foreach ($messages as $item) {
            $html .= '<div class="alex-flash alex-flash--' . esc_attr($item['type']) . '">' . esc_html($item['message']) . '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    public static function breadcrumb(string $label): string
    {
        return '<div class="alex-breadcrumb"><span class="alex-breadcrumb__item">Alexandria</span><span class="alex-breadcrumb__sep">/</span><span class="alex-breadcrumb__item alex-breadcrumb__item--current">' . esc_html($label) . '</span></div>';
    }

    public static function get_user_bio(int $user_id): string
    {
        return (string) get_user_meta($user_id, 'alex_bio', true);
    }

    public static function get_user_status(int $user_id): string
    {
        return (string) get_user_meta($user_id, 'alex_status', true);
    }

    public static function get_user_privacy(int $user_id, string $key, string $default = 'public'): string
    {
        return (string) get_user_meta($user_id, 'alex_privacy_' . $key, true) ?: $default;
    }

    public static function user_can_message(int $from_user, int $to_user): bool
    {
        if ($from_user === $to_user) {
            return false;
        }
        return ! Alex_LMS_Social::is_blocked($to_user, $from_user) && ! Alex_LMS_Social::is_blocked($from_user, $to_user);
    }

    public static function get_achievement_defs(): array
    {
        return [
            'first_course'      => ['label' => 'Первый курс', 'description' => 'За первую покупку курса'],
            'excellent_student' => ['label' => 'Отличный студент', 'description' => 'За 5 завершённых курсов'],
            'mentor'            => ['label' => 'Наставник', 'description' => 'Для инструктора с рейтингом 4+'],
            'social_activist'   => ['label' => 'Социальный активист', 'description' => 'За 10 публикаций'],
            'helper'            => ['label' => 'Помощник', 'description' => 'За 50 комментариев'],
            'popular_author'    => ['label' => 'Популярный автор', 'description' => 'За 100+ лайков на публикации'],
        ];
    }

    public static function award_achievement(int $user_id, string $achievement_key): void
    {
        global $wpdb;
        $t = self::tables();
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$t['achievements']} (user_id, achievement_key, earned_at) VALUES (%d, %s, %s)",
            $user_id,
            $achievement_key,
            current_time('mysql')
        ));
    }

    public static function user_achievements(int $user_id): array
    {
        global $wpdb;
        $t = self::tables();
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['achievements']} WHERE user_id = %d ORDER BY earned_at DESC", $user_id), ARRAY_A) ?: [];
    }

    public static function hmac_jwt(array $payload): string
    {
        $header = ['typ' => 'JWT', 'alg' => 'HS256'];
        $segments = [
            self::base64url_encode(wp_json_encode($header)),
            self::base64url_encode(wp_json_encode($payload)),
        ];
        $signature = hash_hmac('sha256', implode('.', $segments), wp_salt('auth'), true);
        $segments[] = self::base64url_encode($signature);
        return implode('.', $segments);
    }

    public static function parse_jwt(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $payload, $sig] = $parts;
        $expected = self::base64url_encode(hash_hmac('sha256', $header . '.' . $payload, wp_salt('auth'), true));
        if (! hash_equals($expected, $sig)) {
            return null;
        }
        $data = json_decode(self::base64url_decode($payload), true);
        if (! is_array($data)) {
            return null;
        }
        if (! empty($data['exp']) && time() > (int) $data['exp']) {
            return null;
        }
        return $data;
    }

    public static function base64url_encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function base64url_decode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/')) ?: '';
    }
}
