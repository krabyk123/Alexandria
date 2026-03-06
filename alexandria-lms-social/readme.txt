=== Alexandria LMS Social ===
Contributors: IndAlex
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later

Alexandria LMS Social is a shortcode-first LMS and social platform plugin for WordPress.

== Description ==

Core modules:
* registration / login / email OTP / instructor 2FA
* social login: Google, Yandex, VK
* student and instructor dashboards
* courses, lessons, progress, reviews, discussions, coupons
* wishlist, cart, checkout, refunds
* friends, follows, activity feed, chats, communities
* moderation, logs, GDPR export/delete, trust levels
* REST endpoints with HMAC JWT

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/ or install the ZIP from Plugins > Add New > Upload.
2. Activate the plugin.
3. Go to Alexandria LMS > Settings and fill in OAuth and payment keys if needed.
4. Insert the needed shortcodes into any pages created by your theme/builder.

== Shortcodes ==

[alex_home_hero]
[alex_home_top_courses]
[alex_course_filters]
[alex_platform_about]
[alex_platform_footer]
[alex_auth]
[alex_dashboard_nav]
[alex_dashboard]
[alex_profile_edit]
[alex_my_courses]
[alex_instructor_courses]
[alex_achievements]
[alex_wishlist]
[alex_cart]
[alex_purchase_history]
[alex_course_list]
[alex_course_page]
[alex_lessons]
[alex_lesson_tabs]
[alex_friends]
[alex_profile]
[alex_notifications_bell]
[alex_notifications]
[alex_chat_list]
[alex_chat_window]
[alex_activity_feed]
[alex_communities]
[alex_community_page]
[alex_instructor_course_editor]
[alex_community_editor]
[alex_export_data]
[alex_delete_account]

== REST routes ==

POST /wp-json/alex-lms/v1/jwt/login
GET  /wp-json/alex-lms/v1/me
GET  /wp-json/alex-lms/v1/notifications
GET  /wp-json/alex-lms/v1/chats/{id}/messages
GET  /wp-json/alex-lms/v1/courses

== Notes ==

Infrastructure items from the full Alexandria roadmap (CDN, Redis, WAF, Cloudflare, external monitoring, load balancers, CI/CD) should be configured on the server/infrastructure layer, not only inside the plugin.
