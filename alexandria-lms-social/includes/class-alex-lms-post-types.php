<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Post_Types
{
    public function __construct()
    {
        add_action('init', [$this, 'register']);
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post', [$this, 'save_meta_boxes']);
    }

    public function register(): void
    {
        register_post_type('alex_course', [
            'label' => 'Courses',
            'public' => true,
            'show_in_rest' => true,
            'menu_icon' => 'dashicons-welcome-learn-more',
            'supports' => ['title', 'editor', 'thumbnail', 'author', 'excerpt', 'comments'],
            'rewrite' => ['slug' => 'alex-course'],
            'capability_type' => ['alex_course', 'alex_courses'],
            'map_meta_cap' => true,
        ]);

        register_post_type('alex_lesson', [
            'label' => 'Lessons',
            'public' => false,
            'show_ui' => true,
            'show_in_rest' => true,
            'menu_icon' => 'dashicons-welcome-write-blog',
            'supports' => ['title', 'editor', 'author'],
            'capability_type' => ['alex_lesson', 'alex_lessons'],
            'map_meta_cap' => true,
        ]);

        register_post_type('alex_community', [
            'label' => 'Communities',
            'public' => true,
            'show_in_rest' => true,
            'menu_icon' => 'dashicons-groups',
            'supports' => ['title', 'editor', 'thumbnail', 'author', 'excerpt'],
            'rewrite' => ['slug' => 'alex-community'],
            'capability_type' => ['alex_community', 'alex_communities'],
            'map_meta_cap' => true,
        ]);

        register_taxonomy('alex_course_category', ['alex_course'], [
            'label' => 'Course Categories',
            'public' => true,
            'show_in_rest' => true,
            'hierarchical' => true,
        ]);

        register_taxonomy('alex_course_language', ['alex_course'], [
            'label' => 'Course Languages',
            'public' => true,
            'show_in_rest' => true,
            'hierarchical' => false,
        ]);
    }

    public function add_meta_boxes(): void
    {
        add_meta_box('alex_course_meta', 'Course Settings', [$this, 'course_meta_box'], 'alex_course', 'normal', 'high');
        add_meta_box('alex_lesson_meta', 'Lesson Settings', [$this, 'lesson_meta_box'], 'alex_lesson', 'normal', 'high');
        add_meta_box('alex_community_meta', 'Community Settings', [$this, 'community_meta_box'], 'alex_community', 'normal', 'high');
    }

    public function course_meta_box(WP_Post $post): void
    {
        wp_nonce_field('alex_save_course_meta', 'alex_course_meta_nonce');
        $fields = [
            'price', 'difficulty', 'students_count', 'rating', 'is_featured', 'is_top', 'is_new', 'course_format',
            'preview_lessons', 'discount_price', 'allow_discussion', 'status_label'
        ];
        $meta = [];
        foreach ($fields as $field) {
            $meta[$field] = get_post_meta($post->ID, '_alex_' . $field, true);
        }
        echo '<div class="alex-admin-grid">';
        foreach (['price' => 'Price', 'discount_price' => 'Discount Price', 'difficulty' => 'Difficulty', 'students_count' => 'Students Count', 'rating' => 'Rating', 'course_format' => 'Format', 'preview_lessons' => 'Preview lesson IDs (comma)', 'status_label' => 'Status Label'] as $key => $label) {
            echo '<p><label><strong>' . esc_html($label) . '</strong><br><input class="widefat" type="text" name="alex_course_meta[' . esc_attr($key) . ']" value="' . esc_attr((string) $meta[$key]) . '"></label></p>';
        }
        foreach (['is_featured' => 'Featured', 'is_top' => 'Top', 'is_new' => 'New', 'allow_discussion' => 'Allow Discussion'] as $key => $label) {
            echo '<p><label><input type="checkbox" name="alex_course_meta[' . esc_attr($key) . ']" value="1" ' . checked($meta[$key], 1, false) . '> ' . esc_html($label) . '</label></p>';
        }
        echo '</div>';
    }

    public function lesson_meta_box(WP_Post $post): void
    {
        wp_nonce_field('alex_save_lesson_meta', 'alex_lesson_meta_nonce');
        $fields = [
            'course_id', 'sort', 'material', 'homework', 'quiz', 'enable_homework', 'enable_quiz', 'preview', 'video_url'
        ];
        $meta = [];
        foreach ($fields as $field) {
            $meta[$field] = get_post_meta($post->ID, '_alex_' . $field, true);
        }
        echo '<p><label><strong>Course ID</strong><br><input class="widefat" type="number" name="alex_lesson_meta[course_id]" value="' . esc_attr((string) $meta['course_id']) . '"></label></p>';
        echo '<p><label><strong>Sort</strong><br><input class="widefat" type="number" name="alex_lesson_meta[sort]" value="' . esc_attr((string) $meta['sort']) . '"></label></p>';
        echo '<p><label><strong>Video URL</strong><br><input class="widefat" type="text" name="alex_lesson_meta[video_url]" value="' . esc_attr((string) $meta['video_url']) . '"></label></p>';
        echo '<p><label><strong>Material</strong><br><textarea class="widefat" rows="6" name="alex_lesson_meta[material]">' . esc_textarea((string) $meta['material']) . '</textarea></label></p>';
        echo '<p><label><strong>Homework</strong><br><textarea class="widefat" rows="5" name="alex_lesson_meta[homework]">' . esc_textarea((string) $meta['homework']) . '</textarea></label></p>';
        echo '<p><label><strong>Quiz</strong><br><textarea class="widefat" rows="5" name="alex_lesson_meta[quiz]">' . esc_textarea((string) $meta['quiz']) . '</textarea></label></p>';
        echo '<p><label><input type="checkbox" name="alex_lesson_meta[enable_homework]" value="1" ' . checked($meta['enable_homework'], 1, false) . '> Enable Homework</label></p>';
        echo '<p><label><input type="checkbox" name="alex_lesson_meta[enable_quiz]" value="1" ' . checked($meta['enable_quiz'], 1, false) . '> Enable Quiz</label></p>';
        echo '<p><label><input type="checkbox" name="alex_lesson_meta[preview]" value="1" ' . checked($meta['preview'], 1, false) . '> Preview lesson</label></p>';
    }

    public function community_meta_box(WP_Post $post): void
    {
        wp_nonce_field('alex_save_community_meta', 'alex_community_meta_nonce');
        $fields = ['price', 'is_paid', 'max_members', 'category', 'private_mode'];
        $meta = [];
        foreach ($fields as $field) {
            $meta[$field] = get_post_meta($post->ID, '_alex_' . $field, true);
        }
        echo '<p><label><strong>Price</strong><br><input class="widefat" type="number" step="0.01" name="alex_community_meta[price]" value="' . esc_attr((string) $meta['price']) . '"></label></p>';
        echo '<p><label><strong>Max members</strong><br><input class="widefat" type="number" name="alex_community_meta[max_members]" value="' . esc_attr((string) $meta['max_members']) . '"></label></p>';
        echo '<p><label><strong>Category</strong><br><input class="widefat" type="text" name="alex_community_meta[category]" value="' . esc_attr((string) $meta['category']) . '"></label></p>';
        echo '<p><label><input type="checkbox" name="alex_community_meta[is_paid]" value="1" ' . checked($meta['is_paid'], 1, false) . '> Paid community</label></p>';
        echo '<p><label><input type="checkbox" name="alex_community_meta[private_mode]" value="1" ' . checked($meta['private_mode'], 1, false) . '> Private mode</label></p>';
    }

    public function save_meta_boxes(int $post_id): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (isset($_POST['alex_course_meta_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['alex_course_meta_nonce'])), 'alex_save_course_meta')) {
            foreach ((array) ($_POST['alex_course_meta'] ?? []) as $key => $value) {
                update_post_meta($post_id, '_alex_' . sanitize_key($key), is_scalar($value) ? sanitize_text_field(wp_unslash((string) $value)) : '');
            }
            foreach (['is_featured', 'is_top', 'is_new', 'allow_discussion'] as $checkbox) {
                update_post_meta($post_id, '_alex_' . $checkbox, isset($_POST['alex_course_meta'][$checkbox]) ? 1 : 0);
            }
        }

        if (isset($_POST['alex_lesson_meta_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['alex_lesson_meta_nonce'])), 'alex_save_lesson_meta')) {
            foreach ((array) ($_POST['alex_lesson_meta'] ?? []) as $key => $value) {
                $sanitized = in_array($key, ['material', 'homework', 'quiz'], true) ? wp_kses_post(wp_unslash($value)) : sanitize_text_field(wp_unslash((string) $value));
                update_post_meta($post_id, '_alex_' . sanitize_key($key), $sanitized);
            }
            foreach (['enable_homework', 'enable_quiz', 'preview'] as $checkbox) {
                update_post_meta($post_id, '_alex_' . $checkbox, isset($_POST['alex_lesson_meta'][$checkbox]) ? 1 : 0);
            }
        }

        if (isset($_POST['alex_community_meta_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['alex_community_meta_nonce'])), 'alex_save_community_meta')) {
            foreach ((array) ($_POST['alex_community_meta'] ?? []) as $key => $value) {
                update_post_meta($post_id, '_alex_' . sanitize_key($key), sanitize_text_field(wp_unslash((string) $value)));
            }
            foreach (['is_paid', 'private_mode'] as $checkbox) {
                update_post_meta($post_id, '_alex_' . $checkbox, isset($_POST['alex_community_meta'][$checkbox]) ? 1 : 0);
            }
        }
    }
}
