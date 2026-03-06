<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Activator
{
    public static function activate(): void
    {
        self::create_roles();
        self::create_tables();
        self::set_default_options();
        self::schedule_events();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('alex_lms_daily_cron');
        wp_clear_scheduled_hook('alex_lms_hourly_cron');
        flush_rewrite_rules();
    }

    public static function table_names(): array
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'alex_';

        return [
            'enrollments'        => $prefix . 'enrollments',
            'wishlist'           => $prefix . 'wishlist',
            'cart'               => $prefix . 'cart',
            'orders'             => $prefix . 'orders',
            'order_items'        => $prefix . 'order_items',
            'coupons'            => $prefix . 'coupons',
            'reviews'            => $prefix . 'reviews',
            'course_discussions' => $prefix . 'course_discussions',
            'friendships'        => $prefix . 'friendships',
            'follows'            => $prefix . 'follows',
            'notifications'      => $prefix . 'notifications',
            'chats'              => $prefix . 'chats',
            'chat_members'       => $prefix . 'chat_members',
            'chat_messages'      => $prefix . 'chat_messages',
            'community_members'  => $prefix . 'community_members',
            'activities'         => $prefix . 'activities',
            'activity_comments'  => $prefix . 'activity_comments',
            'activity_likes'     => $prefix . 'activity_likes',
            'reports'            => $prefix . 'reports',
            'logs'               => $prefix . 'logs',
            'security_events'    => $prefix . 'security_events',
            'achievements'       => $prefix . 'achievements',
            'refunds'            => $prefix . 'refunds',
            'payouts'            => $prefix . 'payouts',
            'blocks'             => $prefix . 'blocks',
        ];
    }

    private static function create_roles(): void
    {
        add_role('alex_student', 'Alex Student', [
            'read' => true,
            'upload_files' => true,
        ]);

        add_role('alex_instructor', 'Alex Instructor', [
            'read' => true,
            'upload_files' => true,
            'edit_alex_courses' => true,
            'publish_alex_courses' => true,
            'edit_alex_lessons' => true,
            'publish_alex_lessons' => true,
            'edit_alex_communities' => true,
            'publish_alex_communities' => true,
        ]);

        $admin = get_role('administrator');
        if ($admin) {
            $caps = [
                'edit_alex_courses', 'publish_alex_courses', 'delete_alex_courses', 'edit_others_alex_courses',
                'edit_alex_lessons', 'publish_alex_lessons', 'delete_alex_lessons', 'edit_others_alex_lessons',
                'edit_alex_communities', 'publish_alex_communities', 'delete_alex_communities', 'edit_others_alex_communities',
                'manage_alex_lms'
            ];
            foreach ($caps as $cap) {
                $admin->add_cap($cap);
            }
        }
    }

    private static function set_default_options(): void
    {
        $defaults = [
            'platform_fee_percent'            => 20,
            'refund_percent_under_10'         => 50,
            'refund_threshold_percent'        => 20,
            'review_progress_required'        => 50,
            'community_inactive_days'         => 180,
            'delete_user_after_days'          => 30,
            'max_registrations_per_minute'    => 100,
            'max_api_requests_per_minute'     => 120,
            'max_failed_payments_per_hour'    => 10,
            'max_login_attempts'              => 5,
            'otp_ttl_minutes'                 => 15,
            'instructor_2fa_enabled'          => 1,
            'require_phone_for_reviews'       => 0,
            'trust_newbie_days'               => 10,
            'trust_trusted_days'              => 90,
            'activity_limit_per_hour'         => 30,
            'comment_limit_per_hour'          => 60,
            'bad_words'                       => implode("\n", ['spamword1', 'spamword2', 'идиот', 'дурак']),
            'google_client_id'                => '',
            'google_client_secret'            => '',
            'yandex_client_id'                => '',
            'yandex_client_secret'            => '',
            'vk_client_id'                    => '',
            'vk_client_secret'                => '',
            'paypal_client_id'                => '',
            'paypal_client_secret'            => '',
            'paypal_mode'                     => 'sandbox',
            'stripe_publishable_key'          => '',
            'stripe_secret_key'               => '',
            'default_currency'                => 'USD',
            'enable_demo_gateway'             => 1,
            'jwt_ttl'                         => 86400,
            'site_languages_future'           => 'ru,en,kz',
        ];

        $options = get_option('alex_lms_options', []);
        update_option('alex_lms_options', wp_parse_args($options, $defaults));
        update_option(ALEX_LMS_TABLES_OPTION, self::table_names());
    }

    private static function schedule_events(): void
    {
        if (! wp_next_scheduled('alex_lms_daily_cron')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'alex_lms_daily_cron');
        }
        if (! wp_next_scheduled('alex_lms_hourly_cron')) {
            wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'alex_lms_hourly_cron');
        }
    }

    private static function create_tables(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $t = self::table_names();

        $sql = [];
        $sql[] = "CREATE TABLE {$t['enrollments']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            course_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED DEFAULT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            progress DECIMAL(5,2) NOT NULL DEFAULT 0,
            started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_course (user_id, course_id),
            KEY course_idx (course_id),
            KEY status_idx (status)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['wishlist']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            course_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_course (user_id, course_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['cart']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            course_id BIGINT UNSIGNED NOT NULL,
            coupon_code VARCHAR(100) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_course (user_id, course_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['orders']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            order_key VARCHAR(64) NOT NULL,
            gateway VARCHAR(30) NOT NULL DEFAULT 'demo',
            provider_order_id VARCHAR(191) DEFAULT NULL,
            provider_session_id VARCHAR(191) DEFAULT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            total DECIMAL(10,2) NOT NULL DEFAULT 0,
            discount_total DECIMAL(10,2) NOT NULL DEFAULT 0,
            coupon_code VARCHAR(100) DEFAULT NULL,
            currency VARCHAR(10) NOT NULL DEFAULT 'USD',
            meta LONGTEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            paid_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY order_key (order_key),
            KEY user_idx (user_id),
            KEY status_idx (status)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['order_items']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id BIGINT UNSIGNED NOT NULL,
            course_id BIGINT UNSIGNED NOT NULL,
            instructor_id BIGINT UNSIGNED DEFAULT NULL,
            price DECIMAL(10,2) NOT NULL DEFAULT 0,
            quantity INT NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            KEY order_idx (order_id),
            KEY course_idx (course_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['coupons']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            course_id BIGINT UNSIGNED DEFAULT NULL,
            code VARCHAR(100) NOT NULL,
            discount_type VARCHAR(20) NOT NULL DEFAULT 'percent',
            discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
            expires_at DATETIME DEFAULT NULL,
            usage_limit INT DEFAULT NULL,
            used_count INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY code_idx (code),
            KEY course_idx (course_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['reviews']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            course_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
            content LONGTEXT NOT NULL,
            instructor_reply LONGTEXT DEFAULT NULL,
            ip_address VARCHAR(100) DEFAULT NULL,
            email_hash VARCHAR(64) DEFAULT NULL,
            report_count INT NOT NULL DEFAULT 0,
            is_hidden TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY course_user (course_id, user_id),
            KEY report_idx (report_count)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['course_discussions']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            course_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            parent_id BIGINT UNSIGNED DEFAULT NULL,
            message LONGTEXT NOT NULL,
            attachment_id BIGINT UNSIGNED DEFAULT NULL,
            is_hidden TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY course_idx (course_id),
            KEY parent_idx (parent_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['friendships']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            friend_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY pair_idx (user_id, friend_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['follows']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            instructor_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY follow_idx (user_id, instructor_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['notifications']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(191) NOT NULL,
            message LONGTEXT DEFAULT NULL,
            entity_type VARCHAR(50) DEFAULT NULL,
            entity_id BIGINT UNSIGNED DEFAULT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_read_idx (user_id, is_read)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['chats']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            type VARCHAR(20) NOT NULL DEFAULT 'private',
            title VARCHAR(191) DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            community_id BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY type_idx (type),
            KEY community_idx (community_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['chat_members']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            chat_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            is_muted TINYINT(1) NOT NULL DEFAULT 0,
            joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            last_read_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY chat_user (chat_id, user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['chat_messages']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            chat_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            message LONGTEXT NOT NULL,
            attachment_id BIGINT UNSIGNED DEFAULT NULL,
            is_hidden TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY chat_idx (chat_id),
            KEY user_idx (user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['community_members']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            community_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            paid_until DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY community_user (community_id, user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['activities']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            community_id BIGINT UNSIGNED DEFAULT NULL,
            type VARCHAR(30) NOT NULL DEFAULT 'post',
            content LONGTEXT NOT NULL,
            media_id BIGINT UNSIGNED DEFAULT NULL,
            likes_count INT NOT NULL DEFAULT 0,
            comments_count INT NOT NULL DEFAULT 0,
            is_hidden TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_idx (user_id),
            KEY community_idx (community_id),
            KEY hidden_idx (is_hidden)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['activity_comments']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            activity_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            parent_id BIGINT UNSIGNED DEFAULT NULL,
            content LONGTEXT NOT NULL,
            is_hidden TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY activity_idx (activity_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['activity_likes']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            activity_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY activity_user (activity_id, user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['reports']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reporter_id BIGINT UNSIGNED NOT NULL,
            target_type VARCHAR(30) NOT NULL,
            target_id BIGINT UNSIGNED NOT NULL,
            reason LONGTEXT DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            resolved_at DATETIME DEFAULT NULL,
            resolved_by BIGINT UNSIGNED DEFAULT NULL,
            PRIMARY KEY (id),
            KEY target_idx (target_type, target_id),
            KEY status_idx (status)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['logs']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            action VARCHAR(100) NOT NULL,
            target_type VARCHAR(50) DEFAULT NULL,
            target_id BIGINT UNSIGNED DEFAULT NULL,
            context LONGTEXT DEFAULT NULL,
            ip_address VARCHAR(100) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY action_idx (action),
            KEY user_idx (user_id),
            KEY created_idx (created_at)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['security_events']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            ip_address VARCHAR(100) DEFAULT NULL,
            event_type VARCHAR(100) NOT NULL,
            context LONGTEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_idx (event_type),
            KEY ip_idx (ip_address)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['achievements']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            achievement_key VARCHAR(100) NOT NULL,
            earned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_key (user_id, achievement_key)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['refunds']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            course_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'requested',
            reason LONGTEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY order_idx (order_id),
            KEY user_idx (user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['payouts']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            instructor_id BIGINT UNSIGNED NOT NULL,
            payout_month VARCHAR(20) NOT NULL,
            gross_total DECIMAL(10,2) NOT NULL DEFAULT 0,
            platform_hold DECIMAL(10,2) NOT NULL DEFAULT 0,
            refund_adjustment DECIMAL(10,2) NOT NULL DEFAULT 0,
            tax_total DECIMAL(10,2) NOT NULL DEFAULT 0,
            net_total DECIMAL(10,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY instructor_month (instructor_id, payout_month)
        ) $charset;";

        $sql[] = "CREATE TABLE {$t['blocks']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            blocked_user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY blocker_pair (user_id, blocked_user_id)
        ) $charset;";

        foreach ($sql as $statement) {
            dbDelta($statement);
        }
    }
}
