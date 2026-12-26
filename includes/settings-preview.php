<?php
/**
 * The private preview beside the settings of the gallery screen (admin/gallery-screen.php):
 * the website's own gallery, drawn with values that are not saved yet.
 *
 * A page of its own on the front of the website, so the theme and the gallery's own
 * script draw it exactly as visitors will see it. Only for people who may change the
 * settings, with a nonce; the values come with the address, go through the rules the
 * settings are saved with, and are never stored. The cases are the published ones, as
 * the gallery gives them to every visitor.
 *
 * @package MEDBEAFGALLERY
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The settings a preview can try out.
 *
 * @return string[]
 */
function medbeafgallery_settings_preview_fields() {
    return array('gallery_primary_color', 'category_display_mode', 'rollup_subcategory_counts', 'card_style', 'photo_backdrop');
}

/**
 * Address of the preview, without the values. Reached the way the admin screen is: with
 * another host, or without https, the frame would have no login.
 *
 * @return string
 */
function medbeafgallery_settings_preview_url() {
    $same = wp_parse_url(home_url(), PHP_URL_HOST) === wp_parse_url(admin_url(), PHP_URL_HOST);

    return add_query_arg(array(
        'medbeafgallery_settings_preview' => '1',
        '_wpnonce'                        => wp_create_nonce('medbeafgallery_settings_preview'),
    ), set_url_scheme($same ? home_url('/') : site_url('/')));
}

/**
 * Answer a request for the preview.
 */
function medbeafgallery_settings_preview_render() {
    if (!isset($_GET['medbeafgallery_settings_preview']) || !medbeafgallery_gallery_screen_in_use()) {
        return;
    }

    medbeafgallery_preview_headers();
    $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, 'medbeafgallery_settings_preview')) {
        wp_die(esc_html__('This preview can no longer be shown. Save your work and reload the page.', 'medical-before-after-gallery'), '', array('response' => 403));
    }

    $input = array();
    foreach (medbeafgallery_settings_preview_fields() as $field) {
        if (isset($_GET[$field]) && is_string($_GET[$field])) {
            $input[$field] = wp_unslash($_GET[$field]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by medbeafgallery_apply_design_settings(), as when saving.
        }
    }
    $saved = get_option('medbeafgallery_settings', array());
    $draft = medbeafgallery_apply_design_settings(is_array($saved) ? $saved : array(), $input);

    // For this one page: the gallery reads the values being tried out, and nothing can store them.
    add_filter('pre_option_medbeafgallery_settings', function () use ($draft) {
        return $draft;
    });
    add_filter('pre_update_option_medbeafgallery_settings', function ($value, $old) {
        return $old;
    }, 9999, 2);
    // The colour file on the server has the saved colour.
    add_filter('pre_option_medbeafgallery_dynamic_css_url', '__return_empty_string');

    medbeafgallery_settings_preview_document(isset($_GET['medbeafgallery_open_case']));
    exit;
}
add_action('template_redirect', 'medbeafgallery_settings_preview_render', -10);

/**
 * Drawn sample cases, for a website that has no published case yet.
 *
 * @return array cases, categories (both as the REST routes give them) and nav (the category bar's items).
 */
