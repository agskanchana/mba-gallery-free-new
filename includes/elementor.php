<?php
/**
 * The gallery as an Elementor widget.
 *
 * Nothing here runs without Elementor, and the widget classes are only loaded
 * when Elementor asks for widgets: they extend its classes. Like the block, the
 * widget stores choices only and lets the shortcode draw the gallery each time
 * the page is shown (includes/embeds.php).
 *
 * @package Medical_Before_After_Gallery
 * @since 1.6.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether the Elementor on this site has the parts the widgets need (3.5+).
 *
 * @return bool
 */
function medbeafgallery_elementor_supported() {
    return defined('ELEMENTOR_VERSION')
        && version_compare(ELEMENTOR_VERSION, '3.5.0', '>=')
        && class_exists('\Elementor\Widget_Base')
        && class_exists('\Elementor\Controls_Manager');
}

/**
 * "MBA Gallery" in Elementor's list of widgets.
 *
 * @param object $elements_manager Elementor's elements manager.
 */
function medbeafgallery_elementor_category($elements_manager) {
    if (is_object($elements_manager) && method_exists($elements_manager, 'add_category')) {
        $elements_manager->add_category('mba-gallery', array(
            'title' => __('MBA Gallery', 'medical-before-after-gallery'),
            'icon'  => 'eicon-image-before-after',
        ));
    }
}
add_action('elementor/elements/categories_registered', 'medbeafgallery_elementor_category');

/**
 * Register the gallery widget.
 *
 * @param object $widgets_manager Elementor's widgets manager.
 */
function medbeafgallery_elementor_register($widgets_manager) {
    if (!medbeafgallery_elementor_supported() || !is_object($widgets_manager) || !method_exists($widgets_manager, 'register')) {
        return;
    }
    require_once MEDBEAFGALLERY_PATH . 'includes/elementor/class-gallery-widget.php';
    $widgets_manager->register(new MedBeAfGallery_Elementor_Gallery());
}
add_action('elementor/widgets/register', 'medbeafgallery_elementor_register', 20);

/**
 * The Pro add-on's widgets, for the time it is not running them: Elementor drops
 * widgets it does not know when a page is saved, with everything chosen in them.
 * A stand-in keeps the choices and shows what the shortcode shows without Pro.
 *
 * @return array widget name => what the stand-in needs to know
 */
function medbeafgallery_elementor_addon_widgets() {
    return array(
        'mba_gallery_pro_carousel' => array(
            'class'    => 'MedBeAfGallery_Elementor_Addon_Carousel',
            'title'    => __('Before & After Carousel', 'medical-before-after-gallery'),
            'tag'      => 'mba_category_carousel',
            // Control name => shortcode option.
            'settings' => array(
                'category'        => 'category',
                'limit'           => 'limit',
                'items_per_view'  => 'items_per_view',
                'gap'             => 'gap',
                'show_navigation' => 'show_navigation',
                'show_dots'       => 'show_dots',
                'loop'            => 'loop',
                'autoplay'        => 'autoplay',
                'autoplay_speed'  => 'autoplay_speed',
                'see_all'         => 'see_all',
            ),
        ),
        'mba_gallery_pro_case' => array(
            'class'    => 'MedBeAfGallery_Elementor_Addon_Case',
            'title'    => __('Before & After Case', 'medical-before-after-gallery'),
            'tag'      => 'mba_case',
            'settings' => array(
                'case_id'      => 'id',
                'photos_only'  => 'photos_only',
                'layout'       => 'layout',
                'view'         => 'view',
                'show_title'   => 'show_title',
                'show_details' => 'show_details',
                'show_stages'  => 'show_stages',
                'show_cta'     => 'show_cta',
                'heading'      => 'heading',
            ),
        ),
    );
}

/**
 * Register a stand-in for each add-on widget nobody registered.
 *
 * @param object $widgets_manager Elementor's widgets manager.
 */
