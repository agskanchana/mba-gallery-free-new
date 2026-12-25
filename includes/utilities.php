<?php
/**
 * Utility functions for Medical Before After Gallery
 *
 * @package MEDBEAFGALLERY
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if user has reached case limit
 */
function medbeafgallery_check_case_limit() {
    $max_cases = medbeafgallery_get_max_cases();

    if ($max_cases === -1) {
        return true; // Unlimited
    }

    $current_cases = wp_count_posts('medbeafgallery_case');
    $total_cases = $current_cases->publish + $current_cases->draft + $current_cases->private;

    return $total_cases < $max_cases;
}

/**
 * Get case limit notice
 */
function medbeafgallery_get_case_limit_notice() {
    $max_cases = medbeafgallery_get_max_cases();

    if ($max_cases === -1) {
        return '';
    }

    $current_cases = wp_count_posts('medbeafgallery_case');
    $total_cases = $current_cases->publish + $current_cases->draft + $current_cases->private;

    if ($total_cases >= $max_cases) {
        return sprintf(
            /* translators: %d: maximum number of cases allowed */
            __('You have reached the maximum limit of %d cases. Please upgrade to the Pro version to add unlimited cases.', 'medical-before-after-gallery'),
            $max_cases
        );
    }

    return sprintf(
        /* translators: %1$d: current number of cases, %2$d: maximum number of cases allowed */
        __('Cases: %1$d/%2$d', 'medical-before-after-gallery'),
        $total_cases,
        $max_cases
    );
}

/**
 * Check if user has reached category limit
 */
function medbeafgallery_check_category_limit() {
    $max_categories = medbeafgallery_get_max_categories();

    if ($max_categories === -1) {
        return true; // Unlimited
    }

    // Count categories excluding the special 'All' category
    $all_category_id = get_option('medbeafgallery_all_category_id');
    $args = array(
        'taxonomy'   => 'medbeafgallery_category',
        'hide_empty' => false,
    );
    if ($all_category_id) {
        $args['exclude'] = array($all_category_id);
    }
    $categories = get_terms($args);
    $total_categories = is_wp_error($categories) ? 0 : count($categories);

    return $total_categories < $max_categories;
}

/**
 * Get current category count (excluding 'All')
 */
function medbeafgallery_get_category_count() {
    $all_category_id = get_option('medbeafgallery_all_category_id');
    $args = array(
        'taxonomy'   => 'medbeafgallery_category',
        'hide_empty' => false,
    );
    if ($all_category_id) {
        $args['exclude'] = array($all_category_id);
    }
    $categories = get_terms($args);
    return is_wp_error($categories) ? 0 : count($categories);
}

/**
 * Get category limit notice
 */
function medbeafgallery_get_category_limit_notice() {
    $max_categories = medbeafgallery_get_max_categories();

    if ($max_categories === -1) {
        return '';
    }

    $total_categories = medbeafgallery_get_category_count();

    if ($total_categories >= $max_categories) {
        return sprintf(
            /* translators: %d: maximum number of categories allowed */
            __('You have reached the maximum limit of %d categories. Please upgrade to the Pro version to add unlimited categories.', 'medical-before-after-gallery'),
            $max_categories
        );
    }

    return sprintf(
        /* translators: %1$d: current number of categories, %2$d: maximum number of categories allowed */
        __('Categories: %1$d/%2$d', 'medical-before-after-gallery'),
        $total_categories,
        $max_categories
    );
}

/**
 * Add 'All' category to the categories array
 *
 * @param array $categories The categories array
 * @return array Modified categories array with 'All' as the first item
 */
function medbeafgallery_add_all_category($categories) {
    $all_category = array(
        'term_id' => 'all',
        'name' => __('All', 'medical-before-after-gallery'),
        'slug' => 'all',
        'image_url' => '', // Removed default image reference
    );

    // Add the "All" category to the beginning of the array
    array_unshift($categories, $all_category);

    return $categories;
}

/**
 * Get all categories with images for the carousel
 *
 * @return array Categories array with image URLs
 */
/**
 * Category terms that should be shown in the gallery.
 *
 * Which terms are returned is unchanged from plain get_terms(): WordPress
 * already keeps a parent whose descendants hold cases, because get_terms()
 * takes 'hierarchical' => true by default. Parent tiles do not disappear.
 *
 * What this adds is the count. A term's own 'count' only covers cases assigned
 * to it *directly*, so a parent whose cases all sit in subcategories renders a
 * tile reading "0" — even though clicking it lists those cases, since tax_query
 * includes child terms by default. When 'rollup_subcategory_counts' is on, each
 * term's 'medbeafgallery_effective_count' totals its whole subtree so the number
 * on the tile matches what the visitor gets when they click it.
 *
 * Off by default: it changes numbers visitors already see.
 *
 * @return WP_Term[] Visible terms, or an empty array.
 */
function medbeafgallery_get_visible_category_terms() {
    $terms = get_terms(array(
        'taxonomy'   => 'medbeafgallery_category',
        'hide_empty' => true,
    ));

    if (is_wp_error($terms) || empty($terms)) {
        return array();
    }

    $terms = medbeafgallery_sort_category_terms($terms);

    $settings = medbeafgallery_get_settings();

    if (empty($settings['rollup_subcategory_counts'])) {
        foreach ($terms as $term) {
            $term->medbeafgallery_effective_count = (int) $term->count;
        }

        return $terms;
    }

    // Index children by parent so subtree totals cost one pass, not a query per
    // term. Terms with no cases anywhere beneath them are already absent from
    // $terms and would contribute zero regardless.
    $children_of = array();
    foreach ($terms as $term) {
        $children_of[(int) $term->parent][] = $term;
    }

    foreach ($terms as $term) {
        $term->medbeafgallery_effective_count = medbeafgallery_sum_category_tree_count($term, $children_of);
    }

    return $terms;
}

/**
 * Order categories the way the Categories screen arranges them: by the
 * 'medbeafgallery_order' term meta it saves (0, 1, 2… among siblings), then by
 * name. Categories nobody has arranged keep the old alphabetical order, after
 * the arranged ones.
 *
 * @param WP_Term[] $terms Terms to sort.
 * @return WP_Term[] Sorted terms (keys reset).
 */
function medbeafgallery_sort_category_terms($terms) {
    if (!is_array($terms) || count($terms) < 2) {
        return is_array($terms) ? array_values($terms) : array();
    }

    $ids = array();
    foreach ($terms as $term) {
        if ($term instanceof WP_Term) {
            $ids[] = (int) $term->term_id;
        }
    }
    if ($ids) {
        // One query for every term's meta instead of one per term.
        update_termmeta_cache($ids);
    }

    $order = function ($term) {
        $value = get_term_meta($term->term_id, 'medbeafgallery_order', true);
        return ($value === '' || $value === false || !is_numeric($value)) ? PHP_INT_MAX : (int) $value;
    };

    usort($terms, function ($a, $b) use ($order) {
        $oa = $order($a);
        $ob = $order($b);
        if ($oa !== $ob) {
            return $oa < $ob ? -1 : 1;
        }
        return strnatcasecmp($a->name, $b->name);
    });

    return array_values($terms);
}

