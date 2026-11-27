<?php
/** Assets for the flexible content dropdown links module. */
defined('ABSPATH') || exit;

function rsl_shopfront_dropdown_links_assets() {
    if (!is_singular() || !function_exists('get_field')) {
        return;
    }

    foreach ((array) get_field('flexible_elements', get_queried_object_id()) as $element) {
        if (!is_array($element) || 'dropdown_links' !== ($element['acf_fc_layout'] ?? '')) {
            continue;
        }

        $directory = get_template_directory();
        $uri = get_template_directory_uri();
        wp_enqueue_style('rsl-dropdown-links', $uri . '/css/dropdown-links.css', [], filemtime($directory . '/css/dropdown-links.css'));
        wp_enqueue_script('rsl-dropdown-links', $uri . '/js/dropdown-links.js', [], filemtime($directory . '/js/dropdown-links.js'), true);
        break;
    }
}
add_action('wp_enqueue_scripts', 'rsl_shopfront_dropdown_links_assets', 20);
