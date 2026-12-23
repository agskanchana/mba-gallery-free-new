<?php
/**
 * What the gallery block and the Elementor widget share.
 *
 * The [medbeafgallery] shortcode stays the only thing that draws a gallery. The
 * block (includes/blocks.php) and the widget (includes/elementor.php) keep the
 * choices made for one page and hand them to the shortcode each time the page is
 * shown, so a page never holds an old copy of a gallery.
 *
 * A choice nobody made is not stored: it follows the gallery settings, also when
 * those change later. The names and values below are stored in people's pages:
 * add new ones, never rename or remove one (bin/embed-names.json, checked by
 * bin/check-release.sh).
 *
 * @package Medical_Before_After_Gallery
 * @since 1.6.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The shortcode options that belong to this plugin. Everything else a gallery
 * can carry comes from an add-on and is stored apart from these.
 *
 * @return string[]
 */
function medbeafgallery_gallery_embed_core_names() {
    return array('default_category', 'items_per_page', 'show_filters', 'card_style', 'category_style');
}

/**
 * Options of the Pro add-on that a page may hold. Without the add-on they are
 * neither shown nor used, only kept, so nothing is lost while it is switched off.
 *
 * @return string[]
 */
function medbeafgallery_gallery_embed_reserved_names() {
    return array('structure', 'layout', 'columns', 'card_frame', 'compare', 'preset', 'motion');
}

/**
 * Headings the options are grouped under in the block and widget settings.
 *
 * @return array key => label
 */
function medbeafgallery_gallery_embed_sections() {
    return array(
        'find'  => __('Finding cases', 'medical-before-after-gallery'),
        'cases' => __('Cases', 'medical-before-after-gallery'),
        'style' => __('Style', 'medical-before-after-gallery'),
    );
}

/**
 * The text of a choice nobody made.
 *
 * @param string $value What the gallery settings say now.
 * @return string
 */
function medbeafgallery_embed_same_as($value) {
    // "Carousel — image cards in one row" reads "Carousel" here.
    $parts = explode(' — ', (string) $value);
    // The value first: the end of a long line is cut off in the settings.
    /* translators: %s: the value from the gallery settings, e.g. "Side by side" */
    return sprintf(__('%s (as in the gallery settings)', 'medical-before-after-gallery'), $parts[0]);
}

/**
 * Categories to choose from, subcategories indented under their parent.
 *
 * @return array slug => label
 */
function medbeafgallery_embed_category_choices() {
    $by_parent = array();
    $known     = array();
    foreach (medbeafgallery_get_visible_category_terms() as $term) {
        if ('all' === $term->slug) {
            continue;
        }
        $known[(int) $term->term_id] = true;
        $by_parent[(int) $term->parent][] = $term;
    }

    $choices = array();
    $add = function ($terms, $depth) use (&$add, &$choices, $by_parent) {
        foreach ($terms as $term) {
            if (isset($choices[$term->slug])) {
                continue;
            }
            $choices[$term->slug] = str_repeat('– ', $depth) . wp_specialchars_decode($term->name, ENT_QUOTES);
            if (!empty($by_parent[(int) $term->term_id])) {
                $add($by_parent[(int) $term->term_id], $depth + 1);
            }
        }
    };
    foreach ($by_parent as $parent => $terms) {
        if (0 === $parent || !isset($known[$parent])) {
            $add($terms, 0);
        }
    }

    return $choices;
}

/**
 * Every option of one gallery that the block and the widget offer.
 *
 * Each option is an array:
 *   label    Name of the setting.
 *   section  Key of medbeafgallery_gallery_embed_sections().
 *   type     'select' or 'number'.
 *   choices  value => label ('select' only). Leave out "not set".
 *   unset    Text of "not set": what the gallery then does.
 *   unset_when  Optional: other option => (its value => text to show instead of 'unset').
 *   only_when  Optional: show the setting only while another option has a value:
 *            array('autoplay' => 'true'), or, with "!" after the name, has not.
 *   help     Optional line under the setting.
 *   min, max Optional ('number' only).
 *
 * The key is the shortcode option's name.
 *
 * @return array name => option
 */
