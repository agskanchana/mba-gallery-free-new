<?php
/**
 * The names and values the gallery block, the Elementor widget and the shortcode
 * keep in people's pages, compared with bin/embed-names.json.
 *
 *   php bin/check-embed-names.php            fails when one is gone, or a new one is not listed
 *   php bin/check-embed-names.php --update   adds new ones to the list; never takes one out
 *
 * A page made years ago still holds these names. A renamed or removed one would
 * silently change that page, so it fails the release (bin/check-release.sh). Also
 * listed: what the Pro add-on calls here, because Pro may be older or newer.
 *
 * Needs no WordPress: it loads the plugin's own files with stand-ins for the few
 * WordPress functions they call.
 */
if (PHP_SAPI !== 'cli') { exit; }
error_reporting(E_ALL);
set_error_handler(function ($no, $text, $file, $line) { throw new ErrorException($text, 0, $no, $file, $line); });

$root = dirname(__DIR__);
define('ABSPATH', $root . '/');
define('MEDBEAFGALLERY_PATH', $root . '/');
define('MEDBEAFGALLERY_URL', 'https://example.test/');
define('MEDBEAFGALLERY_VERSION', '0');

// ── Stand-ins for WordPress ──
function __($text) { return $text; }
function _x($text) { return $text; }
function esc_html__($text) { return $text; }
function esc_html($text) { return $text; }
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function register_deactivation_hook() {}
function apply_filters($hook, $value) { return $value; }
function do_action() {}
function get_option($name, $default = false) { return $default; }
function get_terms() { return array(); }
function is_wp_error() { return false; }
function current_user_can() { return false; }
function wp_parse_args($args, $defaults) { return array_merge($defaults, (array) $args); }
function wp_strip_all_tags($text) { return strip_tags($text); }
function wp_specialchars_decode($text) { return $text; }
function sanitize_key($text) { return strtolower((string) $text); }
/** The first thing a shortcode does is ask for its options: that list is all we want. */
class Embed_Names_Found extends Exception { public $names; }
function shortcode_atts($defaults) { $found = new Embed_Names_Found(); $found->names = array_keys($defaults); throw $found; }

foreach (array('utilities', 'shortcodes', 'embeds', 'blocks', 'elementor') as $file) {
    require $root . "/includes/$file.php";
}
require $root . '/tests/embeds/elementor-stub.php';
require $root . '/includes/elementor/class-gallery-widget.php';
require $root . '/includes/elementor/class-addon-standins.php';

// ── What this version has ──
$now  = array();
$list = function ($what, $names) use (&$now) {
    $names = array_values(array_unique(array_map('strval', $names)));
    sort($names, SORT_STRING);
    $now[$what] = $names;
};
$block = json_decode(file_get_contents($root . '/includes/blocks/gallery/block.json'), true);
$list('blocks', array($block['name']));
$list('block group', array($block['category']));
$list($block['name'] . ' attributes', array_keys($block['attributes']));
$list($block['name'] . ' add-on options', medbeafgallery_gallery_embed_reserved_names());
try {
    medbeafgallery_shortcode(array());
} catch (Embed_Names_Found $found) {
    $list('[medbeafgallery] options', $found->names);
}
foreach (medbeafgallery_gallery_embed_options() as $name => $option) {
    if ('select' === $option['type'] && 'default_category' !== $name) {
        $list("values of $name", array_keys($option['choices']));
    }
}
// Only shortcodes hold these two: the block and the widget leave the look to the gallery.
$list('values of category_style', array_keys(medbeafgallery_category_display_modes()));
preg_match('/in_array\(\$atts\[\'card_style\'\], array\(([^)]+)\)/', file_get_contents($root . '/includes/shortcodes.php'), $cards);
$list('values of card_style', isset($cards[1]) ? array_map(function ($card) { return trim($card, " '"); }, explode(',', $cards[1])) : array());
$widgets = array(new MedBeAfGallery_Elementor_Gallery(), new MedBeAfGallery_Elementor_Addon_Carousel(), new MedBeAfGallery_Elementor_Addon_Case());
$list('Elementor widgets', array_map(function ($widget) { return $widget->get_name(); }, $widgets));
foreach ($widgets as $widget) {
    // A line of text among the settings stores nothing.
    $list($widget->get_name() . ' settings', array_keys(array_filter($widget->get_controls(), function ($control) { return 'raw_html' !== $control['type']; })));
}
foreach (medbeafgallery_elementor_addon_widgets() as $name => $widget) {
    $list("$name as a shortcode", array_merge(array($widget['tag']), array_map(function ($setting, $option) { return "$setting = $option"; }, array_keys($widget['settings']), $widget['settings'])));
}
$source = '';
foreach (array('embeds', 'blocks', 'elementor') as $file) {
    $source .= file_get_contents($root . "/includes/$file.php");
}
preg_match_all('/^function (medbeafgallery_\w+)/m', $source, $functions);
$list('functions the Pro add-on may call', array_values(array_filter($functions[1], function ($name) {
    return in_array($name, array('medbeafgallery_post_has_gallery', 'medbeafgallery_gallery_embed_options', 'medbeafgallery_gallery_embed_edit_links', 'medbeafgallery_embed_same_as', 'medbeafgallery_embed_category_choices', 'medbeafgallery_embed_normalise_options', 'medbeafgallery_embed_options_for_script', 'medbeafgallery_embed_clean_atts', 'medbeafgallery_embed_shortcode', 'medbeafgallery_embed_preview_frame', 'medbeafgallery_embed_preview_base_url', 'medbeafgallery_elementor_control', 'medbeafgallery_elementor_is_editing'), true);
})));
preg_match_all('/(?:apply_filters|do_action)\(\'(medbeafgallery_\w+)\'/', $source, $hooks);
$list('hooks', $hooks[1]);
preg_match_all('/^\s*shared\.(\w+) = /m', file_get_contents($root . '/assets/js/blocks-editor.js'), $members);
$list('window.medbeafgalleryBlocks', $members[1]);

// ── Compare ──
$file   = __DIR__ . '/embed-names.json';
$listed = is_file($file) ? json_decode(file_get_contents($file), true) : array();
$gone   = array();
$new    = array();
foreach ($listed as $what => $names) {
    foreach (array_diff($names, isset($now[$what]) ? $now[$what] : array()) as $name) { $gone[] = "$what: $name"; }
}
foreach ($now as $what => $names) {
    foreach (array_diff($names, isset($listed[$what]) ? $listed[$what] : array()) as $name) { $new[] = "$what: $name"; }
}
if ($gone) {
    fwrite(STDERR, "Gone, but still stored in people's pages (bring them back, or keep understanding them under the old name):\n  " . implode("\n  ", $gone) . "\n");
    exit(1);
}
if ($new && in_array('--update', $argv, true)) {
    foreach ($now as $what => $names) {
        $all = array_values(array_unique(array_merge(isset($listed[$what]) ? $listed[$what] : array(), $names)));
        sort($all, SORT_STRING);
        $listed[$what] = $all;
    }
    file_put_contents($file, json_encode($listed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    echo 'Added to ' . basename($file) . ":\n  " . implode("\n  ", $new) . "\n";
    exit(0);
}
if ($new) {
    fwrite(STDERR, "New and not in bin/embed-names.json yet (they stay for good; run php bin/check-embed-names.php --update):\n  " . implode("\n  ", $new) . "\n");
    exit(1);
}
echo array_sum(array_map('count', $now)) . " names and values stored in pages: all still there.\n";
