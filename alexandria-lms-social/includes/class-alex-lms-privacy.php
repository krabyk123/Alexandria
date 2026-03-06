<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Privacy
{
    public function __construct()
    {
        add_action('admin_post_alex_export_data', [$this, 'export_data']);
        add_action('admin_post_alex_request_delete_account', [$this, 'request_delete']);
    }

    public function export_data(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $user_id = get_current_user_id();
        $data = [
            'profile' => [
                'id' => $user_id,
                'email' => wp_get_current_user()->user_email,
                'name' => wp_get_current_user()->display_name,
                'status' => get_user_meta($user_id, 'alex_status', true),
                'bio' => get_user_meta($user_id, 'alex_bio', true),
                'phone' => get_user_meta($user_id, 'alex_phone', true),
                'privacy' => [
                    'add_friends' => get_user_meta($user_id, 'alex_privacy_add_friends', true),
                    'friend_list' => get_user_meta($user_id, 'alex_privacy_friend_list', true),
                ],
            ],
            'enrollments' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['enrollments']} WHERE user_id=%d", $user_id), ARRAY_A),
            'orders' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE user_id=%d", $user_id), ARRAY_A),
            'wishlist' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['wishlist']} WHERE user_id=%d", $user_id), ARRAY_A),
            'friends' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['friendships']} WHERE user_id=%d OR friend_id=%d", $user_id, $user_id), ARRAY_A),
            'notifications' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['notifications']} WHERE user_id=%d", $user_id), ARRAY_A),
            'activities' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['activities']} WHERE user_id=%d", $user_id), ARRAY_A),
            'comments' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['activity_comments']} WHERE user_id=%d", $user_id), ARRAY_A),
            'reviews' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['reviews']} WHERE user_id=%d", $user_id), ARRAY_A),
            'achievements' => Alex_LMS_Helpers::user_achievements($user_id),
        ];
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename=alexandria-user-' . $user_id . '.json');
        echo wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    public function request_delete(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        update_user_meta(get_current_user_id(), 'alex_delete_requested_at', current_time('mysql'));
        Alex_LMS_Helpers::flash('Запрос на удаление аккаунта принят. Данные будут удалены через 30 дней.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }
}