function medbeafgallery_gallery_embed_options() {
    $settings = medbeafgallery_get_settings();
    $modes    = medbeafgallery_category_display_modes();
    $mode     = medbeafgallery_get_category_display_mode();
    $cards    = array(
        'split'   => __('Side by side — before and after halves', 'medical-before-after-gallery'),
        'reveal'  => __('Hover reveal — the before photo wipes to the after photo', 'medical-before-after-gallery'),
        'refined' => __('Refined — portrait photos without boxes, wiping to the result', 'medical-before-after-gallery'),
    );
    $card = isset($settings['card_style'], $cards[$settings['card_style']]) ? $settings['card_style'] : 'split';

    $options = array(
        'default_category' => array(
            'label'   => __('Category to start with', 'medical-before-after-gallery'),
            'section' => 'find',
            'type'    => 'select',
            'choices' => medbeafgallery_embed_category_choices(),
            'unset'   => __('All categories', 'medical-before-after-gallery'),
        ),
        'show_filters' => array(
            'label'   => __('Category bar', 'medical-before-after-gallery'),
            'section' => 'find',
            'type'    => 'select',
            'choices' => array('false' => __('Hidden', 'medical-before-after-gallery')),
            'unset'   => __('Shown', 'medical-before-after-gallery'),
        ),
        'category_style' => array(
            'label'   => __('Category bar style', 'medical-before-after-gallery'),
            'section' => 'find',
            'type'    => 'select',
            'choices' => $modes,
            'unset'   => medbeafgallery_embed_same_as(isset($modes[$mode]) ? $modes[$mode] : $modes['carousel']),
        ),
        'items_per_page' => array(
            'label'   => __('Cases to show at first', 'medical-before-after-gallery'),
            'section' => 'cases',
            'type'    => 'number',
            'unset'   => '6',
            'min'     => 1,
            'max'     => 100,
            'help'    => __('Visitors load more with a button. Empty = 6.', 'medical-before-after-gallery'),
        ),
        'card_style' => array(
            'label'   => __('How photos compare', 'medical-before-after-gallery'),
            'section' => 'cases',
            'type'    => 'select',
            'choices' => $cards,
            'unset'   => medbeafgallery_embed_same_as($cards[$card]),
        ),
    );

    /**
     * Filters the options that the gallery block and the Elementor gallery widget
     * offer. An add-on that understands more shortcode options (through
     * `shortcode_atts_medbeafgallery`) adds them here and gets a setting for each
     * in both places. Names are stored in pages: never rename or remove one.
     *
     * @since 1.6.0
     * @param array $options name => option, see medbeafgallery_gallery_embed_options().
     */
    $filtered = apply_filters('medbeafgallery_gallery_embed_options', $options);
    $filtered = is_array($filtered) ? $filtered : $options;

    return medbeafgallery_embed_normalise_options($filtered, array_keys(medbeafgallery_gallery_embed_sections()));
}

/**
 * Bring options from any source into one shape and drop what cannot be used.
 *
 * @param array    $options  name => option.
 * @param string[] $sections Known section keys; the first one takes strays.
 * @return array
 */
function medbeafgallery_embed_normalise_options($options, $sections) {
    $clean = array();
    foreach ((array) $options as $name => $option) {
        if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{0,40}$/', $name) || 'addon_options' === $name || !is_array($option) || empty($option['label'])) {
            continue;
        }
        $option = array_merge(array(
            'section'    => '',
            'type'       => 'select',
            'choices'    => array(),
            'unset'      => '',
            'unset_when' => array(),
            'only_when'  => array(),
            'help'       => '',
            'min'        => 1,
            'max'        => 100,
        ), $option);
        $option['type']    = 'number' === $option['type'] ? 'number' : 'select';
        $option['section'] = in_array($option['section'], $sections, true) ? $option['section'] : (string) reset($sections);
        $option['choices'] = is_array($option['choices']) ? $option['choices'] : array();
        $clean[$name]      = $option;
    }
    return $clean;
}

