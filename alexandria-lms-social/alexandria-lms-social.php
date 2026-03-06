<?php
/**
 * Plugin Name: Alexandria LMS Social
 * Plugin URI: https://example.com/
 * Description: LMS + social platform plugin for Alexandria with shortcode-based frontend blocks, auth, courses, chats, communities, payments, moderation, privacy, analytics and admin tools.
 * Version: 1.0.0
 * Author: IndAlex
 * Text Domain: alexandria-lms-social
 * Requires at least: 6.4
 * Requires PHP: 8.0
 */

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('ALEX_LMS_VERSION')) {
    define('ALEX_LMS_VERSION', '1.0.0');
}

define('ALEX_LMS_FILE', __FILE__);
define('ALEX_LMS_PATH', plugin_dir_path(__FILE__));
define('ALEX_LMS_URL', plugin_dir_url(__FILE__));
define('ALEX_LMS_BASENAME', plugin_basename(__FILE__));
define('ALEX_LMS_TABLES_OPTION', 'alex_lms_tables');

define('ALEX_LMS_NONCE_ACTION', 'alex_lms_action');


require_once ALEX_LMS_PATH . 'includes/class-alex-lms-activator.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-helpers.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-options.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-post-types.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-security.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-auth.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-social-auth.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-courses.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-social.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-admin.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-privacy.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-rest.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-shortcodes.php';
require_once ALEX_LMS_PATH . 'includes/class-alex-lms-core.php';

register_activation_hook(__FILE__, ['Alex_LMS_Activator', 'activate']);
register_deactivation_hook(__FILE__, ['Alex_LMS_Activator', 'deactivate']);

function alex_lms_init(): Alex_LMS_Core {
    return Alex_LMS_Core::instance();
}

add_action('plugins_loaded', 'alex_lms_init');

