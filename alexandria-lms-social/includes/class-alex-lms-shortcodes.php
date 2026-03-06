<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Shortcodes
{
    private Alex_LMS_Social_Auth $social_auth;

    public function __construct(Alex_LMS_Social_Auth $social_auth)
    {
        $this->social_auth = $social_auth;
        add_action('init', [$this, 'register']);
    }

    public function register(): void
    {
        $map = [
            'alex_home_hero' => 'home_hero',
            'alex_home_top_courses' => 'home_top_courses',
            'alex_course_filters' => 'course_filters',
            'alex_platform_about' => 'platform_about',
            'alex_platform_footer' => 'platform_footer',
            'alex_auth' => 'auth',
            'alex_dashboard_nav' => 'dashboard_nav',
            'alex_dashboard' => 'dashboard',
            'alex_profile_edit' => 'profile_edit',
            'alex_my_courses' => 'my_courses',
            'alex_instructor_courses' => 'instructor_courses',
            'alex_achievements' => 'achievements',
            'alex_wishlist' => 'wishlist',
            'alex_cart' => 'cart',
            'alex_purchase_history' => 'purchase_history',
            'alex_course_list' => 'course_list',
            'alex_course_page' => 'course_page',
            'alex_lessons' => 'lessons',
            'alex_lesson_tabs' => 'lesson_tabs',
            'alex_friends' => 'friends',
            'alex_profile' => 'profile',
            'alex_notifications_bell' => 'notifications_bell',
            'alex_notifications' => 'notifications',
            'alex_chat_list' => 'chat_list',
            'alex_chat_window' => 'chat_window',
            'alex_activity_feed' => 'activity_feed',
            'alex_communities' => 'communities',
            'alex_community_page' => 'community_page',
            'alex_instructor_course_editor' => 'instructor_course_editor',
            'alex_community_editor' => 'community_editor',
            'alex_export_data' => 'export_data',
            'alex_delete_account' => 'delete_account',
        ];
        foreach ($map as $tag => $method) {
            add_shortcode($tag, [$this, $method]);
        }
    }

    public function home_hero(): string
    {
        return '<section class="alex-hero alex-hero--home"><div class="alex-hero__inner"><h1 class="alex-hero__title">Учись, общайся, развивайся!</h1><p class="alex-hero__text">Alexandria объединяет онлайн-курсы, сообщества, чаты, достижения и удобный личный кабинет.</p><div class="alex-hero__actions"><a class="alex-button alex-button--primary" href="#auth">Начать бесплатно</a><a class="alex-button alex-button--secondary" href="#about">Подробнее</a></div></div></section>';
    }

    public function home_top_courses(): string
    {
        $posts = get_posts(['post_type' => 'alex_course', 'posts_per_page' => 5, 'post_status' => 'publish', 'meta_key' => '_alex_students_count', 'orderby' => 'meta_value_num', 'order' => 'DESC']);
        $html = '<section class="alex-top-courses"><h2 class="alex-section-title">Популярные курсы</h2><div class="alex-grid alex-grid--courses">';
        foreach ($posts as $post) {
            $html .= $this->course_card($post);
        }
        return $html . '</div></section>';
    }

    public function course_filters(): string
    {
        $cats = get_terms(['taxonomy' => 'alex_course_category', 'hide_empty' => false]);
        $q = sanitize_text_field(wp_unslash($_GET['alex_search'] ?? ''));
        $html = '<form class="alex-filter alex-filter--courses" method="get"><div class="alex-filter__row">';
        $html .= '<input class="alex-filter__input" type="text" name="alex_search" placeholder="Поиск по названию, категории, автору" value="' . esc_attr($q) . '">';
        $html .= '<select class="alex-filter__select" name="alex_category"><option value="">Категория</option>';
        foreach ($cats as $cat) {
            $selected = selected(sanitize_text_field(wp_unslash($_GET['alex_category'] ?? '')), $cat->slug, false);
            $html .= '<option value="' . esc_attr($cat->slug) . '" ' . $selected . '>' . esc_html($cat->name) . '</option>';
        }
        $html .= '</select>';
        $html .= '<select class="alex-filter__select" name="alex_price"><option value="">Цена</option><option value="free">Бесплатные</option><option value="paid">Платные</option></select>';
        $html .= '<select class="alex-filter__select" name="alex_popularity"><option value="">Популярность</option><option value="top">Топ</option><option value="new">Новинки</option></select>';
        $html .= '<select class="alex-filter__select" name="alex_difficulty"><option value="">Сложность</option><option value="Новичок">Новичок</option><option value="Средний">Средний</option><option value="Продвинутый">Продвинутый</option></select>';
        $html .= '<button class="alex-button alex-button--primary">Применить фильтры</button></div></form>';
        return $html;
    }

    public function platform_about(): string
    {
        return '<section id="about" class="alex-about"><div class="alex-feature"><span class="alex-feature__icon">📚</span><strong class="alex-feature__title">Тысячи курсов</strong></div><div class="alex-feature"><span class="alex-feature__icon">💬</span><strong class="alex-feature__title">Сообщества и чаты</strong></div><div class="alex-feature"><span class="alex-feature__icon">🏆</span><strong class="alex-feature__title">Сертификаты и достижения</strong></div></section>';
    }

    public function platform_footer(): string
    {
        return '<footer class="alex-footer"><div class="alex-footer__links"><a class="alex-footer__link" href="#">О нас</a><a class="alex-footer__link" href="#">Контакты</a><a class="alex-footer__link" href="#">Помощь</a></div><div class="alex-footer__social">Facebook · Instagram · VK · Telegram</div><div class="alex-footer__copy">© 2025 Alexandria</div></footer>';
    }

    public function auth(): string
    {
        $verifyUser = absint($_GET['alex_verify_user'] ?? 0);
        $resetUser = absint($_GET['alex_reset_user'] ?? 0);
        $twofaUser = absint($_GET['alex_2fa_user'] ?? 0);
        $html = '<div id="auth" class="alex-auth">' . Alex_LMS_Helpers::flash_messages();
        $html .= '<div class="alex-auth__grid"><div class="alex-auth__panel alex-auth__panel--register"><h3 class="alex-auth__title">Регистрация</h3><form class="alex-form alex-form--register" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_register"><input class="alex-form__input" name="name" placeholder="Имя"><input class="alex-form__input" name="email" placeholder="Email"><input class="alex-form__input" name="phone" placeholder="Телефон"><input class="alex-form__input" type="password" name="password" placeholder="Пароль"><input class="alex-form__input" type="password" name="password_confirm" placeholder="Подтверждение пароля"><select class="alex-form__select" name="role"><option value="alex_student">Пользователь</option><option value="alex_instructor">Инструктор</option></select><label class="alex-form__checkbox"><input type="checkbox" name="privacy_policy" value="1"> Я принимаю политику конфиденциальности</label><button class="alex-button alex-button--primary">Создать аккаунт</button></form>' . $this->oauth_buttons() . '</div>';
        $html .= '<div class="alex-auth__panel alex-auth__panel--login"><h3 class="alex-auth__title">Вход</h3><form class="alex-form alex-form--login" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_login"><input class="alex-form__input" name="email" placeholder="Email"><input class="alex-form__input" type="password" name="password" placeholder="Пароль"><button class="alex-button alex-button--primary">Войти</button></form>' . $this->oauth_buttons() . '<h4 class="alex-auth__subtitle">Забыли пароль?</h4><form class="alex-form alex-form--reset-request" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_request_reset"><input class="alex-form__input" name="email" placeholder="Email для восстановления"><button class="alex-button alex-button--secondary">Отправить код</button></form></div></div>';
        if ($verifyUser) {
            $html .= '<div class="alex-auth__panel alex-auth__panel--verify"><h3 class="alex-auth__title">Подтверждение email</h3><form method="post" class="alex-form" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_verify_email"><input type="hidden" name="user_id" value="' . esc_attr((string) $verifyUser) . '"><input class="alex-form__input" name="otp_code" placeholder="Введите код"><button class="alex-button alex-button--primary">Подтвердить</button></form></div>';
        }
        if ($twofaUser) {
            $html .= '<div class="alex-auth__panel alex-auth__panel--verify2fa"><h3 class="alex-auth__title">2FA для инструктора</h3><form method="post" class="alex-form" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_verify_2fa"><input type="hidden" name="user_id" value="' . esc_attr((string) $twofaUser) . '"><input class="alex-form__input" name="otp_code" placeholder="Код 2FA"><button class="alex-button alex-button--primary">Подтвердить вход</button></form></div>';
        }
        if ($resetUser) {
            $html .= '<div class="alex-auth__panel alex-auth__panel--reset"><h3 class="alex-auth__title">Сброс пароля</h3><form method="post" class="alex-form" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_reset_password"><input type="hidden" name="user_id" value="' . esc_attr((string) $resetUser) . '"><input class="alex-form__input" name="otp_code" placeholder="Код из письма"><input class="alex-form__input" type="password" name="password" placeholder="Новый пароль"><input class="alex-form__input" type="password" name="password_confirm" placeholder="Повторите пароль"><button class="alex-button alex-button--primary">Сохранить пароль</button></form></div>';
        }
        return $html . '</div>';
    }

    private function oauth_buttons(): string
    {
        $buttons = ['google' => 'Google', 'yandex' => 'Yandex', 'vk' => 'VK'];
        $html = '<div class="alex-oauth">';
        foreach ($buttons as $provider => $label) {
            $url = $this->social_auth->auth_url($provider);
            $class = 'alex-oauth__button alex-oauth__button--' . $provider;
            $html .= '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        }
        return $html . '</div>';
    }

    public function dashboard_nav(): string
    {
        if (! is_user_logged_in()) {
            return '';
        }
        $items = ['Мой кабинет', 'Мои курсы', 'Мои друзья', 'Мои сообщества', 'Мои книги', 'Корзина / Избранное'];
        $html = '<nav class="alex-dashboard-nav"><button class="alex-dashboard-nav__toggle">☰</button><ul class="alex-dashboard-nav__list">';
        foreach ($items as $item) {
            $html .= '<li class="alex-dashboard-nav__item">' . esc_html($item) . '</li>';
        }
        if (Alex_LMS_Helpers::user_is_instructor()) {
            $html .= '<li class="alex-dashboard-nav__item">Мои курсы (автор)</li>';
        }
        $html .= '</ul></nav>';
        return $html;
    }

    public function dashboard(): string
    {
        if (! is_user_logged_in()) {
            return '<div class="alex-empty">Войдите, чтобы увидеть личный кабинет.</div>';
        }
        $user = wp_get_current_user();
        $trust = Alex_LMS_Helpers::trust_status($user->ID);
        $html = '<section class="alex-dashboard"><div class="alex-dashboard__header">' . Alex_LMS_Helpers::avatar_html($user->ID, 96, 'alex-dashboard__avatar') . '<div class="alex-dashboard__meta"><h2 class="alex-dashboard__title">' . esc_html($user->display_name) . '</h2><div class="alex-dashboard__status">' . esc_html(Alex_LMS_Helpers::get_user_status($user->ID)) . '</div><div class="alex-dashboard__trust">' . esc_html($trust['label']) . '</div></div></div>';
        $html .= '<div class="alex-dashboard__panels"><div class="alex-panel">' . $this->my_courses() . '</div><div class="alex-panel">' . $this->friends() . '</div><div class="alex-panel">' . $this->achievements() . '</div><div class="alex-panel alex-panel--books"><h3 class="alex-panel__title">Мои книги</h3><div class="alex-empty">Будет добавлено позже</div></div></div>';
        if (Alex_LMS_Helpers::user_is_instructor()) {
            $html .= '<div class="alex-panel alex-panel--instructor">' . $this->instructor_courses() . '</div>';
        }
        return $html . '</section>';
    }

    public function profile_edit(): string
    {
        if (! is_user_logged_in()) {
            return '';
        }
        $u = wp_get_current_user();
        $html = '<section class="alex-profile-edit"><h3 class="alex-section-title">Редактирование профиля</h3><form class="alex-form alex-form--profile" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_save_profile"><input class="alex-form__input" name="display_name" value="' . esc_attr($u->display_name) . '" placeholder="Имя"><input class="alex-form__input" name="status" value="' . esc_attr(Alex_LMS_Helpers::get_user_status($u->ID)) . '" placeholder="Статус"><textarea class="alex-form__textarea" name="bio" placeholder="Биография">' . esc_textarea(Alex_LMS_Helpers::get_user_bio($u->ID)) . '</textarea><input class="alex-form__input" name="phone" value="' . esc_attr((string) get_user_meta($u->ID, 'alex_phone', true)) . '" placeholder="Телефон"><select class="alex-form__select" name="privacy_add_friends"><option value="public">Все</option><option value="friends_of_friends">Только друзья друзей</option><option value="none">Никто</option></select><select class="alex-form__select" name="privacy_friend_list"><option value="public">Список друзей публичный</option><option value="friends">Только для друзей</option></select><input class="alex-form__file" type="file" name="avatar"><button class="alex-button alex-button--primary">Сохранить профиль</button></form><form class="alex-form alex-form--password" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_change_password"><input class="alex-form__input" type="password" name="old_password" placeholder="Старый пароль"><input class="alex-form__input" type="password" name="new_password" placeholder="Новый пароль"><input class="alex-form__input" type="password" name="new_password_confirm" placeholder="Повторите новый пароль"><button class="alex-button alex-button--secondary">Сменить пароль</button></form></section>';
        return $html;
    }

    public function my_courses(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT e.*, p.post_title FROM {$t['enrollments']} e LEFT JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=e.course_id WHERE e.user_id=%d AND e.status='active'", get_current_user_id()), ARRAY_A) ?: [];
        $html = '<section class="alex-my-courses"><h3 class="alex-section-title">Мои курсы</h3>';
        if (empty($rows)) { return $html . '<div class="alex-empty">Вы ещё не записаны на курсы</div></section>'; }
        $html .= '<div class="alex-list alex-list--courses">';
        foreach ($rows as $row) {
            $html .= '<div class="alex-list__item alex-list__item--course"><strong class="alex-list__title">' . esc_html((string) $row['post_title']) . '</strong><span class="alex-list__meta">Прогресс: ' . esc_html((string) $row['progress']) . '%</span></div>';
        }
        return $html . '</div></section>';
    }

    public function instructor_courses(): string
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor()) { return ''; }
        $posts = get_posts(['post_type' => 'alex_course', 'posts_per_page' => 100, 'author' => get_current_user_id(), 'post_status' => ['publish', 'draft']]);
        $html = '<section class="alex-instructor-courses"><h3 class="alex-section-title">Мои курсы (автор)</h3>';
        if (empty($posts)) { return $html . '<div class="alex-empty">Пока нет созданных курсов.</div></section>'; }
        foreach ($posts as $post) {
            $html .= '<div class="alex-course-admin"><strong class="alex-course-admin__title">' . esc_html($post->post_title) . '</strong><div class="alex-course-admin__stats">Слушатели: ' . esc_html((string) get_post_meta($post->ID, '_alex_students_count', true)) . ' · Рейтинг: ' . esc_html((string) Alex_LMS_Courses::average_rating($post->ID)) . ' · Доход: ' . esc_html(Alex_LMS_Helpers::money((float) get_post_meta($post->ID, '_alex_revenue', true))) . '</div></div>';
        }
        return $html . '</section>';
    }

    public function achievements(): string
    {
        if (! is_user_logged_in()) { return ''; }
        $defs = Alex_LMS_Helpers::get_achievement_defs();
        $rows = Alex_LMS_Helpers::user_achievements(get_current_user_id());
        $html = '<section class="alex-achievements"><h3 class="alex-section-title">Мои достижения</h3>';
        if (empty($rows)) { return $html . '<div class="alex-empty">Пока нет достижений и сертификатов</div></section>'; }
        $html .= '<div class="alex-badges">';
        foreach ($rows as $row) {
            $def = $defs[$row['achievement_key']] ?? ['label' => $row['achievement_key'], 'description' => ''];
            $html .= '<div class="alex-badge"><strong class="alex-badge__title">' . esc_html($def['label']) . '</strong><span class="alex-badge__desc">' . esc_html($def['description']) . '</span></div>';
        }
        return $html . '</div></section>';
    }

    public function wishlist(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT p.* FROM {$t['wishlist']} w INNER JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=w.course_id WHERE w.user_id=%d", get_current_user_id())) ?: [];
        $html = '<section class="alex-wishlist"><h3 class="alex-section-title">Избранное</h3>';
        if (empty($rows)) { return $html . '<div class="alex-empty">Нет курсов в избранном</div></section>'; }
        $html .= '<div class="alex-grid alex-grid--courses">';
        foreach ($rows as $post) { $html .= $this->course_card($post); }
        return $html . '</div></section>';
    }

    public function cart(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT c.course_id, p.post_title FROM {$t['cart']} c INNER JOIN {$GLOBALS['wpdb']->posts} p ON p.ID=c.course_id WHERE c.user_id=%d", get_current_user_id()), ARRAY_A) ?: [];
        $html = '<section class="alex-cart"><h3 class="alex-section-title">Корзина</h3>';
        if (empty($rows)) { return $html . '<div class="alex-empty">Корзина пуста</div></section>'; }
        $sum = 0.0; $html .= '<div class="alex-cart__items">';
        foreach ($rows as $row) {
            $price = Alex_LMS_Courses::course_price((int) $row['course_id']); $sum += $price;
            $html .= '<div class="alex-cart__item"><span class="alex-cart__title">' . esc_html($row['post_title']) . '</span><span class="alex-cart__price">' . esc_html(Alex_LMS_Helpers::money($price)) . '</span><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_remove_from_cart"><input type="hidden" name="course_id" value="' . esc_attr((string) $row['course_id']) . '"><button class="alex-button alex-button--ghost">Удалить</button></form></div>';
        }
        $html .= '</div><form class="alex-checkout" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_checkout"><input class="alex-form__input" name="coupon_code" placeholder="Купон"><select class="alex-form__select" name="gateway"><option value="demo">Demo</option><option value="stripe">Stripe</option><option value="paypal">PayPal</option></select><div class="alex-cart__total">Итого: ' . esc_html(Alex_LMS_Helpers::money($sum)) . '</div><button class="alex-button alex-button--primary">Перейти к оплате</button></form></section>';
        return $html;
    }

    public function purchase_history(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $orders = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE user_id=%d ORDER BY created_at DESC", get_current_user_id()), ARRAY_A) ?: [];
        $html = '<section class="alex-purchases"><h3 class="alex-section-title">История покупок</h3>';
        if (empty($orders)) { return $html . '<div class="alex-empty">Покупок пока нет</div></section>'; }
        $html .= '<table class="alex-table"><thead><tr><th>Дата</th><th>Сумма</th><th>Статус</th><th>Действие</th></tr></thead><tbody>';
        foreach ($orders as $order) {
            $html .= '<tr><td>' . esc_html($order['created_at']) . '</td><td>' . esc_html(Alex_LMS_Helpers::money((float) $order['total'])) . '</td><td>' . esc_html($order['status']) . '</td><td>' . esc_html($order['gateway']) . '</td></tr>';
        }
        return $html . '</tbody></table></section>';
    }

    public function course_list(): string
    {
        $metaQuery = ['relation' => 'AND'];
        $taxQuery = [];
        if (! empty($_GET['alex_price'])) {
            if ($_GET['alex_price'] === 'free') {
                $metaQuery[] = ['key' => '_alex_price', 'value' => 0, 'compare' => '<=', 'type' => 'NUMERIC'];
            } elseif ($_GET['alex_price'] === 'paid') {
                $metaQuery[] = ['key' => '_alex_price', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC'];
            }
        }
        if (! empty($_GET['alex_difficulty'])) { $metaQuery[] = ['key' => '_alex_difficulty', 'value' => sanitize_text_field(wp_unslash($_GET['alex_difficulty']))]; }
        if (! empty($_GET['alex_popularity'])) { $metaQuery[] = ['key' => $_GET['alex_popularity'] === 'top' ? '_alex_is_top' : '_alex_is_new', 'value' => 1]; }
        if (! empty($_GET['alex_category'])) { $taxQuery[] = ['taxonomy' => 'alex_course_category', 'field' => 'slug', 'terms' => sanitize_text_field(wp_unslash($_GET['alex_category']))]; }
        $posts = get_posts(['post_type' => 'alex_course', 'posts_per_page' => 50, 'post_status' => 'publish', 's' => sanitize_text_field(wp_unslash($_GET['alex_search'] ?? '')), 'meta_query' => count($metaQuery) > 1 ? $metaQuery : [], 'tax_query' => $taxQuery]);
        $html = '<section class="alex-course-list"><div class="alex-grid alex-grid--courses">';
        foreach ($posts as $post) { $html .= $this->course_card($post); }
        if (empty($posts)) { $html .= '<div class="alex-empty">Курсы не найдены.</div>'; }
        return $html . '</div></section>';
    }

    private function course_card(WP_Post $post): string
    {
        $thumb = get_the_post_thumbnail_url($post->ID, 'medium');
        $price = Alex_LMS_Courses::course_price($post->ID);
        $rating = Alex_LMS_Courses::average_rating($post->ID);
        $students = (int) get_post_meta($post->ID, '_alex_students_count', true);
        $html = '<article class="alex-course-card"><div class="alex-course-card__cover"' . ($thumb ? ' style="background-image:url(' . esc_url($thumb) . ')"' : '') . '></div><div class="alex-course-card__body"><h3 class="alex-course-card__title">' . esc_html($post->post_title) . '</h3><div class="alex-course-card__excerpt">' . esc_html(wp_trim_words($post->post_excerpt ?: $post->post_content, 18)) . '</div><div class="alex-course-card__meta">' . Alex_LMS_Helpers::render_stars($rating) . '<span class="alex-course-card__students">👥 ' . esc_html((string) $students) . '</span><span class="alex-course-card__price">' . esc_html($price > 0 ? Alex_LMS_Helpers::money($price) : 'Бесплатно') . '</span></div><div class="alex-course-card__actions"><a class="alex-button alex-button--secondary" href="' . esc_url(add_query_arg(['course_id' => $post->ID])) . '">Подробнее</a>';
        if (is_user_logged_in()) {
            $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="course_id" value="' . esc_attr((string) $post->ID) . '"><input type="hidden" name="action" value="alex_toggle_wishlist"><button class="alex-button alex-button--ghost">В избранное</button></form>';
            if ($price > 0) {
                $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="course_id" value="' . esc_attr((string) $post->ID) . '"><input type="hidden" name="action" value="alex_add_to_cart"><button class="alex-button alex-button--primary">В корзину</button></form>';
            }
        }
        return $html . '</div></div></article>';
    }

    public function course_page(array $atts = []): string
    {
        $atts = shortcode_atts(['id' => 0], $atts);
        $course_id = $atts['id'] ? (int) $atts['id'] : absint($_GET['course_id'] ?? 0);
        if (! $course_id) { return '<div class="alex-empty">Курс не выбран.</div>'; }
        $post = get_post($course_id);
        if (! $post || $post->post_type !== 'alex_course') { return '<div class="alex-empty">Курс не найден.</div>'; }
        $price = Alex_LMS_Courses::course_price($course_id); $base = (float) get_post_meta($course_id, '_alex_price', true);
        $html = '<section class="alex-course-page">' . Alex_LMS_Helpers::breadcrumb($post->post_title) . '<h2 class="alex-course-page__title">' . esc_html($post->post_title) . '</h2><div class="alex-course-page__author">Автор: ' . esc_html(Alex_LMS_Helpers::user_display_name((int) $post->post_author)) . '</div><div class="alex-course-page__description">' . wpautop($post->post_content) . '</div><div class="alex-course-page__summary"><span class="alex-course-page__rating">' . Alex_LMS_Helpers::render_stars(Alex_LMS_Courses::average_rating($course_id)) . '</span><span class="alex-course-page__price">' . esc_html($price > 0 ? Alex_LMS_Helpers::money($price) : 'Бесплатно') . '</span>';
        if ($base > $price) { $html .= '<span class="alex-course-page__oldprice">Без скидки: ' . esc_html(Alex_LMS_Helpers::money($base)) . '</span>'; }
        $html .= '</div>' . $this->lessons(['course_id' => $course_id]) . $this->course_reviews($course_id) . $this->course_discussion_block($course_id) . '</section>';
        return $html;
    }

    public function lessons(array $atts = []): string
    {
        $atts = shortcode_atts(['course_id' => 0], $atts);
        $course_id = (int) $atts['course_id'];
        $lessons = get_posts(['post_type' => 'alex_lesson', 'posts_per_page' => -1, 'meta_key' => '_alex_course_id', 'meta_value' => $course_id, 'orderby' => 'meta_value_num', 'meta_type' => 'NUMERIC', 'order' => 'ASC']);
        $html = '<section class="alex-lessons"><h3 class="alex-section-title">Список уроков</h3>';
        if (empty($lessons)) { return $html . '<div class="alex-empty">Уроки пока не добавлены.</div></section>'; }
        foreach ($lessons as $lesson) {
            $preview = (int) get_post_meta($lesson->ID, '_alex_preview', true) === 1;
            $html .= '<div class="alex-lesson-card"><div class="alex-lesson-card__header"><strong class="alex-lesson-card__title">' . esc_html($lesson->post_title) . '</strong>' . ($preview ? '<span class="alex-lesson-card__preview">Preview</span>' : '') . '</div>' . $this->lesson_tabs(['lesson_id' => $lesson->ID]) . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_mark_lesson_viewed"><input type="hidden" name="lesson_id" value="' . esc_attr((string) $lesson->ID) . '"><button class="alex-button alex-button--ghost">Отметить просмотр</button></form></div>';
        }
        return $html . '</section>';
    }

    public function lesson_tabs(array $atts = []): string
    {
        $atts = shortcode_atts(['lesson_id' => 0, 'show_homework' => '1', 'show_quiz' => '1'], $atts);
        $lesson_id = (int) $atts['lesson_id'];
        if (! $lesson_id) { return ''; }
        $material = (string) get_post_meta($lesson_id, '_alex_material', true);
        $homework = (string) get_post_meta($lesson_id, '_alex_homework', true);
        $quiz = (string) get_post_meta($lesson_id, '_alex_quiz', true);
        $homeworkEnabled = (int) get_post_meta($lesson_id, '_alex_enable_homework', true) === 1 && $atts['show_homework'] === '1';
        $quizEnabled = (int) get_post_meta($lesson_id, '_alex_enable_quiz', true) === 1 && $atts['show_quiz'] === '1';
        $videoUrl = (string) get_post_meta($lesson_id, '_alex_video_url', true);
        $html = '<div class="alex-tabs" data-alex-tabs><div class="alex-tabs__nav"><button class="alex-tabs__btn is-active" data-tab="material-' . esc_attr((string) $lesson_id) . '">Материал</button>';
        if ($homeworkEnabled) { $html .= '<button class="alex-tabs__btn" data-tab="homework-' . esc_attr((string) $lesson_id) . '">ДЗ</button>'; }
        if ($quizEnabled) { $html .= '<button class="alex-tabs__btn" data-tab="quiz-' . esc_attr((string) $lesson_id) . '">Тест</button>'; }
        $html .= '</div><div class="alex-tabs__panels"><div id="material-' . esc_attr((string) $lesson_id) . '" class="alex-tabs__panel is-active">' . ($videoUrl ? '<div class="alex-video"><a class="alex-video__link" target="_blank" rel="noopener" href="' . esc_url($videoUrl) . '">Открыть видеоурок</a></div>' : '') . wpautop($material) . '</div>';
        if ($homeworkEnabled) { $html .= '<div id="homework-' . esc_attr((string) $lesson_id) . '" class="alex-tabs__panel">' . wpautop($homework) . '</div>'; }
        if ($quizEnabled) { $html .= '<div id="quiz-' . esc_attr((string) $lesson_id) . '" class="alex-tabs__panel">' . wpautop($quiz) . '</div>'; }
        return $html . '</div></div>';
    }

    private function course_reviews(int $course_id): string
    {
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['reviews']} WHERE course_id=%d AND is_hidden=0 ORDER BY created_at DESC", $course_id), ARRAY_A) ?: [];
        $html = '<section class="alex-reviews"><h3 class="alex-section-title">Отзывы и рейтинги</h3>';
        if (is_user_logged_in()) {
            $html .= '<form class="alex-form alex-form--review" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_submit_review"><input type="hidden" name="course_id" value="' . esc_attr((string) $course_id) . '"><select class="alex-form__select" name="rating"><option value="5">5</option><option value="4">4</option><option value="3">3</option><option value="2">2</option><option value="1">1</option></select><textarea class="alex-form__textarea" name="content" placeholder="Текст отзыва"></textarea><button class="alex-button alex-button--primary">Оставить отзыв</button></form>';
        }
        foreach ($rows as $row) {
            $html .= '<article class="alex-review"><div class="alex-review__author">' . esc_html(Alex_LMS_Helpers::user_display_name((int) $row['user_id'])) . '</div><div class="alex-review__rating">' . Alex_LMS_Helpers::render_stars((float) $row['rating']) . '</div><div class="alex-review__text">' . wpautop($row['content']) . '</div><div class="alex-review__date">' . esc_html($row['created_at']) . '</div>';
            if (! empty($row['instructor_reply'])) { $html .= '<div class="alex-review__reply"><strong>Ответ инструктора:</strong>' . wpautop($row['instructor_reply']) . '</div>'; }
            $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_report"><input type="hidden" name="target_type" value="review"><input type="hidden" name="target_id" value="' . esc_attr((string) $row['id']) . '"><input class="alex-form__input" name="reason" placeholder="Пожаловаться на отзыв"><button class="alex-button alex-button--ghost">Пожаловаться</button></form>';
            if (is_user_logged_in() && Alex_LMS_Helpers::user_is_instructor() && (int) get_post_field('post_author', $course_id) === get_current_user_id()) {
                $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_reply_review"><input type="hidden" name="review_id" value="' . esc_attr((string) $row['id']) . '"><textarea class="alex-form__textarea" name="reply" placeholder="Ответ на отзыв"></textarea><button class="alex-button alex-button--secondary">Ответить</button></form>';
            }
            $html .= '</article>';
        }
        return $html . '</section>';
    }

    private function course_discussion_block(int $course_id): string
    {
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['course_discussions']} WHERE course_id=%d AND is_hidden=0 ORDER BY created_at DESC LIMIT 50", $course_id), ARRAY_A) ?: [];
        $html = '<section class="alex-discussion"><h3 class="alex-section-title">Обсуждение курса</h3>';
        if (is_user_logged_in()) {
            $html .= '<form class="alex-form alex-form--discussion" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_course_discussion"><input type="hidden" name="course_id" value="' . esc_attr((string) $course_id) . '"><textarea class="alex-form__textarea" name="message" placeholder="Задайте вопрос преподавателю"></textarea><input class="alex-form__file" type="file" name="attachment"><button class="alex-button alex-button--primary">Отправить</button></form>';
        }
        foreach ($rows as $row) {
            $html .= '<div class="alex-discussion__item"><strong class="alex-discussion__author">' . esc_html(Alex_LMS_Helpers::user_display_name((int) $row['user_id'])) . '</strong><div class="alex-discussion__text">' . wpautop($row['message']) . '</div></div>';
        }
        return $html . '</section>';
    }

    public function friends(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $uid = get_current_user_id();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['friendships']} WHERE (user_id=%d OR friend_id=%d)", $uid, $uid), ARRAY_A) ?: [];
        $html = '<section class="alex-friends"><h3 class="alex-section-title">Мои друзья</h3>';
        if (empty($rows)) { return $html . '<div class="alex-empty">Добавьте друзей!</div></section>'; }
        foreach ($rows as $row) {
            $friend_id = (int) ($row['user_id'] === $uid ? $row['friend_id'] : $row['user_id']);
            if ($row['status'] === 'pending' && (int) $row['friend_id'] === $uid) {
                $html .= '<div class="alex-friend alex-friend--pending">' . Alex_LMS_Helpers::avatar_html($friend_id, 48, 'alex-friend__avatar') . '<span class="alex-friend__name">' . esc_html(Alex_LMS_Helpers::user_display_name($friend_id)) . '</span><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_friend_action"><input type="hidden" name="target_user_id" value="' . esc_attr((string) $friend_id) . '"><input type="hidden" name="friend_action_type" value="accept"><button class="alex-button alex-button--primary">Принять</button></form></div>';
            } elseif ($row['status'] === 'accepted') {
                $html .= '<div class="alex-friend">' . Alex_LMS_Helpers::avatar_html($friend_id, 48, 'alex-friend__avatar') . '<span class="alex-friend__name">' . esc_html(Alex_LMS_Helpers::user_display_name($friend_id)) . '</span><span class="alex-friend__status">' . esc_html(Alex_LMS_Helpers::get_user_status($friend_id)) . '</span><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_create_chat"><input type="hidden" name="target_user_id" value="' . esc_attr((string) $friend_id) . '"><button class="alex-button alex-button--ghost">Написать сообщение</button></form><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_friend_action"><input type="hidden" name="target_user_id" value="' . esc_attr((string) $friend_id) . '"><input type="hidden" name="friend_action_type" value="remove"><button class="alex-button alex-button--ghost">Удалить из друзей</button></form></div>';
            }
        }
        return $html . '</section>';
    }

    public function profile(array $atts = []): string
    {
        $atts = shortcode_atts(['user_id' => 0], $atts);
        $user_id = (int) ($atts['user_id'] ?: absint($_GET['user_id'] ?? get_current_user_id()));
        $trust = Alex_LMS_Helpers::trust_status($user_id);
        $html = '<section class="alex-profile">' . Alex_LMS_Helpers::avatar_html($user_id, 96, 'alex-profile__avatar') . '<h3 class="alex-profile__title">' . esc_html(Alex_LMS_Helpers::user_display_name($user_id)) . '</h3><div class="alex-profile__trust">' . esc_html($trust['label']) . '</div><div class="alex-profile__bio">' . wpautop(Alex_LMS_Helpers::get_user_bio($user_id)) . '</div>';
        if (is_user_logged_in() && get_current_user_id() !== $user_id) {
            $html .= '<div class="alex-profile__actions"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_friend_action"><input type="hidden" name="target_user_id" value="' . esc_attr((string) $user_id) . '"><input type="hidden" name="friend_action_type" value="send"><button class="alex-button alex-button--primary">Добавить в друзья</button></form>';
            if (Alex_LMS_Helpers::user_is_instructor($user_id)) {
                $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_follow_action"><input type="hidden" name="instructor_id" value="' . esc_attr((string) $user_id) . '"><button class="alex-button alex-button--secondary">Подписаться</button></form>';
            }
            $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_create_chat"><input type="hidden" name="target_user_id" value="' . esc_attr((string) $user_id) . '"><button class="alex-button alex-button--ghost">Написать сообщение</button></form></div>';
        }
        return $html . '</section>';
    }

    public function notifications_bell(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['notifications']} WHERE user_id=%d AND is_read=0", get_current_user_id()));
        return '<div class="alex-bell"><span class="alex-bell__icon">🔔</span><span class="alex-bell__count">' . esc_html((string) $count) . '</span></div>';
    }

    public function notifications(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['notifications']} WHERE user_id=%d ORDER BY created_at DESC LIMIT 100", get_current_user_id()), ARRAY_A) ?: [];
        $html = '<section class="alex-notifications"><h3 class="alex-section-title">Уведомления</h3><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_mark_notifications"><button class="alex-button alex-button--ghost">Отметить все прочитанными</button></form>';
        foreach ($rows as $row) {
            $html .= '<div class="alex-notification ' . ($row['is_read'] ? 'is-read' : 'is-unread') . '"><strong class="alex-notification__title">' . esc_html($row['title']) . '</strong><div class="alex-notification__text">' . esc_html($row['message']) . '</div></div>';
        }
        return $html . '</section>';
    }

    public function chat_list(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT c.* FROM {$t['chat_members']} cm INNER JOIN {$t['chats']} c ON c.id=cm.chat_id WHERE cm.user_id=%d ORDER BY c.updated_at DESC", get_current_user_id()), ARRAY_A) ?: [];
        $html = '<section class="alex-chat-list"><h3 class="alex-section-title">Чаты</h3>';
        foreach ($rows as $row) {
            $title = $row['title'] ?: 'Диалог #' . $row['id'];
            $html .= '<a class="alex-chat-list__item" href="' . esc_url(add_query_arg(['chat_id' => $row['id']])) . '">' . esc_html($title) . '</a>';
        }
        return $html . '</section>';
    }

    public function chat_window(array $atts = []): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $atts = shortcode_atts(['chat_id' => 0], $atts); $chat_id = (int) ($atts['chat_id'] ?: absint($_GET['chat_id'] ?? 0));
        if (! $chat_id) { return '<div class="alex-empty">Выберите чат.</div>'; }
        $messages = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['chat_messages']} WHERE chat_id=%d AND is_hidden=0 ORDER BY created_at ASC LIMIT 200", $chat_id), ARRAY_A) ?: [];
        $html = '<section class="alex-chat-window"><div class="alex-chat-window__messages">';
        foreach ($messages as $msg) {
            $html .= '<div class="alex-chat-window__message"><strong class="alex-chat-window__author">' . esc_html(Alex_LMS_Helpers::user_display_name((int) $msg['user_id'])) . '</strong><div class="alex-chat-window__text">' . wpautop($msg['message']) . '</div></div>';
        }
        $html .= '</div><form class="alex-form alex-form--chat" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_send_chat_message"><input type="hidden" name="chat_id" value="' . esc_attr((string) $chat_id) . '"><textarea class="alex-form__textarea" name="message" placeholder="Сообщение"></textarea><input class="alex-form__file" type="file" name="attachment"><button class="alex-button alex-button--primary">Отправить</button></form></section>';
        return $html;
    }

    public function activity_feed(): string
    {
        if (! is_user_logged_in()) { return ''; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $filter = sanitize_key(wp_unslash($_GET['alex_feed'] ?? 'all'));
        $query = "SELECT * FROM {$t['activities']} WHERE is_hidden=0";
        if ($filter === 'popular') { $query .= ' AND likes_count > 10'; }
        if ($filter === 'friends') { $query .= $wpdb->prepare(' AND user_id IN (SELECT CASE WHEN user_id=%d THEN friend_id ELSE user_id END FROM ' . $t['friendships'] . ' WHERE (user_id=%d OR friend_id=%d) AND status=\'accepted\')', get_current_user_id(), get_current_user_id(), get_current_user_id()); }
        $query .= ' ORDER BY created_at DESC LIMIT 50';
        $rows = $wpdb->get_results($query, ARRAY_A) ?: [];
        $html = '<section class="alex-activity"><h3 class="alex-section-title">Лента</h3><form class="alex-form alex-form--activity" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_create_activity"><select class="alex-form__select" name="type"><option value="post">Обычный пост</option><option value="achievement">Достижение</option><option value="course_news">Новость курса</option></select><textarea class="alex-form__textarea" name="content" placeholder="О чём вы хотите рассказать?"></textarea><input class="alex-form__file" type="file" name="media"><button class="alex-button alex-button--primary">Опубликовать</button></form><div class="alex-feed-filters"><a class="alex-pill" href="?alex_feed=all">Все</a><a class="alex-pill" href="?alex_feed=friends">Только друзья</a><a class="alex-pill" href="?alex_feed=popular">Популярные</a></div>';
        foreach ($rows as $row) {
            $html .= '<article class="alex-post"><div class="alex-post__author">' . esc_html(Alex_LMS_Helpers::user_display_name((int) $row['user_id'])) . '</div><div class="alex-post__content">' . wpautop($row['content']) . '</div><div class="alex-post__meta">❤ ' . esc_html((string) $row['likes_count']) . ' · 💬 ' . esc_html((string) $row['comments_count']) . '</div><div class="alex-post__actions"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_like_activity"><input type="hidden" name="activity_id" value="' . esc_attr((string) $row['id']) . '"><button class="alex-button alex-button--ghost">Лайк</button></form><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_report"><input type="hidden" name="target_type" value="activity"><input type="hidden" name="target_id" value="' . esc_attr((string) $row['id']) . '"><input class="alex-form__input" name="reason" placeholder="Пожаловаться"><button class="alex-button alex-button--ghost">Жалоба</button></form></div><form class="alex-form alex-form--comment" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_comment_activity"><input type="hidden" name="activity_id" value="' . esc_attr((string) $row['id']) . '"><input class="alex-form__input" name="content" placeholder="Комментарий"><button class="alex-button alex-button--secondary">Комментировать</button></form></article>';
        }
        return $html . '</section>';
    }

    public function communities(): string
    {
        $posts = get_posts(['post_type' => 'alex_community', 'posts_per_page' => 50, 'post_status' => 'publish']);
        $html = '<section class="alex-communities"><h3 class="alex-section-title">Сообщества</h3><div class="alex-grid alex-grid--communities">';
        foreach ($posts as $post) {
            $paid = (int) get_post_meta($post->ID, '_alex_is_paid', true) === 1;
            $html .= '<article class="alex-community-card"><h4 class="alex-community-card__title">' . esc_html($post->post_title) . '</h4><div class="alex-community-card__excerpt">' . esc_html(wp_trim_words($post->post_excerpt ?: $post->post_content, 16)) . '</div><div class="alex-community-card__meta">' . ($paid ? 'Платное' : 'Открытое') . '</div><a class="alex-button alex-button--secondary" href="' . esc_url(add_query_arg(['community_id' => $post->ID])) . '">Открыть</a></article>';
        }
        if (empty($posts)) { $html .= '<div class="alex-empty">Пока нет сообществ.</div>'; }
        return $html . '</div></section>';
    }

    public function community_page(array $atts = []): string
    {
        $atts = shortcode_atts(['id' => 0], $atts);
        $community_id = (int) ($atts['id'] ?: absint($_GET['community_id'] ?? 0));
        if (! $community_id) { return '<div class="alex-empty">Сообщество не выбрано.</div>'; }
        $post = get_post($community_id);
        if (! $post || $post->post_type !== 'alex_community') { return '<div class="alex-empty">Сообщество не найдено.</div>'; }
        global $wpdb; $t = Alex_LMS_Helpers::tables();
        $members = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['community_members']} WHERE community_id=%d AND status='active'", $community_id));
        $html = '<section class="alex-community"><h2 class="alex-community__title">' . esc_html($post->post_title) . '</h2><div class="alex-community__description">' . wpautop($post->post_content) . '</div><div class="alex-community__meta">Участники: ' . esc_html((string) $members) . ' · ' . ((int) get_post_meta($community_id, '_alex_is_paid', true) === 1 ? 'Подписка: ' . Alex_LMS_Helpers::money((float) get_post_meta($community_id, '_alex_price', true)) : 'Бесплатно') . '</div>';
        if (is_user_logged_in()) {
            $html .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_join_community"><input type="hidden" name="community_id" value="' . esc_attr((string) $community_id) . '">' . (((int) get_post_meta($community_id, '_alex_is_paid', true) === 1) ? '<input type="hidden" name="paid_pass" value="1">' : '') . '<button class="alex-button alex-button--primary">Вступить в сообщество</button></form>';
        }
        return $html . '</section>';
    }

    public function instructor_course_editor(): string
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor()) { return ''; }
        $html = '<section class="alex-editor alex-editor--course"><h3 class="alex-section-title">Создание и настройка курсов</h3><form class="alex-form alex-form--course-editor" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_create_course"><input class="alex-form__input" name="title" placeholder="Название курса"><textarea class="alex-form__textarea" name="description" placeholder="Описание"></textarea><input class="alex-form__input" name="excerpt" placeholder="Краткое описание"><input class="alex-form__input" name="price" placeholder="Цена"><input class="alex-form__input" name="discount_price" placeholder="Цена со скидкой"><input class="alex-form__input" name="difficulty" placeholder="Уровень сложности"><input class="alex-form__input" name="course_format" placeholder="Формат: видео, текст, задания, тесты"><input class="alex-form__input" name="category[]" placeholder="Категория"><input class="alex-form__input" name="language[]" placeholder="Язык"><input class="alex-form__input" name="preview_lessons" placeholder="ID preview-уроков"><input class="alex-form__file" type="file" name="cover"><button class="alex-button alex-button--primary">Сохранить курс</button></form><h4 class="alex-section-title">Добавить урок</h4><form class="alex-form alex-form--lesson-editor" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_create_lesson"><input class="alex-form__input" name="course_id" placeholder="ID курса"><input class="alex-form__input" name="title" placeholder="Название урока"><input class="alex-form__input" name="sort" placeholder="Сортировка"><input class="alex-form__input" name="video_url" placeholder="Ссылка на видео"><textarea class="alex-form__textarea" name="summary" placeholder="Краткое описание урока"></textarea><textarea class="alex-form__textarea" name="material" placeholder="Материал"></textarea><textarea class="alex-form__textarea" name="homework" placeholder="ДЗ"></textarea><textarea class="alex-form__textarea" name="quiz" placeholder="Тест"></textarea><label class="alex-form__checkbox"><input type="checkbox" name="enable_homework" value="1"> Показать ДЗ</label><label class="alex-form__checkbox"><input type="checkbox" name="enable_quiz" value="1"> Показать тест</label><label class="alex-form__checkbox"><input type="checkbox" name="preview" value="1"> Открыть как preview</label><button class="alex-button alex-button--secondary">Сохранить урок</button></form><h4 class="alex-section-title">Купоны</h4><form class="alex-form alex-form--coupon" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_create_coupon"><input class="alex-form__input" name="course_id" placeholder="ID курса"><input class="alex-form__input" name="code" placeholder="Код"><select class="alex-form__select" name="discount_type"><option value="percent">Скидка %</option><option value="fixed">Фиксированная</option></select><input class="alex-form__input" name="discount_value" placeholder="Размер скидки"><input class="alex-form__input" name="expires_at" placeholder="Срок действия YYYY-MM-DD"><input class="alex-form__input" name="usage_limit" placeholder="Лимит использований"><button class="alex-button alex-button--ghost">Сохранить купон</button></form><h4 class="alex-section-title">Рассылка подписчикам</h4><form class="alex-form alex-form--broadcast" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_weekly_broadcast"><textarea class="alex-form__textarea" name="message" placeholder="Сообщение подписчикам"></textarea><button class="alex-button alex-button--ghost">Отправить</button></form></section>';
        return $html;
    }

    public function community_editor(): string
    {
        if (! is_user_logged_in() || ! Alex_LMS_Helpers::user_is_instructor()) { return ''; }
        return '<section class="alex-editor alex-editor--community"><h3 class="alex-section-title">Создание сообщества</h3><form class="alex-form alex-form--community-editor" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_create_community"><input class="alex-form__input" name="title" placeholder="Название сообщества"><textarea class="alex-form__textarea" name="description" placeholder="Описание"></textarea><input class="alex-form__input" name="excerpt" placeholder="Краткое описание"><input class="alex-form__input" name="category" placeholder="Категория"><input class="alex-form__input" name="max_members" placeholder="Лимит участников"><input class="alex-form__input" name="price" placeholder="Цена подписки"><label class="alex-form__checkbox"><input type="checkbox" name="is_paid" value="1"> Платное сообщество</label><label class="alex-form__checkbox"><input type="checkbox" name="private_mode" value="1"> Приватный режим</label><input class="alex-form__file" type="file" name="cover"><button class="alex-button alex-button--primary">Сохранить сообщество</button></form></section>';
    }

    public function export_data(): string
    {
        if (! is_user_logged_in()) { return ''; }
        return '<form class="alex-privacy alex-privacy--export" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_export_data"><button class="alex-button alex-button--secondary">Скачать мои данные (JSON)</button></form>';
    }

    public function delete_account(): string
    {
        if (! is_user_logged_in()) { return ''; }
        return '<form class="alex-privacy alex-privacy--delete" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . Alex_LMS_Helpers::nonce_field() . '<input type="hidden" name="action" value="alex_request_delete_account"><button class="alex-button alex-button--ghost">Запросить удаление аккаунта</button></form>';
    }
}
