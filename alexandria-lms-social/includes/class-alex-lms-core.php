<?php

if (! defined('ABSPATH')) {
    exit;
}

class Alex_LMS_Core
{
    private static ?self $instance = null;
    public Alex_LMS_Options $options;
    public Alex_LMS_Post_Types $post_types;
    public Alex_LMS_Security $security;
    public Alex_LMS_Auth $auth;
    public Alex_LMS_Social_Auth $social_auth;
    public Alex_LMS_Courses $courses;
    public Alex_LMS_Social $social;
    public Alex_LMS_Admin $admin;
    public Alex_LMS_Privacy $privacy;
    public Alex_LMS_Rest $rest;
    public Alex_LMS_Shortcodes $shortcodes;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->options = new Alex_LMS_Options();
        $this->post_types = new Alex_LMS_Post_Types();
        $this->security = new Alex_LMS_Security();
        $this->auth = new Alex_LMS_Auth();
        $this->social_auth = new Alex_LMS_Social_Auth();
        $this->courses = new Alex_LMS_Courses();
        $this->social = new Alex_LMS_Social();
        $this->admin = new Alex_LMS_Admin();
        $this->privacy = new Alex_LMS_Privacy();
        $this->rest = new Alex_LMS_Rest();
        $this->shortcodes = new Alex_LMS_Shortcodes($this->social_auth);

        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);
    }

    public function assets(): void
    {
        wp_enqueue_style('alex-lms-style', ALEX_LMS_URL . 'assets/css/alex-lms.css', [], ALEX_LMS_VERSION);
        wp_enqueue_script('alex-lms-script', ALEX_LMS_URL . 'assets/js/alex-lms.js', [], ALEX_LMS_VERSION, true);
    }

    public function admin_assets(): void
    {
        wp_enqueue_style('alex-lms-admin-style', ALEX_LMS_URL . 'assets/css/alex-lms.css', [], ALEX_LMS_VERSION);
    }
}