/**
 * Options as a plain list for the editor's scripts (JSON objects would lose the
 * order of number-like values such as "1", "2", "auto").
 *
 * @param array $options name => option.
 * @return array
 */
function medbeafgallery_embed_options_for_script($options) {
    $list = array();
    foreach ($options as $name => $option) {
        $choices = array();
        foreach ($option['choices'] as $value => $label) {
            $choices[] = array('value' => (string) $value, 'label' => (string) $label);
        }
        $list[] = array(
            'name'      => $name,
            'label'     => (string) $option['label'],
            'section'   => $option['section'],
            'type'      => $option['type'],
            'choices'   => $choices,
            'unset'     => (string) $option['unset'],
            'unsetWhen' => $option['unset_when'] ? $option['unset_when'] : new stdClass(),
            'onlyWhen'  => $option['only_when'] ? $option['only_when'] : new stdClass(),
            'help'      => (string) $option['help'],
            'min'       => (int) $option['min'],
            'max'       => (int) $option['max'],
        );
    }
    return $list;
}

/**
 * Only plain names and short plain values may reach a shortcode.
 *
 * @param array $atts name => value.
 * @return array
 */
function medbeafgallery_embed_clean_atts($atts) {
    $clean = array();
    foreach (is_array($atts) ? $atts : array() as $name => $value) {
        if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{0,40}$/', $name) || !is_scalar($value)) {
            continue;
        }
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        // Not sanitize_text_field(): it would break the slugs of categories named
        // in other alphabets (%d0%bd…). Nothing that could end the shortcode stays.
        $value = trim(preg_replace('/[\x00-\x1f\x7f\[\]"\\\\<>]/', '', wp_strip_all_tags((string) $value)));
        if ('' === $value || strlen($value) > 400) {
            continue;
        }
        $clean[$name] = $value;
    }
    return array_slice($clean, 0, 40, true);
}

/**
 * A shortcode as text, with only the options that were chosen.
 *
 * @param string $tag  Shortcode tag.
 * @param array  $atts name => value.
 * @return string
 */
function medbeafgallery_embed_shortcode($tag, $atts = array()) {
    $text = '[' . $tag;
    foreach (medbeafgallery_embed_clean_atts($atts) as $name => $value) {
        $text .= ' ' . $name . '="' . $value . '"';
    }
    return $text . ']';
}

/**
 * One gallery's shortcode options from what a block or widget stored.
 *
 * @param array $stored Own options by name; an add-on's under 'addon_options'.
 * @return array name => value
 */
function medbeafgallery_gallery_embed_atts($stored) {
    $stored = is_array($stored) ? $stored : array();
    $core   = array_flip(medbeafgallery_gallery_embed_core_names());
    $addon  = isset($stored['addon_options']) && is_array($stored['addon_options']) ? $stored['addon_options'] : array();

    return medbeafgallery_embed_clean_atts(array_merge(array_diff_key($addon, $core), array_intersect_key($stored, $core)));
}

/**
 * Whether a post shows the gallery: as a shortcode, a block or an Elementor widget.
 *
 * @param int|WP_Post|null $post Post; the current one by default.
 * @return bool
 */
function medbeafgallery_post_has_gallery($post = null) {
    $post = get_post($post);
    if (!$post) {
        return false;
    }
    $content = (string) $post->post_content;
    if (has_shortcode($content, 'medbeafgallery') || false !== strpos($content, '<!-- wp:medbeafgallery/gallery ')) {
        return true;
    }
    $elementor = get_post_meta($post->ID, '_elementor_data', true);

    return is_string($elementor) && 1 === preg_match('/"widgetType"\s*:\s*"medbeafgallery_gallery"/', $elementor);
}

/*
 * =========================================================================
 * The picture in the editor
 * =========================================================================
 *
 * The gallery is drawn by scripts that expect a page of their own, so the block
 * editor and Elementor show it in a small frame: a private page with nothing but
 * this gallery, drawn by the same shortcode visitors get. Every change of a
 * setting loads that page again.
 */

/**
 * What can be previewed. Add-ons add their own shortcodes.
 *
 * @return array kind => shortcode tag
 */
