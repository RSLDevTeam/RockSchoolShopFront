<?php
/**
 * Guestlist calendar data for provider pages and flexible content modules.
 */

function rsl_shopfront_get_guestlist_url(): string {
    $guestlist_url = function_exists('get_field')
        ? trim((string) get_field('guestlist_url', 'option'))
        : '';

    return rtrim($guestlist_url ?: 'https://guestlist.rockschool.io', '/');
}

function rsl_shopfront_guestlist_price($amount, string $currency = 'gbp'): string {
    if (!is_numeric($amount)) {
        return __('Call', 'rockschool');
    }

    $symbols = [
        'aud' => 'A$',
        'cad' => 'C$',
        'eur' => '€',
        'gbp' => '£',
        'nzd' => 'NZ$',
        'usd' => '$',
    ];
    $currency = strtolower($currency);
    $symbol = $symbols[$currency] ?? strtoupper($currency) . ' ';

    return $symbol . number_format((float) $amount, 2);
}

function rsl_shopfront_normalize_guestlist_item(array $item, string $type, string $guestlist_url): array {
    $is_lesson = 'lesson' === $type;
    $class = $is_lesson && is_array($item['course_class'] ?? null) ? $item['course_class'] : $item;
    $discipline = $item['discipline_name'] ?? ($class['discipline_name'] ?? ($class['discipline']['name'] ?? ''));
    $instructor = is_array($item['instructor'] ?? null) ? ($item['instructor']['name'] ?? '') : '';
    $date = $is_lesson
        ? ($item['lesson_date'] ?? '')
        : ($item['next_lesson_date'] ?? '');
    $date = is_string($date) ? substr($date, 0, 10) : '';
    $currency = strtolower((string) ($class['currency'] ?? 'gbp'));
    $price_amount = $is_lesson
        ? ($item['current_base_price'] ?? null)
        : (!empty($class['fixed_price_enabled']) ? ($class['full_class_price'] ?? null) : ($class['current_base_price'] ?? null));

    return [
        'type'            => $type,
        'is_all_day'      => !empty($class['is_all_day']),
        'access_type'     => sanitize_text_field($item['access_type'] ?? ''),
        'id'              => absint($item['id'] ?? 0),
        'name'            => sanitize_text_field($is_lesson ? ($item['topic'] ?? ($class['name'] ?? '')) : ($item['name'] ?? '')),
        'description'     => sanitize_text_field($class['description'] ?? ''),
        'discipline'      => sanitize_text_field($discipline),
        'date'            => $date,
        'start_time'      => sanitize_text_field($is_lesson ? ($item['start_time'] ?? '') : ($item['next_start_time'] ?? '')),
        'end_time'        => sanitize_text_field($is_lesson ? ($item['end_time'] ?? '') : ($item['next_end_time'] ?? '')),
        'instructor'      => sanitize_text_field($instructor),
        'price_formatted' => rsl_shopfront_guestlist_price($price_amount, $currency),
        'recurrence'      => sanitize_text_field($class['recurrence_description'] ?? ''),
        'book_url'        => add_query_arg(
            [
                'type' => $type,
                'id'   => absint($item['id'] ?? 0),
            ],
            $guestlist_url . '/book'
        ),
    ];
}

function rsl_shopfront_get_guestlist_calendar_data(int $backstage_franchise_id) {
    if ($backstage_franchise_id <= 0) {
        return new WP_Error('missing_backstage_franchise_id', __('Missing Backstage franchise ID.', 'rockschool'));
    }

    $guestlist_url = rsl_shopfront_get_guestlist_url();
    $cache_key = 'rsl_guestlist_calendar_v5_' . md5($guestlist_url . '|' . $backstage_franchise_id);
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return $cached;
    }

    $endpoint = add_query_arg(
        'backstage_franchise_id',
        $backstage_franchise_id,
        $guestlist_url . '/api/classes'
    );
    $response = wp_remote_get($endpoint, [
        'headers' => ['Accept' => 'application/json'],
        'timeout' => 12,
    ]);

    if (is_wp_error($response)) {
        return $response;
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $decoded = json_decode(wp_remote_retrieve_body($response), true);
    if (200 !== $status_code || !is_array($decoded) || 'success' !== ($decoded['status'] ?? '') || !is_array($decoded['data'] ?? null)) {
        return new WP_Error('guestlist_response_error', __('Guestlist calendar data is unavailable.', 'rockschool'));
    }

    $raw = $decoded['data'];
    $franchise = is_array($raw['franchise'] ?? null) ? $raw['franchise'] : [];
    $classes = array_map(
        fn(array $item): array => rsl_shopfront_normalize_guestlist_item($item, 'class', $guestlist_url),
        array_values(array_filter($raw['classes'] ?? [], 'is_array'))
    );
    $lessons = array_map(
        fn(array $item): array => rsl_shopfront_normalize_guestlist_item($item, 'lesson', $guestlist_url),
        array_values(array_filter($raw['lessons'] ?? [], 'is_array'))
    );

    $sort_items = static function (array &$items): void {
        usort($items, static fn(array $a, array $b): int => strcmp(
            ($a['date'] ?? '') . ' ' . ($a['start_time'] ?? ''),
            ($b['date'] ?? '') . ' ' . ($b['start_time'] ?? '')
        ));
    };
    $sort_items($classes);
    $sort_items($lessons);

    $disciplines = array_values(array_unique(array_filter(array_merge(
        array_column($classes, 'discipline'),
        array_column($lessons, 'discipline')
    ))));
    natcasesort($disciplines);
    $disciplines = array_values($disciplines);

    $calendar = [
        'franchise_name' => sanitize_text_field($franchise['name'] ?? ''),
        'disciplines'    => $disciplines,
        'classes'        => $classes,
        'lessons'        => $lessons,
    ];

    $calendar['expires_at'] = time() + 5 * MINUTE_IN_SECONDS;
    set_transient($cache_key, $calendar, 5 * MINUTE_IN_SECONDS);

    return $calendar;
}

