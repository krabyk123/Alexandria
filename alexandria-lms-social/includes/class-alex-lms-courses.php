<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Courses
{
    public function __construct()
    {
        add_action('admin_post_alex_toggle_wishlist', [$this, 'toggle_wishlist']);
        add_action('admin_post_alex_add_to_cart', [$this, 'add_to_cart']);
        add_action('admin_post_alex_remove_from_cart', [$this, 'remove_from_cart']);
        add_action('admin_post_alex_enroll_free', [$this, 'enroll_free']);
        add_action('admin_post_alex_create_course', [$this, 'create_or_update_course']);
        add_action('admin_post_alex_create_lesson', [$this, 'create_or_update_lesson']);
        add_action('admin_post_alex_mark_lesson_viewed', [$this, 'mark_lesson_viewed']);
        add_action('admin_post_alex_submit_review', [$this, 'submit_review']);
        add_action('admin_post_alex_reply_review', [$this, 'reply_review']);
        add_action('admin_post_alex_course_discussion', [$this, 'course_discussion']);
        add_action('admin_post_alex_create_coupon', [$this, 'create_coupon']);
        add_action('admin_post_alex_checkout', [$this, 'checkout']);
        add_action('admin_post_nopriv_alex_checkout', [$this, 'checkout']);
        add_action('init', [$this, 'handle_gateway_return']);
        add_action('admin_post_alex_request_refund', [$this, 'request_refund']);
    }

    public static function lesson_ids(int $course_id): array
    {
        $lessons = get_posts([
            'post_type' => 'alex_lesson',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'meta_key' => '_alex_course_id',
            'meta_value' => $course_id,
            'orderby' => 'meta_value_num menu_order date',
            'order' => 'ASC',
        ]);
        return array_map(static fn($lesson) => (int) $lesson->ID, $lessons);
    }

    public static function get_progress(int $user_id, int $course_id): float
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $progress = $wpdb->get_var($wpdb->prepare("SELECT progress FROM {$t['enrollments']} WHERE user_id = %d AND course_id = %d", $user_id, $course_id));
        return $progress !== null ? (float) $progress : 0.0;
    }

    public static function recalc_progress(int $user_id, int $course_id): float
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $lessonIds = self::lesson_ids($course_id);
        $total = count($lessonIds);
        if ($total === 0) {
            return 0;
        }
        $viewed = 0;
        foreach ($lessonIds as $lesson_id) {
            if (get_user_meta($user_id, 'alex_lesson_viewed_' . $lesson_id, true)) {
                $viewed++;
            }
        }
        $progress = round(($viewed / $total) * 100, 2);
        $wpdb->update($t['enrollments'], [
            'progress' => $progress,
            'completed_at' => $progress >= 100 ? current_time('mysql') : null,
            'updated_at' => current_time('mysql'),
        ], [
            'user_id' => $user_id,
            'course_id' => $course_id,
        ]);
        if ($progress >= 100) {
            self::maybe_award_course_achievements($user_id);
        }
        return $progress;
    }

    public static function enrolled(int $user_id, int $course_id): bool
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['enrollments']} WHERE user_id=%d AND course_id=%d AND status='active'", $user_id, $course_id));
    }

    public static function is_free(int $course_id): bool
    {
        return (float) get_post_meta($course_id, '_alex_price', true) <= 0;
    }

    public function toggle_wishlist(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $user_id = get_current_user_id();
        $course_id = absint($_POST['course_id'] ?? 0);
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['wishlist']} WHERE user_id=%d AND course_id=%d", $user_id, $course_id));
        if ($exists) {
            $wpdb->delete($t['wishlist'], ['user_id' => $user_id, 'course_id' => $course_id]);
            Alex_LMS_Helpers::flash('Курс удалён из избранного.', 'success');
        } else {
            $wpdb->insert($t['wishlist'], ['user_id' => $user_id, 'course_id' => $course_id, 'created_at' => current_time('mysql')]);
            Alex_LMS_Helpers::flash('Курс добавлен в избранное.', 'success');
        }
        Alex_LMS_Helpers::redirect_back();
    }

    public function add_to_cart(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $user_id = get_current_user_id();
        $course_id = absint($_POST['course_id'] ?? 0);
        if (self::enrolled($user_id, $course_id)) {
            Alex_LMS_Helpers::flash('Вы уже записаны на этот курс.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['cart']} (user_id, course_id, created_at) VALUES (%d, %d, %s)", $user_id, $course_id, current_time('mysql')));
        Alex_LMS_Helpers::flash('Курс добавлен в корзину.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function remove_from_cart(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $wpdb->delete($t['cart'], ['user_id' => get_current_user_id(), 'course_id' => absint($_POST['course_id'] ?? 0)]);
        Alex_LMS_Helpers::flash('Курс удалён из корзины.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function enroll_free(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $course_id = absint($_POST['course_id'] ?? 0);
        if (! self::is_free($course_id)) {
            Alex_LMS_Helpers::flash('Этот курс не является бесплатным.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        self::enroll_user(get_current_user_id(), $course_id, null);
        Alex_LMS_Helpers::flash('Вы записаны на бесплатный курс.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public static function enroll_user(int $user_id, int $course_id, ?int $order_id = null): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$t['enrollments']} (user_id, course_id, order_id, status, progress, started_at, updated_at) VALUES (%d,%d,%d,'active',0,%s,%s) ON DUPLICATE KEY UPDATE status='active', updated_at=VALUES(updated_at)",
            $user_id,
            $course_id,
            $order_id,
            current_time('mysql'),
            current_time('mysql')
        ));
        update_post_meta($course_id, '_alex_students_count', (int) get_post_meta($course_id, '_alex_students_count', true) + 1);
        Alex_LMS_Helpers::notify($user_id, 'course_enrolled', 'Вы записаны на курс', get_the_title($course_id), 'course', $course_id);
        self::maybe_award_purchase_achievements($user_id);
    }

    public static function course_price(int $course_id): float
    {
        $discount = (float) get_post_meta($course_id, '_alex_discount_price', true);
        if ($discount > 0) {
            return $discount;
        }
        return (float) get_post_meta($course_id, '_alex_price', true);
    }

    public static function average_rating(int $course_id): float
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $avg = $wpdb->get_var($wpdb->prepare("SELECT AVG(rating) FROM {$t['reviews']} WHERE course_id=%d AND is_hidden=0", $course_id));
        return round((float) $avg, 2);
    }

    public function create_or_update_course(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $course_id = absint($_POST['course_id'] ?? 0);
        $data = [
            'post_type' => 'alex_course',
            'post_title' => sanitize_text_field(wp_unslash($_POST['title'] ?? '')),
            'post_content' => wp_kses_post(wp_unslash($_POST['description'] ?? '')),
            'post_excerpt' => sanitize_textarea_field(wp_unslash($_POST['excerpt'] ?? '')),
            'post_status' => 'publish',
            'post_author' => get_current_user_id(),
        ];
        if ($course_id) {
            $data['ID'] = $course_id;
            $course_id = wp_update_post($data, true);
        } else {
            $course_id = wp_insert_post($data, true);
        }
        if (is_wp_error($course_id)) {
            Alex_LMS_Helpers::flash($course_id->get_error_message(), 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $thumb = Alex_LMS_Helpers::get_upload_attachment_id('cover');
        if ($thumb) {
            set_post_thumbnail($course_id, $thumb);
        }
        $fields = ['price', 'discount_price', 'difficulty', 'course_format', 'status_label', 'preview_lessons'];
        foreach ($fields as $field) {
            update_post_meta($course_id, '_alex_' . $field, sanitize_text_field(wp_unslash($_POST[$field] ?? '')));
        }
        if (! empty($_POST['category'])) {
            wp_set_object_terms($course_id, array_map('sanitize_text_field', (array) $_POST['category']), 'alex_course_category');
        }
        if (! empty($_POST['language'])) {
            wp_set_object_terms($course_id, array_map('sanitize_text_field', (array) $_POST['language']), 'alex_course_language');
        }
        Alex_LMS_Helpers::log('course_saved', get_current_user_id(), 'course', (int) $course_id);
        Alex_LMS_Helpers::flash('Курс сохранён.', 'success');
        Alex_LMS_Helpers::redirect_back(['course_id' => $course_id]);
    }

    public function create_or_update_lesson(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $course_id = absint($_POST['course_id'] ?? 0);
        $postData = [
            'post_type' => 'alex_lesson',
            'post_title' => sanitize_text_field(wp_unslash($_POST['title'] ?? '')),
            'post_content' => wp_kses_post(wp_unslash($_POST['summary'] ?? '')),
            'post_status' => 'publish',
            'post_author' => get_current_user_id(),
        ];
        if ($lesson_id) {
            $postData['ID'] = $lesson_id;
            $lesson_id = wp_update_post($postData, true);
        } else {
            $lesson_id = wp_insert_post($postData, true);
        }
        if (is_wp_error($lesson_id)) {
            Alex_LMS_Helpers::flash($lesson_id->get_error_message(), 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        update_post_meta($lesson_id, '_alex_course_id', $course_id);
        update_post_meta($lesson_id, '_alex_sort', absint($_POST['sort'] ?? 0));
        update_post_meta($lesson_id, '_alex_material', wp_kses_post(wp_unslash($_POST['material'] ?? '')));
        update_post_meta($lesson_id, '_alex_homework', wp_kses_post(wp_unslash($_POST['homework'] ?? '')));
        update_post_meta($lesson_id, '_alex_quiz', wp_kses_post(wp_unslash($_POST['quiz'] ?? '')));
        update_post_meta($lesson_id, '_alex_enable_homework', ! empty($_POST['enable_homework']) ? 1 : 0);
        update_post_meta($lesson_id, '_alex_enable_quiz', ! empty($_POST['enable_quiz']) ? 1 : 0);
        update_post_meta($lesson_id, '_alex_preview', ! empty($_POST['preview']) ? 1 : 0);
        update_post_meta($lesson_id, '_alex_video_url', esc_url_raw(wp_unslash($_POST['video_url'] ?? '')));
        Alex_LMS_Helpers::flash('Урок сохранён.', 'success');
        Alex_LMS_Helpers::redirect_back(['course_id' => $course_id]);
    }

    public function mark_lesson_viewed(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $course_id = (int) get_post_meta($lesson_id, '_alex_course_id', true);
        if (! self::enrolled(get_current_user_id(), $course_id) && ! get_post_meta($lesson_id, '_alex_preview', true)) {
            Alex_LMS_Helpers::flash('Нет доступа к уроку.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        update_user_meta(get_current_user_id(), 'alex_lesson_viewed_' . $lesson_id, current_time('mysql'));
        self::recalc_progress(get_current_user_id(), $course_id);
        Alex_LMS_Helpers::redirect_back(['lesson_viewed' => 1]);
    }

    public function submit_review(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $user_id = get_current_user_id();
        $course_id = absint($_POST['course_id'] ?? 0);
        $rating = min(5, max(1, absint($_POST['rating'] ?? 5)));
        $content = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['content'] ?? ''));
        if (! Alex_LMS_Helpers::can_leave_review($user_id, $course_id)) {
            Alex_LMS_Helpers::flash('Оставить отзыв можно только после 50% прохождения курса и верификации.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if (! Alex_LMS_Security::enforce_content_rules($content, $user_id)) {
            Alex_LMS_Helpers::flash('Отзыв содержит запрещённую лексику.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$t['reviews']} (course_id,user_id,rating,content,ip_address,email_hash,created_at,updated_at) VALUES (%d,%d,%d,%s,%s,%s,%s,%s)
             ON DUPLICATE KEY UPDATE rating=VALUES(rating), content=VALUES(content), updated_at=VALUES(updated_at)",
            $course_id,
            $user_id,
            $rating,
            $content,
            Alex_LMS_Helpers::user_ip(),
            hash('sha256', wp_get_current_user()->user_email),
            current_time('mysql'),
            current_time('mysql')
        ));
        update_post_meta($course_id, '_alex_rating', self::average_rating($course_id));
        Alex_LMS_Helpers::flash('Отзыв сохранён.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function reply_review(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $review_id = absint($_POST['review_id'] ?? 0);
        $reply = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['reply'] ?? ''));
        $review = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['reviews']} WHERE id=%d", $review_id));
        if (! $review) {
            Alex_LMS_Helpers::flash('Отзыв не найден.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $course = get_post((int) $review->course_id);
        if (! $course || (int) $course->post_author !== get_current_user_id()) {
            wp_die('Forbidden');
        }
        $wpdb->update($t['reviews'], ['instructor_reply' => $reply, 'updated_at' => current_time('mysql')], ['id' => $review_id]);
        Alex_LMS_Helpers::notify((int) $review->user_id, 'review_reply', 'Инструктор ответил на ваш отзыв', get_the_title((int) $review->course_id), 'review', $review_id);
        Alex_LMS_Helpers::flash('Ответ сохранён.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function course_discussion(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $course_id = absint($_POST['course_id'] ?? 0);
        if (! self::enrolled(get_current_user_id(), $course_id)) {
            Alex_LMS_Helpers::flash('Обсуждение доступно только участникам курса.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $message = Alex_LMS_Helpers::sanitize_textarea((string) ($_POST['message'] ?? ''));
        if (! Alex_LMS_Security::enforce_content_rules($message, get_current_user_id())) {
            Alex_LMS_Helpers::flash('Сообщение отклонено модерацией.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $attachment = Alex_LMS_Helpers::get_upload_attachment_id('attachment');
        $wpdb->insert($t['course_discussions'], [
            'course_id' => $course_id,
            'user_id' => get_current_user_id(),
            'parent_id' => absint($_POST['parent_id'] ?? 0) ?: null,
            'message' => $message,
            'attachment_id' => $attachment ?: null,
            'created_at' => current_time('mysql'),
        ]);
        Alex_LMS_Helpers::flash('Сообщение опубликовано.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public function create_coupon(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $course_id = absint($_POST['course_id'] ?? 0);
        $course = get_post($course_id);
        if (! $course || (int) $course->post_author !== get_current_user_id()) {
            wp_die('Forbidden');
        }
        $wpdb->insert($t['coupons'], [
            'course_id' => $course_id,
            'code' => strtoupper(sanitize_text_field(wp_unslash($_POST['code'] ?? ''))),
            'discount_type' => sanitize_text_field(wp_unslash($_POST['discount_type'] ?? 'percent')),
            'discount_value' => (float) ($_POST['discount_value'] ?? 0),
            'expires_at' => sanitize_text_field(wp_unslash($_POST['expires_at'] ?? '')) ?: null,
            'usage_limit' => absint($_POST['usage_limit'] ?? 0) ?: null,
            'is_active' => 1,
            'created_by' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
        Alex_LMS_Helpers::flash('Купон сохранён.', 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    public static function apply_coupon(string $code, int $course_id, float $price): array
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $code = strtoupper(trim($code));
        if ($code === '') {
            return ['price' => $price, 'discount' => 0, 'coupon' => null];
        }
        $coupon = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['coupons']} WHERE code=%s AND is_active=1 AND (course_id IS NULL OR course_id=%d)", $code, $course_id), ARRAY_A);
        if (! $coupon) {
            return ['price' => $price, 'discount' => 0, 'coupon' => null];
        }
        if (! empty($coupon['expires_at']) && strtotime((string) $coupon['expires_at']) < time()) {
            return ['price' => $price, 'discount' => 0, 'coupon' => null];
        }
        if (! empty($coupon['usage_limit']) && (int) $coupon['used_count'] >= (int) $coupon['usage_limit']) {
            return ['price' => $price, 'discount' => 0, 'coupon' => null];
        }
        $discount = $coupon['discount_type'] === 'percent' ? round($price * ((float) $coupon['discount_value'] / 100), 2) : (float) $coupon['discount_value'];
        $newPrice = max(0, $price - $discount);
        return ['price' => $newPrice, 'discount' => $discount, 'coupon' => $coupon];
    }

    public function checkout(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $user_id = get_current_user_id();
        $gateway = sanitize_text_field(wp_unslash($_POST['gateway'] ?? 'demo'));
        $couponCode = sanitize_text_field(wp_unslash($_POST['coupon_code'] ?? ''));
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['cart']} WHERE user_id=%d", $user_id), ARRAY_A) ?: [];
        if (empty($items)) {
            Alex_LMS_Helpers::flash('Корзина пуста.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $orderTotal = 0.0;
        $discountTotal = 0.0;
        $preparedItems = [];
        foreach ($items as $item) {
            $course_id = (int) $item['course_id'];
            $basePrice = self::course_price($course_id);
            $applied = self::apply_coupon($couponCode, $course_id, $basePrice);
            $preparedItems[] = ['course_id' => $course_id, 'price' => $applied['price']];
            $orderTotal += $applied['price'];
            $discountTotal += $applied['discount'];
        }
        $orderKey = wp_generate_password(24, false, false);
        $wpdb->insert($t['orders'], [
            'user_id' => $user_id,
            'order_key' => $orderKey,
            'gateway' => $gateway,
            'status' => 'pending',
            'total' => $orderTotal,
            'discount_total' => $discountTotal,
            'coupon_code' => $couponCode ?: null,
            'currency' => Alex_LMS_Helpers::option('default_currency', 'USD'),
            'meta' => wp_json_encode(['items' => $preparedItems]),
            'created_at' => current_time('mysql'),
        ]);
        $orderId = (int) $wpdb->insert_id;
        foreach ($preparedItems as $item) {
            $wpdb->insert($t['order_items'], [
                'order_id' => $orderId,
                'course_id' => $item['course_id'],
                'instructor_id' => (int) get_post_field('post_author', $item['course_id']),
                'price' => $item['price'],
                'quantity' => 1,
            ]);
        }

        if ($gateway === 'demo' || (! Alex_LMS_Helpers::option('stripe_secret_key') && ! Alex_LMS_Helpers::option('paypal_client_id'))) {
            $this->mark_order_paid($orderId);
            Alex_LMS_Helpers::flash('Оплата через demo-gateway прошла успешно.', 'success');
            Alex_LMS_Helpers::redirect_back(['order_paid' => $orderId]);
        }

        if ($gateway === 'stripe' && Alex_LMS_Helpers::option('stripe_secret_key')) {
            $redirect = $this->create_stripe_checkout($orderId);
            if ($redirect) {
                wp_safe_redirect($redirect);
                exit;
            }
        }

        if ($gateway === 'paypal' && Alex_LMS_Helpers::option('paypal_client_id')) {
            $redirect = $this->create_paypal_checkout($orderId);
            if ($redirect) {
                wp_safe_redirect($redirect);
                exit;
            }
        }

        Alex_LMS_Helpers::flash('Не удалось инициализировать платёж.', 'error');
        Alex_LMS_Helpers::redirect_back();
    }

    private function create_stripe_checkout(int $order_id): ?string
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE id=%d", $order_id), ARRAY_A);
        if (! $order) {
            return null;
        }
        $success = add_query_arg(['alex_gateway' => 'stripe', 'order_id' => $order_id, 'alex_payment_success' => 1], home_url('/'));
        $cancel = add_query_arg(['alex_gateway' => 'stripe', 'order_id' => $order_id, 'alex_payment_cancel' => 1], home_url('/'));
        $body = [
            'mode' => 'payment',
            'success_url' => $success . '&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancel,
            'line_items[0][price_data][currency]' => strtolower($order['currency']),
            'line_items[0][price_data][product_data][name]' => 'Alexandria order #' . $order_id,
            'line_items[0][price_data][unit_amount]' => (int) round(((float) $order['total']) * 100),
            'line_items[0][quantity]' => 1,
        ];
        $response = wp_remote_post('https://api.stripe.com/v1/checkout/sessions', [
            'timeout' => 25,
            'headers' => ['Authorization' => 'Bearer ' . Alex_LMS_Helpers::option('stripe_secret_key')],
            'body' => $body,
        ]);
        if (is_wp_error($response)) {
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data['url'])) {
            return null;
        }
        $wpdb->update($t['orders'], ['provider_session_id' => $data['id'] ?? null], ['id' => $order_id]);
        return esc_url_raw($data['url']);
    }

    private function create_paypal_checkout(int $order_id): ?string
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE id=%d", $order_id), ARRAY_A);
        if (! $order) {
            return null;
        }
        $token = $this->paypal_access_token();
        if (! $token) {
            return null;
        }
        $base = Alex_LMS_Helpers::option('paypal_mode', 'sandbox') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $success = add_query_arg(['alex_gateway' => 'paypal', 'order_id' => $order_id, 'alex_payment_success' => 1], home_url('/'));
        $cancel = add_query_arg(['alex_gateway' => 'paypal', 'order_id' => $order_id, 'alex_payment_cancel' => 1], home_url('/'));
        $response = wp_remote_post($base . '/v2/checkout/orders', [
            'timeout' => 25,
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'],
            'body' => wp_json_encode([
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => 'alex-' . $order_id,
                    'amount' => ['currency_code' => $order['currency'], 'value' => number_format((float) $order['total'], 2, '.', '')],
                ]],
                'application_context' => [
                    'return_url' => $success,
                    'cancel_url' => $cancel,
                ],
            ]),
        ]);
        if (is_wp_error($response)) {
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data['id'])) {
            return null;
        }
        $wpdb->update($t['orders'], ['provider_order_id' => $data['id']], ['id' => $order_id]);
        foreach ((array) ($data['links'] ?? []) as $link) {
            if (($link['rel'] ?? '') === 'approve') {
                return esc_url_raw($link['href']);
            }
        }
        return null;
    }

    private function paypal_access_token(): ?string
    {
        $base = Alex_LMS_Helpers::option('paypal_mode', 'sandbox') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $auth = base64_encode(Alex_LMS_Helpers::option('paypal_client_id') . ':' . Alex_LMS_Helpers::option('paypal_client_secret'));
        $response = wp_remote_post($base . '/v1/oauth2/token', [
            'timeout' => 20,
            'headers' => ['Authorization' => 'Basic ' . $auth],
            'body' => ['grant_type' => 'client_credentials'],
        ]);
        if (is_wp_error($response)) {
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return $data['access_token'] ?? null;
    }

    public function handle_gateway_return(): void
    {
        if (empty($_GET['alex_gateway']) || empty($_GET['order_id']) || empty($_GET['alex_payment_success'])) {
            return;
        }
        $gateway = sanitize_key(wp_unslash($_GET['alex_gateway']));
        $order_id = absint($_GET['order_id']);
        if ($gateway === 'stripe') {
            $this->verify_stripe_return($order_id, sanitize_text_field(wp_unslash($_GET['session_id'] ?? '')));
        }
        if ($gateway === 'paypal') {
            $this->verify_paypal_return($order_id);
        }
    }

    private function verify_stripe_return(int $order_id, string $session_id): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        if (! $session_id || ! Alex_LMS_Helpers::option('stripe_secret_key')) {
            return;
        }
        $response = wp_remote_get('https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($session_id), [
            'headers' => ['Authorization' => 'Bearer ' . Alex_LMS_Helpers::option('stripe_secret_key')],
            'timeout' => 20,
        ]);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (($data['payment_status'] ?? '') === 'paid') {
            $wpdb->update($t['orders'], ['provider_session_id' => $session_id], ['id' => $order_id]);
            $this->mark_order_paid($order_id);
            Alex_LMS_Helpers::flash('Оплата Stripe подтверждена.', 'success');
            Alex_LMS_Helpers::redirect_back(['order_paid' => $order_id]);
        }
    }

    private function verify_paypal_return(int $order_id): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE id=%d", $order_id), ARRAY_A);
        if (! $order || empty($order['provider_order_id'])) {
            return;
        }
        $token = $this->paypal_access_token();
        if (! $token) {
            return;
        }
        $base = Alex_LMS_Helpers::option('paypal_mode', 'sandbox') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $response = wp_remote_post($base . '/v2/checkout/orders/' . rawurlencode($order['provider_order_id']) . '/capture', [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'],
            'timeout' => 20,
        ]);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (($data['status'] ?? '') === 'COMPLETED' || (($data['purchase_units'][0]['payments']['captures'][0]['status'] ?? '') === 'COMPLETED')) {
            $this->mark_order_paid($order_id);
            Alex_LMS_Helpers::flash('Оплата PayPal подтверждена.', 'success');
            Alex_LMS_Helpers::redirect_back(['order_paid' => $order_id]);
        }
    }

    public function mark_order_paid(int $order_id): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE id=%d", $order_id), ARRAY_A);
        if (! $order || $order['status'] === 'paid') {
            return;
        }
        $wpdb->update($t['orders'], ['status' => 'paid', 'paid_at' => current_time('mysql')], ['id' => $order_id]);
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['order_items']} WHERE order_id=%d", $order_id), ARRAY_A) ?: [];
        foreach ($items as $item) {
            self::enroll_user((int) $order['user_id'], (int) $item['course_id'], $order_id);
            if (! empty($order['coupon_code'])) {
                $wpdb->query($wpdb->prepare("UPDATE {$t['coupons']} SET used_count = used_count + 1 WHERE code=%s", strtoupper((string) $order['coupon_code'])));
            }
            Alex_LMS_Helpers::notify((int) $item['instructor_id'], 'new_sale', 'Новая продажа курса', 'Заказ #' . $order_id . ' оплачен.', 'order', $order_id);
        }
        $wpdb->delete($t['cart'], ['user_id' => (int) $order['user_id']]);
        Alex_LMS_Helpers::log('order_paid', (int) $order['user_id'], 'order', $order_id, ['gateway' => $order['gateway'], 'total' => $order['total']]);
    }

    public function request_refund(): void
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::verify_nonce()) {
            wp_die('Unauthorized');
        }
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $order_id = absint($_POST['order_id'] ?? 0);
        $course_id = absint($_POST['course_id'] ?? 0);
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE id=%d AND user_id=%d", $order_id, get_current_user_id()), ARRAY_A);
        if (! $order || $order['status'] !== 'paid') {
            Alex_LMS_Helpers::flash('Заказ не найден.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if (! empty($order['coupon_code'])) {
            Alex_LMS_Helpers::flash('Возврат невозможен: был использован купон.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $progress = self::get_progress(get_current_user_id(), $course_id);
        if ($progress >= 50) {
            Alex_LMS_Helpers::flash('Возврат запрещён: курс пройден на 50% и более.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        if ($progress >= 10) {
            Alex_LMS_Helpers::flash('Возврат по правилам доступен только при прохождении менее 10% курса.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $item = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['order_items']} WHERE order_id=%d AND course_id=%d", $order_id, $course_id), ARRAY_A);
        if (! $item) {
            Alex_LMS_Helpers::flash('Позиция заказа не найдена.', 'error');
            Alex_LMS_Helpers::redirect_back();
        }
        $refundAmount = round(((float) $item['price']) * ((float) Alex_LMS_Helpers::option('refund_percent_under_10', 50) / 100), 2);
        $wpdb->insert($t['refunds'], [
            'order_id' => $order_id,
            'user_id' => get_current_user_id(),
            'course_id' => $course_id,
            'amount' => $refundAmount,
            'status' => 'approved',
            'reason' => sanitize_text_field(wp_unslash($_POST['reason'] ?? '')), 
            'created_at' => current_time('mysql'),
        ]);
        $threshold = (float) Alex_LMS_Helpers::option('refund_threshold_percent', 20);
        $refundCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['refunds']} WHERE course_id=%d AND status='approved'", $course_id));
        $salesCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['order_items']} WHERE course_id=%d", $course_id));
        $ratio = $salesCount > 0 ? ($refundCount / $salesCount) * 100 : 0;
        $coveredBy = $ratio > $threshold ? 'instructor' : 'platform';
        $wpdb->update($t['enrollments'], ['status' => 'refunded'], ['user_id' => get_current_user_id(), 'course_id' => $course_id]);
        Alex_LMS_Helpers::notify(get_current_user_id(), 'refund', 'Возврат обработан', 'Сумма: ' . Alex_LMS_Helpers::money($refundAmount));
        Alex_LMS_Helpers::notify((int) $item['instructor_id'], 'refund_notice', 'Возврат по курсу', 'Покрытие: ' . $coveredBy);
        Alex_LMS_Helpers::flash('Возврат одобрен. Сумма: ' . Alex_LMS_Helpers::money($refundAmount), 'success');
        Alex_LMS_Helpers::redirect_back();
    }

    private static function maybe_award_purchase_achievements(int $user_id): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $purchases = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['orders']} WHERE user_id=%d AND status='paid'", $user_id));
        if ($purchases >= 1) {
            Alex_LMS_Helpers::award_achievement($user_id, 'first_course');
        }
    }

    private static function maybe_award_course_achievements(int $user_id): void
    {
        global $wpdb;
        $t = Alex_LMS_Helpers::tables();
        $completed = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['enrollments']} WHERE user_id=%d AND progress>=100", $user_id));
        if ($completed >= 5) {
            Alex_LMS_Helpers::award_achievement($user_id, 'excellent_student');
        }
    }
}
