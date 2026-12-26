<?php
/**
 * The gallery block and the Elementor gallery widget: registration, output equal to
 * the shortcode's, pages saved by earlier versions, choices kept while the Pro add-on
 * is off, the preview page and who may open it.
 *
 *   php tests/embeds/embeds.php                       (the throwaway compat site, as it is)
 *   MBA_TEST_FREE_ALONE=1 php tests/embeds/embeds.php (without loading the Pro add-on)
 *
 * Creates its own cases and pages and removes them.
 */
$site = getenv( 'MBA_TEST_SITE' ) ?: 'E:/programs/laragon/www/mba-compat';
if ( ! is_file( $site . '/.mba-compat-site' ) ) { fwrite( STDERR, "Not the throwaway site.\n" ); exit( 1 ); }
foreach ( array( 'HTTP_HOST' => 'localhost', 'SERVER_NAME' => 'localhost', 'REQUEST_SCHEME' => 'http', 'SERVER_PORT' => '80', 'REQUEST_URI' => '/mba-compat/', 'REQUEST_METHOD' => 'GET', 'SCRIPT_NAME' => '/mba-compat/index.php', 'REMOTE_ADDR' => '127.0.0.1' ) as $k => $v ) { $_SERVER[ $k ] = $v; }
if ( getenv( 'MBA_TEST_FREE_ALONE' ) ) {
    $GLOBALS['wp_filter'] = array( 'option_active_plugins' => array( 10 => array( array( 'accepted_args' => 1, 'function' => function ( $plugins ) { return array_values( preg_grep( '~^medical-before-after-gallery/~', (array) $plugins ) ); } ) ) ) );
}
define( 'WP_ADMIN', true );
$messages = array();
set_error_handler( function ( $no, $text, $file, $line ) use ( &$messages ) {
    if ( ( error_reporting() & $no ) && preg_match( '~(medical-before-after-gallery|mba-gallery-pro)[/\\\\](?!vendor)~', $file ) ) { $messages[] = "$text in $file:$line"; }
    return false;
} );
require $site . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
add_action( 'deprecated_function_run', function ( $f ) use ( &$messages ) { $messages[] = "deprecated: $f"; } );
add_action( 'doing_it_wrong_run', function ( $f, $m ) use ( &$messages ) { $messages[] = "doing it wrong: $f: $m"; }, 10, 2 );

$bad = 0;
function check( $name, $pass, $info = '' ) {
    global $bad;
    echo ( $pass ? 'PASS ' : 'FAIL ' ) . $name . ( $pass || '' === (string) $info ? '' : " ($info)" ) . "\n";
    if ( ! $pass ) { $bad++; }
}
$pro = function_exists( 'mba_gallery_pro_embeds_offered' ) && mba_gallery_pro_embeds_offered();
echo 'free ' . MEDBEAFGALLERY_VERSION . ', Pro ' . ( defined( 'MBA_GALLERY_PRO_VERSION' ) ? MBA_GALLERY_PRO_VERSION . ( apply_filters( 'medbeafgallery_has_valid_pro_license', false ) ? ' running' : ' not running' ) . ( $pro ? '' : ', without block settings' ) : 'not loaded' ) . ', WordPress ' . get_bloginfo( 'version' ) . "\n";

/** The same HTML apart from numbers that count up or change every time. */
function same_html( $html ) {
    $html = preg_replace( '/"nonce":"[a-f0-9]+"/', '"nonce":""', $html );
    return trim( preg_replace( '/\s+/', ' ', preg_replace( '/-\d+(?=["\' -])/', '-N', $html ) ) );
}
/** Render, and what the gallery's script was told. One gallery per page does not count here (WP_ADMIN). */
function render( $what ) {
    wp_scripts()->registered = array_diff_key( wp_scripts()->registered, array( 'medbeafgallery-js' => 1 ) );
    wp_scripts()->queue = array();
    $html = $what();
    $data = isset( wp_scripts()->registered['medbeafgallery-js'] ) ? (string) wp_scripts()->get_data( 'medbeafgallery-js', 'data' ) : '';
    return array( same_html( $html ), same_html( $data ) );
}

