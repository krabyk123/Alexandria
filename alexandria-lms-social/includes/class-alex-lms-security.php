<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Security
{
    public function __construct()
    {
        add_action('init', [$this, 'maybe_start_session'], 1);
        add_action('alex_lms_daily_cron', [$this, 'daily_tasks']);
        add_action('alex_lms_hourly_cron', [$this, 'hourly_tasks']);
        add_action('init', [$this, 'handle_front_actions']);
    }

    public function maybe_start_session(): void
    {
        if (! session_id() && ! headers_sent()) {
            session_start();
        }
    }

    public static function rate_limit_key(string $bucket, ?string $subject = null): string
    {
        $subject = $subject ?: Alex_LMS_Helpers::user_ip();
        return 'alex_rl_' . md5($bucket . '|' . $subject);
    }

    public static function hit_rate_limit(string $bucket, int $limit, int $windowSeconds, ?string $subject = null): bool
    {
        $key = self::rate_limit_key($bucket, $subject);
        $data = get_transient($key);
        $data = is_array($data) ? $data : ['count' => 0, 'start' => time()];
        if (time() - (int) $data['start'] > $windowSeconds) {
            $data = ['count' => 0, 'start' => time()];
        }
        $data['count']++;
        set_transient($key, $data, $windowSeconds);
        return (int) $data['count'] > $limit;
    }

    public static function registration_blocked(): bool
    {
        return self::hit_rate_limit('reg', (int) Alex_LMS_Helpers::option('max_registrations_per_minute', 100), MINUTE_IN_SECONDS);
    }

    public static function api_blocked(): bool
    {
        return self::hit_rate_limit('api', (int) Alex_LMS_Helpers::option('max_api_requests_per_minute', 120), MINUTE_IN_SECONDS);
    }

    public static function login_attempts_exceeded(string $email): bool
    {
        return self::hit_rate_limit('login:' . strtolower($email), (int) Alex_LMS_Helpers::option('max_login_attempts', 5), HOUR_IN_SECONDS, Alex_LMS_Helpers::user_ip() . '|' . strtolower($email));
    }

    public static function failed_payment_limit_reached(): bool
    {
        return self::hit_rate_limit('payment_fail', (int) Alex_LMS_Helpers::option('max_failed_payments_per_hour', 10), HOUR_IN_SECONDS);
    }

    public static function user_banned(int $user_id): bool
    {
        $until = get_user_meta($user_id, 'alex_banned_until', true);
        return $until && strtotime((string) $until) > time();
    }

    public static function maybe_warn_and_ban(int $user_id, string $reason = '', int $days = 0): void
    {
        $warnings = (int) get_user_meta($user_id, 'alex_warning_count', true);
        $warnings++;
        update_user_meta($user_id, 'alex_warning_count', $warnings);
        Alex_LMS_Helpers::notify($user_id, 'warning', 'Предупреждение', $reason ?: 'Обнаружена подозрительная активность');
        if ($warnings >= 3 || $days > 0) {
            $days = $days ?: 7;
            update_user_meta($user_id, 'alex_banned_until', gmdate('Y-m-d H:i:s', time() + ($days * DAY_IN_SECONDS)));
            Alex_LMS_Helpers::notify($user_id, 'ban', 'Аккаунт временно ограничен', 'Срок блокировки: ' . $days . ' дней');
        }
    }

    public static function enforce_content_rules(string $text, int $user_id = 0): bool
    {
        if (Alex_LMS_Helpers::profanity_found($text)) {
            if ($user_id) {
                self::maybe_warn_and_ban($user_id, 'Нецензурная лексика или спам');
            }
            return false;
        }
        return true;
    }

    public function daily_tasks(): void
    {
        $this->cleanup_deleted_accounts();
        $this->archive_inactive_communities();
        $this->process_trust_levels();
        $this->generate_monthly_payouts();
    }

    public function hourly_tasks(): void
    {
        $this->notify_report_thresholds();
    }

    private function cleanup_deleted_accounts(): void
    {
        $users = get_users([
            'meta_key' => 'alex_delete_requested_at',
            'meta_compare' => 'EXISTS',
            'number' => 200,
        ]);
        $days = (int) Alex_LMS_Helpers::option('delete_user_after_days', 30);
        foreach ($users as $user) {
            $requested = strtotime((string) get_user_meta($user->ID, 'alex_delete_requested_at', true));
            if ($requested && (time() - $requested) >= $days * DAY_IN_SECONDS) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user->ID);
            }
        }
    }

    private function archive_inactive_communities(): void
    {
        $days = (int) Alex_LMS_Helpers::option('community_inactive_days', 180);
        $communities = get_posts([
            'post_type' => 'alex_community',
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'date_query' => [[
                'column' => 'post_modified_gmt',
                'before' => gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS)),
            ]],
        ]);
        foreach ($communities as $community) {
            wp_update_post(['ID' => $community->ID, 'post_status' => 'draft']);
            Alex_LMS_Helpers::log('community_auto_archived', 0, 'community', (int) $community->ID);
        }
    }

    private function process_trust_levels(): void
    {
        foreach (get_users(['number' => 300]) as $user) {
            $status = Alex_LMS_Helpers::trust_status($user->ID);
            update_user_meta($user->ID, 'alex_trust_status', $status['key']);
        }
    }

    private function generate_monthly_payouts(): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $month = gmdate('Y-m');
        $instructors = get_users(['role' => 'alex_instructor', 'number' => 500]);
        foreach ($instructors as $instructor) {
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['payouts']} WHERE instructor_id = %d AND payout_month = %s", $instructor->ID, $month));
            if ($exists) {
                continue;
            }
            $items = $wpdb->get_results($wpdb->prepare(
                "SELECT oi.price, oi.order_id FROM {$t['order_items']} oi INNER JOIN {$t['orders']} o ON o.id = oi.order_id WHERE oi.instructor_id = %d AND o.status = 'paid' AND DATE_FORMAT(o.paid_at, '%%Y-%%m') = %s",
                $instructor->ID,
                $month
            ), ARRAY_A) ?: [];
            $gross = 0.0;
            foreach ($items as $item) {
                $gross += (float) $item['price'];
            }
            if ($gross <= 0) {
                continue;
            }
            $platformHold = round($gross * ((float) Alex_LMS_Helpers::option('platform_fee_percent', 20) / 100), 2);
            $tax = 0.0;
            $refunds = 0.0;
            $wpdb->insert($t['payouts'], [
                'instructor_id'     => $instructor->ID,
                'payout_month'      => $month,
                'gross_total'       => $gross,
                'platform_hold'     => $platformHold,
                'refund_adjustment' => $refunds,
                'tax_total'         => $tax,
                'net_total'         => max(0, $gross - $platformHold - $tax - $refunds),
                'status'            => 'pending',
                'created_at'        => current_time('mysql'),
            ]);
        }
    }

    private function notify_report_thresholds(): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results("SELECT target_type, target_id, COUNT(*) AS report_count FROM {$t['reports']} WHERE status = 'open' GROUP BY target_type, target_id HAVING COUNT(*) >= 5", ARRAY_A) ?: [];
        foreach ($rows as $row) {
            $admins = get_users(['role' => 'administrator']);
            foreach ($admins as $admin) {
                Alex_LMS_Helpers::notify((int) $admin->ID, 'admin_report', 'Нужно вмешательство модератора', sprintf('Объект %s #%d получил %d+ жалоб.', $row['target_type'], $row['target_id'], $row['report_count']));
            }
        }
    }

    public function handle_front_actions(): void
    {
        if (empty($_GET['alex_unban_self']) || ! is_user_logged_in()) {
            return;
        }
        delete_user_meta(get_current_user_id(), 'alex_banned_until');
        Alex_LMS_Helpers::redirect_back(['alex_notice' => 'self_unban_removed']);
    }
}
