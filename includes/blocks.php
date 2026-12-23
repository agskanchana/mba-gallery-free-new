<?php
/**
 * The gallery as a block.
 *
 * includes/blocks/gallery/block.json describes it, assets/js/blocks-editor.js is
 * its side of the editor (plain JavaScript, no build step). It stores choices
 * only, never HTML; see includes/embeds.php.
 *
 * @package Medical_Before_After_Gallery
 * @since 1.6.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Blocks need WordPress 6.3 (block API version 3). On older sites there is no
 * block; the shortcode works as always.
 *
 * @return bool
 */
function medbeafgallery_blocks_supported() {
    $supported = function_exists('register_block_type')
        && function_exists('get_block_wrapper_attributes')
        && version_compare(get_bloginfo('version'), '6.3', '>=');

    return (bool) apply_filters('medbeafgallery_blocks_supported', $supported);
}

/**
 * Register the editor script add-ons build on, and the gallery block.
 */
function medbeafgallery_register_blocks() {
    if (!medbeafgallery_blocks_supported()) {
        return;
    }

    wp_register_script(
        'medbeafgallery-blocks-editor',
        MEDBEAFGALLERY_URL . 'assets/js/blocks-editor.js',
        array('wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n'),
        MEDBEAFGALLERY_VERSION,
        true
    );
    wp_set_script_translations('medbeafgallery-blocks-editor', 'medical-before-after-gallery', MEDBEAFGALLERY_PATH . 'languages');
    wp_register_style('medbeafgallery-blocks-editor', MEDBEAFGALLERY_URL . 'assets/css/blocks-editor.css', array(), MEDBEAFGALLERY_VERSION);

    register_block_type(MEDBEAFGALLERY_PATH . 'includes/blocks/gallery', array(
        'render_callback' => 'medbeafgallery_render_gallery_block',
    ));
}
add_action('init', 'medbeafgallery_register_blocks');

/**
 * Draw the gallery block: exactly what the shortcode draws.
 *
 * @param array $attributes Stored choices.
 * @return string
 */
function medbeafgallery_render_gallery_block($attributes) {
    return medbeafgallery_embed_block_html(do_shortcode(medbeafgallery_embed_shortcode('medbeafgallery', medbeafgallery_gallery_embed_atts($attributes))));
}

/**
 * Put the block's own box (width, extra CSS classes) around a shortcode's output.
 *
 * @param string $html Shortcode output.
 * @return string
 */
function medbeafgallery_embed_block_html($html) {
    if ('' === trim((string) $html)) {
        return '';
    }
    return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
}

/**
 * "MBA Gallery" in the list of blocks.
 *
 * @param array $categories Block categories.
 * @return array
 */
function medbeafgallery_block_category($categories) {
    $categories = is_array($categories) ? $categories : array();
    foreach ($categories as $category) {
        if (isset($category['slug']) && 'mba-gallery' === $category['slug']) {
            return $categories;
        }
    }
    $categories[] = array(
        'slug'  => 'mba-gallery',
        'title' => __('MBA Gallery', 'medical-before-after-gallery'),
        'icon'  => null,
    );
    return $categories;
}
add_filter('block_categories_all', 'medbeafgallery_block_category');

/**
 * What the editor script needs to know. Only worked out where blocks are edited.
 */
function medbeafgallery_blocks_editor_data() {
    if (!wp_script_is('medbeafgallery-blocks-editor', 'registered')) {
        return;
    }
    $data = array(
        'previewUrl'  => medbeafgallery_embed_preview_base_url(),
        'settingsUrl' => current_user_can('manage_options') ? admin_url('admin.php?page=medbeafgallery-gallery') : '',
        'gallery'     => array(
            'core'     => medbeafgallery_gallery_embed_core_names(),
            'sections' => medbeafgallery_gallery_embed_sections(),
            'options'  => medbeafgallery_embed_options_for_script(medbeafgallery_gallery_embed_options()),
        ),
    );
    wp_add_inline_script(
        'medbeafgallery-blocks-editor',
        'window.medbeafgalleryBlocks = Object.assign(window.medbeafgalleryBlocks || {}, { data: ' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ' });',
        'before'
    );
}
add_action('enqueue_block_editor_assets', 'medbeafgallery_blocks_editor_data', 5);