/**
 * Apply design values to a settings array: brand colour (hex or a plain CSS
 * gradient), category style, subcategory counts, card style and case-window
 * background. Only keys present in $input change; unknown values fall back to
 * the defaults, as the settings form always did.
 *
 * @param array $settings Current settings.
 * @param array $input    Unslashed values.
 * @return array
 */
function medbeafgallery_apply_design_settings($settings, $input) {
    $settings = is_array($settings) ? $settings : array();
    $input = is_array($input) ? $input : array();

    if (array_key_exists('gallery_primary_color', $input)) {
        $color = trim(sanitize_text_field((string) $input['gallery_primary_color']));
        if (strpos($color, 'gradient') !== false) {
            // A plain linear/radial gradient only: it is written into a stylesheet.
            $valid = strlen($color) < 500
                && preg_match('/^(?:linear|radial)-gradient\([#a-z0-9\s.,%()+-]+\)$/i', $color)
                && !preg_match('/url|expression|var\(/i', $color);
            $settings['gallery_primary_color'] = $valid ? $color : '#3498db';
        } else {
            $settings['gallery_primary_color'] = sanitize_hex_color($color) ?: '#3498db';
        }
    }
    if (array_key_exists('category_display_mode', $input)) {
        $mode = sanitize_key((string) $input['category_display_mode']);
        // Unknown values (say, a Pro style after Pro was switched off) fall back to the carousel.
        $settings['category_display_mode'] = array_key_exists($mode, medbeafgallery_category_display_modes()) ? $mode : 'carousel';
    }
    if (array_key_exists('rollup_subcategory_counts', $input)) {
        $settings['rollup_subcategory_counts'] = in_array($input['rollup_subcategory_counts'], array(true, 1, '1', 'true', 'on'), true);
    }
    if (array_key_exists('card_style', $input)) {
        $card = sanitize_key((string) $input['card_style']);
        $settings['card_style'] = in_array($card, array('split', 'reveal', 'refined'), true) ? $card : 'split';
    }
    if (array_key_exists('photo_backdrop', $input)) {
        $backdrop = sanitize_key((string) $input['photo_backdrop']);
        $settings['photo_backdrop'] = in_array($backdrop, array('blur', 'plain'), true) ? $backdrop : 'blur';
    }

    return $settings;
}

/**
 * Save design values (see medbeafgallery_apply_design_settings()). Used by the
 * Pro add-on's Design screens; the caller checks the capability and nonce.
 *
 * @param array $input Unslashed values.
 * @return array The saved settings.
 */
function medbeafgallery_save_design_settings($input) {
    $settings = get_option('medbeafgallery_settings', array());
    $settings = medbeafgallery_apply_design_settings(is_array($settings) ? $settings : array(), $input);
    update_option('medbeafgallery_settings', $settings);
    return $settings;
}

/**
 * Where "Manage categories" links go: the plugin's Categories screen
 * (admin/categories-manager.php), else WordPress's term screen.
 *
 * @return string
 */
function medbeafgallery_categories_admin_url() {
    if (defined('MEDBEAFGALLERY_CATEGORIES_PAGE')) {
        return admin_url('admin.php?page=' . MEDBEAFGALLERY_CATEGORIES_PAGE);
    }
    return admin_url('edit-tags.php?taxonomy=medbeafgallery_category&post_type=medbeafgallery_case');
}

/**
 * Category bar styles visitors can see. Free offers four; the Pro add-on adds
 * its own through the 'medbeafgallery_category_display_modes' filter.
 *
 * @return array mode => label
 */
function medbeafgallery_category_display_modes() {
    $modes = array(
        'carousel' => __('Carousel — image cards in one row that scrolls sideways', 'medical-before-after-gallery'),
        'grid'     => __('Grid — every category visible as image cards', 'medical-before-after-gallery'),
        'buttons'  => __('Buttons — compact text buttons that wrap onto several lines', 'medical-before-after-gallery'),
        'dropdown' => __('Drop-down menu — one compact list, good for many categories', 'medical-before-after-gallery'),
    );

    $filtered = apply_filters('medbeafgallery_category_display_modes', $modes);

    return is_array($filtered) && !empty($filtered) ? $filtered : $modes;
}

/**
 * The category bar style for one gallery: the shortcode's category_style when
 * it names a known style, else the saved setting, else the carousel.
 *
 * @param string $requested Optional shortcode value.
 * @return string Mode key.
 */
function medbeafgallery_get_category_display_mode($requested = '') {
    $modes = medbeafgallery_category_display_modes();
    $requested = sanitize_key((string) $requested);

    if ($requested !== '' && isset($modes[$requested])) {
        $mode = $requested;
    } else {
        $settings = medbeafgallery_get_settings();
        $saved = isset($settings['category_display_mode']) ? sanitize_key($settings['category_display_mode']) : 'carousel';
        $mode = isset($modes[$saved]) ? $saved : 'carousel';
    }

    /**
     * Filters the category bar style of one gallery.
     *
     * @param string $mode      Mode key.
     * @param string $requested The shortcode's category_style ('' when not given).
     */
    $mode = sanitize_key((string) apply_filters('medbeafgallery_category_display_mode', $mode, $requested));

    return isset($modes[$mode]) ? $mode : 'carousel';
}

/**
 * Total case count for a term including every descendant term.
 *
 * @param WP_Term $term        Term to total.
 * @param array   $children_of Map of parent term ID => child terms.
 * @param array   $seen        Term IDs already visited on this branch.
 * @return int
 */
function medbeafgallery_sum_category_tree_count($term, $children_of, $seen = array()) {
    $term_id = (int) $term->term_id;

    // Guard against a corrupted parent chain that loops back on itself.
    if (isset($seen[$term_id])) {
        return 0;
    }
    $seen[$term_id] = true;

    $total = (int) $term->count;

    if (!empty($children_of[$term_id])) {
        foreach ($children_of[$term_id] as $child) {
            $total += medbeafgallery_sum_category_tree_count($child, $children_of, $seen);
        }
    }

    return $total;
}

/**
 * The case count to show on a category tile.
 *
 * Falls back to the term's own count for terms that did not come from
 * medbeafgallery_get_visible_category_terms().
 *
 * @param WP_Term $term
 * @return int
 */
function medbeafgallery_get_category_display_count($term) {
    return isset($term->medbeafgallery_effective_count)
        ? (int) $term->medbeafgallery_effective_count
        : (int) $term->count;
}