function medbeafgallery_embed_preview_kinds() {
    $kinds = apply_filters('medbeafgallery_embed_preview_kinds', array('gallery' => 'medbeafgallery'));

    return is_array($kinds) ? $kinds : array();
}

/**
 * Address of the preview page, without what to preview. Only works for the
 * person who is logged in now.
 *
 * @return string
 */
function medbeafgallery_embed_preview_base_url() {
    return add_query_arg('_wpnonce', wp_create_nonce('medbeafgallery_embed_preview'), home_url('/'));
}

/**
 * The preview frame as HTML (Elementor; the block editor builds its own).
 *
 * @param string $kind  Key of medbeafgallery_embed_preview_kinds().
 * @param array  $atts  Shortcode options.
 * @param string $title Name of the frame for screen readers.
 * @return string
 */
function medbeafgallery_embed_preview_frame($kind, $atts, $title) {
    $url = add_query_arg(array(
        'medbeafgallery_embed_preview' => $kind,
        'atts'                         => rawurlencode(wp_json_encode((object) medbeafgallery_embed_clean_atts($atts))),
    ), medbeafgallery_embed_preview_base_url());

    return sprintf(
        '<iframe class="medbeafgallery-embed-frame" src="%s" title="%s" tabindex="-1" style="display:block;width:100%%;height:420px;border:0;background:#f0f0f1;pointer-events:none;"></iframe>',
        esc_url($url),
        esc_attr($title)
    );
}

/**
 * Answer a request for the preview page.
 */
function medbeafgallery_embed_preview_render() {
    if (!isset($_GET['medbeafgallery_embed_preview']) || !is_string($_GET['medbeafgallery_embed_preview'])) {
        return;
    }

    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true);
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
    header('X-Frame-Options: SAMEORIGIN', true);
    header('Referrer-Policy: same-origin', true);
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }

    $kind  = sanitize_key(wp_unslash($_GET['medbeafgallery_embed_preview']));
    $kinds = medbeafgallery_embed_preview_kinds();
    $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    if (!current_user_can('edit_posts') || !wp_verify_nonce($nonce, 'medbeafgallery_embed_preview') || !isset($kinds[$kind])) {
        wp_die(esc_html__('This preview can no longer be shown. Save your work and reload the page.', 'medical-before-after-gallery'), '', array('response' => 403));
    }

    $json = isset($_GET['atts']) && is_string($_GET['atts']) ? wp_unslash($_GET['atts']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every value is cleaned below.
    $atts = strlen($json) <= 8000 ? json_decode($json, true, 4) : null;
    medbeafgallery_embed_preview_document($kind, (string) $kinds[$kind], medbeafgallery_embed_clean_atts($atts));
    exit;
}
add_action('template_redirect', 'medbeafgallery_embed_preview_render', -10);

/**
 * Print the preview page.
 *
 * @param string $kind Preview kind.
 * @param string $tag  Shortcode tag.
 * @param array  $atts Cleaned shortcode options.
 */
