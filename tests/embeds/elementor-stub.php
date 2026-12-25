<?php
/**
 * A small stand-in for Elementor, for tests on machines without it. It has only the
 * documented parts the widgets use, with Elementor's method signatures, and saves a
 * page the strict way: unknown widgets and unknown settings are dropped.
 *
 * It proves our side of the contract, not Elementor's behaviour: test with the real
 * plugin before a release.
 */
// phpcs:ignoreFile
namespace Elementor;

if ( ! defined( 'ELEMENTOR_VERSION' ) ) { define( 'ELEMENTOR_VERSION', getenv( 'MBA_ELEMENTOR_STUB' ) ?: '3.35.0' ); }

class Controls_Manager {
    const TAB_CONTENT = 'content';
    const TEXT = 'text';
    const NUMBER = 'number';
    const SELECT = 'select';
    const SELECT2 = 'select2';
    const SWITCHER = 'switcher';
    const HIDDEN = 'hidden';
    const RAW_HTML = 'raw_html';
}

abstract class Widget_Base {
    private $data;
    private $controls = null;
    private $section = null;

    public function __construct( array $data = array(), ?array $args = null ) { $this->data = $data; }

    abstract public function get_name();
    public function get_title() { return ''; }
    public function get_icon() { return 'eicon-apps'; }
    public function get_categories() { return array( 'general' ); }
    public function get_keywords() { return array(); }
    public function show_in_panel() { return true; }
    protected function is_dynamic_content(): bool { return true; }
    protected function register_controls() {}
    protected function render() {}
    public function render_plain_content() { $this->render(); }

    public function start_controls_section( $id, array $args = array() ) {
        if ( null !== $this->section ) { throw new \Exception( "Section $id opened inside {$this->section}" ); }
        if ( empty( $args['label'] ) ) { throw new \Exception( "Section $id has no label" ); }
        $this->section = $id;
    }
    public function end_controls_section() { $this->section = null; }
    public function add_control( $id, array $args, $options = array() ) {
        if ( null === $this->section ) { throw new \Exception( "Control $id is outside a section" ); }
        if ( isset( $this->controls[ $id ] ) ) { throw new \Exception( "Control $id exists already" ); }
        $this->controls[ $id ] = $args + array( 'type' => Controls_Manager::TEXT, 'default' => '', 'section' => $this->section );
        return true;
    }
    public function get_controls( $id = null ) {
        if ( null === $this->controls ) { $this->controls = array(); $this->register_controls(); }
        return null === $id ? $this->controls : ( $this->controls[ $id ] ?? null );
    }
    public function get_settings_for_display( $key = null ) {
        $settings = $this->data['settings'] ?? array();
        foreach ( $this->get_controls() as $id => $control ) {
            $settings += array( $id => $control['default'] );
        }
        // Settings whose condition is not met count as not set.
        foreach ( $this->get_controls() as $id => $control ) {
            foreach ( $control['condition'] ?? array() as $other => $wanted ) {
                $not = '!' === substr( $other, -1 );
                if ( ( (string) ( $settings[ rtrim( $other, '!' ) ] ?? '' ) === (string) $wanted ) === $not ) { $settings[ $id ] = null; }
            }
        }
        return null === $key ? $settings : ( $settings[ $key ] ?? null );
    }
    public function get_raw_data() {
        return array_merge( $this->data, array( 'settings' => array_intersect_key( $this->data['settings'] ?? array(), $this->get_controls() ) ) );
    }
    public function print_element() { ob_start(); $this->render(); $html = ob_get_clean(); return '' === trim( $html ) ? '' : '<div class="elementor-widget-container">' . $html . '</div>'; }
    public function print_plain() { ob_start(); $this->render_plain_content(); return ob_get_clean(); }
    public function test_is_dynamic() { return $this->is_dynamic_content(); }
}

class Widgets_Manager {
    private $types = array();
    public function register( Widget_Base $widget ) { $this->types[ $widget->get_name() ] = $widget; return true; }
    public function get_widget_types( $name = null ) { return null === $name ? $this->types : ( $this->types[ $name ] ?? null ); }
}

class Elements_Manager {
    public $categories = array();
    public function add_category( $name, $properties ) { $this->categories[ $name ] = $properties; }
}

class Editor {
    public $editing = false;
    public function is_edit_mode( $post_id = null ) { return $this->editing; }
}

class Plugin {
    public static $instance = null;
    public $editor;
    public $widgets_manager;
    public $elements_manager;

    public static function start() {
        self::$instance = new self();
        self::$instance->editor = new Editor();
        self::$instance->widgets_manager = new Widgets_Manager();
        self::$instance->elements_manager = new Elements_Manager();
        do_action( 'elementor/elements/categories_registered', self::$instance->elements_manager );
        do_action( 'elementor/widgets/register', self::$instance->widgets_manager );
        return self::$instance;
    }

    /** Walk a page's data; $each( widget ) returns text. Unknown widgets are skipped, as Elementor does. */
    private static function walk( $elements, $each ) {
        $out = '';
        foreach ( $elements as $element ) {
            if ( 'widget' === ( $element['elType'] ?? '' ) ) {
                $type = self::$instance->widgets_manager->get_widget_types( $element['widgetType'] );
                if ( $type ) { $class = get_class( $type ); $out .= $each( new $class( $element, array() ) ); }
            }
            $out .= self::walk( $element['elements'] ?? array(), $each );
        }
        return $out;
    }
    public static function render_page( $data ) { return self::walk( $data, function ( $w ) { return $w->print_element(); } ); }
    public static function plain_page( $data ) { return trim( self::walk( $data, function ( $w ) { return $w->print_plain() . "\n"; } ) ); }

    /** What the page's data is after opening it in the editor and saving. */
    public static function save_page( $elements ) {
        $saved = array();
        foreach ( $elements as $element ) {
            if ( 'widget' === ( $element['elType'] ?? '' ) ) {
                $type = self::$instance->widgets_manager->get_widget_types( $element['widgetType'] );
                if ( ! $type ) { continue; }
                $class = get_class( $type );
                $element = ( new $class( $element, array() ) )->get_raw_data();
            }
            $element['elements'] = self::save_page( $element['elements'] ?? array() );
            $saved[] = $element;
        }
        return $saved;
    }
}
