<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Rest
{
    public function __construct()
    {
        add_action('rest_api_init', [$this, 'routes']);
    }

    public function routes(): void
    {
        register_rest_route('alex-lms/v1', '/jwt/login', [
            'methods' => 'POST',
            'callback' => [$this, 'jwt_login'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route('alex-lms/v1', '/me', [
            'methods' => 'GET',
            'callback' => [$this, 'me'],
            'permission_callback' => [$this, 'auth_check'],
        ]);
        register_rest_route('alex-lms/v1', '/notifications', [
            'methods' => 'GET',
            'callback' => [$this, 'notifications'],
            'permission_callback' => [$this, 'auth_check'],
        ]);
        register_rest_route('alex-lms/v1', '/chats/(?P<id>\d+)/messages', [
            'methods' => 'GET',
            'callback' => [$this, 'chat_messages'],
            'permission_callback' => [$this, 'auth_check'],
        ]);
        register_rest_route('alex-lms/v1', '/courses', [
            'methods' => 'GET',
            'callback' => [$this, 'courses'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function jwt_login(WP_REST_Request $request): WP_REST_Response
    {
        if (Alex_LMS_Security::api_blocked()) {
            return new WP_REST_Response(['message' => 'Rate limited'], 429);
        }
        $email = sanitize_email((string) $request->get_param('email'));
        $password = (string) $request->get_param('password');
        $user = wp_authenticate($email, $password);
        if (is_wp_error($user)) {
            return new WP_REST_Response(['message' => 'Invalid credentials'], 401);
        }
        $payload = [
            'sub' => $user->ID,
            'email' => $user->user_email,
            'iat' => time(),
            'exp' => time() + (int) Alex_LMS_Helpers::option('jwt_ttl', 86400),
        ];
        return new WP_REST_Response(['token' => Alex_LMS_Helpers::hmac_jwt($payload)]);
    }

    public function auth_check(WP_REST_Request $request): bool
    {
        if (Alex_LMS_Security::api_blocked()) {
            return false;
        }
        $header = (string) $request->get_header('authorization');
        if (! str_starts_with(strtolower($header), 'bearer ')) {
            return false;
        }
        $token = trim(substr($header, 7));
        $payload = Alex_LMS_Helpers::parse_jwt($token);
        if (! $payload || empty($payload['sub'])) {
            return false;
        }
        wp_set_current_user((int) $payload['sub']);
        return true;
    }

    public function me(WP_REST_Request $request): WP_REST_Response
    {
        $user = wp_get_current_user();
        return new WP_REST_Response([
            'id' => $user->ID,
            'name' => $user->display_name,
            'email' => $user->user_email,
            'role' => Alex_LMS_Helpers::current_user_role(),
            'trust' => Alex_LMS_Helpers::trust_status($user->ID),
        ]);
    }

    public function notifications(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['notifications']} WHERE user_id=%d ORDER BY created_at DESC LIMIT 50", get_current_user_id()), ARRAY_A) ?: [];
        return new WP_REST_Response($rows);
    }

    public function chat_messages(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $chat_id = (int) $request['id'];
        $member = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['chat_members']} WHERE chat_id=%d AND user_id=%d", $chat_id, get_current_user_id()));
        if (! $member) {
            return new WP_REST_Response(['message' => 'Forbidden'], 403);
        }
        $messages = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['chat_messages']} WHERE chat_id=%d ORDER BY created_at DESC LIMIT 100", $chat_id), ARRAY_A) ?: [];
        return new WP_REST_Response(array_reverse($messages));
    }

    public function courses(WP_REST_Request $request): WP_REST_Response
    {
        $posts = get_posts([
            'post_type' => 'alex_course',
            'posts_per_page' => 50,
            'post_status' => 'publish',
            's' => sanitize_text_field((string) $request->get_param('search')),
        ]);
        $data = array_map(static function ($post) {
            return [
                'id' => $post->ID,
                'title' => $post->post_title,
                'price' => Alex_LMS_Courses::course_price($post->ID),
                'rating' => Alex_LMS_Courses::average_rating($post->ID),
                'students' => (int) get_post_meta($post->ID, '_alex_students_count', true),
            ];
        }, $posts);
        return new WP_REST_Response($data);
    }
}
