<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Options
{
    public function __construct()
    {
        add_action('admin_init', [$this, 'register_settings']);
    }

    public function register_settings(): void
    {
        register_setting('alex_lms_options_group', 'alex_lms_options', [$this, 'sanitize']);

        add_settings_section('alex_lms_general', 'General', '__return_false', 'alex-lms-settings');
        add_settings_section('alex_lms_oauth', 'OAuth', '__return_false', 'alex-lms-settings');
        add_settings_section('alex_lms_payments', 'Payments', '__return_false', 'alex-lms-settings');
        add_settings_section('alex_lms_security', 'Security', '__return_false', 'alex-lms-settings');

        $fields = [
            'platform_fee_percent' => ['General', 'number'],
            'refund_percent_under_10' => ['General', 'number'],
            'refund_threshold_percent' => ['General', 'number'],
            'review_progress_required' => ['General', 'number'],
            'community_inactive_days' => ['General', 'number'],
            'delete_user_after_days' => ['General', 'number'],
            'google_client_id' => ['OAuth', 'text'],
            'google_client_secret' => ['OAuth', 'password'],
            'yandex_client_id' => ['OAuth', 'text'],
            'yandex_client_secret' => ['OAuth', 'password'],
            'vk_client_id' => ['OAuth', 'text'],
            'vk_client_secret' => ['OAuth', 'password'],
            'stripe_publishable_key' => ['Payments', 'text'],
            'stripe_secret_key' => ['Payments', 'password'],
            'paypal_client_id' => ['Payments', 'text'],
            'paypal_client_secret' => ['Payments', 'password'],
            'paypal_mode' => ['Payments', 'select', ['sandbox' => 'Sandbox', 'live' => 'Live']],
            'enable_demo_gateway' => ['Payments', 'checkbox'],
            'default_currency' => ['Payments', 'text'],
            'max_registrations_per_minute' => ['Security', 'number'],
            'max_api_requests_per_minute' => ['Security', 'number'],
            'max_failed_payments_per_hour' => ['Security', 'number'],
            'max_login_attempts' => ['Security', 'number'],
            'otp_ttl_minutes' => ['Security', 'number'],
            'instructor_2fa_enabled' => ['Security', 'checkbox'],
            'require_phone_for_reviews' => ['Security', 'checkbox'],
            'bad_words' => ['Security', 'textarea'],
        ];

        foreach ($fields as $key => $config) {
            add_settings_field(
                $key,
                ucwords(str_replace('_', ' ', $key)),
                [$this, 'render_field'],
                'alex-lms-settings',
                'alex_lms_' . strtolower($config[0]),
                ['key' => $key, 'type' => $config[1], 'choices' => $config[2] ?? []]
            );
        }
    }

    public function sanitize(array $input): array
    {
        $current = Alex_LMS_Helpers::options();
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $current[$key] = array_map('sanitize_text_field', $value);
                continue;
            }
            if (str_contains((string) $key, 'secret') || str_contains((string) $key, 'key')) {
                $current[$key] = sanitize_text_field($value);
                continue;
            }
            if (is_numeric($value)) {
                $current[$key] = (float) $value;
                continue;
            }
            $current[$key] = sanitize_textarea_field($value);
        }
        $checkboxes = ['enable_demo_gateway', 'instructor_2fa_enabled', 'require_phone_for_reviews'];
        foreach ($checkboxes as $checkbox) {
            $current[$checkbox] = isset($input[$checkbox]) ? 1 : 0;
        }
        return $current;
    }

    public function render_field(array $args): void
    {
        $key = $args['key'];
        $type = $args['type'];
        $choices = $args['choices'] ?? [];
        $value = Alex_LMS_Helpers::option($key, '');
        $name = 'alex_lms_options[' . esc_attr($key) . ']';

        echo '<div class="alex-settings-field alex-settings-field--' . esc_attr($type) . '">';
        if ($type === 'textarea') {
            echo '<textarea class="large-text code" rows="5" name="' . esc_attr($name) . '">' . esc_textarea((string) $value) . '</textarea>';
        } elseif ($type === 'checkbox') {
            echo '<label><input type="checkbox" name="' . esc_attr($name) . '" value="1" ' . checked((int) $value, 1, false) . '> Enable</label>';
        } elseif ($type === 'select') {
            echo '<select name="' . esc_attr($name) . '">';
            foreach ($choices as $choiceValue => $label) {
                echo '<option value="' . esc_attr((string) $choiceValue) . '" ' . selected((string) $value, (string) $choiceValue, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
        } else {
            echo '<input class="regular-text" type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '">';
        }
        echo '</div>';
    }

    public static function oauth_callback_url(string $provider): string
    {
        return add_query_arg([
            'alex_oauth_callback' => 1,
            'provider'            => rawurlencode($provider),
        ], home_url('/'));
    }
}