function medbeafgallery_get_categories_with_images() {
    // Get the terms with count information — exclude categories with no published posts
    $categories = medbeafgallery_get_visible_category_terms();

    // Calculate total count for the "All" category
    $total_count = 0;

    // Format the categories array to include images
    $formatted_categories = array();
    foreach ($categories as $category) {
        // Per-tile count may include subcategories; the "All" total must not, or
        // a parent and its children would each be counted toward the same cases.
        $count = medbeafgallery_get_category_display_count($category);
        $total_count += (int) $category->count;

        // Get the category image properly
        $category_image_url = medbeafgallery_get_category_image_url($category->term_id);

        $formatted_categories[] = array(
            'term_id' => $category->term_id,
            'name' => $category->name,
            'slug' => $category->slug,
            'count' => $count,
            'image_url' => $category_image_url
        );
    }

    // Add the "All" category at the beginning
    $all_category_id = get_option('medbeafgallery_all_category_id');
    $all_category_image = '';

    if ($all_category_id) {
        $all_image_id = get_term_meta($all_category_id, 'medbeafgallery_category_image', true);
        if ($all_image_id) {
            $all_category_image = medbeafgallery_category_photo_url($all_image_id, 'thumbnail');
        }
    }

    // Add the "All" category
    $all_category = array(
        'term_id' => $all_category_id ? $all_category_id : 'all',
        'name' => __('All', 'medical-before-after-gallery'),
        'slug' => 'all',
        'count' => $total_count,
        'image_url' => $all_category_image, // Use the retrieved image
    );

    array_unshift($formatted_categories, $all_category);

    return $formatted_categories;
}

/**
 * Get category image URL
 *
 * @param int $term_id The term ID
 * @param string $size The image size (default: thumbnail)
 * @return string The image URL or empty string if no image
 */
function medbeafgallery_get_category_image_url($term_id, $size = 'thumbnail') {
    $image_id = get_term_meta($term_id, 'medbeafgallery_category_image', true);

    if ($image_id) {
        $image_url = medbeafgallery_category_photo_url($image_id, $size);
        if ($image_url) {
            return $image_url;
        }
    }

    // Return empty string instead of default image
    return '';
}

/**
 * Create a default image in the media library
 *
 * @param string $filename The filename in the plugin's assets/images directory
 * @param string $title The title for the image in the media library
 * @return int|false The attachment ID if successful, false otherwise
 */

/**
 * Medical Before After Gallery Settings Management Class
 */
class MedBeAfGallerySettings {
    private static $defaults = array(
        // No consultation_* keys: the free plugin never rendered a booking button
        // (the booking button is a Pro feature, under Display Options).
        'cropping_enabled' => true,
        'cropping_size' => 800,
        'cropping_width' => 800,
        'cropping_height' => 800,
        'gallery_primary_color' => '#2563eb',
        // Off by default: uninstalling must not destroy a practice's case library
        // unless the owner has explicitly asked for it.
        'delete_data_on_uninstall' => false,
        // On by default (owner decision, 1.6.0): a case deleted permanently takes
        // its photos with it, when nothing else uses them. Uninstalling never does.
        'delete_photos_with_case' => true,
        // Off by default: turning this on changes the case numbers visitors see
        // on parent category tiles.
        'rollup_subcategory_counts' => false,
        // 'split' = before and after halves side by side (unchanged look);
        // 'reveal' = the before photo, wiping to the after photo on hover/hold;
        // 'refined' = the same wipe on portrait photos without boxes.
        'card_style' => 'split',
        // What fills the case window around a photo that does not fill it:
        // 'blur' = a blurred, darkened copy of the photo; 'plain' = black.
        'photo_backdrop' => 'blur',
        // How the category bar looks: see medbeafgallery_category_display_modes().
        'category_display_mode' => 'carousel'
    );

    /**
     * Get settings with defaults
     *
     * @param string|null $key Specific setting key or null for all settings
     * @return mixed Settings array or specific setting value
     */
    public static function get($key = null) {
        $settings = get_option('medbeafgallery_settings', array());
        $settings = array_merge(self::$defaults, $settings);

        return $key ? ($settings[$key] ?? self::$defaults[$key] ?? null) : $settings;
    }

    /**
     * Update a setting
     *
     * @param string|array $key Setting key or array of settings
     * @param mixed $value Setting value (ignored if $key is array)
     * @return bool True on success
     */
    public static function update($key, $value = null) {
        $settings = self::get();

        if (is_array($key)) {
            $settings = array_merge($settings, $key);
        } else {
            $settings[$key] = $value;
        }

        return update_option('medbeafgallery_settings', $settings);
    }

    /**
     * Get default values
     *
     * @return array Default settings
     */
    public static function getDefaults() {
        return self::$defaults;
    }
}

/**
 * Legacy function for backward compatibility
 * Get plugin settings with defaults
 *
 * @return array Settings array with default values for missing options
 */
function medbeafgallery_get_settings() {
    return MedBeAfGallerySettings::get();
}





















/**
 * Check if required image processing libraries are available
 *
 * @return array Status of image libraries with availability
 */
function medbeafgallery_check_image_libraries() {
    $gd_available = extension_loaded('gd') && function_exists('gd_info');
    $imagick_available = extension_loaded('imagick') && class_exists('Imagick');

    $result = array(
        'gd_available' => $gd_available,
        'imagick_available' => $imagick_available,
        'has_required_library' => $gd_available || $imagick_available,
        'preferred_library' => $imagick_available ? 'imagick' : ($gd_available ? 'gd' : 'none'),
        'available_processors' => array(),
        'message' => ''
    );

    // Build available processors list
    if ($imagick_available) {
        $result['available_processors'][] = 'ImageMagick';
    }
    if ($gd_available) {
        $result['available_processors'][] = 'GD Library';
    }

    // Prepare message based on availability
    if ($result['imagick_available'] && $result['gd_available']) {
        $result['message'] = __('Both ImageMagick and GD libraries are available.', 'medical-before-after-gallery');
    } elseif ($result['imagick_available']) {
        $result['message'] = __('ImageMagick library is available.', 'medical-before-after-gallery');
    } elseif ($result['gd_available']) {
        $result['message'] = __('GD library is available.', 'medical-before-after-gallery');
    } else {
        $result['message'] = __('Warning: Neither ImageMagick nor GD libraries are available.', 'medical-before-after-gallery');
    }

    return $result;
}









/**
 * Get the appropriate image to display based on settings
 *
 * Always returns a string. wp_get_attachment_image_url() returns false when the
 * attachment has been deleted from the media library while a case still points
 * at it; returning false here would end up in the REST payload and render as
 * <img src="false"> on the front end.
 *
 * @param int $attachment_id The attachment ID
 * @param string $size The image size
 * @return string The image URL to display, or '' if the attachment is gone
 */