$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
$posts = array(); $users = array(); $term = 0; $galleries = get_option( 'mba_gallery_pro_galleries', null );
try {
    wp_set_current_user( $admin );
    // The free plugin stops at four categories: borrow one of the site's when it is full.
    $made = wp_insert_term( 'Embeds test ' . wp_rand( 1000, 9999 ), 'medbeafgallery_category' );
    $term = is_wp_error( $made ) ? 0 : (int) $made['term_id'];
    $use  = $term ? $term : (int) get_terms( array( 'taxonomy' => 'medbeafgallery_category', 'hide_empty' => false, 'exclude' => array( (int) get_option( 'medbeafgallery_all_category_id' ) ) ) )[0]->term_id;
    $slug = get_term( $use )->slug;
    for ( $i = 1; $i <= 3; $i++ ) {
        $id = wp_insert_post( array( 'post_type' => 'medbeafgallery_case', 'post_status' => 'publish', 'post_title' => "Embeds test case $i", 'post_author' => $admin ) );
        $posts[] = $id;
        // The Pro add-on publishes only with a recorded consent; this is a test site without patients.
        global $wpdb; $wpdb->update( $wpdb->posts, array( 'post_status' => 'publish' ), array( 'ID' => $id ) ); clean_post_cache( $id );
        wp_set_object_terms( $id, array( $use ), 'medbeafgallery_category' );
    }

    // ── The block ──
    $type = WP_Block_Type_Registry::get_instance()->get_registered( 'medbeafgallery/gallery' );
    check( 'The gallery block is registered', (bool) $type );
    check( 'Block API version 3, in the "MBA Gallery" group', $type && 3 === $type->api_version && 'mba-gallery' === $type->category );
    // (align, lock… are WordPress's own.)
    $has_default = array_filter( array_diff_key( $type->attributes, array_flip( array( 'align', 'lock', 'metadata', 'className', 'style' ) ) ), function ( $a ) { return is_array( $a ) && ( isset( $a['default'] ) || isset( $a['enum'] ) ); } );
    check( 'No option has a stored default or a closed list of values', ! $has_default, implode( ', ', array_keys( $has_default ) ) );
    $groups = get_block_categories( new WP_Block_Editor_Context( array( 'name' => 'core/edit-post' ) ) );
    check( 'The group is in the list once', 1 === count( array_filter( $groups, function ( $g ) { return 'mba-gallery' === $g['slug']; } ) ) );

    $values = json_encode( array( 'default_category' => $slug, 'items_per_page' => '2', 'show_filters' => 'false' ) );
    do_shortcode( '[medbeafgallery]' ); // What is printed once per page is out of the way.
    list( $block, $told )   = render( function () use ( $values ) { return do_blocks( '<!-- wp:medbeafgallery/gallery ' . $values . ' /-->' ); } );
    list( $short, $told2 )  = render( function () use ( $slug ) { return do_shortcode( '[medbeafgallery default_category="' . $slug . '" items_per_page="2" show_filters="false"]' ); } );
    $box = '<div class="wp-block-medbeafgallery-gallery">';
    check( 'The block prints what the shortcode prints, in its own box', 0 === strpos( $block, $box ) && '</div>' === substr( $block, -6 ) && trim( substr( $block, strlen( $box ), -6 ) ) === $short && strlen( $short ) > 1000, strlen( $short ) . '/' . strlen( $block ) );
    check( 'The gallery\'s script is told the same', '' !== $told && $told === $told2 );
    $nasty = '<!-- wp:medbeafgallery/gallery ' . json_encode( array( 'default_category' => '"][gallery ids="1"]<script>alert(1)</script>', 'items_per_page' => array( 'x' ), 'addon_options' => array( 'gallery' => '"]<img src=x onerror=1>', 'BAD NAME' => 'x', 'show_filters' => 'false' ) ) ) . ' /-->';
    list( $html ) = render( function () use ( $nasty ) { return do_blocks( $nasty ); } );
    check( 'Values that are not options cannot get out of the shortcode', false === strpos( $html, '<script>alert' ) && false === strpos( $html, 'onerror' ) && false !== strpos( $html, 'medbeafgallery-gallery-grid' ) );
    check( 'Categories named in other alphabets keep their address', false !== strpos( medbeafgallery_embed_shortcode( 'medbeafgallery', array( 'default_category' => '%d0%bd%d0%be%d1%81' ) ), 'default_category="%d0%bd%d0%be%d1%81"' ) );

    // ── The options ──
    $options = medbeafgallery_gallery_embed_options();
    $core    = medbeafgallery_gallery_embed_core_names();
    $extra   = array_values( array_diff( array_keys( $options ), $core ) );
    check( 'A page says which cases and how many at first; the look belongs to the gallery', array( 'default_category', 'show_filters', 'items_per_page' ) === $core && $core === array_values( array_diff( array_keys( $options ), $extra ) ), implode( ', ', array_keys( $options ) ) );
    check( $pro ? 'With Pro also which gallery, as the first question' : 'Without Pro nothing else is asked', $pro ? array( 'gallery' ) === $extra && 'gallery' === array_keys( $options )[0] : ! $extra, implode( ', ', $extra ) );
    check( 'That name is known without Pro too, so a page keeps it', array( 'gallery' ) === medbeafgallery_gallery_embed_reserved_names() );
    check( '"Only this category" is a question once there is a category', array( 'default_category!' => '' ) === $options['show_filters']['only_when'] && array( 'false' ) === array_keys( $options['show_filters']['choices'] ) );
    check( 'Every option says what "not set" does', ! array_filter( $options, function ( $o ) { return '' === trim( $o['unset'] ); } ) );
    /** What the editor's script is told, for one person. */
    $editor = function ( $user ) {
        wp_set_current_user( $user );
        wp_scripts()->registered['medbeafgallery-blocks-editor']->extra['before'] = array();
        medbeafgallery_blocks_editor_data();
        $text = implode( '', array_filter( wp_scripts()->registered['medbeafgallery-blocks-editor']->extra['before'] ) );
        return json_decode( preg_replace( '/^.*?\{ data: | \}\);\s*$/s', '', $text ), true );
    };
    $edit_page = function_exists( 'mba_gallery_pro_galleries_list' ) ? 'mba-gallery-galleries' : 'medbeafgallery-gallery'; // Pro's Galleries screen, or free's own page.
    $told  = $editor( $admin );
    $links = isset( $told['gallery']['editLinks'] ) ? $told['gallery']['editLinks'] : array();
    check( 'Administrators get a link to edit the gallery', isset( $links[''] ) && 0 === strpos( $links[''], admin_url( 'admin.php?page=' . $edit_page ) ), wp_json_encode( $links ) );

    // ── Pages saved by earlier versions ──
    if ( $pro ) {
        delete_option( 'mba_gallery_pro_galleries' );
        $smile = mba_gallery_pro_gallery_create( 'Smile page', array( 'copy' => 'main' ) );
        check( 'With Pro: the gallery those pages ask for is there', ! is_wp_error( $smile ) && 'smile-page' === $smile['key'] );
    }
    require __DIR__ . '/elementor-stub.php';
    $elementor = \Elementor\Plugin::start();
    foreach ( glob( __DIR__ . '/fixtures/*', GLOB_ONLYDIR ) as $folder ) {
        $version = basename( $folder );
        foreach ( json_decode( file_get_contents( $folder . '/shortcodes.json' ), true ) as $file => $shortcode ) {
            $saved     = str_replace( '__CATEGORY__', $slug, file_get_contents( $folder . '/' . $file ) );
            $shortcode = str_replace( '__CATEGORY__', $slug, $shortcode );
            $page      = render( function () use ( $file, $saved ) { return '.json' === substr( $file, -5 ) ? \Elementor\Plugin::render_page( json_decode( $saved, true ) ) : do_blocks( $saved ); } );
            $want      = render( function () use ( $shortcode ) { return do_shortcode( $shortcode ); } );
            check( "Page saved by $version, $file: shows what its shortcode shows", strlen( $want[0] ) > 1000 && false !== strpos( $page[0], $want[0] ) );
            check( "Page saved by $version, $file: same options for the script", $page[1] === $want[1] );
        }
    }

    // ── The Elementor widget ──
    $widgets = $elementor->widgets_manager->get_widget_types();
    check( 'Elementor: gallery widget and Pro\'s two widgets are known', ! array_diff( array( 'medbeafgallery_gallery', 'mba_gallery_pro_carousel', 'mba_gallery_pro_case' ), array_keys( $widgets ) ) );
    check( 'Elementor: Pro\'s widgets are offered only while Pro runs', $pro === $widgets['mba_gallery_pro_case']->show_in_panel() && $pro === $widgets['mba_gallery_pro_carousel']->show_in_panel() && $widgets['medbeafgallery_gallery']->show_in_panel() );
    check( 'Elementor: never kept as a finished copy', ! array_filter( $widgets, function ( $w ) { return true !== $w->test_is_dynamic(); } ) );
    $nasty = medbeafgallery_elementor_control( array( 'label' => 'Category', 'section' => 'find', 'type' => 'select', 'choices' => array( 'a' => 'Eyes & <img src=x onerror=alert(1)>', '7' => 'Seven' ), 'unset' => 'All' ) );
    check( 'Elementor: a category name cannot become HTML in the settings', false === strpos( wp_json_encode( $nasty, JSON_UNESCAPED_SLASHES ), '<' ) && 0 === strpos( $nasty['options']['a'], 'Eyes & ' ) );
    check( 'Elementor: "not set" comes first, also before numbers', array( '', 'choices' ) === array_keys( $nasty['groups'] ) && array( 'a', 7 ) === array_keys( $nasty['groups']['choices']['options'] ) );
    $set  = function ( $type, $inner = array() ) { return array( 'id' => 'a', 'elType' => $inner ? 'container' : 'widget', 'widgetType' => $type, 'settings' => array( '_element_cache' => 'no', 'x' => '1' ), 'elements' => $inner ); };
    $asked = apply_filters( 'elementor/frontend/builder_content_data', array( $set( '', array( $set( 'medbeafgallery_gallery' ), $set( 'mba_gallery_pro_carousel' ), $set( 'mba_gallery_pro_case' ), $set( 'heading' ) ) ) ), 1 );
    check( 'Elementor: not even when an author asks for a copy; other widgets keep that setting', array( 'x' ) === array_unique( array_merge( ...array_map( function ( $w ) { return array_keys( $w['settings'] ); }, array_slice( $asked[0]['elements'], 0, 3 ) ) ) ) && 'no' === $asked[0]['elements'][3]['settings']['_element_cache'] );
    check( 'Elementor: nothing of ours in its copies for AI crawlers', ! array_filter( $widgets, function ( $w ) { return '' !== $w->render_markdown(); } ) );
    check( 'Elementor: "MBA Gallery" group', isset( $elementor->elements_manager->categories['mba-gallery'] ) );
    /** A new widget's settings: name => type; what only says something apart, as text. */
    $class = get_class( $widgets['medbeafgallery_gallery'] );
    $panel = function ( $user, $galleries = null ) use ( $class ) {
        wp_set_current_user( $user );
        $offer = function ( $options ) use ( $galleries ) { return array( 'gallery' => array( 'label' => 'Gallery', 'section' => 'show', 'choices' => $galleries, 'unset' => 'Main gallery' ) ) + $options; };
        if ( null !== $galleries ) { add_filter( 'medbeafgallery_gallery_embed_options', $offer, 99 ); }
        $controls = ( new $class() )->get_controls();
        remove_filter( 'medbeafgallery_gallery_embed_options', $offer, 99 );
        $texts = array_filter( $controls, function ( $c ) { return 'raw_html' === $c['type']; } );
        return array( array_diff_key( $controls, $texts ), $texts );
    };
    list( $controls ) = $panel( $admin );
    $options = medbeafgallery_gallery_embed_options();
    check( 'Elementor: the same settings as the block', ! array_diff_key( $controls, $options + array( 'gallery' => 1 ) ) && ! array_diff_key( $options, $controls ), implode( ', ', array_keys( $controls ) ) );
    check( 'Elementor: every setting starts as "not set"', ! array_filter( $controls, function ( $c ) { return '' !== $c['default']; } ) );
    list( $one, $says ) = $panel( $admin, array() );
    check( 'Elementor: one gallery, nothing to choose: a line says which one, and the page keeps its choice', 'hidden' === $one['gallery']['type'] && false !== strpos( wp_json_encode( $says ), 'Main gallery' ), wp_json_encode( $says ) );
    list( $two, $says ) = $panel( $admin, array( 'smile-page' => 'Smile <b>page</b>', '2' => 'Two' ) );
    check( 'Elementor: several galleries: a list, the Main gallery on top, names as text', 'select' === $two['gallery']['type'] && 'gallery' === array_keys( $two )[0] && 'Main gallery' === $two['gallery']['options'][''] && 'Smile ‹b›page‹/b›' === $two['gallery']['options']['smile-page'] && '' === (string) array_keys( $two['gallery']['groups'] )[0], wp_json_encode( $two['gallery'] ) );
    check( 'Elementor: a link to edit the gallery, in a new tab', (bool) preg_grep( '/<a [^>]*href="[^"]*page=' . $edit_page . '[^"]*"[^>]*target="_blank"/', array_column( $says, 'raw' ) ), wp_json_encode( $says ) );
    $links = function () { return array( '' => 'https://example.test/main', 'smile-page' => 'https://example.test/smile"><script>', '2' => 'https://example.test/two' ); };
    add_filter( 'medbeafgallery_gallery_embed_edit_links', $links );
    list( , $says ) = $panel( $admin, array( 'smile-page' => 'Smile page', '2' => 'Two' ) );
    $told = $editor( $admin );
    remove_filter( 'medbeafgallery_gallery_embed_edit_links', $links );
    $where = array();
    foreach ( $says as $text ) { $where[ $text['condition']['gallery'] ?? 'always' ] = $text['raw']; }
    check( 'Elementor: each gallery has its own link, shown while it is chosen', array( '', 'smile-page', 2 ) === array_keys( $where ) && false !== strpos( $where[''], 'example.test/main' ) && false !== strpos( $where['smile-page'], 'example.test/smile' ) && false === strpos( $where['smile-page'], '<script' ) && false !== strpos( $where[2], 'example.test/two' ) && ! array_filter( $says, function ( $c ) { return ! is_string( $c['condition']['gallery'] ); } ), wp_json_encode( $says ) );
    check( 'The block has the same links', 'https://example.test/two' === ( $told['gallery']['editLinks'][2] ?? '' ) && 'https://example.test/main' === ( $told['gallery']['editLinks'][''] ?? '' ) );
    $folder = __DIR__ . '/fixtures/1.6.0/';
    $data   = json_decode( str_replace( '__CATEGORY__', $slug, file_get_contents( $folder . 'gallery-pro-options-elementor.json' ) ), true );
    check( 'Elementor: saving a page keeps every choice, Pro\'s too', \Elementor\Plugin::save_page( $data ) === $data );
    $others = json_decode( '[{"id":"a1","elType":"widget","settings":{"case_id":"12","photos_only":"yes","view":"side"},"elements":[],"widgetType":"mba_gallery_pro_case"},{"id":"a2","elType":"widget","settings":{"category":"face","limit":6,"autoplay":"true","autoplay_speed":4000},"elements":[],"widgetType":"mba_gallery_pro_carousel"}]', true );
    check( 'Elementor: Pro\'s widgets keep their choices too', \Elementor\Plugin::save_page( $others ) === $others );
    $plain = \Elementor\Plugin::plain_page( array_merge( $data, $others ) );
    check( 'Elementor: the plain copy of a page holds shortcodes, no photos', false !== strpos( $plain, '[medbeafgallery gallery="smile-page" default_category="' . $slug . '"' ) && false !== strpos( $plain, '[mba_case id="12" photos_only="yes"' ) && false !== strpos( $plain, '[mba_category_carousel category="face" limit="6"' ) && false === strpos( $plain, '<' ), $plain );
    $elementor->editor->editing = true;
    $frame = \Elementor\Plugin::render_page( $data );
    check( 'Elementor: the editor shows the gallery in a frame of its own', 1 === substr_count( $frame, '<iframe' ) && false !== strpos( $frame, 'medbeafgallery_embed_preview=gallery' ) && false === strpos( $frame, 'medbeafgallery-gallery-grid' ) );
    $elementor->editor->editing = false;

    // ── Where the gallery is ──
    $page = function ( $content, $meta = '' ) use ( &$posts, $admin ) {
        $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Embeds test page', 'post_content' => $content, 'post_author' => $admin ) );
        if ( $meta ) { update_post_meta( $id, '_elementor_data', wp_slash( $meta ) ); }
        $posts[] = $id;
        return $id;
    };
    $with_block = $page( '<!-- wp:medbeafgallery/gallery /-->' );
    check( 'A page is recognised as a gallery page by its shortcode, block or widget', medbeafgallery_post_has_gallery( $page( '[medbeafgallery]' ) ) && medbeafgallery_post_has_gallery( $with_block ) && medbeafgallery_post_has_gallery( $page( '', file_get_contents( $folder . 'gallery-elementor.json' ) ) ) );
    check( 'Other pages are not', ! medbeafgallery_post_has_gallery( $page( '<!-- wp:gallery /-->[gallery]' ) ) );
    $served = wp_remote_retrieve_body( wp_remote_get( get_permalink( $with_block ) ) );
    check( 'The page itself: gallery shown, its style sheet in the head', false !== strpos( $served, 'id="medbeafgallery-gallery-grid"' ) && false !== strpos( strstr( $served, '</head>', true ), 'assets/css/gallery.css' ) );

    // ── The editor: preview over REST and the preview page ──
    $ask = function ( $user, $attributes ) {
        wp_set_current_user( $user );
        $request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/medbeafgallery/gallery' );
        $request->set_param( 'context', 'edit' );
        $request->set_param( 'attributes', $attributes );
        return rest_do_request( $request );
    };
    $contributor = (int) wp_insert_user( array( 'user_login' => 'embeds_co_' . wp_rand( 10000, 99999 ), 'user_pass' => wp_generate_password( 24 ), 'role' => 'contributor' ) );
    $subscriber  = (int) wp_insert_user( array( 'user_login' => 'embeds_su_' . wp_rand( 10000, 99999 ), 'user_pass' => wp_generate_password( 24 ), 'role' => 'subscriber' ) );
    $users = array( $contributor, $subscriber );
    list( , $says ) = $panel( $contributor, array( 'smile-page' => 'Smile page' ) );
    $told = $editor( $contributor );
    check( 'People who may not change the gallery get no link', ! $says && isset( $told['previewUrl'], $told['gallery']['options'] ) && empty( $told['gallery']['editLinks'] ), wp_json_encode( $says ) );
    $answer = $ask( $contributor, array( 'items_per_page' => '2', 'addon_options' => array( 'gallery' => 'smile-page' ), 'align' => 'wide' ) );
    check( 'WordPress\'s own block preview (REST) draws the gallery', 200 === $answer->get_status() && false !== strpos( $answer->get_data()['rendered'], 'medbeafgallery-gallery-grid' ), $answer->get_status() );
    check( 'It is refused to people who cannot write', in_array( $ask( $subscriber, array() )->get_status(), array( 401, 403 ), true ) );
    $open = function ( $user, $kind = 'gallery', $nonce = true ) {
        wp_set_current_user( $user );
        $expires = time() + 600;
        $token   = $user ? WP_Session_Tokens::get_instance( $user )->create( $expires ) : '';
        $cookies = array();
        if ( $user ) {
            $cookies = array( new WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $user, $expires, 'logged_in', $token ) ) ) );
            $_COOKIE[ LOGGED_IN_COOKIE ] = $cookies[0]->value;
        }
        $url = add_query_arg( array( 'medbeafgallery_embed_preview' => $kind, 'atts' => rawurlencode( '{"items_per_page":"2"}' ), '_wpnonce' => $nonce ? wp_create_nonce( 'medbeafgallery_embed_preview' ) : 'x' ), home_url( '/' ) );
        $got = wp_remote_get( $url, array( 'cookies' => $cookies, 'timeout' => 30 ) );
        unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
        return $got;
    };
    $got = $open( $contributor );
    check( 'Preview page: drawn for someone who can write', 200 === wp_remote_retrieve_response_code( $got ) && false !== strpos( wp_remote_retrieve_body( $got ), 'id="medbeafgallery-gallery-grid"' ), wp_remote_retrieve_response_code( $got ) );
    check( 'Preview page: never kept by a cache, not for search engines, only on this site', false !== strpos( (string) wp_remote_retrieve_header( $got, 'cache-control' ), 'no-store' ) && false !== strpos( (string) wp_remote_retrieve_header( $got, 'x-robots-tag' ), 'noindex' ) && 'SAMEORIGIN' === wp_remote_retrieve_header( $got, 'x-frame-options' ) );
    foreach ( array( 'a visitor' => array( 0, 'gallery', true ), 'a subscriber' => array( $subscriber, 'gallery', true ), 'an old address' => array( $contributor, 'gallery', false ), 'something else' => array( $contributor, 'gallery_x', true ) ) as $who => $args ) {
        $got = $open( ...$args );
        check( "Preview page: refused for $who", 403 === wp_remote_retrieve_response_code( $got ) && false === strpos( wp_remote_retrieve_body( $got ), 'medbeafgallery-gallery-grid' ), wp_remote_retrieve_response_code( $got ) );
    }
} finally {
    wp_set_current_user( $admin );
    foreach ( $posts as $id ) { wp_delete_post( $id, true ); }
    foreach ( $users as $id ) { wp_delete_user( $id ); }
    if ( $term ) { wp_delete_term( $term, 'medbeafgallery_category' ); }
    null === $galleries ? delete_option( 'mba_gallery_pro_galleries' ) : update_option( 'mba_gallery_pro_galleries', $galleries, false );
}
check( 'No PHP messages', ! $messages, implode( ' | ', array_slice( array_unique( $messages ), 0, 5 ) ) );
echo $bad ? "$bad failed\n" : "all passed\n";
exit( $bad ? 1 : 0 );
