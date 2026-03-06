<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Admin
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_post_alex_admin_user_action', [$this, 'user_action']);
        add_action('admin_post_alex_admin_content_action', [$this, 'content_action']);
        add_action('admin_post_alex_admin_finance_action', [$this, 'finance_action']);
    }

    public function menu(): void
    {
        add_menu_page('Alexandria LMS', 'Alexandria LMS', 'manage_alex_lms', 'alex-lms', [$this, 'dashboard'], 'dashicons-welcome-learn-more', 26);
        add_submenu_page('alex-lms', 'Users', 'Users', 'manage_alex_lms', 'alex-lms-users', [$this, 'users']);
        add_submenu_page('alex-lms', 'Courses', 'Courses', 'manage_alex_lms', 'alex-lms-courses', [$this, 'courses']);
        add_submenu_page('alex-lms', 'Moderation', 'Moderation', 'manage_alex_lms', 'alex-lms-moderation', [$this, 'moderation']);
        add_submenu_page('alex-lms', 'Finance', 'Finance', 'manage_alex_lms', 'alex-lms-finance', [$this, 'finance']);
        add_submenu_page('alex-lms', 'Logs', 'Logs', 'manage_alex_lms', 'alex-lms-logs', [$this, 'logs']);
        add_submenu_page('alex-lms', 'Settings', 'Settings', 'manage_alex_lms', 'alex-lms-settings', [$this, 'settings']);
    }

    public function dashboard(): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $users = count_users();
        $newUsers = $wpdb->get_results("SELECT DATE(user_registered) d, COUNT(*) c FROM {$wpdb->users} GROUP BY DATE(user_registered) ORDER BY d DESC LIMIT 7", ARRAY_A) ?: [];
        $sales = $wpdb->get_results("SELECT DATE(paid_at) d, SUM(total) total FROM {$t['orders']} WHERE status='paid' GROUP BY DATE(paid_at) ORDER BY d DESC LIMIT 7", ARRAY_A) ?: [];
        $topCourses = get_posts(['post_type' => 'alex_course', 'posts_per_page' => 5, 'orderby' => 'meta_value_num', 'meta_key' => '_alex_students_count', 'order' => 'DESC']);
        $topInstructors = $wpdb->get_results("SELECT post_author instructor_id, COUNT(*) c FROM {$wpdb->posts} WHERE post_type='alex_course' AND post_status='publish' GROUP BY post_author ORDER BY c DESC LIMIT 5", ARRAY_A) ?: [];
        $reports = $wpdb->get_results("SELECT * FROM {$t['reports']} WHERE status='open' ORDER BY created_at DESC LIMIT 5", ARRAY_A) ?: [];
        echo '<div class="wrap"><h1>Alexandria LMS Dashboard</h1>';
        echo '<div class="alex-admin-cards">';
        echo '<div class="alex-admin-card"><strong>Users</strong><div>' . esc_html((string) ($users['total_users'] ?? 0)) . '</div></div>';
        echo '<div class="alex-admin-card"><strong>Courses</strong><div>' . esc_html((string) wp_count_posts('alex_course')->publish) . '</div></div>';
        echo '<div class="alex-admin-card"><strong>Communities</strong><div>' . esc_html((string) wp_count_posts('alex_community')->publish) . '</div></div>';
        echo '<div class="alex-admin-card"><strong>Open reports</strong><div>' . esc_html((string) count($reports)) . '</div></div>';
        echo '</div>';
        echo '<h2>New users (last 7 days)</h2>' . $this->simple_bar_chart($newUsers, 'd', 'c');
        echo '<h2>Sales (last 7 days)</h2>' . $this->simple_bar_chart($sales, 'd', 'total');
        echo '<h2>Open reports</h2><table class="widefat"><thead><tr><th>ID</th><th>Target</th><th>Reason</th><th>Status</th></tr></thead><tbody>';
        foreach ($reports as $report) {
            echo '<tr><td>' . esc_html((string) $report['id']) . '</td><td>' . esc_html($report['target_type'] . ' #' . $report['target_id']) . '</td><td>' . esc_html(wp_trim_words((string) $report['reason'], 10)) . '</td><td>' . esc_html($report['status']) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<h2>Top instructors</h2><ul>';
        foreach ($topInstructors as $instructor) {
            echo '<li>' . esc_html(Alex_LMS_Helpers::user_display_name((int) $instructor['instructor_id'])) . ' — ' . esc_html((string) $instructor['c']) . ' courses</li>';
        }
        echo '</ul><h2>Popular courses</h2><ul>';
        foreach ($topCourses as $course) {
            echo '<li>' . esc_html($course->post_title) . ' — ' . esc_html((string) get_post_meta($course->ID, '_alex_students_count', true)) . ' students</li>';
        }
        echo '</ul></div>';
    }

    private function simple_bar_chart(array $rows, string $labelKey, string $valueKey): string
    {
        if (empty($rows)) {
            return '<p>No data.</p>';
        }
        $max = max(array_map(static fn($row) => (float) $row[$valueKey], $rows));
        $html = '<div class="alex-bar-chart">';
        foreach ($rows as $row) {
            $pct = $max > 0 ? (((float) $row[$valueKey] / $max) * 100) : 0;
            $html .= '<div class="alex-bar-chart__row"><span class="alex-bar-chart__label">' . esc_html((string) $row[$labelKey]) . '</span><span class="alex-bar-chart__bar" style="width:' . esc_attr((string) $pct) . '%"></span><span class="alex-bar-chart__value">' . esc_html((string) $row[$valueKey]) . '</span></div>';
        }
        $html .= '</div>';
        return $html;
    }

    public function users(): void
    {
        $search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
        $metaQuery = [];
        $args = ['number' => 200, 'search' => $search ? '*' . esc_attr($search) . '*' : '', 'search_columns' => ['user_login', 'user_email', 'display_name']];
        $users = get_users($args);
        echo '<div class="wrap"><h1>Users</h1><form method="get"><input type="hidden" name="page" value="alex-lms-users"><input type="search" name="s" value="' . esc_attr($search) . '"> <button class="button">Search</button></form><table class="widefat"><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Trust</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($users as $user) {
            $trust = Alex_LMS_Helpers::trust_status($user->ID);
            $banned = Alex_LMS_Security::user_banned($user->ID);
            echo '<tr><td>' . esc_html((string) $user->ID) . '</td><td>' . esc_html($user->display_name) . '</td><td>' . esc_html($user->user_email) . '</td><td>' . esc_html($trust['label']) . '</td><td>' . esc_html($banned ? 'Blocked' : 'Active') . '</td><td>' . $this->admin_user_actions($user->ID) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function admin_user_actions(int $user_id): string
    {
        $html = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:6px;align-items:center">';
        $html .= Alex_LMS_Helpers::nonce_field();
        $html .= '<input type="hidden" name="action" value="alex_admin_user_action"><input type="hidden" name="user_id" value="' . esc_attr((string) $user_id) . '">';
        $html .= '<select name="admin_action"><option value="warn">Warn</option><option value="ban_1">Ban 1 day</option><option value="ban_7">Ban 7 days</option><option value="ban_30">Ban 30 days</option><option value="unban">Unban</option><option value="verify">Verify</option></select>';
        $html .= '<button class="button button-secondary">Apply</button></form>';
        return $html;
    }

    public function user_action(): void
    {
        if (! current_user_can('manage_alex_lms') || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $user_id = absint($_POST['user_id'] ?? 0);
        $action = sanitize_key(wp_unslash($_POST['admin_action'] ?? 'warn'));
        if ($action === 'warn') {
            Alex_LMS_Security::maybe_warn_and_ban($user_id, 'Предупреждение от администратора');
        } elseif ($action === 'verify') {
            update_user_meta($user_id, 'alex_email_verified', 1);
            update_user_meta($user_id, 'alex_phone_verified', 1);
        } elseif ($action === 'unban') {
            delete_user_meta($user_id, 'alex_banned_until');
        } elseif (preg_match('/ban_(\d+)/', $action, $m)) {
            Alex_LMS_Security::maybe_warn_and_ban($user_id, 'Блокировка от администратора', (int) $m[1]);
        }
        Alex_LMS_Helpers::log('admin_user_action', get_current_user_id(), 'user', $user_id, ['action' => $action]);
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=alex-lms-users'));
        exit;
    }

    public function courses(): void
    {
        $courses = get_posts(['post_type' => 'alex_course', 'posts_per_page' => 200, 'post_status' => ['publish', 'draft']]);
        echo '<div class="wrap"><h1>Courses</h1><table class="widefat"><thead><tr><th>ID</th><th>Title</th><th>Author</th><th>Price</th><th>Students</th><th>Rating</th><th>Actions</th></tr></thead><tbody>';
        foreach ($courses as $course) {
            echo '<tr><td>' . esc_html((string) $course->ID) . '</td><td>' . esc_html($course->post_title) . '</td><td>' . esc_html(Alex_LMS_Helpers::user_display_name((int) $course->post_author)) . '</td><td>' . esc_html((string) Alex_LMS_Courses::course_price($course->ID)) . '</td><td>' . esc_html((string) get_post_meta($course->ID, '_alex_students_count', true)) . '</td><td>' . esc_html((string) Alex_LMS_Courses::average_rating($course->ID)) . '</td><td>' . $this->content_actions('course', $course->ID) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public function moderation(): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $reports = $wpdb->get_results("SELECT * FROM {$t['reports']} ORDER BY created_at DESC LIMIT 200", ARRAY_A) ?: [];
        echo '<div class="wrap"><h1>Moderation</h1><table class="widefat"><thead><tr><th>ID</th><th>Target</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($reports as $report) {
            echo '<tr><td>' . esc_html((string) $report['id']) . '</td><td>' . esc_html($report['target_type'] . ' #' . $report['target_id']) . '</td><td>' . esc_html((string) $report['reason']) . '</td><td>' . esc_html((string) $report['status']) . '</td><td>' . $this->content_actions((string) $report['target_type'], (int) $report['target_id']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function content_actions(string $target_type, int $target_id): string
    {
        $html = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:6px;align-items:center">';
        $html .= Alex_LMS_Helpers::nonce_field();
        $html .= '<input type="hidden" name="action" value="alex_admin_content_action"><input type="hidden" name="target_type" value="' . esc_attr($target_type) . '"><input type="hidden" name="target_id" value="' . esc_attr((string) $target_id) . '">';
        $html .= '<select name="admin_action"><option value="freeze">Freeze</option><option value="hide">Hide</option><option value="approve">Approve</option><option value="delete">Delete</option><option value="resolve_reports">Resolve reports</option></select>';
        $html .= '<button class="button button-secondary">Apply</button></form>';
        return $html;
    }

    public function content_action(): void
    {
        if (! current_user_can('manage_alex_lms') || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $type = sanitize_key(wp_unslash($_POST['target_type'] ?? ''));
        $id = absint($_POST['target_id'] ?? 0);
        $action = sanitize_key(wp_unslash($_POST['admin_action'] ?? 'freeze'));
        if (in_array($type, ['course', 'community'], true)) {
            $map = ['course' => 'alex_course', 'community' => 'alex_community'];
            if ($action === 'delete') {
                wp_trash_post($id);
            } elseif ($action === 'freeze' || $action === 'hide') {
                wp_update_post(['ID' => $id, 'post_status' => 'draft']);
            } elseif ($action === 'approve') {
                wp_update_post(['ID' => $id, 'post_status' => 'publish']);
            }
        }
        if ($type === 'review') {
            $wpdb->update($t['reviews'], ['is_hidden' => in_array($action, ['hide', 'delete'], true) ? 1 : 0], ['id' => $id]);
        }
        if ($type === 'activity') {
            $wpdb->update($t['activities'], ['is_hidden' => in_array($action, ['hide', 'delete'], true) ? 1 : 0], ['id' => $id]);
        }
        if ($action === 'resolve_reports') {
            $wpdb->update($t['reports'], ['status' => 'resolved', 'resolved_at' => current_time('mysql'), 'resolved_by' => get_current_user_id()], ['target_type' => $type, 'target_id' => $id]);
        }
        Alex_LMS_Helpers::log('admin_content_action', get_current_user_id(), $type, $id, ['action' => $action]);
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=alex-lms-moderation'));
        exit;
    }

    public function finance(): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $totals = $wpdb->get_row("SELECT SUM(total) gross, SUM(discount_total) discounts FROM {$t['orders']} WHERE status='paid'", ARRAY_A) ?: ['gross' => 0, 'discounts' => 0];
        $refunds = $wpdb->get_var("SELECT SUM(amount) FROM {$t['refunds']} WHERE status='approved'") ?: 0;
        $payouts = $wpdb->get_results("SELECT * FROM {$t['payouts']} ORDER BY created_at DESC LIMIT 50", ARRAY_A) ?: [];
        $platformHold = round(((float) $totals['gross']) * ((float) Alex_LMS_Helpers::option('platform_fee_percent', 20) / 100), 2);
        echo '<div class="wrap"><h1>Finance</h1><div class="alex-admin-cards">';
        echo '<div class="alex-admin-card"><strong>Gross</strong><div>' . esc_html(Alex_LMS_Helpers::money((float) $totals['gross'])) . '</div></div>';
        echo '<div class="alex-admin-card"><strong>Discounts</strong><div>' . esc_html(Alex_LMS_Helpers::money((float) $totals['discounts'])) . '</div></div>';
        echo '<div class="alex-admin-card"><strong>Refunds</strong><div>' . esc_html(Alex_LMS_Helpers::money((float) $refunds)) . '</div></div>';
        echo '<div class="alex-admin-card"><strong>Platform hold</strong><div>' . esc_html(Alex_LMS_Helpers::money($platformHold)) . '</div></div>';
        echo '</div><h2>Instructor payouts</h2><table class="widefat"><thead><tr><th>Instructor</th><th>Month</th><th>Gross</th><th>Net</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($payouts as $payout) {
            echo '<tr><td>' . esc_html(Alex_LMS_Helpers::user_display_name((int) $payout['instructor_id'])) . '</td><td>' . esc_html($payout['payout_month']) . '</td><td>' . esc_html(Alex_LMS_Helpers::money((float) $payout['gross_total'])) . '</td><td>' . esc_html(Alex_LMS_Helpers::money((float) $payout['net_total'])) . '</td><td>' . esc_html($payout['status']) . '</td><td>' . $this->finance_actions((int) $payout['id']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function finance_actions(int $payout_id): string
    {
        $html = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:6px;align-items:center">';
        $html .= Alex_LMS_Helpers::nonce_field();
        $html .= '<input type="hidden" name="action" value="alex_admin_finance_action"><input type="hidden" name="payout_id" value="' . esc_attr((string) $payout_id) . '">';
        $html .= '<select name="finance_action"><option value="mark_paid">Mark paid</option><option value="pending">Set pending</option></select><button class="button button-secondary">Apply</button></form>';
        return $html;
    }

    public function finance_action(): void
    {
        if (! current_user_can('manage_alex_lms') || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $payout_id = absint($_POST['payout_id'] ?? 0);
        $action = sanitize_key(wp_unslash($_POST['finance_action'] ?? 'pending'));
        $wpdb->update($t['payouts'], ['status' => $action === 'mark_paid' ? 'paid' : 'pending'], ['id' => $payout_id]);
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=alex-lms-finance'));
        exit;
    }

    public function logs(): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $logs = $wpdb->get_results("SELECT * FROM {$t['logs']} ORDER BY created_at DESC LIMIT 200", ARRAY_A) ?: [];
        echo '<div class="wrap"><h1>Logs</h1><table class="widefat"><thead><tr><th>Date</th><th>User</th><th>Action</th><th>Target</th><th>Context</th></tr></thead><tbody>';
        foreach ($logs as $log) {
            echo '<tr><td>' . esc_html($log['created_at']) . '</td><td>' . esc_html($log['user_id'] ? Alex_LMS_Helpers::user_display_name((int) $log['user_id']) : 'System') . '</td><td>' . esc_html($log['action']) . '</td><td>' . esc_html($log['target_type'] . ' #' . $log['target_id']) . '</td><td><code>' . esc_html((string) $log['context']) . '</code></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public function settings(): void
    {
        echo '<div class="wrap"><h1>Alexandria LMS Settings</h1><form method="post" action="options.php">';
        settings_fields('alex_lms_options_group');
        do_settings_sections('alex-lms-settings');
        submit_button();
        echo '</form></div>';
    }
}