function medbeafgallery_get_display_image_url($attachment_id, $size = 'full') {
    $original = wp_get_attachment_image_url($attachment_id, $size);
    // Allow Pro add-on to substitute watermarked URL
    $url = apply_filters('medbeafgallery_display_image_url', $original, $attachment_id, $size);

    // A photo with privacy covers is shown only through the add-on's copy with
    // the covers drawn on it. When the address still points at the original file
    // (the add-on is deactivated or deleted, so nothing replaced it), or comes from
    // an add-on that does not draw covers (Pro before 1.7.0), visitors get the
    // placeholder instead.
    if (is_string($url) && '' !== $url && medbeafgallery_photo_is_covered($attachment_id)
        && (!medbeafgallery_covers_supported() || medbeafgallery_url_is_original_photo($url, $attachment_id))) {
        return '';
    }

    return is_string($url) ? $url : '';
}

/**
 * Whether an address points at an attachment's own file: the upload, the
 * original WordPress kept before scaling it down, or one of the sizes WordPress
 * made from it. A copy made by an add-on (a watermarked or covered copy) has a
 * file name of its own, so it is not one of them.
 *
 * @since 1.6.0
 * @param string $url           Image address.
 * @param int    $attachment_id Attachment ID.
 * @return bool
 */
function medbeafgallery_url_is_original_photo($url, $attachment_id) {
    $path = wp_parse_url((string) $url, PHP_URL_PATH);
    $name = is_string($path) ? rawurldecode(wp_basename($path)) : '';
    if ('' === $name) {
        return false;
    }
    $names = array();
    $file  = (string) get_post_meta($attachment_id, '_wp_attached_file', true);
    if ('' !== $file) {
        $names[] = wp_basename($file);
    }
    $meta = wp_get_attachment_metadata($attachment_id);
    if (is_array($meta)) {
        if (!empty($meta['file']) && is_string($meta['file'])) {
            $names[] = wp_basename($meta['file']);
        }
        if (!empty($meta['original_image']) && is_string($meta['original_image'])) {
            $names[] = wp_basename($meta['original_image']);
        }
        foreach (isset($meta['sizes']) && is_array($meta['sizes']) ? $meta['sizes'] : array() as $size) {
            if (is_array($size) && !empty($size['file']) && is_string($size['file'])) {
                $names[] = wp_basename($size['file']);
            }
        }
    }
    return in_array($name, $names, true);
}

/**
 * Whether an add-on put privacy covers on this photo (a bar over the eyes, a
 * blurred face, a tattoo…).
 *
 * The Pro add-on (1.7.0+) draws covers only on the copy it shows visitors and
 * leaves the original file as it was, marking the photo with the attachment
 * meta `_mba_gallery_pro_covered` = 1. The original must then never be shown:
 * see medbeafgallery_get_display_image_url() and medbeafgallery_private_photo_ids().
 *
 * @since 1.6.0
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function medbeafgallery_photo_is_covered($attachment_id) {
    $attachment_id = absint($attachment_id);
    $covered       = $attachment_id && '1' === (string) get_post_meta($attachment_id, '_mba_gallery_pro_covered', true);

    /**
     * Filters whether a photo has privacy covers that only an add-on's copy shows.
     *
     * @since 1.6.0
     * @param bool $covered       Whether the photo is covered.
     * @param int  $attachment_id Attachment ID.
     */
    return (bool) apply_filters('medbeafgallery_photo_is_covered', $covered, $attachment_id);
}

/**
 * Whether the active add-on draws privacy covers on the photos it shows.
 *
 * Without this answer (no add-on, or Pro before 1.7.0, which would show its own
 * uncovered copy) a covered photo is not shown at all.
 *
 * @since 1.6.0
 * @return bool
 */
function medbeafgallery_covers_supported() {
    return (bool) apply_filters('medbeafgallery_covers_supported', false);
}

/**
 * Every photo with privacy covers, as attachment IDs (see medbeafgallery_photo_is_covered()).
 *
 * @since 1.6.0
 * @return int[]
 */
function medbeafgallery_covered_photo_ids() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed meta lookup, only where the private photo list is worked out.
    $ids = $wpdb->get_col("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_mba_gallery_pro_covered' AND meta_value = '1'");

    return array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
}

/**
 * Address of a picture chosen for a category (or the "All" tile).
 *
 * Usually the plain image address. A case photo with privacy covers goes through
 * medbeafgallery_get_display_image_url(), so visitors get the covered copy, or
 * nothing (the tile's drawn placeholder) when no add-on serves that copy.
 *
 * @since 1.6.0
 * @param int    $image_id Attachment ID.
 * @param string $size     Image size.
 * @return string|false Image address, '' when hidden, false when the image is gone.
 */
function medbeafgallery_category_photo_url($image_id, $size = 'thumbnail') {
    $url = wp_get_attachment_image_url($image_id, $size);
    if ($url && medbeafgallery_photo_is_covered($image_id)) {
        $url = medbeafgallery_get_display_image_url($image_id, $size);
    }
    return $url;
}

/**
 * Get a card-sized image URL for grid / masonry / carousel thumbnails.
 *
 * Gallery cards render into roughly 200-400 CSS pixels, so serving the original
 * upload there is enormously wasteful — clinical photos are routinely 4000px and
 * several megabytes. This returns an intermediate size instead.
 *
 * Goes through medbeafgallery_get_display_image_url() so the Pro watermark
 * filter still applies. Note that for a watermarked attachment the Pro add-on
 * deliberately returns its single watermarked file whatever size is asked for —
 * WordPress's generated sizes are derived from the untouched original, so
 * honouring the size request there would serve an unwatermarked image. Those
 * attachments therefore keep their current behaviour.
 *
 * Falls back automatically: if the requested size was never generated,
 * wp_get_attachment_image_url() degrades to the next best available.
 *
 * @param int    $attachment_id The attachment ID.
 * @param string $size          Registered image size to prefer.
 * @return string URL, or '' if the attachment is gone.
 */
function medbeafgallery_get_card_image_url($attachment_id, $size = 'medium_large') {
    /**
     * Filter the image size used for gallery cards.
     *
     * @param string $size          Registered image size name.
     * @param int    $attachment_id The attachment being rendered.
     */
    $size = apply_filters('medbeafgallery_card_image_size', $size, $attachment_id);

    return medbeafgallery_get_display_image_url($attachment_id, $size);
}

/**
 * Allowed HTML for gallery markup that contains inline SVG.
 *
 * wp_kses_post() strips <svg> and every child element, which blanks out the
 * category placeholder tiles. This extends the standard post allowlist with the
 * small set of SVG tags the gallery actually emits.
 *
 * Attribute names are matched lowercase by KSES; browsers case-correct the SVG
 * ones (viewbox -> viewBox) when parsing inline SVG in an HTML document.
 *
 * @return array Allowed tags array for wp_kses().
 */
