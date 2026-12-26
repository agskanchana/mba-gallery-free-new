<?php
/**
 * Admin menu registration for MEDBEAFGALLERY Gallery
 *
 * @package MEDBEAFGALLERY_Gallery
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The plugin's icon: a before/after slider in two colours, for the admin menu and
 * the headers of the plugin's screens. The Pro add-on uses it too.
 *
 * It is a file address on purpose. WordPress paints menu icons given as SVG data in
 * one colour (wp-admin/js/svg-painter.js), but leaves an image file as it is.
 *
 * @return string URL.
 */
function medbeafgallery_menu_icon_url() {
    return MEDBEAFGALLERY_URL . 'assets/images/mba-gallery-icon.svg?ver=' . MEDBEAFGALLERY_VERSION;
}

/**
 * The icon as an image for a screen's heading. Decorative: the name stands next to it.
 *
 * @param int $size Width and height in pixels.
 * @return string HTML.
 */
function medbeafgallery_logo($size = 28) {
    return sprintf('<img class="medbeafgallery-logo" src="%s" width="%2$d" height="%2$d" alt="">', esc_url(medbeafgallery_menu_icon_url()), absint($size));
}

/**
 * Show the menu icon at its own size and in full colour: WordPress makes image
 * icons paler until the item is pointed at.
 */
function medbeafgallery_menu_icon_style() {
    wp_add_inline_style(
        'admin-menu',
        '#adminmenu .wp-menu-image img[src*="mba-gallery-icon.svg"]{box-sizing:content-box;width:20px;height:20px;padding:7px 0 0;opacity:1}'
    );
}
add_action('admin_enqueue_scripts', 'medbeafgallery_menu_icon_style');

/**
 * Add MEDBEAFGALLERY Gallery admin menu
 */
function medbeafgallery_admin_menu() {
    global $menu;

    // Always add main menu item (dashboard handles license check internally)
    add_menu_page(
        esc_html__('MBA Gallery', 'medical-before-after-gallery'),
        esc_html__('Medical Before After Gallery', 'medical-before-after-gallery'),
        'manage_options',
        'medbeafgallery-gallery',
        'medbeafgallery_admin_page',
        medbeafgallery_menu_icon_url(),
        30
    );

    // The menu reads "MBA Gallery". WordPress names the screens below it after the
    // title given above ("medical-before-after-gallery_page_…") and add-ons look for
    // those names, so only the label people read is changed.
    if (is_array($menu)) {
        foreach ($menu as $position => $item) {
            if (isset($item[2]) && 'medbeafgallery-gallery' === $item[2]) {
                $menu[$position][0] = esc_html__('MBA Gallery', 'medical-before-after-gallery'); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            }
        }
    }

    // Add submenu items
    add_submenu_page(
        'medbeafgallery-gallery',
        esc_html__('MBA Gallery', 'medical-before-after-gallery'),
        esc_html__('Dashboard', 'medical-before-after-gallery'),
        'manage_options',
        'medbeafgallery-gallery',
        'medbeafgallery_admin_page'
    );

    // All Cases menu item
    if (defined('MEDBEAFGALLERY_CASES_PAGE') && function_exists('medbeafgallery_cases_manager_page')) {
        // The plugin's own Cases screen (admin/cases-manager.php); WordPress's
        // list table stays reachable from its "Classic list" link.
        add_submenu_page(
            'medbeafgallery-gallery',
            esc_html__('Cases', 'medical-before-after-gallery'),
            esc_html__('All Cases', 'medical-before-after-gallery'),
            'manage_options',
            MEDBEAFGALLERY_CASES_PAGE,
            'medbeafgallery_cases_manager_page'
        );
    } else {
        add_submenu_page(
            'medbeafgallery-gallery',
            esc_html__('All Cases', 'medical-before-after-gallery'),
            esc_html__('All Cases', 'medical-before-after-gallery'),
            'manage_options',
            'edit.php?post_type=medbeafgallery_case',
            ''
        );
    }

    add_submenu_page(
        'medbeafgallery-gallery',
        esc_html__('Add New Case', 'medical-before-after-gallery'),
        esc_html__('Add New Case', 'medical-before-after-gallery'),
        'manage_options',
        'post-new.php?post_type=medbeafgallery_case',
        ''
    );

    // Check if the taxonomy exists before adding the menu
    if (taxonomy_exists('medbeafgallery_category')) {
        if (defined('MEDBEAFGALLERY_CATEGORIES_PAGE') && function_exists('medbeafgallery_categories_manager_page')) {
            // The plugin's own Categories screen (admin/categories-manager.php);
            // WordPress's term screen stays reachable from its "Advanced" link.
            add_submenu_page(
                'medbeafgallery-gallery',
                esc_html__('Categories', 'medical-before-after-gallery'),
                esc_html__('Categories', 'medical-before-after-gallery'),
                'manage_options',
                MEDBEAFGALLERY_CATEGORIES_PAGE,
                'medbeafgallery_categories_manager_page'
            );
        } else {
            add_submenu_page(
                'medbeafgallery-gallery',
                esc_html__('Categories', 'medical-before-after-gallery'),
                esc_html__('Categories', 'medical-before-after-gallery'),
                'manage_options',
                'edit-tags.php?taxonomy=medbeafgallery_category&post_type=medbeafgallery_case',
                ''
            );
        }
    }

    // The two screens about the Pro add-on (admin/pro-pages.php).
    medbeafgallery_register_pro_pages();
}