function rsl_shopfront_normalize_guestlist_embed_item(array $item, string $type): array {
    $date = $item['date'] ?? '';
    $date = is_string($date) ? substr($date, 0, 10) : '';

    return [
        'type'            => $type,
        'is_all_day'      => !empty($item['is_all_day']),
        'access_type'     => sanitize_text_field($item['access_type'] ?? ''),
        'id'              => absint($item['id'] ?? 0),
        'name'            => sanitize_text_field($item['name'] ?? ''),
        'description'     => sanitize_text_field($item['description'] ?? ''),
        'discipline'      => sanitize_text_field($item['discipline'] ?? ''),
        'date'            => $date,
        'start_time'      => sanitize_text_field($item['start_time'] ?? ''),
        'end_time'        => sanitize_text_field($item['end_time'] ?? ''),
        'instructor'      => sanitize_text_field($item['instructor'] ?? ''),
        'price_formatted' => sanitize_text_field($item['price_formatted'] ?? __('Call', 'rockschool')),
        'recurrence'      => sanitize_text_field($item['recurrence'] ?? ''),
        'book_url'        => esc_url_raw($item['book_url'] ?? ''),
    ];
}

function rsl_shopfront_get_guestlist_calendar_data_by_embed_key(string $embed_key) {
    $embed_key = trim(sanitize_text_field($embed_key));
    if ('' === $embed_key) {
        return new WP_Error('missing_guestlist_embed_key', __('Missing Guestlist embed key.', 'rockschool'));
    }

    $guestlist_url = rsl_shopfront_get_guestlist_url();
    $cache_key = 'rsl_guestlist_embed_v5_' . md5($guestlist_url . '|' . $embed_key);
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return $cached;
    }

    $response = wp_remote_get(
        $guestlist_url . '/embed/franchises/' . rawurlencode($embed_key) . '/data',
        [
            'headers' => ['Accept' => 'application/json'],
            'timeout' => 12,
        ]
    );
    if (is_wp_error($response)) {
        return $response;
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $decoded = json_decode(wp_remote_retrieve_body($response), true);
    if (200 !== $status_code || !is_array($decoded) || 'success' !== ($decoded['status'] ?? '') || !is_array($decoded['data'] ?? null)) {
        return new WP_Error('guestlist_embed_response_error', __('Guestlist calendar data is unavailable.', 'rockschool'));
    }

    $payload = $decoded['data'];
    $classes = array_map(
        fn(array $item): array => rsl_shopfront_normalize_guestlist_embed_item($item, 'class'),
        array_values(array_filter($payload['classes'] ?? [], 'is_array'))
    );
    $lessons = array_map(
        fn(array $item): array => rsl_shopfront_normalize_guestlist_embed_item($item, 'lesson'),
        array_values(array_filter($payload['lessons'] ?? [], 'is_array'))
    );
    $disciplines = array_values(array_unique(array_filter(array_merge(
        array_column($classes, 'discipline'),
        array_column($lessons, 'discipline')
    ))));
    natcasesort($disciplines);

    $calendar = [
        'franchise_name' => sanitize_text_field($payload['franchise']['name'] ?? ''),
        'disciplines'    => array_values($disciplines),
        'classes'        => $classes,
        'lessons'        => $lessons,
    ];
    $calendar['expires_at'] = time() + 5 * MINUTE_IN_SECONDS;
    set_transient($cache_key, $calendar, 5 * MINUTE_IN_SECONDS);

    return $calendar;
}

