<?php
/**
 * Plugin Name: Keemsmile Feedback System
 * Description: Collects patient feedback with sentiment analysis, follow-up workflows, and share prompts.
 * Version: 1.0.0
 * Author: Keemsmile
 */

if (!defined('ABSPATH')) {
    exit;
}

const KEEMSMILE_FEEDBACK_VERSION = '1.0.0';
const KEEMSMILE_FEEDBACK_TABLE = 'keemsmile_feedback_entries';

register_activation_hook(__FILE__, 'keemsmile_feedback_activate');

function keemsmile_feedback_activate(): void {
    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        uuid VARCHAR(64) NOT NULL,
        rating TINYINT UNSIGNED NOT NULL DEFAULT 0,
        feedback TEXT NULL,
        sentiment VARCHAR(16) NULL,
        share_prompted TINYINT(1) NOT NULL DEFAULT 0,
        improvement_areas TEXT NULL,
        improvement_comment TEXT NULL,
        followup_optin TINYINT(1) NOT NULL DEFAULT 0,
        contact_name VARCHAR(191) NULL,
        contact_phone VARCHAR(64) NULL,
        contact_email VARCHAR(191) NULL,
        contact_pref VARCHAR(32) NULL,
        is_public TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uuid (uuid)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

add_action('init', 'keemsmile_feedback_register_shortcodes');
add_action('init', 'keemsmile_feedback_register_assets');
add_action('rest_api_init', 'keemsmile_feedback_register_routes');
add_action('admin_menu', 'keemsmile_feedback_register_admin_menu');
add_action('admin_post_keemsmile_feedback_toggle_public', 'keemsmile_feedback_toggle_public');
add_action('admin_post_keemsmile_feedback_delete', 'keemsmile_feedback_delete');

function keemsmile_feedback_register_assets(): void {
    wp_register_style(
        'keemsmile-feedback-style',
        plugins_url('assets/feedback.css', __FILE__),
        [],
        KEEMSMILE_FEEDBACK_VERSION
    );

    wp_register_script(
        'keemsmile-feedback-script',
        plugins_url('assets/feedback.js', __FILE__),
        ['wp-element'],
        KEEMSMILE_FEEDBACK_VERSION,
        true
    );

    wp_localize_script(
        'keemsmile-feedback-script',
        'KeemsmileFeedback',
        [
            'root' => esc_url_raw(rest_url('keemsmile-feedback/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'settings' => keemsmile_feedback_get_settings_for_frontend(),
        ]
    );
}

function keemsmile_feedback_register_shortcodes(): void {
    add_shortcode('keemsmile_feedback', 'keemsmile_feedback_render_form');
    add_shortcode('keemsmile_feedback_reviews', 'keemsmile_feedback_render_reviews');
}

function keemsmile_feedback_render_form(): string {
    wp_enqueue_style('keemsmile-feedback-style');
    wp_enqueue_script('keemsmile-feedback-script');

    $settings = keemsmile_feedback_get_settings();

    ob_start();
    ?>
    <div class="keemsmile-feedback" data-share-enabled="<?php echo esc_attr($settings['share_enabled']); ?>">
        <section class="keemsmile-feedback__step keemsmile-feedback__step--active" data-step="1">
            <h2><?php echo esc_html($settings['message_title']); ?></h2>
            <p><?php echo esc_html($settings['message_body']); ?></p>
            <div class="keemsmile-feedback__stars" role="radiogroup" aria-label="Star rating">
                <?php for ($i = 1; $i <= 5; $i++) : ?>
                    <button type="button" class="keemsmile-feedback__star" data-value="<?php echo esc_attr($i); ?>" aria-label="<?php echo esc_attr($i); ?> stars">★</button>
                <?php endfor; ?>
            </div>
            <label class="keemsmile-feedback__label" for="keemsmile-feedback-text">Tell us how we did</label>
            <textarea id="keemsmile-feedback-text" class="keemsmile-feedback__textarea" rows="4" placeholder="Share your feedback"></textarea>
            <button type="button" class="keemsmile-feedback__primary" data-action="submit-step1">Submit feedback</button>
            <p class="keemsmile-feedback__error" role="alert" hidden></p>
        </section>

        <section class="keemsmile-feedback__step" data-step="share">
            <h2><?php echo esc_html($settings['share_title']); ?></h2>
            <p><?php echo esc_html($settings['share_body']); ?></p>
            <div class="keemsmile-feedback__share-buttons" aria-label="Share on platforms"></div>
            <button type="button" class="keemsmile-feedback__secondary" data-action="skip-share">Skip</button>
        </section>

        <section class="keemsmile-feedback__step" data-step="improve">
            <h2><?php echo esc_html($settings['improve_title']); ?></h2>
            <p><?php echo esc_html($settings['improve_body']); ?></p>
            <div class="keemsmile-feedback__improve-options"></div>
            <label class="keemsmile-feedback__label" for="keemsmile-improve-text">Additional comments (optional)</label>
            <textarea id="keemsmile-improve-text" class="keemsmile-feedback__textarea" rows="3" placeholder="Tell us more"></textarea>
            <div class="keemsmile-feedback__actions">
                <button type="button" class="keemsmile-feedback__secondary" data-action="skip-improve">Skip</button>
                <button type="button" class="keemsmile-feedback__primary" data-action="submit-step2">Next step</button>
            </div>
        </section>

        <section class="keemsmile-feedback__step" data-step="followup">
            <h2><?php echo esc_html($settings['followup_title']); ?></h2>
            <p><?php echo esc_html($settings['followup_body']); ?></p>
            <label class="keemsmile-feedback__checkbox">
                <input type="checkbox" data-action="toggle-followup" />
                <span><?php echo esc_html($settings['followup_optin_label']); ?></span>
            </label>
            <div class="keemsmile-feedback__followup" hidden>
                <label class="keemsmile-feedback__label" for="keemsmile-name">Name</label>
                <input id="keemsmile-name" class="keemsmile-feedback__input" type="text" />
                <label class="keemsmile-feedback__label" for="keemsmile-email">Email</label>
                <input id="keemsmile-email" class="keemsmile-feedback__input" type="email" />
                <label class="keemsmile-feedback__label" for="keemsmile-phone">Phone</label>
                <input id="keemsmile-phone" class="keemsmile-feedback__input" type="tel" />
                <label class="keemsmile-feedback__label" for="keemsmile-pref">Preferred contact</label>
                <select id="keemsmile-pref" class="keemsmile-feedback__input">
                    <option value="email">Email</option>
                    <option value="phone">Phone</option>
                    <option value="text">Text</option>
                </select>
            </div>
            <button type="button" class="keemsmile-feedback__primary" data-action="submit-final">Submit feedback</button>
        </section>

        <section class="keemsmile-feedback__step" data-step="complete">
            <h2><?php echo esc_html($settings['complete_title']); ?></h2>
            <p><?php echo esc_html($settings['complete_body']); ?></p>
        </section>
    </div>
    <?php
    return ob_get_clean();
}

function keemsmile_feedback_render_reviews(): string {
    wp_enqueue_style('keemsmile-feedback-style');
    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;

    $entries = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT rating, feedback, created_at FROM $table_name WHERE is_public = %d AND feedback IS NOT NULL AND feedback != '' ORDER BY created_at DESC LIMIT 20",
            1
        )
    );

    if (empty($entries)) {
        return '<p>No reviews yet.</p>';
    }

    ob_start();
    echo '<div class="keemsmile-feedback__reviews">';
    foreach ($entries as $entry) {
        echo '<article class="keemsmile-feedback__review">';
        echo '<div class="keemsmile-feedback__review-stars" aria-label="Rating ' . esc_attr($entry->rating) . ' stars">' . str_repeat('★', (int) $entry->rating) . '</div>';
        echo '<p>' . esc_html($entry->feedback) . '</p>';
        echo '<time datetime="' . esc_attr($entry->created_at) . '">' . esc_html(date('F j, Y', strtotime($entry->created_at))) . '</time>';
        echo '</article>';
    }
    echo '</div>';

    return ob_get_clean();
}

function keemsmile_feedback_register_routes(): void {
    register_rest_route('keemsmile-feedback/v1', '/step1', [
        'methods' => 'POST',
        'callback' => 'keemsmile_feedback_handle_step1',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('keemsmile-feedback/v1', '/step2', [
        'methods' => 'POST',
        'callback' => 'keemsmile_feedback_handle_step2',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('keemsmile-feedback/v1', '/final', [
        'methods' => 'POST',
        'callback' => 'keemsmile_feedback_handle_final',
        'permission_callback' => '__return_true',
    ]);
}

function keemsmile_feedback_handle_step1(WP_REST_Request $request): WP_REST_Response {
    $params = $request->get_json_params();
    $uuid = sanitize_text_field($params['uuid'] ?? '');
    $rating = (int) ($params['rating'] ?? 0);
    $feedback = sanitize_textarea_field($params['feedback'] ?? '');

    if (empty($uuid) || $rating < 1) {
        return new WP_REST_Response(['message' => 'Missing rating or identifier.'], 400);
    }

    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;
    $sentiment = keemsmile_feedback_analyze_sentiment($feedback, $rating);
    $now = current_time('mysql');

    $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_name WHERE uuid = %s", $uuid));

    $settings = keemsmile_feedback_get_settings();
    $share_allowed = keemsmile_feedback_is_share_allowed($settings, $rating, $sentiment);
    $needs_improvement = ($rating <= 2 || $sentiment === 'negative');
    $share_prompted = $share_allowed ? 1 : 0;

    if ($existing) {
        $wpdb->update(
            $table_name,
            [
                'rating' => $rating,
                'feedback' => $feedback,
                'sentiment' => $sentiment,
                'share_prompted' => $share_prompted,
                'updated_at' => $now,
            ],
            ['uuid' => $uuid]
        );
    } else {
        $wpdb->insert(
            $table_name,
            [
                'uuid' => $uuid,
                'rating' => $rating,
                'feedback' => $feedback,
                'sentiment' => $sentiment,
                'share_prompted' => $share_prompted,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    return new WP_REST_Response([
        'sentiment' => $sentiment,
        'nextStep' => $share_allowed ? 'share' : ($needs_improvement ? 'improve' : 'followup'),
    ]);
}

function keemsmile_feedback_handle_step2(WP_REST_Request $request): WP_REST_Response {
    $params = $request->get_json_params();
    $uuid = sanitize_text_field($params['uuid'] ?? '');
    $areas = array_map('sanitize_text_field', $params['improvementAreas'] ?? []);
    $comment = sanitize_textarea_field($params['improvementComment'] ?? '');

    if (empty($uuid)) {
        return new WP_REST_Response(['message' => 'Missing identifier.'], 400);
    }

    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;
    $wpdb->update(
        $table_name,
        [
            'improvement_areas' => !empty($areas) ? wp_json_encode($areas) : null,
            'improvement_comment' => $comment,
            'updated_at' => current_time('mysql'),
        ],
        ['uuid' => $uuid]
    );

    return new WP_REST_Response(['nextStep' => 'followup']);
}

function keemsmile_feedback_handle_final(WP_REST_Request $request): WP_REST_Response {
    $params = $request->get_json_params();
    $uuid = sanitize_text_field($params['uuid'] ?? '');
    $optin = !empty($params['followupOptin']);
    $name = sanitize_text_field($params['name'] ?? '');
    $email = sanitize_email($params['email'] ?? '');
    $phone = sanitize_text_field($params['phone'] ?? '');
    $pref = sanitize_text_field($params['contactPref'] ?? '');

    if (empty($uuid)) {
        return new WP_REST_Response(['message' => 'Missing identifier.'], 400);
    }

    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;
    $wpdb->update(
        $table_name,
        [
            'followup_optin' => $optin ? 1 : 0,
            'contact_name' => $name,
            'contact_email' => $email,
            'contact_phone' => $phone,
            'contact_pref' => $pref,
            'updated_at' => current_time('mysql'),
        ],
        ['uuid' => $uuid]
    );

    return new WP_REST_Response(['status' => 'ok']);
}

function keemsmile_feedback_analyze_sentiment(string $feedback, int $rating): string {
    $text = strtolower($feedback);
    $negative_words = ['bad', 'terrible', 'awful', 'slow', 'rude', 'pain', 'dirty', 'late'];
    $positive_words = ['great', 'excellent', 'amazing', 'friendly', 'clean', 'fast', 'love', 'wonderful'];

    $score = 0;
    foreach ($negative_words as $word) {
        if (strpos($text, $word) !== false) {
            $score -= 1;
        }
    }
    foreach ($positive_words as $word) {
        if (strpos($text, $word) !== false) {
            $score += 1;
        }
    }

    if ($rating <= 2 || $score < 0) {
        return 'negative';
    }
    if ($rating >= 4 || $score > 0) {
        return 'positive';
    }
    return 'neutral';
}

function keemsmile_feedback_get_settings(): array {
    $defaults = [
        'message_title' => 'Thank you for choosing us',
        'message_body' => 'We know you drove past at least two dentist offices before getting here. Tell us, how did we serve you?',
        'share_enabled' => true,
        'share_title' => 'Share on Google',
        'share_body' => 'Your review helps other patients find the care they need.',
        'share_platforms' => [
            'google' => ['label' => 'Google', 'url' => ''],
            'facebook' => ['label' => 'Facebook', 'url' => ''],
            'yelp' => ['label' => 'Yelp', 'url' => ''],
        ],
        'share_threshold_rating' => 5,
        'share_allowed_sentiments' => ['positive', 'neutral'],
        'improve_title' => 'Help us improve',
        'improve_body' => 'Let us know which areas we should focus on.',
        'improve_options' => ['Wait time', 'Communication', 'Cleanliness', 'Treatment', 'Staff', 'Other'],
        'followup_title' => 'Thank you for your feedback',
        'followup_body' => 'We value your input and are committed to improving.',
        'followup_optin_label' => 'I\'d like someone to follow up with me about my feedback.',
        'complete_title' => 'Thank you!',
        'complete_body' => 'Your feedback has been submitted.',
    ];

    $stored = get_option('keemsmile_feedback_settings', []);

    return array_replace_recursive($defaults, $stored);
}

function keemsmile_feedback_get_settings_for_frontend(): array {
    $settings = keemsmile_feedback_get_settings();
    return [
        'sharePlatforms' => $settings['share_platforms'],
        'shareThresholdRating' => (int) $settings['share_threshold_rating'],
        'shareAllowedSentiments' => $settings['share_allowed_sentiments'],
        'improveOptions' => $settings['improve_options'],
    ];
}

function keemsmile_feedback_is_share_allowed(array $settings, int $rating, string $sentiment): bool {
    if (empty($settings['share_enabled'])) {
        return false;
    }
    if ($rating < (int) $settings['share_threshold_rating']) {
        return false;
    }
    return in_array($sentiment, $settings['share_allowed_sentiments'], true);
}

function keemsmile_feedback_register_admin_menu(): void {
    add_menu_page(
        'Feedback System',
        'Feedback System',
        'manage_options',
        'keemsmile-feedback',
        'keemsmile_feedback_render_admin',
        'dashicons-star-filled'
    );
}

function keemsmile_feedback_render_admin(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (isset($_POST['keemsmile_feedback_save'])) {
        check_admin_referer('keemsmile_feedback_save');
        $settings = [
            'message_title' => sanitize_text_field($_POST['message_title'] ?? ''),
            'message_body' => sanitize_textarea_field($_POST['message_body'] ?? ''),
            'share_enabled' => !empty($_POST['share_enabled']),
            'share_title' => sanitize_text_field($_POST['share_title'] ?? ''),
            'share_body' => sanitize_textarea_field($_POST['share_body'] ?? ''),
            'share_threshold_rating' => (int) ($_POST['share_threshold_rating'] ?? 5),
            'share_allowed_sentiments' => array_map('sanitize_text_field', $_POST['share_allowed_sentiments'] ?? []),
            'share_platforms' => keemsmile_feedback_parse_platforms($_POST['share_platforms'] ?? []),
            'improve_title' => sanitize_text_field($_POST['improve_title'] ?? ''),
            'improve_body' => sanitize_textarea_field($_POST['improve_body'] ?? ''),
            'improve_options' => keemsmile_feedback_parse_list($_POST['improve_options'] ?? ''),
            'followup_title' => sanitize_text_field($_POST['followup_title'] ?? ''),
            'followup_body' => sanitize_textarea_field($_POST['followup_body'] ?? ''),
            'followup_optin_label' => sanitize_text_field($_POST['followup_optin_label'] ?? ''),
            'complete_title' => sanitize_text_field($_POST['complete_title'] ?? ''),
            'complete_body' => sanitize_textarea_field($_POST['complete_body'] ?? ''),
        ];

        update_option('keemsmile_feedback_settings', $settings);
        echo '<div class="updated"><p>Settings saved.</p></div>';
    }

    $settings = keemsmile_feedback_get_settings();
    $sentiments = ['positive', 'neutral', 'negative'];
    $platforms = $settings['share_platforms'];
    ?>
    <div class="wrap">
        <h1>Feedback System Settings</h1>
        <form method="post">
            <?php wp_nonce_field('keemsmile_feedback_save'); ?>
            <h2>Message</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="message_title">Title</label></th>
                    <td><input name="message_title" id="message_title" type="text" class="regular-text" value="<?php echo esc_attr($settings['message_title']); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="message_body">Body</label></th>
                    <td><textarea name="message_body" id="message_body" class="large-text" rows="3"><?php echo esc_textarea($settings['message_body']); ?></textarea></td>
                </tr>
            </table>

            <h2>Share Prompts</h2>
            <table class="form-table">
                <tr>
                    <th scope="row">Enable share prompts</th>
                    <td><label><input type="checkbox" name="share_enabled" <?php checked($settings['share_enabled']); ?>> Enabled</label></td>
                </tr>
                <tr>
                    <th scope="row"><label for="share_title">Share title</label></th>
                    <td><input name="share_title" id="share_title" type="text" class="regular-text" value="<?php echo esc_attr($settings['share_title']); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="share_body">Share body</label></th>
                    <td><textarea name="share_body" id="share_body" class="large-text" rows="2"><?php echo esc_textarea($settings['share_body']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row"><label for="share_threshold_rating">Minimum rating to prompt sharing</label></th>
                    <td><input name="share_threshold_rating" id="share_threshold_rating" type="number" min="1" max="5" value="<?php echo esc_attr($settings['share_threshold_rating']); ?>"></td>
                </tr>
                <tr>
                    <th scope="row">Allowed sentiments</th>
                    <td>
                        <?php foreach ($sentiments as $sentiment) : ?>
                            <label style="margin-right: 12px;">
                                <input type="checkbox" name="share_allowed_sentiments[]" value="<?php echo esc_attr($sentiment); ?>" <?php checked(in_array($sentiment, $settings['share_allowed_sentiments'], true)); ?>>
                                <?php echo esc_html(ucfirst($sentiment)); ?>
                            </label>
                        <?php endforeach; ?>
                    </td>
                </tr>
            </table>

            <h3>Platforms</h3>
            <table class="form-table">
                <?php foreach ($platforms as $key => $platform) : ?>
                    <tr>
                        <th scope="row"><?php echo esc_html($platform['label']); ?></th>
                        <td>
                            <input type="text" name="share_platforms[<?php echo esc_attr($key); ?>][label]" value="<?php echo esc_attr($platform['label']); ?>" class="regular-text">
                            <input type="url" name="share_platforms[<?php echo esc_attr($key); ?>][url]" value="<?php echo esc_url($platform['url']); ?>" class="regular-text" placeholder="https://">
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>

            <h2>Improvement Options</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="improve_title">Title</label></th>
                    <td><input name="improve_title" id="improve_title" type="text" class="regular-text" value="<?php echo esc_attr($settings['improve_title']); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="improve_body">Body</label></th>
                    <td><textarea name="improve_body" id="improve_body" class="large-text" rows="2"><?php echo esc_textarea($settings['improve_body']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row"><label for="improve_options">Options (comma separated)</label></th>
                    <td><input name="improve_options" id="improve_options" type="text" class="regular-text" value="<?php echo esc_attr(implode(', ', $settings['improve_options'])); ?>"></td>
                </tr>
            </table>

            <h2>Follow Up</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="followup_title">Title</label></th>
                    <td><input name="followup_title" id="followup_title" type="text" class="regular-text" value="<?php echo esc_attr($settings['followup_title']); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="followup_body">Body</label></th>
                    <td><textarea name="followup_body" id="followup_body" class="large-text" rows="2"><?php echo esc_textarea($settings['followup_body']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row"><label for="followup_optin_label">Opt-in label</label></th>
                    <td><input name="followup_optin_label" id="followup_optin_label" type="text" class="regular-text" value="<?php echo esc_attr($settings['followup_optin_label']); ?>"></td>
                </tr>
            </table>

            <h2>Completion Message</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="complete_title">Title</label></th>
                    <td><input name="complete_title" id="complete_title" type="text" class="regular-text" value="<?php echo esc_attr($settings['complete_title']); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="complete_body">Body</label></th>
                    <td><textarea name="complete_body" id="complete_body" class="large-text" rows="2"><?php echo esc_textarea($settings['complete_body']); ?></textarea></td>
                </tr>
            </table>

            <p>
                <button type="submit" class="button button-primary" name="keemsmile_feedback_save" value="1">Save settings</button>
            </p>
        </form>

        <h2>Feedback Entries</h2>
        <?php keemsmile_feedback_render_entries_table(); ?>
    </div>
    <?php
}

function keemsmile_feedback_parse_platforms(array $platforms): array {
    $parsed = [];
    foreach ($platforms as $key => $platform) {
        $parsed[$key] = [
            'label' => sanitize_text_field($platform['label'] ?? ''),
            'url' => esc_url_raw($platform['url'] ?? ''),
        ];
    }
    return $parsed;
}

function keemsmile_feedback_parse_list(string $list): array {
    $items = array_filter(array_map('trim', explode(',', $list)));
    return array_values($items);
}

function keemsmile_feedback_render_entries_table(): void {
    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;
    $entries = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC LIMIT 50");

    if (empty($entries)) {
        echo '<p>No feedback yet.</p>';
        return;
    }

    echo '<table class="widefat fixed striped">';
    echo '<thead><tr><th>Date</th><th>Rating</th><th>Feedback</th><th>Sentiment</th><th>Public</th><th>Actions</th></tr></thead>';
    echo '<tbody>';
    foreach ($entries as $entry) {
        $toggle_url = wp_nonce_url(
            admin_url('admin-post.php?action=keemsmile_feedback_toggle_public&id=' . $entry->id),
            'keemsmile_feedback_toggle_' . $entry->id
        );
        $delete_url = wp_nonce_url(
            admin_url('admin-post.php?action=keemsmile_feedback_delete&id=' . $entry->id),
            'keemsmile_feedback_delete_' . $entry->id
        );
        echo '<tr>';
        echo '<td>' . esc_html(date('M j, Y', strtotime($entry->created_at))) . '</td>';
        echo '<td>' . esc_html($entry->rating) . '</td>';
        echo '<td>' . esc_html($entry->feedback) . '</td>';
        echo '<td>' . esc_html($entry->sentiment) . '</td>';
        echo '<td>' . ($entry->is_public ? 'Yes' : 'No') . '</td>';
        echo '<td>';
        echo '<a class="button" href="' . esc_url($toggle_url) . '">' . ($entry->is_public ? 'Unpublish' : 'Publish') . '</a> ';
        echo '<a class="button" href="' . esc_url($delete_url) . '" onclick="return confirm(\'Delete this entry?\')">Delete</a>';
        echo '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}

function keemsmile_feedback_toggle_public(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed');
    }
    $id = (int) ($_GET['id'] ?? 0);
    check_admin_referer('keemsmile_feedback_toggle_' . $id);

    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;
    $current = $wpdb->get_var($wpdb->prepare("SELECT is_public FROM $table_name WHERE id = %d", $id));
    $wpdb->update(
        $table_name,
        ['is_public' => $current ? 0 : 1],
        ['id' => $id]
    );

    wp_safe_redirect(admin_url('admin.php?page=keemsmile-feedback'));
    exit;
}

function keemsmile_feedback_delete(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed');
    }
    $id = (int) ($_GET['id'] ?? 0);
    check_admin_referer('keemsmile_feedback_delete_' . $id);

    global $wpdb;
    $table_name = $wpdb->prefix . KEEMSMILE_FEEDBACK_TABLE;
    $wpdb->delete($table_name, ['id' => $id]);

    wp_safe_redirect(admin_url('admin.php?page=keemsmile-feedback'));
    exit;
}