function medbeafgallery_embed_preview_document($kind, $tag, $atts) {
    global $wp_query;
    // The address is the home page's, but this is not that page: what is loaded for
    // the home page's own content does not belong here.
    $GLOBALS['post'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a page of its own; exits after printing.
    if ($wp_query instanceof WP_Query) {
        $wp_query->init();
        $wp_query->posts      = array();
        $wp_query->post       = null;
        $wp_query->post_count = 0;
    }

    /**
     * Before a preview is drawn: the place for an add-on to switch off what only
     * visitors should meet, such as a notice in front of the photos.
     *
     * @since 1.6.0
     * @param string $kind Preview kind.
     * @param array  $atts Cleaned shortcode options.
     */
    do_action('medbeafgallery_embed_preview', $kind, $atts);

    $message = '';
    $counts  = wp_count_posts('medbeafgallery_case');
    if (empty($counts->publish)) {
        $message = __('No published cases yet. They appear here once you publish the first one.', 'medical-before-after-gallery');
    }
    /**
     * Text to show instead of the preview, for example for a case that is still
     * a draft. Empty: draw the shortcode.
     *
     * @since 1.6.0
     * @param string $message Plain text.
     * @param string $kind    Preview kind.
     * @param array  $atts    Cleaned shortcode options.
     */
    $message = (string) apply_filters('medbeafgallery_embed_preview_message', $message, $kind, $atts);

    show_admin_bar(false);
    status_header(200);
    // Drawn before the head, so the gallery's styles are printed in the head.
    $html = '' === $message
        ? do_shortcode(medbeafgallery_embed_shortcode($tag, $atts))
        : '<p class="medbeafgallery-embed-message">' . esc_html($message) . '</p>';
    add_action('wp_print_scripts', 'medbeafgallery_embed_preview_trim_scripts', 9999);
    add_action('wp_footer', 'medbeafgallery_embed_preview_trim_scripts', 19);
    // A long gallery is cut off in the editor; one case or a carousel is shown whole.
    $tallest = 'gallery' === $kind ? 760 : 1600;
    ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
<style>
html, body { background: transparent !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; overflow: hidden !important; }
.medbeafgallery-embed-box { display: flow-root; padding: 1px; }
#medbeafgallery-embed-content { display: flow-root; }
.medbeafgallery-embed-box.is-cut { height: <?php echo (int) $tallest; ?>px; overflow: hidden; -webkit-mask-image: linear-gradient(#000 78%, transparent); mask-image: linear-gradient(#000 78%, transparent); }
.medbeafgallery-embed-message { margin: 0; padding: 20px 24px; border: 1px dashed #c3c4c7; border-radius: 4px; background: #fff; color: #1d2327; font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
</style>
</head>
<body <?php body_class('medbeafgallery-embed-preview'); ?>>
<div class="medbeafgallery-embed-box" id="medbeafgallery-embed-box"><div id="medbeafgallery-embed-content"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output, or a message escaped above. ?></div></div>
<?php wp_footer(); ?>
<script>
(function () {
    var frame = null, box = document.getElementById('medbeafgallery-embed-box'), content = document.getElementById('medbeafgallery-embed-content');
    var tallest = <?php echo (int) $tallest; ?>, last = 0;
    if (window.parent === window || !box || !content) { return; }
    // The editor may keep this page apart (WordPress 7.1 and Elementor 4.4 do, in
    // Chrome): it gets the height as a message. Where it does not, the frame is set
    // from here as well.
    try { frame = window.frameElement; } catch (e) { frame = null; }
    function fit() {
        var height = Math.ceil(content.getBoundingClientRect().height) + 2;
        box.classList.toggle('is-cut', height > tallest);
        height = Math.max(48, Math.min(tallest, height));
        if (Math.abs(height - last) <= 1) { return; }
        last = height;
        if (frame) { frame.style.height = height + 'px'; frame.style.background = 'none'; }
        window.parent.postMessage({ medbeafgalleryPreviewHeight: height }, window.location.origin);
    }
    fit();
    window.addEventListener('load', fit);
    if (window.ResizeObserver) { new ResizeObserver(fit).observe(content); } else { window.setInterval(fit, 500); }
})();
</script>
</body>
</html>
    <?php
}

/**
 * Keep the preview to WordPress, the theme and the gallery: other plugins'
 * scripts (visitor counters, chat windows, cookie bars) have no business in the
 * editor.
 */
function medbeafgallery_embed_preview_trim_scripts() {
    $keep = (array) apply_filters('medbeafgallery_embed_preview_script_urls', array(
        MEDBEAFGALLERY_URL,
        includes_url(),
        get_template_directory_uri(),
        get_stylesheet_directory_uri(),
    ));
    $scripts = wp_scripts();
    foreach ($scripts->queue as $handle) {
        $src = isset($scripts->registered[$handle]) ? $scripts->registered[$handle]->src : '';
        if (!is_string($src) || '' === $src || ('/' === $src[0] && '/' !== substr($src, 1, 1))) {
            continue; // A group of other scripts, or one of WordPress's own.
        }
        foreach ($keep as $url) {
            if (0 === strpos($src, (string) $url)) {
                continue 2;
            }
        }
        wp_dequeue_script($handle);
    }
}