function medbeafgallery_settings_preview_samples() {
    $base  = MEDBEAFGALLERY_URL . 'admin/images/samples/';
    $names = array(
        'face'  => __('Face', 'medical-before-after-gallery'),
        'smile' => __('Smile', 'medical-before-after-gallery'),
        'body'  => __('Body', 'medical-before-after-gallery'),
    );
    $cases = array();
    $defs  = array(
        array('face', __('Example: calmer skin', 'medical-before-after-gallery')),
        array('smile', __('Example: a brighter smile', 'medical-before-after-gallery')),
        array('body', __('Example: body contouring', 'medical-before-after-gallery')),
        array('smile', __('Example: veneers', 'medical-before-after-gallery')),
        array('face', __('Example: skin renewal', 'medical-before-after-gallery')),
        array('body', __('Example: a firmer waist', 'medical-before-after-gallery')),
    );
    foreach ($defs as $i => $def) {
        $before  = $base . $def[0] . '-before.svg';
        $after   = $base . $def[0] . '-after.svg';
        $cases[] = array(
            'id'            => -1 - $i,
            'title'         => $def[1],
            'categories'    => array(array('id' => 0, 'slug' => 'example-' . $def[0], 'name' => $names[$def[0]])),
            'category'      => 'example-' . $def[0],
            'categoryName'  => $names[$def[0]],
            'categoryNames' => array($names[$def[0]]),
            'beforeImg'     => $before,
            'afterImg'      => $after,
            'beforeThumb'   => $before,
            'afterThumb'    => $after,
            'beforeAlt'     => __('Before', 'medical-before-after-gallery'),
            'afterAlt'      => __('After', 'medical-before-after-gallery'),
            'imagePairs'    => array(),
            'description'   => '',
            'content'       => '',
        );
    }
    $nav        = array(array('term_id' => 'all', 'name' => __('All', 'medical-before-after-gallery'), 'slug' => 'all', 'count' => count($cases), 'image_url' => ''));
    $categories = array();
    foreach ($names as $key => $name) {
        $image        = $base . $key . '-after.svg';
        $nav[]        = array('term_id' => 0, 'name' => $name, 'slug' => 'example-' . $key, 'count' => 2, 'image_url' => $image);
        $categories[] = array('id' => 'example-' . $key, 'name' => $name, 'slug' => 'example-' . $key, 'description' => '', 'count' => 2, 'imageUrl' => $image, 'parent' => 0, 'parent_slug' => '');
    }

    return array('cases' => $cases, 'categories' => $categories, 'nav' => $nav);
}

/**
 * Print the preview page.
 *
 * @param bool $open Open the first case, to show its window.
 */
function medbeafgallery_settings_preview_document($open) {
    medbeafgallery_preview_empty_page();

    $counts  = wp_count_posts('medbeafgallery_case');
    $samples = empty($counts->publish) ? medbeafgallery_settings_preview_samples() : null;
    if ($samples) {
        add_filter('medbeafgallery_category_nav_items', function () use ($samples) {
            return $samples['nav'];
        }, 9999);
    }

    show_admin_bar(false);
    status_header(200);
    // Drawn before the head, so the gallery's styles are printed in the head.
    $html = do_shortcode('[medbeafgallery]');
    add_action('wp_print_scripts', 'medbeafgallery_embed_preview_trim_scripts', 9999);
    add_action('wp_footer', 'medbeafgallery_embed_preview_trim_scripts', 19);
    ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<base target="_blank">
<?php wp_head(); ?>
<style>
html { margin-top: 0 !important; }
body.medbeafgallery-settings-preview { box-sizing: border-box; min-height: 100vh; margin: 0; padding: 24px clamp(12px, 3vw, 32px); }
.medbeafgallery-gs-preview { max-width: 1200px; margin: 0 auto; }
</style>
</head>
<body <?php body_class('medbeafgallery-settings-preview'); ?>>
<main class="medbeafgallery-gs-preview" data-samples="<?php echo $samples ? '1' : '0'; ?>"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output. ?></main>
<script>
(function () {
    var open = <?php echo $open ? 'true' : 'false'; ?>, samples = <?php echo wp_json_encode($samples ? array('cases' => $samples['cases'], 'categories' => $samples['categories']) : null, JSON_HEX_TAG | JSON_HEX_AMP); ?>, over = false, ask = window.fetch;
    function tell(word) {
        if (window.parent !== window) { window.parent.postMessage({ medbeafgallerySettingsPreview: word }, window.location.origin); }
    }
    function ready() {
        if (over) { return; }
        over = true;
        /* global galleryConfig, openModal */
        if (open && typeof openModal === 'function' && typeof galleryConfig !== 'undefined' && galleryConfig.filteredItems.length) { openModal(galleryConfig.filteredItems[0].id); }
        window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { tell('ready'); }); });
    }
    if (samples && ask) {
        // No published case: the gallery's two requests are answered with the drawn ones.
        window.fetch = function (address) {
            var route = /medical-before-after-gallery\/v1\/(categories|gallery-data)$/.exec(String(address)), answer;
            if (!route) { return ask.apply(window, arguments); }
            answer = route[1] === 'categories' ? samples.categories : { cases: samples.cases, total: samples.cases.length, total_pages: 1 };
            return Promise.resolve(new Response(JSON.stringify(answer), { headers: { 'Content-Type': 'application/json' } }));
        };
    }
    document.addEventListener('medbeafgallery:dataReady', ready);
    window.addEventListener('load', function () { window.setTimeout(ready, 8000); }); // Where the cases cannot be fetched, the page is shown as it is.
    tell('here');
})();
</script>
<?php wp_footer(); ?>
</body>
</html>
    <?php
}