// The page may outlive a WordPress nonce. Sign only the public calendar source
// so cached pages can request it without allowing arbitrary upstream lookups.
function rsl_shopfront_calendar_placeholder(string $embed_key, int $franchise_id): void {
    if ('' === $embed_key && $franchise_id <= 0) {
        return;
    }

    $source = '' !== $embed_key ? 'embed:' . $embed_key : 'provider:' . $franchise_id;
    $id = wp_unique_id('guestlist-calendar-');
    ?>
    <div id="<?php echo esc_attr($id); ?>" data-calendar-source="<?php echo esc_attr($source); ?>"
         data-signature="<?php echo esc_attr(wp_hash('rsl_guestlist_calendar|' . $source)); ?>"
         data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php', 'relative')); ?>">
        <div data-calendar-content></div>
        <p role="status" data-calendar-loading><?php esc_html_e('Loading classes and lessons…', 'rockschool'); ?></p>
        <div class="guestlist-calendar-actions" data-calendar-error hidden>
            <p role="alert"><?php esc_html_e('The calendar could not be loaded.', 'rockschool'); ?></p>
            <button type="button"><?php esc_html_e('Try again', 'rockschool'); ?></button>
        </div>
        <a class="guestlist-calendar-sticky-cta is-hidden" href="#<?php echo esc_attr($id); ?>" data-calendar-jump hidden
           aria-label="<?php esc_attr_e('Jump to booking calendar', 'rockschool'); ?>">
            <?php esc_html_e('Book a class', 'rockschool'); ?>
        </a>
    </div>
    <?php
}

function rsl_shopfront_load_calendar(): void {
    nocache_headers();
    $source = isset($_POST['source']) && is_string($_POST['source']) ? wp_unslash($_POST['source']) : '';
    $signature = $_POST['signature'] ?? '';
    if (!$source || !is_string($signature) || !hash_equals(wp_hash('rsl_guestlist_calendar|' . $source), $signature)) {
        wp_send_json_error(null, 403);
    }

    [$type, $value] = explode(':', $source, 2);
    $calendar = 'embed' === $type
        ? rsl_shopfront_get_guestlist_calendar_data_by_embed_key($value)
        : rsl_shopfront_get_guestlist_calendar_data((int) $value);
    if (is_wp_error($calendar)) {
        wp_send_json_error(null, 503);
    }

    // Do not resend hundreds of cards on a refresh if the schedule is unchanged.
    $expires = $calendar['expires_at'];
    unset($calendar['expires_at']);
    $version = md5(wp_json_encode($calendar));
    $result = [
        'version' => $version,
        'refreshIn' => max(1, $expires - time()),
    ];
    if (($_POST['version'] ?? '') !== $version) {
        ob_start();
        get_template_part('snippets/snippet', 'guestlist-calendar', ['calendar' => $calendar]);
        $result['html'] = ob_get_clean();
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_rsl_guestlist_calendar', 'rsl_shopfront_load_calendar');
add_action('wp_ajax_nopriv_rsl_guestlist_calendar', 'rsl_shopfront_load_calendar');

function rsl_shopfront_enqueue_provider_calendar_assets(): void {
    $post_id = get_queried_object_id();
    $has_provider_calendar = is_singular('providers') && rsl_shopfront_get_backstage_franchise_id($post_id);
    $has_flexible_calendar = false;
    $flexible_elements = function_exists('get_field') ? get_field('flexible_elements', $post_id) : [];
    foreach ((array) $flexible_elements as $element) {
        if (is_array($element) && 'iframe' === ($element['acf_fc_layout'] ?? '')) {
            $has_flexible_calendar = true;
            break;
        }
    }

    if (!$has_provider_calendar && !$has_flexible_calendar) {
        return;
    }

    $css_path = get_stylesheet_directory() . '/css/guestlist-calendar.css';
    $js_path = get_stylesheet_directory() . '/js/guestlist-calendar.js';
    wp_enqueue_style(
        'rsl-guestlist-calendar',
        get_stylesheet_directory_uri() . '/css/guestlist-calendar.css',
        ['output'],
        file_exists($css_path) ? filemtime($css_path) : null
    );
    wp_enqueue_script(
        'rsl-guestlist-calendar',
        get_stylesheet_directory_uri() . '/js/guestlist-calendar.js',
        [],
        file_exists($js_path) ? filemtime($js_path) : null,
        true
    );
}
add_action('wp_enqueue_scripts', 'rsl_shopfront_enqueue_provider_calendar_assets', 20);
