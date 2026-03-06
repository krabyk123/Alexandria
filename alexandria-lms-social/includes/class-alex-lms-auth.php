<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Auth
{
    public function __construct()
    {
        add_action('admin_post_nopriv_alex_register', [$this, 'register']);
        add_action('admin_post_nopriv_alex_login', [$this, 'login']);
        add_action('admin_post_nopriv_alex_verify_email', [$this, 'verify_email']);
        add_action('admin_post_nopriv_alex_request_reset', [$this, 'request_reset']);
        add_action('admin_post_nopriv_alex_reset_password', [$this, 'reset_password']);
        add_action('admin_post_alex_logout', [$this, 'logout']);
        add_action('admin_post_alex_save_profile', [$this, 'save_profile']);
        add_action('admin_post_alex_change_password', [$this, 'change_password']);
        add_action('admin_post_nopriv_alex_verify_2fa', [$this, 'verify_2fa']);
        add_action('admin_post_alex_verify_2fa', [$this, 'verify_2fa']);
        add_action('wp_login', [$this, 'after_login'], 10, 2);
    }

    public function register(): void
    {
        if (! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Nonce check failed');
        }

        if (Alex_LMS_Security::registration_blocked()) {
            Alex_LMS_Helpers::flash('Слишком много регистраций за короткое время. Попробуйте позже.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $role = sanitize_text_field(wp_unslash($_POST['role'] ?? 'alex_student'));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $policy = ! empty($_POST['privacy_policy']);

        if (! $policy) {
            Alex_LMS_Helpers::flash('Необходимо принять политику конфиденциальности.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if (! is_email($email)) {
            Alex_LMS_Helpers::flash('Некорректный email.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if (email_exists($email)) {
            Alex_LMS_Helpers::flash('Этот email уже занят.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if ($phone !== '') {
            $existingPhoneUser = get_users([
                'meta_key' => 'alex_phone',
                'meta_value' => $phone,
                'number' => 1,
                'fields' => 'ids',
            ]);
            if (! empty($existingPhoneUser)) {
                Alex_LMS_Helpers::flash('Этот номер телефона уже используется.', 'error');
                Alex_LMS_Helpers::redirect_back();
            }
        }
        if (strlen($password) < 8) {
            Alex_LMS_Helpers::flash('Пароль должен содержать минимум 8 символов.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if ($password !== $confirm) {
            Alex_LMS_Helpers::flash('Пароли не совпадают.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }

        $role = $role === 'alex_instructor' ? 'alex_instructor' : 'alex_student';
        $user_id = wp_create_user($email, $password, $email);
        if (is_wp_error($user_id)) {
            Alex_LMS_Helpers::flash($user_id->get_error_message(), 'error');
            Alex_LMS_Helpers::redirect_back();
        }

        wp_update_user([
            'ID' => $user_id,
            'display_name' => $name ?: $email,
            'nickname' => $name ?: $email,
            'role' => $role,
        ]);
        update_user_meta($user_id, 'alex_phone', $phone);
        update_user_meta($user_id, 'alex_registration_policy_accepted_at', current_time('mysql'));
        update_user_meta($user_id, 'alex_email_verified', 0);

        $otp = $this->generate_otp($user_id, 'email_verify');
        $subject = 'Подтверждение email в Alexandria';
        $message = "Ваш код подтверждения: {$otp}. Срок действия: " . (int) Alex_LMS_Helpers::option('otp_ttl_minutes', 15) . " минут.";
        wp_mail($email, $subject, $message);
        Alex_LMS_Helpers::log('register', $user_id, 'user', $user_id, ['role' => $role]);
        Alex_LMS_Helpers::flash('Аккаунт создан. Мы отправили код подтверждения на email.', 'success');
        Alex_LMS_Helpers::redirect_back(['alex_verify_user' => $user_id]);
    }

    public function login(): void
    {
        if (! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Nonce check failed');
        }

        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (Alex_LMS_Security::login_attempts_exceeded($email)) {
            Alex_LMS_Helpers::flash('Слишком много попыток входа. Попробуйте позже.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }

        $user = wp_authenticate($email, $password);
        if (is_wp_error($user)) {
            Alex_LMS_Helpers::security_event('login_failed', ['email' => $email]);
            Alex_LMS_Helpers::flash('Неверный email или пароль.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if (Alex_LMS_Security::user_banned($user->ID)) {
            Alex_LMS_Helpers::flash('Аккаунт временно заблокирован.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if (! (int) get_user_meta($user->ID, 'alex_email_verified', true)) {
            $otp = $this->generate_otp($user->ID, 'email_verify');
            wp_mail($user->user_email, 'Подтверждение email в Alexandria', "Ваш код подтверждения: {$otp}");
            Alex_LMS_Helpers::flash('Сначала подтвердите email. Новый код уже отправлен.', 'error');
            Alex_LMS_Helpers::redirect_back(['alex_verify_user' => $user->ID]);
        }

        if (Alex_LMS_Helpers::user_is_instructor($user->ID) && (int) Alex_LMS_Helpers::option('instructor_2fa_enabled', 1) === 1) {
            $otp = $this->generate_otp($user->ID, '2fa_login');
            wp_mail($user->user_email, 'Код 2FA для входа в Alexandria', "Ваш код входа: {$otp}");
            update_user_meta($user->ID, 'alex_pending_login', 1);
            Alex_LMS_Helpers::flash('Для инструктора требуется подтверждение входа. Код отправлен на email.', 'success');
            Alex_LMS_Helpers::redirect_back(['alex_2fa_user' => $user->ID]);
        }

        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, true);
        Alex_LMS_Helpers::redirect_back(['alex_logged_in' => 1]);
    }

    public function verify_email(): void
    {
        if (! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Nonce check failed');
        }
        $user_id = absint($_POST['user_id'] ?? 0);
        $code = sanitize_text_field(wp_unslash($_POST['otp_code'] ?? ''));
        if (! $this->check_otp($user_id, 'email_verify', $code)) {
            Alex_LMS_Helpers::flash('Неверный или просроченный код.', 'error');
            Alex_LMS_Helpers::redirect_back(['alex_verify_user' => $user_id]);
        }
        update_user_meta($user_id, 'alex_email_verified', 1);
        delete_user_meta($user_id, 'alex_otp_email_verify');
        delete_user_meta($user_id, 'alex_otp_email_verify_exp');
        Alex_LMS_Helpers::flash('Email подтверждён. Теперь вы можете войти.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function verify_2fa(): void
    {
        if (! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Nonce check failed');
        }
        $user_id = absint($_POST['user_id'] ?? 0);
        $code = sanitize_text_field(wp_unslash($_POST['otp_code'] ?? ''));
        if (! $this->check_otp($user_id, '2fa_login', $code)) {
            Alex_LMS_Helpers::flash('Неверный или просроченный код 2FA.', 'error');
            Alex_LMS_Helpers::redirect_back(['alex_2fa_user' => $user_id]);
        }
        delete_user_meta($user_id, 'alex_pending_login');
        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id, true);
        Alex_LMS_Helpers::redirect_back(['alex_logged_in' => 1]);
    }

    public function request_reset(): void
    {
        if (! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Nonce check failed');
        }
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $user = get_user_by('email', $email);
        if (! $user) {
            Alex_LMS_Helpers::flash('Пользователь с таким email не найден.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $otp = $this->generate_otp($user->ID, 'password_reset');
        wp_mail($user->user_email, 'Сброс пароля Alexandria', "Ваш код сброса: {$otp}");
        Alex_LMS_Helpers::flash('Код для сброса пароля отправлен на email.', 'success');
        Alex_LMS_Helpers::redirect_back(['alex_reset_user' => $user->ID]);
    }

    public function reset_password(): void
    {
        if (! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Nonce check failed');
        }
        $user_id = absint($_POST['user_id'] ?? 0);
        $code = sanitize_text_field(wp_unslash($_POST['otp_code'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        if ($password !== $confirm || strlen($password) < 8) {
            Alex_LMS_Helpers::flash('Пароль должен быть не короче 8 символов и совпадать в обоих полях.', 'error');
            Alex_LMS_Helpers::redirect_back(['alex_reset_user' => $user_id]);
        }
        if (! $this->check_otp($user_id, 'password_reset', $code)) {
            Alex_LMS_Helpers::flash('Неверный или просроченный код.', 'error');
            Alex_LMS_Helpers::redirect_back(['alex_reset_user' => $user_id]);
        }
        wp_set_password($password, $user_id);
        delete_user_meta($user_id, 'alex_otp_password_reset');
        delete_user_meta($user_id, 'alex_otp_password_reset_exp');
        Alex_LMS_Helpers::flash('Пароль обновлён. Теперь вы можете войти.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function logout(): void
    {
        check_admin_referer(ALEX_LMS_NONCE_ACTION, 'alex_nonce');
        wp_logout();
        Alex_LMS_Helpers::redirect_back(['alex_logged_out' => 1]);
    }

    public function save_profile(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $user_id = get_current_user_id();
        wp_update_user([
            'ID' => $user_id,
            'display_name' => sanitize_text_field(wp_unslash($_POST['display_name'] ?? '')),
        ]);
        update_user_meta($user_id, 'alex_status', sanitize_text_field(wp_unslash($_POST['status'] ?? '')));
        update_user_meta($user_id, 'alex_bio', wp_kses_post(wp_unslash($_POST['bio'] ?? '')));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        if ($phone !== '') {
            $existingPhoneUser = get_users([
                'meta_key' => 'alex_phone',
                'meta_value' => $phone,
                'number' => 2,
                'fields' => 'ids',
            ]);
            $conflict = array_filter(array_map('intval', $existingPhoneUser), static fn(int $id): bool => $id !== $user_id);
            if (! empty($conflict)) {
                Alex_LMS_Helpers::flash('Этот номер телефона уже привязан к другому аккаунту.', 'error');
                Alex_LMS_Helpers::redirect_back();
            }
        }
        update_user_meta($user_id, 'alex_phone', $phone);
        update_user_meta($user_id, 'alex_privacy_add_friends', sanitize_text_field(wp_unslash($_POST['privacy_add_friends'] ?? 'public')));
        update_user_meta($user_id, 'alex_privacy_friend_list', sanitize_text_field(wp_unslash($_POST['privacy_friend_list'] ?? 'public')));
        $avatar = Alex_LMS_Helpers::get_upload_attachment_id('avatar');
        if ($avatar) {
            update_user_meta($user_id, 'alex_avatar_id', $avatar);
        }
        Alex_LMS_Helpers::log('profile_updated', $user_id, 'user', $user_id);
        Alex_LMS_Helpers::flash('Профиль сохранён.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function change_password(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $user_id = get_current_user_id();
        $old = (string) ($_POST['old_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');
        $user = get_userdata($user_id);
        if (! $user || ! wp_check_password($old, $user->user_pass, $user_id)) {
            Alex_LMS_Helpers::flash('Старый пароль указан неверно.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if ($new !== $confirm || strlen($new) < 8) {
            Alex_LMS_Helpers::flash('Новый пароль должен совпадать в обоих полях и содержать минимум 8 символов.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        wp_set_password($new, $user_id);
        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id, true);
        Alex_LMS_Helpers::flash('Пароль обновлён.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function after_login(string $user_login, WP_User $user): void
    {
        Alex_LMS_Helpers::log('login', $user->ID, 'user', $user->ID);
        update_user_meta($user->ID, 'alex_last_login', current_time('mysql'));
    }

    public function generate_otp(int $user_id, string $purpose): string
    {
        $otp = (string) wp_rand(100000, 999999);
        update_user_meta($user_id, 'alex_otp_' . $purpose, $otp);
        update_user_meta($user_id, 'alex_otp_' . $purpose . '_exp', time() + ((int) Alex_LMS_Helpers::option('otp_ttl_minutes', 15) * MINUTE_IN_SECONDS));
        return $otp;
    }

    public function check_otp(int $user_id, string $purpose, string $code): bool
    {
        $stored = (string) get_user_meta($user_id, 'alex_otp_' . $purpose, true);
        $exp = (int) get_user_meta($user_id, 'alex_otp_' . $purpose . '_exp', true);
        return $stored !== '' && hash_equals($stored, $code) && $exp > time();
    }
}