function medbeafgallery_allowed_svg_html() {
    static $allowed = null;

    if (null !== $allowed) {
        return $allowed;
    }

    $shared = array(
        'fill'             => true,
        'fill-opacity'     => true,
        'fill-rule'        => true,
        'stroke'           => true,
        'stroke-width'     => true,
        'stroke-linecap'   => true,
        'stroke-linejoin'  => true,
        'opacity'          => true,
        'transform'        => true,
        'class'            => true,
        'style'            => true,
    );

    $allowed = array_merge(wp_kses_allowed_html('post'), array(
        'svg' => array_merge($shared, array(
            'xmlns'               => true,
            'width'               => true,
            'height'              => true,
            'viewbox'             => true,
            'preserveaspectratio' => true,
            'role'                => true,
            'aria-hidden'         => true,
            'aria-label'          => true,
            'focusable'           => true,
        )),
        'g'        => $shared,
        'defs'     => array(),
        'rect'     => array_merge($shared, array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true)),
        'circle'   => array_merge($shared, array('cx' => true, 'cy' => true, 'r' => true)),
        'ellipse'  => array_merge($shared, array('cx' => true, 'cy' => true, 'rx' => true, 'ry' => true)),
        'line'     => array_merge($shared, array('x1' => true, 'y1' => true, 'x2' => true, 'y2' => true)),
        'polyline' => array_merge($shared, array('points' => true)),
        'polygon'  => array_merge($shared, array('points' => true)),
        'path'     => array_merge($shared, array('d' => true)),
        'text'     => array_merge($shared, array(
            'x'                 => true,
            'y'                 => true,
            'dx'                => true,
            'dy'                => true,
            'font-family'       => true,
            'font-size'         => true,
            'font-weight'       => true,
            'text-anchor'       => true,
            'dominant-baseline' => true,
        )),
        'tspan'    => array_merge($shared, array('x' => true, 'y' => true, 'dx' => true, 'dy' => true)),
        'title'    => array(),
        // The category bar's drop-down style.
        'select'   => array('id' => true, 'class' => true, 'name' => true, 'aria-label' => true, 'aria-describedby' => true),
        'option'   => array('value' => true, 'selected' => true, 'disabled' => true),
        'label'    => array('for' => true, 'class' => true, 'id' => true),
    ));
    // Category tiles are keyboard-operable divs (role="button").
    if (isset($allowed['div']) && is_array($allowed['div'])) {
        $allowed['div']['tabindex'] = true;
        $allowed['div']['role'] = true;
        $allowed['div']['aria-pressed'] = true;
        $allowed['div']['aria-label'] = true;
    }

    return $allowed;
}

/**
 * Get the appropriate image HTML to display based on settings
 *
 * @param int $attachment_id The attachment ID
 * @param string $size The image size
 * @param array $attr Additional attributes
 * @return string The image HTML
 */
function medbeafgallery_get_display_image($attachment_id, $size = 'full', $attr = array()) {
    // A photo with privacy covers is never shown as its original file: only the
    // add-on's covered copy, or nothing.
    if (medbeafgallery_photo_is_covered($attachment_id)) {
        $url = medbeafgallery_get_display_image_url($attachment_id, $size);
        if ('' === $url) {
            return '';
        }
        $attr = wp_parse_args((array) $attr, array(
            'alt'      => trim(wp_strip_all_tags((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true))),
            'loading'  => 'lazy',
            'decoding' => 'async',
        ));
        $attr['src'] = $url;
        unset($attr['srcset'], $attr['sizes']);
        $html = '<img';
        foreach ($attr as $name => $value) {
            $html .= ' ' . esc_attr($name) . '="' . ('src' === $name ? esc_url($value) : esc_attr($value)) . '"';
        }
        return $html . ' />';
    }
    // Always return the original image
    return wp_get_attachment_image($attachment_id, $size, false, $attr);
}

/**
 * Output custom CSS based on gallery color settings
 */
