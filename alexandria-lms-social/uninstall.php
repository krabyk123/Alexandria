<?php
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('alex_lms_daily_cron');
wp_clear_scheduled_hook('alex_lms_hourly_cron');

if (! defined('ALEX_LMS_DELETE_DATA') || ! ALEX_LMS_DELETE_DATA) {
    return;
}

global $wpdb;
$tables = get_option('alex_lms_tables', []);
if (is_array($tables)) {
    foreach ($tables as $table) {
        $wpdb->query("DROP TABLE IF EXISTS {$table}");
    }
}
delete_option('alex_lms_options');
delete_option('alex_lms_tables');
foreach (['alex_student', 'alex_instructor'] as $role) {
    remove_role($role);
}
