<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Social_Auth
{
    public function __construct()
    {
        add_action('init', [$this, 'handle_callback']);
    }

    public function providers(): array
    {
        $callbackGoogle = Alex_LMS_Options::oauth_callback_url('google');
        $callbackYandex = Alex_LMS_Options::oauth_callback_url('yandex');
        $callbackVk = Alex_LMS_Options::oauth_callback_url('vk');
        $providers = [
            'google' => [
                'client_id'     => Alex_LMS_Helpers::option('google_client_id', ''),
                'client_secret' => Alex_LMS_Helpers::option('google_client_secret', ''),
                'authorize'     => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token'         => 'https://oauth2.googleapis.com/token',
                'userinfo'      => 'https://openidconnect.googleapis.com/v1/userinfo',
                'scope'         => 'openid email profile',
                'redirect_uri'  => $callbackGoogle,
            ],
            'yandex' => [
                'client_id'     => Alex_LMS_Helpers::option('yandex_client_id', ''),
                'client_secret' => Alex_LMS_Helpers::option('yandex_client_secret', ''),
                'authorize'     => 'https://oauth.yandex.com/authorize',
                'token'         => 'https://oauth.yandex.com/token',
                'userinfo'      => 'https://login.yandex.ru/info?format=json',
                'scope'         => 'login:email login:info',
                'redirect_uri'  => $callbackYandex,
            ],
            'vk' => apply_filters('alex_lms_vk_provider_config', [
                'client_id'     => Alex_LMS_Helpers::option('vk_client_id', ''),
                'client_secret' => Alex_LMS_Helpers::option('vk_client_secret', ''),
                'authorize'     => 'https://oauth.vk.com/authorize',
                'token'         => 'https://oauth.vk.com/access_token',
                'userinfo'      => 'https://api.vk.com/method/users.get?v=5.199&fields=photo_200,screen_name',
                'scope'         => 'email',
                'redirect_uri'  => $callbackVk,
            ]),
        ];
        return $providers;
    }

    public function auth_url(string $provider): string
    {
        $providers = $this->providers();
        if (empty($providers[$provider]['client_id'])) {
            return '#';
        }
        $config = $providers[$provider];
        $state = wp_generate_password(12, false);
        $_SESSION['alex_oauth_state_' . $provider] = $state;
        $args = [
            'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect_uri'],
            'response_type' => 'code',
            'scope' => $config['scope'],
            'state' => $state,
        ];
        if ($provider === 'google') {
            $args['access_type'] = 'online';
            $args['prompt'] = 'consent';
        }
        return add_query_arg($args, $config['authorize']);
    }

    public function handle_callback(): void
    {
        if (empty($_GET['alex_oauth_callback']) || empty($_GET['provider']) || empty($_GET['code'])) {
            return;
        }
        $provider = sanitize_key(wp_unslash($_GET['provider']));
        $providers = $this->providers();
        if (empty($providers[$provider])) {
            return;
        }
        $state = sanitize_text_field(wp_unslash($_GET['state'] ?? ''));
        if (($_SESSION['alex_oauth_state_' . $provider] ?? '') !== $state) {
            Alex_LMS_Helpers::flash('OAuth state mismatch.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        unset($_SESSION['alex_oauth_state_' . $provider]);
        $profile = $this->fetch_profile($provider, sanitize_text_field(wp_unslash($_GET['code'])));
        if (is_wp_error($profile)) {
            Alex_LMS_Helpers::flash($profile->get_error_message(), 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $email = sanitize_email($profile['email'] ?? '');
        $name = sanitize_text_field($profile['name'] ?? $profile['login'] ?? $email);
        if (! $email) {
            $fallbackHost = wp_parse_url(home_url('/'), PHP_URL_HOST) ?: 'alexandria.invalid';
            $fallbackHost = preg_replace('/^www\./', '', strtolower((string) $fallbackHost));
            $fallbackHost = preg_replace('/[^a-z0-9.-]/', '-', $fallbackHost);
            $email = $provider . '_' . sanitize_key($profile['id'] ?? wp_generate_password(8, false)) . '@' . $fallbackHost;
        }
        $user = get_user_by('email', $email);
        if (! $user) {
            $randomPassword = wp_generate_password(20, true, true);
            $user_id = wp_create_user($email, $randomPassword, $email);
            if (is_wp_error($user_id)) {
                Alex_LMS_Helpers::flash($user_id->get_error_message(), 'error');
                Alex_LMS_Helpers::redirect_back();
            }
            wp_update_user(['ID' => $user_id, 'display_name' => $name, 'role' => 'alex_student']);
            update_user_meta($user_id, 'alex_email_verified', 1);
            update_user_meta($user_id, 'alex_oauth_provider', $provider);
            update_user_meta($user_id, 'alex_oauth_provider_id', sanitize_text_field((string) ($profile['id'] ?? '')));
            $user = get_userdata($user_id);
        }
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, true);
        Alex_LMS_Helpers::flash('Вход через ' . strtoupper($provider) . ' выполнен успешно.', 'success');
        Alex_LMS_Helpers::redirect_back(['alex_logged_in' => 1]);
    }

    private function fetch_profile(string $provider, string $code)
    {
        $providers = $this->providers();
        $config = $providers[$provider];
        $response = wp_remote_post($config['token'], [
            'timeout' => 20,
            'body' => [
                'grant_type' => 'authorization_code',
                'client_id' => $config['client_id'],
                'client_secret' => $config['client_secret'],
                'redirect_uri' => $config['redirect_uri'],
                'code' => $code,
            ],
        ]);
        if (is_wp_error($response)) {
            return $response;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (! is_array($data) || empty($data['access_token'])) {
            return new WP_Error('oauth_failed', 'Не удалось получить токен у провайдера.');
        }
        $token = $data['access_token'];
        if ($provider === 'google') {
            $profileResponse = wp_remote_get($config['userinfo'], ['headers' => ['Authorization' => 'Bearer ' . $token], 'timeout' => 20]);
            $profile = json_decode(wp_remote_retrieve_body($profileResponse), true) ?: [];
            return [
                'id' => $profile['sub'] ?? '',
                'email' => $profile['email'] ?? '',
                'name' => trim(($profile['given_name'] ?? '') . ' ' . ($profile['family_name'] ?? '')) ?: ($profile['name'] ?? ''),
            ];
        }
        if ($provider === 'yandex') {
            $profileResponse = wp_remote_get($config['userinfo'], ['headers' => ['Authorization' => 'OAuth ' . $token], 'timeout' => 20]);
            $profile = json_decode(wp_remote_retrieve_body($profileResponse), true) ?: [];
            return [
                'id' => $profile['id'] ?? '',
                'email' => $profile['default_email'] ?? $profile['emails'][0] ?? '',
                'name' => trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')) ?: ($profile['display_name'] ?? $profile['login'] ?? ''),
                'login' => $profile['login'] ?? '',
            ];
        }
        $userInfoUrl = add_query_arg(['access_token' => $token], $config['userinfo']);
        $profileResponse = wp_remote_get($userInfoUrl, ['timeout' => 20]);
        $profile = json_decode(wp_remote_retrieve_body($profileResponse), true) ?: [];
        $first = $profile['response'][0] ?? [];
        return [
            'id' => $first['id'] ?? ($data['user_id'] ?? ''),
            'email' => $data['email'] ?? '',
            'name' => trim(($first['first_name'] ?? '') . ' ' . ($first['last_name'] ?? '')),
        ];
    }
}
