<?php
/** A selectable list of links, with navigation only after clicking the button. */
defined('ABSPATH') || exit;

$dropdown_items = array_filter((array) get_sub_field('options'), function ($item) {
    return is_array($item) && '' !== trim((string) ($item['text'] ?? ''))
        && !empty($item['link']['url']) && '' !== esc_url($item['link']['url']);
});
if (!$dropdown_items) {
    return;
}

$dropdown_id = wp_unique_id('dropdown-links-');
$dropdown_title = get_sub_field('title');
$dropdown_section_id = trim((string) get_sub_field('section_id'));
$dropdown_title_class = 'dropdown-links__title';
if ('center' === get_sub_field('title_alignment')) {
    $dropdown_title_class .= ' dropdown-links__title--center';
}
$dropdown_label = get_sub_field('select_label') ?: __('Choose an option', 'rockschool');
$dropdown_placeholder = get_sub_field('placeholder') ?: __('Please select', 'rockschool');
$dropdown_button = get_sub_field('button_text') ?: __('View selection', 'rockschool');
?>
<section<?php if ('' !== $dropdown_section_id) : ?> id="<?php echo esc_attr($dropdown_section_id); ?>"<?php endif; ?> class="dropdown-links module-<?php echo esc_attr($flex_index); ?>" data-dropdown-links data-button-text="<?php echo esc_attr($dropdown_button); ?>">
    <div class="dropdown-links__inner">
        <?php if ($dropdown_title) : ?>
            <h2 class="<?php echo esc_attr($dropdown_title_class); ?>"><?php echo esc_html($dropdown_title); ?></h2>
        <?php endif; ?>
        <label class="dropdown-links__label" for="<?php echo esc_attr($dropdown_id); ?>"><?php echo esc_html($dropdown_label); ?></label>
        <div class="dropdown-links__controls">
            <select class="dropdown-links__select" id="<?php echo esc_attr($dropdown_id); ?>" aria-controls="<?php echo esc_attr($dropdown_id); ?>-action">
                <option value=""><?php echo esc_html($dropdown_placeholder); ?></option>
                <?php foreach ($dropdown_items as $dropdown_index => $dropdown_item) :
                    $dropdown_link = $dropdown_item['link'];
                    ?>
                    <option value="<?php echo esc_attr($dropdown_index + 1); ?>" data-url="<?php echo esc_url($dropdown_link['url']); ?>" data-target="<?php echo '_blank' === ($dropdown_link['target'] ?? '') ? '_blank' : '_self'; ?>" data-button-text="<?php echo esc_attr($dropdown_link['title'] ?? ''); ?>"><?php echo esc_html($dropdown_item['text']); ?></option>
                <?php endforeach; ?>
            </select>
            <a id="<?php echo esc_attr($dropdown_id); ?>-action" class="dropdown-links__button" hidden><?php echo esc_html($dropdown_button); ?></a>
        </div>
        <p class="dropdown-links__new-tab" hidden><?php esc_html_e('Opens in a new tab.', 'rockschool'); ?></p>
        <noscript><p><?php esc_html_e('Enable JavaScript to use the dropdown, or choose a link below.', 'rockschool'); ?></p><ul>
            <?php foreach ($dropdown_items as $dropdown_item) : ?>
                <li><a href="<?php echo esc_url($dropdown_item['link']['url']); ?>"<?php if ('_blank' === ($dropdown_item['link']['target'] ?? '')) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>><?php echo esc_html($dropdown_item['text']); ?></a></li>
            <?php endforeach; ?>
        </ul></noscript>
    </div>
</section>