function medbeafgallery_output_custom_colors() {
    $settings = get_option('medbeafgallery_settings', array());

    // Fallback color if not set
    $fallback_color = '#3b82f6';
    $primary_color = !empty($settings['gallery_primary_color']) ? sanitize_text_field($settings['gallery_primary_color']) : $fallback_color;

    // Check if it's a gradient or solid color
    $is_gradient = (strpos($primary_color, 'gradient') !== false);

    // For gradients, we also need a solid color fallback for borders, text, etc.
    $primary_solid = $primary_color;
    if ($is_gradient) {
        // Extract first color from gradient for solid color uses
        preg_match('/#[0-9A-Fa-f]{3,6}/', $primary_color, $matches);
        $primary_solid = isset($matches[0]) ? $matches[0] : $fallback_color;
    } else {
        // If it's not a gradient, ensure it's a valid hex color
        $primary_solid = sanitize_hex_color($primary_color) ?: $fallback_color;
        $primary_color = $primary_solid;
    }

    // Only output if we have valid colors
    if (empty($primary_solid)) {
        $primary_solid = $fallback_color;
        $primary_color = $fallback_color;
    }

    // Helper function to create rgba from hex
    $hex_to_rgba = function($hex, $alpha = 1) {
        $hex = ltrim($hex, '#');
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        return "rgba($r, $g, $b, $alpha)";
    };

    // Build CSS string instead of direct output
    $custom_css = '
        /* Medical Before After Gallery Custom Colors - Comprehensive Coverage */
        :root {
            --medbeafgallery-primary: ' . esc_attr($primary_color) . ';
            --medbeafgallery-primary-solid: ' . esc_attr($primary_solid) . ';
            --medbeafgallery-primary-rgb: ' . esc_attr($hex_to_rgba($primary_solid, 1)) . ';
            --medbeafgallery-primary-10: ' . esc_attr($hex_to_rgba($primary_solid, 0.1)) . ';
            --medbeafgallery-primary-20: ' . esc_attr($hex_to_rgba($primary_solid, 0.2)) . ';
            --medbeafgallery-primary-50: ' . esc_attr($hex_to_rgba($primary_solid, 0.5)) . ';
        }

        /* Navigation Buttons - Increased specificity */
        body .medbeafgallery-nav-btn:hover,
        .medbeafgallery-nav-btn:hover {
            color: var(--medbeafgallery-primary-solid) !important;
        }

        /* Category Items - Increased specificity */
        body .medbeafgallery-carousel-item.active::after,
        .medbeafgallery-carousel-item.active::after {
            background: var(--medbeafgallery-primary) !important;
        }

        body .medbeafgallery-carousel-item:hover img,
        body .medbeafgallery-carousel-item.active img,
        .medbeafgallery-carousel-item:hover img,
        .medbeafgallery-carousel-item.active img {
            border-color: var(--medbeafgallery-primary-solid) !important;
        }

        body .medbeafgallery-carousel-item.active p,
        body .medbeafgallery-carousel-item.active .medbeafgallery-category-name,
        .medbeafgallery-carousel-item.active p,
        .medbeafgallery-carousel-item.active .medbeafgallery-category-name {
            color: var(--medbeafgallery-primary-solid) !important;
        }

        /* Gallery Items */
        .medbeafgallery-gallery-view-btn:hover {
            background: var(--medbeafgallery-primary) !important;
        }

        .medbeafgallery-gallery-title {
            color: var(--medbeafgallery-primary-solid) !important;
        }

        /* Loading and Action Buttons */
        .medbeafgallery-load-more {
            background: var(--medbeafgallery-primary) !important;
        }

        /* Slider Components */
        .medbeafgallery-slider-button {
            background: var(--medbeafgallery-primary) !important;
        }

        /* Modal Elements */
        .medbeafgallery-control-btn.active {
            background: var(--medbeafgallery-primary) !important;
        }

        .medbeafgallery-modal-prev:hover,
        .medbeafgallery-modal-next:hover {
            color: var(--medbeafgallery-primary-solid) !important;
        }

        .medbeafgallery-modal-counter .medbeafgallery-counter-current {
            color: var(--medbeafgallery-primary-solid) !important;
        }

        /* Tabs */
        .medbeafgallery-tab.active,
        .medbeafgallery-tab:hover {
            color: var(--medbeafgallery-primary-solid) !important;
        }

        .medbeafgallery-tab.active::after {
            background: var(--medbeafgallery-primary-solid) !important;
        }

        /* CTA Buttons */
        .medbeafgallery-modal-nav .medbeafgallery-cta-button,
        .medbeafgallery-accept-warning-btn {
            background: var(--medbeafgallery-primary) !important;
        }

        /* Filter Elements */
        .medbeafgallery-filter-label input[type="checkbox"]:checked {
            background-color: var(--medbeafgallery-primary-solid) !important;
            border-color: var(--medbeafgallery-primary-solid) !important;
        }

        .medbeafgallery-apply-filters-btn {
            background-color: var(--medbeafgallery-primary-solid) !important;
        }

        .medbeafgallery-apply-filters-btn:hover {
            background-color: var(--medbeafgallery-primary-solid) !important;
            filter: brightness(0.9);
        }

        /* Filter Tags */
        .medbeafgallery-filter-tag {
            background: var(--medbeafgallery-primary-10) !important;
            color: var(--medbeafgallery-primary-solid) !important;
            border-color: var(--medbeafgallery-primary-20) !important;
        }

        .medbeafgallery-filter-tag:hover {
            background: var(--medbeafgallery-primary-20) !important;
        }

        /* Focus States (keyboard only: a mouse click must not leave a box around the tile) */
        .medbeafgallery-carousel-item:focus-visible,
        .medbeafgallery-gallery-item:focus-visible,
        .medbeafgallery-tab:focus-visible,
        .medbeafgallery-modal-prev:focus-visible,
        .medbeafgallery-modal-next:focus-visible,
        .medbeafgallery-control-btn:focus-visible {
            outline: 2px solid var(--medbeafgallery-primary-solid) !important;
        }

        .medbeafgallery-carousel-item:focus-visible {
            border-color: var(--medbeafgallery-primary-solid) !important;
            box-shadow: 0 0 0 3px var(--medbeafgallery-primary-10) !important;
        }

        /* Category Count Badge */
        .medbeafgallery-category-count {
            background-color: var(--medbeafgallery-primary-10) !important;
            color: var(--medbeafgallery-primary-solid) !important;
        }

        /* New Badge */
        .medbeafgallery-new-badge {
            background: var(--medbeafgallery-primary-solid) !important;
            box-shadow: 0 2px 5px var(--medbeafgallery-primary-20) !important;
        }

        /* Loading Spinner */
        .medbeafgallery-loading-spinner circle {
            stroke: var(--medbeafgallery-primary-solid) !important;
        }

        /* Gallery Item Hover Effects with Primary Color */
        .medbeafgallery-gallery-item[data-category="medbeafgallery_category_face"] .medbeafgallery-gallery-category,
        .medbeafgallery-gallery-item[data-category="medbeafgallery_category_nose"] .medbeafgallery-gallery-category,
        .medbeafgallery-gallery-item[data-category="medbeafgallery_category_breast"] .medbeafgallery-gallery-category,
        .medbeafgallery-gallery-item[data-category="medbeafgallery_category_body"] .medbeafgallery-gallery-category {
            background: var(--medbeafgallery-primary-10) !important;
            color: var(--medbeafgallery-primary-solid) !important;
        }

        /* Social Share Buttons */
        .medbeafgallery-share-btn:hover {
            background: var(--medbeafgallery-primary-solid) !important;
            border-color: var(--medbeafgallery-primary-solid) !important;
            box-shadow: 0 2px 5px var(--medbeafgallery-primary-20) !important;
        }

        /* Active Filters */
        .medbeafgallery-active-filters {
            border-color: var(--medbeafgallery-primary-10) !important;
        }

        /* Reset Button with Primary Theme */
        .medbeafgallery-reset-filters-btn {
            background-color: var(--medbeafgallery-primary-solid) !important;
        }

        .medbeafgallery-reset-filters-btn:hover {
            background-color: var(--medbeafgallery-primary-solid) !important;
            filter: brightness(0.9);
        }

        /* Clear Filters Button */
        .medbeafgallery-clear-filters {
            background: var(--medbeafgallery-primary-10) !important;
            color: var(--medbeafgallery-primary-solid) !important;
            border-color: var(--medbeafgallery-primary-20) !important;
        }

        .medbeafgallery-clear-filters:hover {
            background: var(--medbeafgallery-primary-20) !important;
            color: var(--medbeafgallery-primary-solid) !important;
            border-color: var(--medbeafgallery-primary-30) !important;
        }

        /* The colour on a tint of itself: dark enough to read, whichever colour it is. */
        @supports (color: oklch(from red l c h)) {
            .medbeafgallery-filter-tag,
            .medbeafgallery-clear-filters,
            .medbeafgallery-clear-filters:hover {
                color: oklch(from var(--medbeafgallery-primary-solid) min(l, 0.48) c h) !important;
            }
        }

        /* Image Pair Navigation */
        .medbeafgallery-pair-nav:hover {
            background: var(--medbeafgallery-primary-50) !important;
        }

        .medbeafgallery-pair-indicator.active {
            background: var(--medbeafgallery-primary-solid) !important;
        }

        /* Toggle Filters Button */
        .medbeafgallery-toggle-filters-btn.active {
            background-color: var(--medbeafgallery-primary-10) !important;
            border-color: var(--medbeafgallery-primary-solid) !important;
        }

        .medbeafgallery-toggle-filters-btn:hover {
            background-color: var(--medbeafgallery-primary-10) !important;
        }';

    // Add gradient-specific CSS if needed
    if ($is_gradient) {
        $custom_css .= '
        /* Ensure gradients work properly */
        .medbeafgallery-gallery-view-btn:hover,
        .medbeafgallery-load-more,
        .medbeafgallery-slider-button,
        .medbeafgallery-modal-nav .medbeafgallery-cta-button,
        .medbeafgallery-accept-warning-btn,
        .medbeafgallery-apply-filters-btn,
        .medbeafgallery-reset-filters-btn {
            background: var(--medbeafgallery-primary) !important;
            background-image: var(--medbeafgallery-primary) !important;
        }

        .medbeafgallery-carousel-item.active::after {
            background: var(--medbeafgallery-primary) !important;
            background-image: var(--medbeafgallery-primary) !important;
        }';
    }

    // The picture of "All" keeps its own blue beside the two standard blues.
    if (!in_array(strtolower($primary_solid), array('#3b82f6', '#2563eb'), true)) {
        $custom_css .= '
        .medbeafgallery-all-category-icon > rect {
            fill: var(--medbeafgallery-primary-solid);
        }';
    }

    // Add inline CSS to the main gallery stylesheet - try multiple approaches for theme compatibility
    if (wp_style_is('medbeafgallery-css', 'enqueued') || wp_style_is('medbeafgallery-css', 'done')) {
        wp_add_inline_style('medbeafgallery-css', $custom_css);
    } else {
        // Fallback: Try to add to any available stylesheet
        global $wp_styles;
        if (isset($wp_styles->registered['medbeafgallery-css'])) {
            wp_add_inline_style('medbeafgallery-css', $custom_css);
        } else {
            // Last resort: Create a standalone style tag
            add_action('wp_head', function() use ($custom_css) {
                echo '<style id="medbeafgallery-custom-colors">' . wp_strip_all_tags($custom_css) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS made above from checked colour values.
            }, 100);
        }
    }
}

