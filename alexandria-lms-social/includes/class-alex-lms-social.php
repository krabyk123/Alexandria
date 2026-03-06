<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Social
{
    public function __construct()
    {
        add_action('admin_post_alex_friend_action', [$this, 'friend_action']);
        add_action('admin_post_alex_follow_action', [$this, 'follow_action']);
        add_action('admin_post_alex_block_user', [$this, 'block_user']);
        add_action('admin_post_alex_create_chat', [$this, 'create_chat']);
        add_action('admin_post_alex_send_chat_message', [$this, 'send_chat_message']);
        add_action('admin_post_alex_mark_notifications', [$this, 'mark_notifications']);
        add_action('admin_post_alex_create_activity', [$this, 'create_activity']);
        add_action('admin_post_alex_like_activity', [$this, 'like_activity']);
        add_action('admin_post_alex_comment_activity', [$this, 'comment_activity']);
        add_action('admin_post_alex_report', [$this, 'report']);
        add_action('admin_post_alex_create_community', [$this, 'create_or_update_community']);
        add_action('admin_post_alex_join_community', [$this, 'join_community']);
        add_action('admin_post_alex_weekly_broadcast', [$this, 'weekly_broadcast']);
    }

    public static function is_friend(int $user_id, int $friend_id): bool
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$t['friendships']} WHERE ((user_id=%d AND friend_id=%d) OR (user_id=%d AND friend_id=%d)) AND status='accepted'",
            $user_id, $friend_id, $friend_id, $user_id
        ));
    }

    public static function is_blocked(int $user_id, int $blocked_user_id): bool
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['blocks']} WHERE user_id=%d AND blocked_user_id=%d", $user_id, $blocked_user_id));
    }

    public function friend_action(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $current = get_current_user_id();
        $target = absint($_POST['target_user_id'] ?? 0);
        $action = sanitize_key(wp_unslash($_POST['friend_action_type'] ?? 'send'));
        if ($target === $current || self::is_blocked($target, $current)) {
            Alex_LMS_Helpers::flash('Операция недоступна.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if ($action === 'send') {
            $privacy = Alex_LMS_Helpers::get_user_privacy($target, 'add_friends', 'public');
            if ($privacy === 'none') {
                Alex_LMS_Helpers::flash('Пользователь не принимает заявки в друзья.', 'error');
                Alex_LMS_Helpers::redirect_back();
            }
            $wpdb->query($wpdb->prepare("INSERT INTO {$t['friendships']} (user_id,friend_id,status,created_at,updated_at) VALUES (%d,%d,'pending',%s,%s) ON DUPLICATE KEY UPDATE status='pending', updated_at=VALUES(updated_at)", $current, $target, current_time('mysql'), current_time('mysql')));
            Alex_LMS_Helpers::notify($target, 'friend_request', 'Новая заявка в друзья', Alex_LMS_Helpers::user_display_name($current));
            Alex_LMS_Helpers::flash('Заявка отправлена.', 'success');
        } elseif ($action === 'accept') {
            $wpdb->update($t['friendships'], ['status' => 'accepted', 'updated_at' => current_time('mysql')], ['user_id' => $target, 'friend_id' => $current]);
            Alex_LMS_Helpers::notify($target, 'friend_accept', 'Заявка принята', Alex_LMS_Helpers::user_display_name($current));
            Alex_LMS_Helpers::flash('Пользователь добавлен в друзья.', 'success');
        } elseif ($action === 'remove') {
            $wpdb->query($wpdb->prepare("DELETE FROM {$t['friendships']} WHERE (user_id=%d AND friend_id=%d) OR (user_id=%d AND friend_id=%d)", $current, $target, $target, $current));
            Alex_LMS_Helpers::flash('Пользователь удалён из друзей.', 'success');
        }
        Alex_LMS_Helpers::redirect_back();
    }

    public function follow_action(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $user_id = get_current_user_id();
        $instructor_id = absint($_POST['instructor_id'] ?? 0);
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['follows']} WHERE user_id=%d AND instructor_id=%d", $user_id, $instructor_id));
        if ($exists) {
            $wpdb->delete($t['follows'], ['user_id' => $user_id, 'instructor_id' => $instructor_id]);
            Alex_LMS_Helpers::flash('Подписка снята.', 'success');
        } else {
            $wpdb->insert($t['follows'], ['user_id' => $user_id, 'instructor_id' => $instructor_id, 'created_at' => current_time('mysql')]);
            Alex_LMS_Helpers::notify($instructor_id, 'new_follower', 'Новый подписчик', Alex_LMS_Helpers::user_display_name($user_id));
            Alex_LMS_Helpers::flash('Вы подписались на инструктора.', 'success');
        }
        Alex_LMS_Helpers::redirect_back();
    }

    public function block_user(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['blocks']} (user_id, blocked_user_id, created_at) VALUES (%d,%d,%s)", get_current_user_id(), absint($_POST['blocked_user_id'] ?? 0), current_time('mysql')));
        Alex_LMS_Helpers::flash('Пользователь заблокирован.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function create_chat(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $target = absint($_POST['target_user_id'] ?? 0);
        $community_id = absint($_POST['community_id'] ?? 0);
        if ($community_id) {
            $wpdb->insert($t['chats'], ['type' => 'group', 'title' => get_the_title($community_id), 'created_by' => get_current_user_id(), 'community_id' => $community_id, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
            $chat_id = (int) $wpdb->insert_id;
            $members = $wpdb->get_results($wpdb->prepare("SELECT user_id FROM {$t['community_members']} WHERE community_id=%d AND status='active'", $community_id), ARRAY_A) ?: [];
            foreach ($members as $member) {
                $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['chat_members']} (chat_id,user_id,joined_at) VALUES (%d,%d,%s)", $chat_id, $member['user_id'], current_time('mysql')));
            }
            Alex_LMS_Helpers::flash('Групповой чат сообщества создан.', 'success');
            Alex_LMS_Helpers::redirect_back(['chat_id' => $chat_id]);
        }
        if (! Alex_LMS_Helpers::user_can_message(get_current_user_id(), $target)) {
            Alex_LMS_Helpers::flash('Нельзя написать этому пользователю.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $chat_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT cm1.chat_id FROM {$t['chat_members']} cm1 INNER JOIN {$t['chat_members']} cm2 ON cm1.chat_id = cm2.chat_id INNER JOIN {$t['chats']} c ON c.id = cm1.chat_id WHERE c.type='private' AND cm1.user_id=%d AND cm2.user_id=%d LIMIT 1",
            get_current_user_id(),
            $target
        ));
        if (! $chat_id) {
            $wpdb->insert($t['chats'], ['type' => 'private', 'created_by' => get_current_user_id(), 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
            $chat_id = (int) $wpdb->insert_id;
            foreach ([get_current_user_id(), $target] as $memberId) {
                $wpdb->insert($t['chat_members'], ['chat_id' => $chat_id, 'user_id' => $memberId, 'joined_at' => current_time('mysql')]);
            }
        }
        Alex_LMS_Helpers::redirect_back(['chat_id' => $chat_id]);
    }

    public function send_chat_message(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $chat_id = absint($_POST['chat_id'] ?? 0);
        $message = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['message'] ?? ''));
        if (! Alex_LMS_Security::enforce_content_rules($message, get_current_user_id())) {
            Alex_LMS_Helpers::flash('Сообщение отклонено модерацией.', 'error');
            Alex_LMS_Helpers::redirect_back(['chat_id' => $chat_id]);
        }
        $member = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['chat_members']} WHERE chat_id=%d AND user_id=%d", $chat_id, get_current_user_id()));
        if (! $member) {
            wp_die('Forbidden');
        }
        $attachment = Alex_LMS_Helpers::get_upload_attachment_id('attachment');
        $wpdb->insert($t['chat_messages'], ['chat_id' => $chat_id, 'user_id' => get_current_user_id(), 'message' => $message, 'attachment_id' => $attachment ?: null, 'created_at' => current_time('mysql')]);
        $wpdb->update($t['chats'], ['updated_at' => current_time('mysql')], ['id' => $chat_id]);
        $others = $wpdb->get_results($wpdb->prepare("SELECT user_id FROM {$t['chat_members']} WHERE chat_id=%d AND user_id != %d", $chat_id, get_current_user_id()), ARRAY_A) ?: [];
        foreach ($others as $other) {
            Alex_LMS_Helpers::notify((int) $other['user_id'], 'chat_message', 'Новое сообщение', $message, 'chat', $chat_id);
        }
        Alex_LMS_Helpers::redirect_back(['chat_id' => $chat_id]);
    }

    public function mark_notifications(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $wpdb->query($wpdb->prepare("UPDATE {$t['notifications']} SET is_read=1 WHERE user_id=%d", get_current_user_id()));
        Alex_LMS_Helpers::redirect_back();
    }

    public function create_activity(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        if (Alex_LMS_Security::hit_rate_limit('activity', (int) Alex_LMS_Helpers::option('activity_limit_per_hour', 30), HOUR_IN_SECONDS, (string) get_current_user_id())) {
            Alex_LMS_Helpers::flash('Превышен лимит публикаций.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $content = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['content'] ?? ''));
        if (! Alex_LMS_Security::enforce_content_rules($content, get_current_user_id())) {
            Alex_LMS_Helpers::flash('Пост отклонён модерацией.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $community_id = absint($_POST['community_id'] ?? 0);
        $type = sanitize_key(wp_unslash($_POST['type'] ?? 'post'));
        $media = Alex_LMS_Helpers::get_upload_attachment_id('media');
        $wpdb->insert($t['activities'], ['user_id' => get_current_user_id(), 'community_id' => $community_id ?: null, 'type' => $type, 'content' => $content, 'media_id' => $media ?: null, 'created_at' => current_time('mysql')]);
        $postId = (int) $wpdb->insert_id;
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['activities']} WHERE user_id=%d", get_current_user_id()));
        if ($count >= 10) {
            Alex_LMS_Helpers::award_achievement(get_current_user_id(), 'social_activist');
        }
        Alex_LMS_Helpers::flash('Публикация создана.', 'success');
        Alex_LMS_Helpers::redirect_back(['activity_id' => $postId]);
    }

    public function like_activity(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $activity_id = absint($_POST['activity_id'] ?? 0);
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['activity_likes']} WHERE activity_id=%d AND user_id=%d", $activity_id, get_current_user_id()));
        if ($exists) {
            $wpdb->delete($t['activity_likes'], ['activity_id' => $activity_id, 'user_id' => get_current_user_id()]);
            $wpdb->query($wpdb->prepare("UPDATE {$t['activities']} SET likes_count = GREATEST(likes_count-1,0) WHERE id=%d", $activity_id));
        } else {
            $wpdb->insert($t['activity_likes'], ['activity_id' => $activity_id, 'user_id' => get_current_user_id(), 'created_at' => current_time('mysql')]);
            $wpdb->query($wpdb->prepare("UPDATE {$t['activities']} SET likes_count = likes_count+1 WHERE id=%d", $activity_id));
            $author = (int) $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$t['activities']} WHERE id=%d", $activity_id));
            if ($author && $author !== get_current_user_id()) {
                Alex_LMS_Helpers::notify($author, 'activity_like', 'Лайк на публикацию', Alex_LMS_Helpers::user_display_name(get_current_user_id()), 'activity', $activity_id);
            }
        }
        $activity = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['activities']} WHERE id=%d", $activity_id), ARRAY_A);
        if ($activity && (int) $activity['likes_count'] >= 100) {
            Alex_LMS_Helpers::award_achievement((int) $activity['user_id'], 'popular_author');
        }
        Alex_LMS_Helpers::redirect_back();
    }

    public function comment_activity(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        if (Alex_LMS_Security::hit_rate_limit('activity_comments', (int) Alex_LMS_Helpers::option('comment_limit_per_hour', 60), HOUR_IN_SECONDS, (string) get_current_user_id())) {
            Alex_LMS_Helpers::flash('Превышен лимит комментариев.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $activity_id = absint($_POST['activity_id'] ?? 0);
        $content = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['content'] ?? ''));
        if (! Alex_LMS_Security::enforce_content_rules($content, get_current_user_id())) {
            Alex_LMS_Helpers::flash('Комментарий отклонён модерацией.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $wpdb->insert($t['activity_comments'], ['activity_id' => $activity_id, 'user_id' => get_current_user_id(), 'parent_id' => absint($_POST['parent_id'] ?? 0) ?: null, 'content' => $content, 'created_at' => current_time('mysql')]);
        $wpdb->query($wpdb->prepare("UPDATE {$t['activities']} SET comments_count = comments_count+1 WHERE id=%d", $activity_id));
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['activity_comments']} WHERE user_id=%d", get_current_user_id()));
        if ($count >= 50) {
            Alex_LMS_Helpers::award_achievement(get_current_user_id(), 'helper');
        }
        $author = (int) $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$t['activities']} WHERE id=%d", $activity_id));
        if ($author && $author !== get_current_user_id()) {
            Alex_LMS_Helpers::notify($author, 'activity_comment', 'Новый комментарий к публикации', Alex_LMS_Helpers::user_display_name(get_current_user_id()), 'activity', $activity_id);
        }
        Alex_LMS_Helpers::redirect_back();
    }

    public function report(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $targetType = sanitize_key(wp_unslash($_POST['target_type'] ?? ''));
        $targetId = absint($_POST['target_id'] ?? 0);
        $reason = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['reason'] ?? ''));
        $wpdb->insert($t['reports'], ['reporter_id' => get_current_user_id(), 'target_type' => $targetType, 'target_id' => $targetId, 'reason' => $reason, 'status' => 'open', 'created_at' => current_time('mysql')]);
        if ($targetType === 'review') {
            $wpdb->query($wpdb->prepare("UPDATE {$t['reviews']} SET report_count = report_count+1 WHERE id=%d", $targetId));
        }
        Alex_LMS_Helpers::flash('Жалоба отправлена.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function create_or_update_community(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $community_id = absint($_POST['community_id'] ?? 0);
        $postData = [
            'post_type' => 'alex_community',
            'post_title' => sanitize_text_field(wp_unslash($_POST['title'] ?? '')),
            'post_content' => wp_kses_post(wp_unslash($_POST['description'] ?? '')),
            'post_excerpt' => sanitize_textarea_field(wp_unslash($_POST['excerpt'] ?? '')),
            'post_status' => 'publish',
            'post_author' => get_current_user_id(),
        ];
        if ($community_id) {
            $postData['ID'] = $community_id;
            $community_id = wp_update_post($postData, true);
        } else {
            $community_id = wp_insert_post($postData, true);
        }
        if (is_wp_error($community_id)) {
            Alex_LMS_Helpers::flash($community_id->get_error_message(), 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $thumb = Alex_LMS_Helpers::get_upload_attachment_id('cover');
        if ($thumb) {
            set_post_thumbnail($community_id, $thumb);
        }
        update_post_meta($community_id, '_alex_price', (float) ($_POST['price'] ?? 0));
        update_post_meta($community_id, '_alex_is_paid', ! empty($_POST['is_paid']) ? 1 : 0);
        update_post_meta($community_id, '_alex_private_mode', ! empty($_POST['private_mode']) ? 1 : 0);
        update_post_meta($community_id, '_alex_category', sanitize_text_field(wp_unslash($_POST['category'] ?? '')));
        update_post_meta($community_id, '_alex_max_members', absint($_POST['max_members'] ?? 0));
        Alex_LMS_Helpers::flash('Сообщество сохранено.', 'success');
        Alex_LMS_Helpers::redirect_back(['community_id' => $community_id]);
    }

    public function join_community(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $community_id = absint($_POST['community_id'] ?? 0);
        $community = get_post($community_id);
        if (! $community || $community->post_type !== 'alex_community') {
            Alex_LMS_Helpers::flash('Сообщество не найдено.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if (! get_user_meta(get_current_user_id(), 'alex_email_verified', true)) {
            Alex_LMS_Helpers::flash('Вступление доступно только верифицированным пользователям.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $isPaid = (int) get_post_meta($community_id, '_alex_is_paid', true) === 1;
        if ($isPaid && empty($_POST['paid_pass'])) {
            Alex_LMS_Helpers::flash('Для платного сообщества требуется подтверждённая оплата.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['community_members']} (community_id,user_id,status,paid_until,created_at) VALUES (%d,%d,'active',%s,%s)", $community_id, get_current_user_id(), $isPaid ? gmdate('Y-m-d H:i:s', strtotime('+30 days')) : null, current_time('mysql')));
        $chatId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['chats']} WHERE community_id=%d LIMIT 1", $community_id));
        if ($chatId) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['chat_members']} (chat_id,user_id,joined_at) VALUES (%d,%d,%s)", $chatId, get_current_user_id(), current_time('mysql')));
        }
        Alex_LMS_Helpers::flash('Вы вступили в сообщество.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function weekly_broadcast(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $message = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['message'] ?? ''));
        $followers = $wpdb->get_results($wpdb->prepare("SELECT user_id FROM {$t['follows']} WHERE instructor_id=%d", get_current_user_id()), ARRAY_A) ?: [];
        foreach ($followers as $row) {
            Alex_LMS_Helpers::notify((int) $row['user_id'], 'weekly_broadcast', 'Сообщение от инструктора', $message);
        }
        Alex_LMS_Helpers::flash('Рассылка отправлена подписчикам.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }
}