/**
 * Fix submenu highlighting for custom taxonomy pages and post listings
 */
function medbeafgallery_fix_submenu_highlighting($parent_file) {
    global $current_screen, $pagenow;

    // Set the parent file to Medical Before After Gallery when on the medbeafgallery_category taxonomy page
    if ($current_screen->taxonomy === 'medbeafgallery_category') {
        $parent_file = 'medbeafgallery-gallery';
    }

    // Set the parent file to Medical Before After Gallery when on the medbeafgallery_case post type listing or editing pages
    if (($pagenow === 'edit.php' || $pagenow === 'post.php' || $pagenow === 'post-new.php')
        && $current_screen->post_type === 'medbeafgallery_case') {
        $parent_file = 'medbeafgallery-gallery';
    }

    return $parent_file;
}
add_filter('parent_file', 'medbeafgallery_fix_submenu_highlighting');

/**
 * Fix the current submenu highlighting
 */
function medbeafgallery_fix_submenu($submenu_file) {
    global $current_screen, $pagenow;

    // Highlight the All Cases submenu on the case edit screen and, when the
    // Cases screen exists, on WordPress's own list table ("Classic list").
    if ($current_screen && $current_screen->post_type === 'medbeafgallery_case'
        && ($pagenow === 'post.php' || $pagenow === 'edit.php')) {
        $submenu_file = (defined('MEDBEAFGALLERY_CASES_PAGE') && function_exists('medbeafgallery_cases_manager_page'))
            ? MEDBEAFGALLERY_CASES_PAGE
            : 'edit.php?post_type=medbeafgallery_case';
    }

    // WordPress's own category screens ("Advanced") still belong to Categories.
    if ($current_screen && $current_screen->taxonomy === 'medbeafgallery_category' && defined('MEDBEAFGALLERY_CATEGORIES_PAGE')) {
        $submenu_file = MEDBEAFGALLERY_CATEGORIES_PAGE;
    }

    return $submenu_file;
}
add_filter('submenu_file', 'medbeafgallery_fix_submenu');

/**
 * Make sure admin menus are registered after taxonomies
 */
function medbeafgallery_register_admin_menu() {
    add_action('admin_menu', 'medbeafgallery_admin_menu');
}
add_action('init', 'medbeafgallery_register_admin_menu', 99); // Register after taxonomies (priority 99)

// Remove the default admin_menu hook since we're registering it later
remove_action('admin_menu', 'medbeafgallery_admin_menu');