// Add the function to wp_enqueue_scripts AND wp_head to ensure CSS is properly enqueued
// Priority 15 ensures it runs after most theme styles are loaded
add_action('wp_enqueue_scripts', 'medbeafgallery_output_custom_colors', 15);
add_action('wp_head', 'medbeafgallery_output_custom_colors', 100);

/**
 * Fallback function to output custom CSS in footer if inline styles failed
 */
function medbeafgallery_fallback_custom_css() {
    // Check if gallery shortcode was used on this page or if we're on a page with gallery content
    global $post;
    $has_gallery = false;

    if ($post && medbeafgallery_post_has_gallery($post)) {
        $has_gallery = true;
    }

    // Also check if any gallery elements exist on the page
    if (!$has_gallery) {
        // This runs in footer, so we can check if gallery was rendered
        $has_gallery = did_action('medbeafgallery_shortcode_rendered') > 0;
    }

    if (!$has_gallery) {
        return;
    }

    // Always output fallback styles for problematic themes
    $settings = get_option('medbeafgallery_settings', array());
    $primary_color = !empty($settings['gallery_primary_color']) ? sanitize_text_field($settings['gallery_primary_color']) : '#3b82f6';

    // Enhanced fallback CSS with higher specificity
    echo '<style id="medbeafgallery-fallback-css">
        /* Medical Before After Gallery - Enhanced Fallback Styles */
        body .medbeafgallery-nav-btn:hover,
        html body .medbeafgallery-nav-btn:hover { color: ' . esc_attr($primary_color) . ' !important; }

        body .medbeafgallery-carousel-item.active::after,
        html body .medbeafgallery-carousel-item.active::after { background: ' . esc_attr($primary_color) . ' !important; }

        body .medbeafgallery-load-more,
        html body .medbeafgallery-load-more { background: ' . esc_attr($primary_color) . ' !important; }

        body .medbeafgallery-slider-button,
        html body .medbeafgallery-slider-button { background: ' . esc_attr($primary_color) . ' !important; }

        body .medbeafgallery-control-btn.active,
        html body .medbeafgallery-control-btn.active { background: ' . esc_attr($primary_color) . ' !important; }

        body .medbeafgallery-carousel-item.active p,
        body .medbeafgallery-carousel-item.active .medbeafgallery-category-name,
        html body .medbeafgallery-carousel-item.active p,
        html body .medbeafgallery-carousel-item.active .medbeafgallery-category-name { color: ' . esc_attr($primary_color) . ' !important; }

        body .medbeafgallery-carousel-item:hover img,
        body .medbeafgallery-carousel-item.active img,
        html body .medbeafgallery-carousel-item:hover img,
        html body .medbeafgallery-carousel-item.active img { border-color: ' . esc_attr($primary_color) . ' !important; }
    </style>';
}// Add fallback to footer with high priority
add_action('wp_footer', 'medbeafgallery_fallback_custom_css', 999);

/**
 * Alternative approach: Create dynamic CSS file for themes that don't support inline styles
 */
function medbeafgallery_create_dynamic_css() {
    $settings = get_option('medbeafgallery_settings', array());
    $primary_color = !empty($settings['gallery_primary_color']) ? sanitize_text_field($settings['gallery_primary_color']) : '#3b82f6';

    // Create a hash of the current color to detect changes
    $color_hash = md5($primary_color);
    $stored_hash = get_option('medbeafgallery_color_hash', '');

    // Only regenerate if color changed
    if ($color_hash !== $stored_hash) {
        $upload_dir = wp_upload_dir();
        $css_dir = $upload_dir['basedir'] . '/medical-before-after-gallery/';
        $css_file = $css_dir . 'custom-colors.css';

        // Create directory if it doesn't exist
        if (!file_exists($css_dir)) {
            wp_mkdir_p($css_dir);
        }

        // Generate CSS content
        $css_content = "/* Medical Before After Gallery Custom Colors - Generated " . gmdate('Y-m-d H:i:s') . " */
body .medbeafgallery-nav-btn:hover { color: {$primary_color} !important; }
body .medbeafgallery-carousel-item.active::after { background: {$primary_color} !important; }
body .medbeafgallery-load-more { background: {$primary_color} !important; }
body .medbeafgallery-slider-button { background: {$primary_color} !important; }
body .medbeafgallery-control-btn.active { background: {$primary_color} !important; }
body .medbeafgallery-carousel-item.active p,
body .medbeafgallery-carousel-item.active .medbeafgallery-category-name { color: {$primary_color} !important; }
body .medbeafgallery-carousel-item:hover img,
body .medbeafgallery-carousel-item.active img { border-color: {$primary_color} !important; }";

        // Write CSS file
        if (file_put_contents($css_file, $css_content) !== false) {
            update_option('medbeafgallery_color_hash', $color_hash);
            update_option('medbeafgallery_dynamic_css_url', $upload_dir['baseurl'] . '/medical-before-after-gallery/custom-colors.css');
        }
    }
}

/**
 * Every category's descendant slugs, keyed by slug, from the whole category tree
 * (not the free plan's capped /categories response).
 *
 * @return array<string, string[]> Only categories that have subcategories appear.
 */