function medbeafgallery_elementor_register_standins($widgets_manager) {
    if (!medbeafgallery_elementor_supported() || !is_object($widgets_manager) || !method_exists($widgets_manager, 'register') || !method_exists($widgets_manager, 'get_widget_types')) {
        return;
    }
    foreach (medbeafgallery_elementor_addon_widgets() as $name => $widget) {
        if (!$widgets_manager->get_widget_types($name)) {
            require_once MEDBEAFGALLERY_PATH . 'includes/elementor/class-addon-standins.php';
            $widgets_manager->register(new $widget['class']());
        }
    }
}
add_action('elementor/widgets/register', 'medbeafgallery_elementor_register_standins', 99);

/**
 * Whether Elementor is drawing a widget for its editor.
 *
 * @return bool
 */
function medbeafgallery_elementor_is_editing() {
    $plugin = class_exists('\Elementor\Plugin') ? \Elementor\Plugin::$instance : null;

    return is_object($plugin) && isset($plugin->editor) && is_object($plugin->editor)
        && method_exists($plugin->editor, 'is_edit_mode') && $plugin->editor->is_edit_mode();
}

/**
 * The script that makes each preview as tall as what it shows, in Elementor's
 * editor only.
 */
function medbeafgallery_elementor_preview_script() {
    wp_enqueue_script('medbeafgallery-embed-frame', MEDBEAFGALLERY_URL . 'assets/js/embed-frame.js', array(), MEDBEAFGALLERY_VERSION, true);
}
add_action('elementor/preview/enqueue_scripts', 'medbeafgallery_elementor_preview_script');

/**
 * Elementor lets an author keep a finished copy of any widget ("Cache Settings:
 * Active"). Not of ours: a photo that is withdrawn or covered would stay on the
 * page until that copy runs out.
 *
 * @param array $elements Elementor's elements, about to be drawn for visitors.
 * @return array
 */
function medbeafgallery_elementor_always_fresh($elements) {
    if (!is_array($elements)) {
        return $elements;
    }
    $ours = array_merge(array('medbeafgallery_gallery'), array_keys(medbeafgallery_elementor_addon_widgets()));
    foreach ($elements as $i => $element) {
        if (!is_array($element)) {
            continue;
        }
        if (isset($element['widgetType'], $element['settings']['_element_cache']) && in_array($element['widgetType'], $ours, true)) {
            unset($elements[$i]['settings']['_element_cache']);
        }
        if (!empty($element['elements'])) {
            $elements[$i]['elements'] = medbeafgallery_elementor_always_fresh($element['elements']);
        }
    }
    return $elements;
}
add_filter('elementor/frontend/builder_content_data', 'medbeafgallery_elementor_always_fresh', 99);

/**
 * A name for a list in Elementor's editor. Some of its lists print names as HTML
 * and some escape them (this differs between versions), so a name that people
 * typed goes in without the characters that make a tag.
 *
 * @param string $text Plain text.
 * @return string
 */
function medbeafgallery_elementor_name($text) {
    return str_replace(array('<', '>'), array('‹', '›'), (string) $text);
}

/**
 * One option as the arguments of an Elementor control.
 *
 * @param array $option See medbeafgallery_gallery_embed_options().
 * @return array
 */
function medbeafgallery_elementor_control($option) {
    $control = array(
        'label'       => $option['label'],
        'label_block' => true,
        'default'     => '',
    );
    if (!empty($option['help'])) {
        $control['description'] = $option['help'];
    }
    if (!empty($option['only_when'])) {
        $control['condition'] = $option['only_when'];
    }
    if ('number' === $option['type']) {
        $control['type']        = \Elementor\Controls_Manager::NUMBER;
        $control['min']         = (int) $option['min'];
        $control['max']         = (int) $option['max'];
        $control['placeholder'] = $option['unset'];
    } else {
        $unset   = medbeafgallery_elementor_name($option['unset']);
        $choices = array_map('medbeafgallery_elementor_name', $option['choices']);

        $control['type']    = \Elementor\Controls_Manager::SELECT;
        $control['options'] = array('' => $unset) + $choices;
        if (array_filter(array_keys($choices), 'is_int')) {
            // Browsers list number-like keys first; "not set" has to stay on top.
            $control['groups'] = array(
                ''        => $unset,
                'choices' => array('label' => $option['label'], 'options' => $choices),
            );
        }
    }
    return $control;
}