function medbeafgallery_category_descendants_map() {
    $terms = get_terms(array(
        'taxonomy'   => 'medbeafgallery_category',
        'hide_empty' => false,
    ));
    if (is_wp_error($terms) || empty($terms)) {
        return array();
    }

    $slug_by_id = array();
    foreach ($terms as $term) {
        $slug_by_id[$term->term_id] = $term->slug;
    }

    $children = array();
    foreach ($terms as $term) {
        if ($term->parent && isset($slug_by_id[$term->parent])) {
            $children[$slug_by_id[$term->parent]][] = $term->slug;
        }
    }

    $map = array();
    foreach ($children as $slug => $direct) {
        $found = array();
        $stack = $direct;
        while ($stack) {
            $next = array_pop($stack);
            if (isset($found[$next])) {
                continue;
            }
            $found[$next] = true;
            if (isset($children[$next])) {
                foreach ($children[$next] as $child) {
                    $stack[] = $child;
                }
            }
        }
        $map[$slug] = array_keys($found);
    }

    return $map;
}

/**
 * Enqueue dynamic CSS file if it exists
 *
 * Only next to the gallery stylesheet it extends. It used to be enqueued on every
 * front-end page, so each page without a gallery declared a dependency on a style
 * that was never registered — WordPress logs a notice for that on every such page
 * view, and never printed the file there anyway.
 */
function medbeafgallery_enqueue_dynamic_css() {
    $css_url = get_option('medbeafgallery_dynamic_css_url', '');
    if (!$css_url || !filter_var($css_url, FILTER_VALIDATE_URL)) {
        return;
    }

    if (wp_style_is('medbeafgallery-css', 'registered')) {
        wp_enqueue_style('medbeafgallery-dynamic-css', $css_url, array('medbeafgallery-css'), MEDBEAFGALLERY_VERSION);
    }
}

// Create dynamic CSS on settings save
add_action('init', 'medbeafgallery_create_dynamic_css');
add_action('wp_enqueue_scripts', 'medbeafgallery_enqueue_dynamic_css', 20);
// A gallery (or a Pro embed) outside the post content registers the stylesheet
// while it renders; the style is then printed in the footer.
add_action('medbeafgallery_shortcode_rendered', 'medbeafgallery_enqueue_dynamic_css');

/**
 * Error Handler for Medical Before After Gallery
 */
class MedBeAfGalleryErrorHandler {
    const LOG_PREFIX = 'Medical Before After Gallery: ';

    /**
     * Log an error with context
     *
     * @param string $message Error message
     * @param string $context Error context
     * @param array $data Additional data to log
     */
    public static function logError($message, $context = 'general', $data = []) {
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            $log_message = self::LOG_PREFIX . "[$context] $message";

            if (!empty($data)) {
                $log_message .= ' | Data: ' . json_encode($data);
            }

            // Use WordPress logging if available, fallback to error_log
            if (function_exists('wp_debug_log')) {
                wp_debug_log($log_message);
            } else {
                // Only call error_log if both WP_DEBUG and WP_DEBUG_LOG are true
                call_user_func('error_log', $log_message);
            }
        }
    }

    /**
     * Log a warning
     *
     * @param string $message Warning message
     * @param string $context Warning context
     */
    public static function logWarning($message, $context = 'general') {
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            $warning_message = self::LOG_PREFIX . "WARNING [$context] $message";

            // Use WordPress logging if available, fallback to error_log
            if (function_exists('wp_debug_log')) {
                wp_debug_log($warning_message);
            } else {
                // Only call error_log if both WP_DEBUG and WP_DEBUG_LOG are true
                call_user_func('error_log', $warning_message);
            }
        }
    }

    /**
     * Log info for debugging
     *
     * @param string $message Info message
     * @param string $context Info context
     */
    public static function logInfo($message, $context = 'general') {
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            $info_message = self::LOG_PREFIX . "INFO [$context] $message";

            // Use WordPress logging if available, fallback to error_log
            if (function_exists('wp_debug_log')) {
                wp_debug_log($info_message);
            } else {
                // Only call error_log if both WP_DEBUG and WP_DEBUG_LOG are true
                call_user_func('error_log', $info_message);
            }
        }
    }

    /**
     * Handle and format exceptions
     *
     * @param Exception $exception The exception
     * @param string $context Context where exception occurred
     */
    public static function handleException($exception, $context = 'general') {
        self::logError(
            $exception->getMessage(),
            $context,
            [
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString()
            ]
        );
    }
}

/**
 * Generate SVG for "All" category
 *
 * @return string Base64 encoded SVG data URL
 */
function medbeafgallery_generate_all_category_svg() {
    $svg = '<?xml version="1.0" encoding="UTF-8"?>
    <svg xmlns="http://www.w3.org/2000/svg" width="600" height="600" viewBox="0 0 600 600">
      <rect width="600" height="600" fill="#1E88E5" />
      <g transform="translate(150, 150)">
        <!-- Grid Pattern -->
        <rect x="0" y="0" width="90" height="90" rx="8" fill="white" opacity="0.9" />
        <rect x="110" y="0" width="90" height="90" rx="8" fill="white" opacity="0.6" />
        <rect x="220" y="0" width="90" height="90" rx="8" fill="white" opacity="0.9" />
        <rect x="0" y="110" width="90" height="90" rx="8" fill="white" opacity="0.6" />
        <rect x="110" y="110" width="90" height="90" rx="8" fill="white" opacity="0.9" />
        <rect x="220" y="110" width="90" height="90" rx="8" fill="white" opacity="0.6" />
        <rect x="0" y="220" width="90" height="90" rx="8" fill="white" opacity="0.9" />
        <rect x="110" y="220" width="90" height="90" rx="8" fill="white" opacity="0.6" />
        <rect x="220" y="220" width="90" height="90" rx="8" fill="white" opacity="0.9" />
      </g>
      <text x="300" y="330" font-family="Arial, sans-serif" font-size="80" font-weight="bold" text-anchor="middle" dominant-baseline="middle" fill="white">ALL</text>
    </svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/**
 * Generate SVG for category placeholder
 *
 * @param string $category_slug Category slug for consistent color generation
 * @param string $category_name Category name for initials
 * @return string Base64 encoded SVG data URL
 */
function medbeafgallery_generate_category_svg($category_slug, $category_name) {
    // Generate a consistent hash-based color from the category slug
    $hash = abs(crc32($category_slug));
    $hue = $hash % 360;

    // Create a desaturated color palette
    $bg_color = "hsl($hue, 65%, 60%)";

    // Get first letter of each word in the category name
    $words = explode(' ', $category_name);
    $initials = '';
    foreach ($words as $word) {
        $initials .= strtoupper(substr($word, 0, 1));
        if (strlen($initials) >= 2) break; // Maximum 2 letters
    }

    $svg = '<?xml version="1.0" encoding="UTF-8"?>
    <svg xmlns="http://www.w3.org/2000/svg" width="600" height="600" viewBox="0 0 600 600">
      <rect width="600" height="600" fill="' . $bg_color . '" rx="300" />
      <text x="300" y="300" font-family="Arial, sans-serif" font-size="240" font-weight="bold"
            fill="white" text-anchor="middle" dominant-baseline="middle" opacity="0.9">
        ' . $initials . '
      </text>
    </svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}
