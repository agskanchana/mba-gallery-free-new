<?php
/**
 * MBA Gallery > first screen, where no Pro add-on is active: the settings on the left, the
 * clinic's own gallery on the right, changing with every setting before it is saved.
 *
 * Everything of the free plugin works here. What the Pro add-on has besides stands among it
 * as a name and a drawing, greyed and marked "Pro": no field, no value, nothing that could be
 * switched on, and no code of those functions is in this plugin.
 *
 * The form is the one medbeafgallery_process_settings() has always read (same fields, same
 * nonce, same rules) and works without JavaScript. With Pro active the first screen stays as
 * it was (admin/dashboard.php): see medbeafgallery_gallery_screen_in_use().
 *
 * @package MEDBEAFGALLERY
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The screen's stylesheet and script.
 *
 * @param string $hook Screen hook.
 */
function medbeafgallery_gallery_screen_assets($hook) {
    if ('toplevel_page_medbeafgallery-gallery' !== $hook || !medbeafgallery_gallery_screen_in_use()) {
        return;
    }
    wp_enqueue_style('medbeafgallery-gallery-screen', MEDBEAFGALLERY_URL . 'admin/css/gallery-screen.css', array(), MEDBEAFGALLERY_VERSION);
    wp_enqueue_script('medbeafgallery-gallery-screen', MEDBEAFGALLERY_URL . 'admin/js/gallery-screen.js', array(), MEDBEAFGALLERY_VERSION, true);
    wp_localize_script('medbeafgallery-gallery-screen', 'medbeafgalleryGalleryScreen', array(
        'previewUrl' => esc_url_raw(medbeafgallery_settings_preview_url()),
        'text'       => array(
            'preview'       => __('Your gallery as visitors see it', 'medical-before-after-gallery'),
            'loading'       => __('Drawing your gallery…', 'medical-before-after-gallery'),
            'previewFailed' => __('The preview could not be shown. Your settings still work and can be saved.', 'medical-before-after-gallery'),
            'retry'         => __('Try again', 'medical-before-after-gallery'),
            'samples'       => __('You have no published case yet, so these are drawn examples.', 'medical-before-after-gallery'),
            'save'          => __('Save', 'medical-before-after-gallery'),
            'saving'        => __('Saving…', 'medical-before-after-gallery'),
            'saved'         => __('Saved', 'medical-before-after-gallery'),
            'savedNote'     => __('Saved. Your website shows the gallery like this now.', 'medical-before-after-gallery'),
            'saveFailed'    => __('Not saved: your website did not answer. Please try again.', 'medical-before-after-gallery'),
            'loggedOut'     => __('Not saved: you are no longer logged in. Log in again in another tab, then press Save here.', 'medical-before-after-gallery'),
            'colourWrong'   => __('Please use a colour code such as #0f766e.', 'medical-before-after-gallery'),
            'copied'        => __('Copied.', 'medical-before-after-gallery'),
            'copyFailed'    => __('Copying is blocked here. Please select the text and copy it yourself.', 'medical-before-after-gallery'),
            'undone'        => __('Undone.', 'medical-before-after-gallery'),
        ),
    ));
}
add_action('admin_enqueue_scripts', 'medbeafgallery_gallery_screen_assets');

/**
 * The values in effect, for the form.
 *
 * @return array
 */
function medbeafgallery_gallery_screen_values() {
    $saved  = get_option('medbeafgallery_settings', array());
    $saved  = is_array($saved) ? $saved : array();
    $values = medbeafgallery_get_settings();

    // Until a colour is saved, visitors see this blue (medbeafgallery_output_custom_colors()).
    // medbeafgallery_get_settings() names another one: saving that would change their pages.
    if (empty($saved['gallery_primary_color'])) {
        $values['gallery_primary_color'] = '#3b82f6';
    }
    $values['category_display_mode'] = medbeafgallery_get_category_display_mode();
    $values['card_style']            = in_array($values['card_style'], array('reveal', 'refined'), true) ? $values['card_style'] : 'split';
    $values['photo_backdrop']        = 'plain' === $values['photo_backdrop'] ? 'plain' : 'blur';

    // Until a width and height are saved, the case editor crops to cropping_size × cropping_size.
    $size = absint(isset($saved['cropping_size']) ? $saved['cropping_size'] : 800);
    foreach (array('cropping_width', 'cropping_height') as $side) {
        if (empty($saved[$side])) {
            $values[$side] = $size ? $size : 800;
        }
    }

    return $values;
}

/* ── Pieces ── */

/** The mark on everything that belongs to the Pro add-on, for the eye and for screen readers. */
function medbeafgallery_gs_tag() {
    echo ' <span class="medbeafgallery-gs-tag">' . esc_html__('Pro', 'medical-before-after-gallery') . '</span>';
}

/** A drawing. */
function medbeafgallery_gs_draw($name) {
    echo medbeafgallery_gs_drawing($name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed drawings (admin/gallery-screen-drawings.php).
}

/**
 * Where "See it in Pro" leads: a part of the Pro Features screen (admin/pro-pages.php).
 *
 * @param string $group show, find, protect or time.
 * @return string
 */
function medbeafgallery_gs_pro_url($group) {
    return admin_url('admin.php?page=medbeafgallery-gallery-pro-features#medbeafgallery-pp-' . $group);
}

/** Open one part of the settings. */
function medbeafgallery_gs_open($id, $title, $sub = '') {
    printf('<section class="medbeafgallery-gs-part" id="medbeafgallery-gs-%1$s" aria-labelledby="medbeafgallery-gs-%1$s-title"><h2 id="medbeafgallery-gs-%1$s-title" tabindex="-1">%2$s</h2>', esc_attr($id), esc_html($title));
    if ('' !== $sub) {
        echo '<p class="medbeafgallery-gs-sub">' . esc_html($sub) . '</p>';
    }
}

/**
 * Close a part: what Pro adds here, in one line with one link.
 *
 * @param string $line What it does for the clinic.
 * @param string $url  Where to see it.
 * @param string $part The part's name, for the link's name in a screen reader.
 */
function medbeafgallery_gs_close($line = '', $url = '', $part = '') {
    if ('' !== $line) {
        $away = 0 !== strpos($url, admin_url());
        ?>
        <p class="medbeafgallery-gs-more"><?php echo esc_html($line); ?>
            <a href="<?php echo esc_url($url); ?>"<?php echo $away ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php esc_html_e('See it in Pro', 'medical-before-after-gallery'); ?><span class="screen-reader-text"><?php echo esc_html(': ' . $part . ($away ? ' ' . __('(opens in a new tab)', 'medical-before-after-gallery') : '')); ?></span></a></p>
        <?php
    }
    echo '</section>';
}

/**
 * Open a group of choices of which one is on.
 *
 * @param string $label Name of the group.
 * @param string $kind  'pictures' or 'buttons'.
 */
function medbeafgallery_gs_group($label, $kind = 'pictures') {
    static $number = 0;
    $id = 'medbeafgallery-gs-group-' . (++$number);
    ?>
    <div class="medbeafgallery-gs-ctl is-<?php echo esc_attr($kind); ?>">
        <h3 class="medbeafgallery-gs-label" id="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></h3>
        <div class="medbeafgallery-gs-choices" role="radiogroup" aria-labelledby="<?php echo esc_attr($id); ?>">
    <?php
}

/** Close it; $help stands under it. */
function medbeafgallery_gs_group_end($help = '', $id = '') {
    echo '</div>';
    if ('' !== $help || '' !== $id) {
        printf('<p class="medbeafgallery-gs-say"%s>%s</p>', '' !== $id ? ' id="' . esc_attr($id) . '"' : '', esc_html($help));
    }
    echo '</div>';
}

/** A choice of the free plugin: a radio button of the form. */
function medbeafgallery_gs_radio($name, $value, $current, $label, $help = '', $drawing = '') {
    ?>
    <label class="medbeafgallery-gs-choice">
        <input type="radio" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>"<?php checked($current, $value); ?><?php echo '' !== $help ? ' data-help="' . esc_attr($help) . '"' : ''; ?>>
        <span class="medbeafgallery-gs-face"><?php medbeafgallery_gs_draw($drawing); ?><span><?php echo esc_html($label); ?></span></span>
    </label>
    <?php
}

/** What the free plugin always does, among the choices of Pro. */
function medbeafgallery_gs_fixed($label, $drawing = '') {
    ?>
    <span class="medbeafgallery-gs-choice is-on" role="radio" aria-checked="true"><span class="medbeafgallery-gs-face"><?php medbeafgallery_gs_draw($drawing); ?><span><?php echo esc_html($label); ?></span></span></span>
    <?php
}

/** A choice of Pro: a drawing and a name. Not a field; sends nothing. */
function medbeafgallery_gs_pro($label, $drawing = '') {
    ?>
    <span class="medbeafgallery-gs-choice is-pro" role="radio" aria-checked="false" aria-disabled="true"><span class="medbeafgallery-gs-face"><?php medbeafgallery_gs_draw($drawing); ?><span><?php echo esc_html($label); ?></span><?php medbeafgallery_gs_tag(); ?></span></span>
    <?php
}

/** A switch of Pro: a name and a line. Not a field; sends nothing. */
function medbeafgallery_gs_pro_switch($label, $help = '') {
    ?>
    <div class="medbeafgallery-gs-ctl is-switch">
        <span class="medbeafgallery-gs-switch is-pro" role="switch" aria-checked="false" aria-disabled="true"><span class="medbeafgallery-gs-knob" aria-hidden="true"></span><span><?php echo esc_html($label); ?></span><?php medbeafgallery_gs_tag(); ?></span>
        <?php if ('' !== $help) : ?><p class="medbeafgallery-gs-say"><?php echo esc_html($help); ?></p><?php endif; ?>
    </div>
    <?php
}

/** A switch of the free plugin: a checkbox of the form. $help is escaped text with <strong> at most. */
function medbeafgallery_gs_switch($name, $on, $label, $help = '', $id = '') {
    ?>
    <div class="medbeafgallery-gs-ctl is-switch"<?php echo '' !== $id ? ' id="' . esc_attr($id) . '"' : ''; ?>>
        <label class="medbeafgallery-gs-switch">
            <input type="checkbox" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($name); ?>" value="1"<?php checked($on); ?><?php echo '' !== $help ? ' aria-describedby="' . esc_attr($name) . '-help"' : ''; ?>>
            <span class="medbeafgallery-gs-knob" aria-hidden="true"></span><span><?php echo esc_html($label); ?></span>
        </label>
        <?php if ('' !== $help) : ?><p class="medbeafgallery-gs-say" id="<?php echo esc_attr($name); ?>-help"><?php echo wp_kses($help, array('strong' => array())); ?></p><?php endif; ?>
    </div>
    <?php
}

/* ── The parts ── */

/**
 * The gallery screen.
 *
 * @param array $stats medbeafgallery_get_dashboard_statistics().
 */
function medbeafgallery_gallery_screen($stats) {
    require_once MEDBEAFGALLERY_PATH . 'admin/gallery-screen-drawings.php';

    $values = medbeafgallery_gallery_screen_values();
    // Only a form that was accepted gets here with this field (check_admin_referer()).
    $saved  = isset($_POST['medbeafgallery_save_settings']); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by medbeafgallery_process_settings().
    $parts  = array(
        'look'    => __('Look', 'medical-before-after-gallery'),
        'find'    => __('Finding cases', 'medical-before-after-gallery'),
        'filters' => __('Filters', 'medical-before-after-gallery'),
        'cases'   => __('Cases', 'medical-before-after-gallery'),
        'photos'  => __('Photos', 'medical-before-after-gallery'),
        'cards'   => __('Cards', 'medical-before-after-gallery'),
        'window'  => __('Case window', 'medical-before-after-gallery'),
        'style'   => __('Colours', 'medical-before-after-gallery'),
        'data'    => __('Photos & data', 'medical-before-after-gallery'),
    );
    ?>
    <div class="wrap medbeafgallery-gs" id="medbeafgallery-gs"<?php echo $saved ? ' data-saved="1"' : ''; ?>>
        <?php /* WordPress moves notices to this line: outside the form, whose buttons they must not be. */ ?>
        <hr class="wp-header-end">
        <form method="post" id="medbeafgallery-gs-form" action="<?php echo esc_url(admin_url('admin.php?page=medbeafgallery-gallery')); ?>" autocomplete="off">
            <?php wp_nonce_field('medbeafgallery_settings_nonce'); ?>
            <?php /* Tells the save handler which fields this form carries (see medbeafgallery_process_settings()). */ ?>
            <input type="hidden" name="medbeafgallery_design_fields" value="1">
            <input type="hidden" name="medbeafgallery_photo_delete_field" value="1">

            <header class="medbeafgallery-gs-head">
                <h1><?php echo medbeafgallery_logo(28); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there. ?><?php esc_html_e('MBA Gallery', 'medical-before-after-gallery'); ?></h1>
                <span class="medbeafgallery-gs-gap"></span>
                <button type="button" class="medbeafgallery-gs-btn is-js" id="medbeafgallery-gs-undo" aria-disabled="true"><?php esc_html_e('Undo', 'medical-before-after-gallery'); ?></button>
                <a class="medbeafgallery-gs-btn" href="#medbeafgallery-gs-page" data-gs-page><?php esc_html_e('Put it on a page', 'medical-before-after-gallery'); ?></a>
                <button type="submit" class="medbeafgallery-gs-btn is-main" id="medbeafgallery-gs-save" name="medbeafgallery_save_settings" value="1"><?php esc_html_e('Save', 'medical-before-after-gallery'); ?></button>
            </header>

            <div class="medbeafgallery-gs-side medbeafgallery-gs-row is-js" role="group" aria-label="<?php esc_attr_e('What to show', 'medical-before-after-gallery'); ?>">
                <button type="button" data-gs-side="set" aria-pressed="true"><?php esc_html_e('Settings', 'medical-before-after-gallery'); ?></button>
                <button type="button" data-gs-side="look" aria-pressed="false"><?php esc_html_e('Preview', 'medical-before-after-gallery'); ?></button>
            </div>

            <div class="medbeafgallery-gs-cols" data-side="set">
                <div class="medbeafgallery-gs-sets">
                    <nav class="medbeafgallery-gs-jump" aria-label="<?php esc_attr_e('Parts of the settings', 'medical-before-after-gallery'); ?>">
                        <?php foreach ($parts as $id => $label) : ?>
                        <a href="#medbeafgallery-gs-<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></a>
                        <?php endforeach; ?>
                    </nav>
                    <?php
                    medbeafgallery_gs_overview($stats);
                    medbeafgallery_gs_part_look();
                    medbeafgallery_gs_part_find($values);
                    medbeafgallery_gs_part_filters();
                    medbeafgallery_gs_part_cases();
                    medbeafgallery_gs_part_photos($values);
                    medbeafgallery_gs_part_cards();
                    medbeafgallery_gs_part_window($values);
                    medbeafgallery_gs_part_style($values);
                    medbeafgallery_gs_part_galleries();
                    medbeafgallery_gs_part_protect();
                    medbeafgallery_gs_part_data($values);
                    medbeafgallery_gs_open('wish', __('Request a feature', 'medical-before-after-gallery'));
                    medbeafgallery_feature_request('medbeafgallery-gs-btn');
                    medbeafgallery_gs_close();
                    ?>
                    <p class="medbeafgallery-gs-foot">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=medbeafgallery-gallery-pro-features')); ?>"><?php esc_html_e('See all Pro features', 'medical-before-after-gallery'); ?></a>
                        <a href="https://buymeacoffee.com/wpplugindev" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Love this plugin? Support us!', 'medical-before-after-gallery'); ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'medical-before-after-gallery'); ?></span></a>
                    </p>
                </div>

                <div class="medbeafgallery-gs-pre" role="region" aria-label="<?php esc_attr_e('Preview', 'medical-before-after-gallery'); ?>">
                    <div class="medbeafgallery-gs-prebar is-js">
                        <div class="medbeafgallery-gs-row" role="group" aria-label="<?php esc_attr_e('Size of the preview', 'medical-before-after-gallery'); ?>">
                            <button type="button" data-gs-size="1280" aria-pressed="true"><?php esc_html_e('Computer', 'medical-before-after-gallery'); ?></button>
                            <button type="button" data-gs-size="820" aria-pressed="false"><?php esc_html_e('Tablet', 'medical-before-after-gallery'); ?></button>
                            <button type="button" data-gs-size="390" aria-pressed="false"><?php esc_html_e('Phone', 'medical-before-after-gallery'); ?></button>
                        </div>
                        <button type="button" class="medbeafgallery-gs-btn is-link" id="medbeafgallery-gs-open"><?php esc_html_e('Open a case', 'medical-before-after-gallery'); ?></button>
                    </div>
                    <div class="medbeafgallery-gs-live is-js" id="medbeafgallery-gs-live"><p class="medbeafgallery-gs-frame-note" role="status"></p></div>
                    <noscript><p class="medbeafgallery-gs-sub"><?php esc_html_e('The preview needs JavaScript. You can change and save every setting without it.', 'medical-before-after-gallery'); ?></p></noscript>
                </div>
            </div>
        </form>
        <?php
        // For add-ons that print something of their own after the settings.
        do_action('medbeafgallery_dashboard_after_settings');
        medbeafgallery_gs_page_dialog();
        ?>
        <div class="medbeafgallery-gs-toast" id="medbeafgallery-gs-toast" role="status"></div>
        <noscript><style>.medbeafgallery-gs .is-js { display: none !important; } .medbeafgallery-gs-dialog { display: block; position: static; margin: 24px 0; box-shadow: none; }</style></noscript>
    </div>
    <?php
}

/** Cases, categories, photos, and the first steps. */
function medbeafgallery_gs_overview($stats) {
    $stats     = wp_parse_args($stats, array('total_cases' => 0, 'total_images' => 0, 'most_popular_category' => '', 'most_popular_count' => 0));
    $cases     = (int) $stats['total_cases'];
    $usage     = medbeafgallery_cs_usage(); // As the limit counts, and the menu: with drafts and private cases.
    $max_cases = $usage['max'];
    $cats      = medbeafgallery_get_category_count();
    $max_cats  = medbeafgallery_get_max_categories();
    $all_cases = function_exists('medbeafgallery_cs_url') ? medbeafgallery_cs_url() : admin_url('edit.php?post_type=medbeafgallery_case');
    $new_case  = admin_url('post-new.php?post_type=medbeafgallery_case');
    $count     = static function ($number, $max) {
        return -1 === $max ? (string) $number : $number . ' / ' . $max;
    };

    medbeafgallery_gs_open('overview', __('Your cases', 'medical-before-after-gallery'));
    ?>
    <ul class="medbeafgallery-gs-counts">
        <li><b><?php echo esc_html($count($usage['used'], $max_cases)); ?></b> <span><?php esc_html_e('Cases', 'medical-before-after-gallery'); ?></span> <a href="<?php echo esc_url($all_cases); ?>"><?php esc_html_e('View All', 'medical-before-after-gallery'); ?></a></li>
        <li><b><?php echo esc_html($count($cats, $max_cats)); ?></b> <span><?php esc_html_e('Categories', 'medical-before-after-gallery'); ?></span> <a href="<?php echo esc_url(medbeafgallery_categories_admin_url()); ?>"><?php esc_html_e('Manage', 'medical-before-after-gallery'); ?></a></li>
        <li><b><?php echo esc_html($stats['total_images']); ?></b> <span><?php esc_html_e('Photos', 'medical-before-after-gallery'); ?></span></li>
    </ul>
    <?php if ($stats['most_popular_count'] > 0) : ?>
    <p class="medbeafgallery-gs-sub"><?php
        esc_html_e('Popular Category', 'medical-before-after-gallery');
        echo ': <b>' . esc_html($stats['most_popular_category']) . '</b>, ' . esc_html(sprintf(
            /* translators: %d: number of cases in the most popular category */
            _n('%d case', '%d cases', $stats['most_popular_count'], 'medical-before-after-gallery'),
            $stats['most_popular_count']
        ));
    ?></p>
    <?php endif; ?>
    <?php
    $more = '';
    if (-1 !== $max_cases && $cases > $max_cases) {
        /* translators: %d: how many cases the free plugin shows */
        $more = sprintf(__('Visitors see your %d newest cases. Pro shows all of them.', 'medical-before-after-gallery'), $max_cases);
    } elseif ($usage['at_limit']) {
        $more = __('That is all the free plugin has room for: drafts and private cases count too. Pro has no limit.', 'medical-before-after-gallery');
    } elseif (-1 !== $max_cats && $cats >= $max_cats) {
        $more = __('The free plugin has room for no more categories. Pro has no limit.', 'medical-before-after-gallery');
    }
    ?>
    <p class="medbeafgallery-gs-acts">
        <a class="medbeafgallery-gs-btn" href="<?php echo esc_url($new_case); ?>"><?php esc_html_e('Add New Case', 'medical-before-after-gallery'); ?></a>
        <a class="medbeafgallery-gs-btn is-link" href="<?php echo esc_url(medbeafgallery_categories_admin_url()); ?>"><?php esc_html_e('Manage Categories', 'medical-before-after-gallery'); ?></a>
    </p>
    <details class="medbeafgallery-gs-start"<?php echo $cases ? '' : ' open'; ?>>
        <summary><?php esc_html_e('Getting Started', 'medical-before-after-gallery'); ?></summary>
        <h3><?php esc_html_e('1. Create Categories', 'medical-before-after-gallery'); ?></h3>
        <p><?php esc_html_e('First, create categories for your before-after cases, such as "Face", "Nose", "Body", etc.', 'medical-before-after-gallery'); ?></p>
        <h3><?php esc_html_e('2. Add Cases', 'medical-before-after-gallery'); ?></h3>
        <p><?php esc_html_e('Add your before-after cases with images, descriptions, and metadata.', 'medical-before-after-gallery'); ?></p>
        <h3><?php esc_html_e('3. Display Gallery', 'medical-before-after-gallery'); ?></h3>
        <p><?php esc_html_e('In the block editor or Elementor, add “Before & After Gallery”. Anywhere else, paste this shortcode.', 'medical-before-after-gallery'); ?> <code>[medbeafgallery]</code></p>
    </details>
    <?php
    medbeafgallery_gs_close($more, medbeafgallery_gs_pro_url('time'), __('No limit on cases and categories', 'medical-before-after-gallery'));
}

/** Fourteen looks: the free one, and pictures of the thirteen in Pro. */
function medbeafgallery_gs_part_look() {
    $looks = array(
        'map-large' => __('Large body map', 'medical-before-after-gallery'),
        'map'       => __('Body map with cases', 'medical-before-after-gallery'),
        'match'     => __('Someone like you', 'medical-before-after-gallery'),
        'wall'      => __('Flip wall', 'medical-before-after-gallery'),
        'open'      => __('Open row', 'medical-before-after-gallery'),
        'index'     => __('Treatment list', 'medical-before-after-gallery'),
        'doctors'   => __('Our doctors', 'medical-before-after-gallery'),
        'dental'    => __('Dental map', 'medical-before-after-gallery'),
        'clean'     => __('Clean grid', 'medical-before-after-gallery'),
        'masonry'   => __('Masonry', 'medical-before-after-gallery'),
        'pairs'     => __('Large pairs', 'medical-before-after-gallery'),
        'rows'      => __('Rows by treatment', 'medical-before-after-gallery'),
        'story'     => __('One per row', 'medical-before-after-gallery'),
    );
    $for = array('dental' => __('For dentists', 'medical-before-after-gallery'));
    $picture = static function ($file) {
        printf('<img src="%s" alt="" width="640" height="400" loading="lazy" decoding="async">', esc_url(MEDBEAFGALLERY_URL . 'admin/images/looks/' . $file . '.webp'));
    };

    medbeafgallery_gs_open('look', __('Choose a look', 'medical-before-after-gallery'));
    ?>
    <div class="medbeafgallery-gs-now" aria-current="true">
        <?php $picture('cards'); ?>
        <div>
            <b><?php esc_html_e('Cards', 'medical-before-after-gallery'); ?></b>
            <p><?php esc_html_e('Your cases on cards, with the category and the title under the photos.', 'medical-before-after-gallery'); ?></p>
        </div>
    </div>
    <div class="medbeafgallery-gs-looks" role="radiogroup" aria-label="<?php esc_attr_e('More looks, in the Pro add-on', 'medical-before-after-gallery'); ?>">
        <?php foreach ($looks as $file => $label) : ?>
        <span class="medbeafgallery-gs-look is-pro" role="radio" aria-checked="false" aria-disabled="true"><?php $picture($file); ?><span><?php echo esc_html($label); ?><?php if (isset($for[$file])) : ?> <span class="medbeafgallery-gs-tag"><?php echo esc_html($for[$file]); ?></span><?php endif; ?></span><?php medbeafgallery_gs_tag(); ?></span>
        <?php endforeach; ?>
    </div>
    <?php
    medbeafgallery_gs_close(__('Thirteen more looks: choose one, and your own cases are in it.', 'medical-before-after-gallery'), 'https://medicalbeforeaftergallery.com/demo/', __('Look', 'medical-before-after-gallery'));
}

/** What visitors see first, and the category bar. */
function medbeafgallery_gs_part_find($values) {
    medbeafgallery_gs_open('find', __('Finding cases', 'medical-before-after-gallery'), __('What visitors see first.', 'medical-before-after-gallery'));

    medbeafgallery_gs_group(__('Visitors start with', 'medical-before-after-gallery'));
    medbeafgallery_gs_fixed(__('The cases', 'medical-before-after-gallery'), 'start-cases');
    medbeafgallery_gs_pro(__('Large body map', 'medical-before-after-gallery'), 'start-map-large');
    medbeafgallery_gs_pro(__('Body map with cases', 'medical-before-after-gallery'), 'start-map');
    medbeafgallery_gs_pro(__('Someone like you', 'medical-before-after-gallery'), 'start-match');
    medbeafgallery_gs_pro(__('Treatment hub', 'medical-before-after-gallery'), 'start-hub');
    medbeafgallery_gs_pro(__('Treatment list', 'medical-before-after-gallery'), 'start-index');
    medbeafgallery_gs_pro(__('Doctors', 'medical-before-after-gallery'), 'start-doctors');
    medbeafgallery_gs_group_end();

    $bars = array(
        'carousel' => array(__('Round pictures', 'medical-before-after-gallery'), __('Pictures in one row that scrolls sideways.', 'medical-before-after-gallery')),
        'grid'     => array(__('Boxes', 'medical-before-after-gallery'), __('Every category at once, each with its picture.', 'medical-before-after-gallery')),
        'buttons'  => array(__('Buttons', 'medical-before-after-gallery'), __('Small text buttons that wrap onto several lines.', 'medical-before-after-gallery')),
        'dropdown' => array(__('Drop-down', 'medical-before-after-gallery'), __('One compact list, good for many categories.', 'medical-before-after-gallery')),
    );
    $help = '';
    medbeafgallery_gs_group(__('Category bar', 'medical-before-after-gallery'));
    foreach (medbeafgallery_category_display_modes() as $mode => $label) {
        $bar = isset($bars[$mode]) ? $bars[$mode] : array($label, ''); // Another add-on may bring styles of its own.
        if ($mode === $values['category_display_mode']) {
            $help = $bar[1];
        }
        medbeafgallery_gs_radio('category_display_mode', $mode, $values['category_display_mode'], $bar[0], $bar[1], 'bar-' . $mode);
    }
    medbeafgallery_gs_pro(__('Photo pills', 'medical-before-after-gallery'), 'bar-photos');
    medbeafgallery_gs_pro(__('Icon pills', 'medical-before-after-gallery'), 'bar-icons');
    medbeafgallery_gs_pro(__('Tabs', 'medical-before-after-gallery'), 'bar-tabs');
    medbeafgallery_gs_pro(__('Search box', 'medical-before-after-gallery'), 'bar-search');
    medbeafgallery_gs_pro(__('Side menu', 'medical-before-after-gallery'), 'bar-menu');
    medbeafgallery_gs_group_end($help, 'medbeafgallery-gs-help-category_display_mode');

    medbeafgallery_gs_switch(
        'rollup_subcategory_counts',
        !empty($values['rollup_subcategory_counts']),
        __('Count subcategory cases toward their parent category', 'medical-before-after-gallery'),
        esc_html__('The category bars of the free plugin show no numbers. An add-on that shows them uses this.', 'medical-before-after-gallery')
    );
    medbeafgallery_gs_pro_switch(__('Button “Find by area”', 'medical-before-after-gallery'), __('Opens the body map in a window.', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('Button “Help me choose”', 'medical-before-after-gallery'), __('Opens your questions, which lead to the right treatment.', 'medical-before-after-gallery'));
    medbeafgallery_gs_close(__('A body map: visitors point at what they would like to improve and see those cases.', 'medical-before-after-gallery'), 'https://medicalbeforeaftergallery.com/demo/', __('Finding cases', 'medical-before-after-gallery'));
}

/** Pro: filters, search and sort. */
function medbeafgallery_gs_part_filters() {
    medbeafgallery_gs_open('filters', __('Filters, search and sort', 'medical-before-after-gallery'), __('Visitors see your newest cases first.', 'medical-before-after-gallery'));
    medbeafgallery_gs_group(__('Filters', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Sidebar', 'medical-before-after-gallery'), 'filter-side');
    medbeafgallery_gs_pro(__('Button', 'medical-before-after-gallery'), 'filter-button');
    medbeafgallery_gs_group_end();
    medbeafgallery_gs_group(__('Search and sort', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Search box', 'medical-before-after-gallery'), 'filter-search');
    medbeafgallery_gs_pro(__('Sort menu', 'medical-before-after-gallery'), 'filter-sort');
    medbeafgallery_gs_group_end();
    medbeafgallery_gs_close(__('Visitors choose a treatment, an age or a doctor and see only the cases that fit.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('find'), __('Filters, search and sort', 'medical-before-after-gallery'));
}

/** How cases are arranged. */
function medbeafgallery_gs_part_cases() {
    medbeafgallery_gs_open('cases', __('How cases are shown', 'medical-before-after-gallery'));
    medbeafgallery_gs_group(__('Arrangement', 'medical-before-after-gallery'));
    medbeafgallery_gs_fixed(__('Cards', 'medical-before-after-gallery'), 'layout-cards');
    medbeafgallery_gs_pro(__('Masonry', 'medical-before-after-gallery'), 'layout-masonry');
    medbeafgallery_gs_pro(__('Rows by treatment', 'medical-before-after-gallery'), 'layout-rows');
    medbeafgallery_gs_pro(__('One per row', 'medical-before-after-gallery'), 'layout-story');
    medbeafgallery_gs_pro(__('Flip wall', 'medical-before-after-gallery'), 'layout-wall');
    medbeafgallery_gs_pro(__('Open row', 'medical-before-after-gallery'), 'layout-open');
    medbeafgallery_gs_group_end();

    medbeafgallery_gs_group(__('Columns', 'medical-before-after-gallery'), 'buttons');
    medbeafgallery_gs_fixed(__('Automatic', 'medical-before-after-gallery'));
    foreach (array(1, 2, 3, 4) as $columns) {
        medbeafgallery_gs_pro(number_format_i18n($columns));
    }
    medbeafgallery_gs_group_end();

    medbeafgallery_gs_group(__('Photo shape', 'medical-before-after-gallery'), 'buttons');
    medbeafgallery_gs_fixed(__('Automatic', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Square', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Wide', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Tall', 'medical-before-after-gallery'));
    medbeafgallery_gs_group_end();
    medbeafgallery_gs_close(__('An arrangement that suits you: a few large cases, or many at a glance.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('show'), __('How cases are shown', 'medical-before-after-gallery'));
}

/** How the two photos are compared on a card. */
function medbeafgallery_gs_part_photos($values) {
    $styles = array(
        'split'   => array(__('Side by side', 'medical-before-after-gallery'), __('Both photos next to each other.', 'medical-before-after-gallery')),
        'reveal'  => array(__('Hover reveal', 'medical-before-after-gallery'), __('The before photo first. Pointing at a card, or holding it on a phone, wipes to the after photo.', 'medical-before-after-gallery')),
        'refined' => array(__('Refined', 'medical-before-after-gallery'), __('Tall photos without boxes. Pointing at a card, or holding it on a phone, wipes to the after photo.', 'medical-before-after-gallery')),
    );
    medbeafgallery_gs_open('photos', __('How photos compare', 'medical-before-after-gallery'));
    medbeafgallery_gs_group(__('On each photo', 'medical-before-after-gallery'));
    foreach ($styles as $style => $about) {
        medbeafgallery_gs_radio('card_style', $style, $values['card_style'], $about[0], $about[1], 'photo-' . $style);
    }
    medbeafgallery_gs_pro(__('After, then before', 'medical-before-after-gallery'), 'photo-after-first');
    medbeafgallery_gs_pro(__('Slider', 'medical-before-after-gallery'), 'photo-slider');
    medbeafgallery_gs_pro(__('Switch', 'medical-before-after-gallery'), 'photo-switch');
    medbeafgallery_gs_pro(__('Stacked', 'medical-before-after-gallery'), 'photo-stacked');
    medbeafgallery_gs_group_end($styles[$values['card_style']][1], 'medbeafgallery-gs-help-card_style');
    medbeafgallery_gs_pro_switch(__('Let visitors compare two cases', 'medical-before-after-gallery'));
    medbeafgallery_gs_close(__('The slider on the card itself, so visitors compare without opening the case.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('show'), __('How photos compare', 'medical-before-after-gallery'));
}

/** What stands on a card. */
function medbeafgallery_gs_part_cards() {
    medbeafgallery_gs_open('cards', __('On each card', 'medical-before-after-gallery'), __('Every card shows the category and the title.', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('Doctor', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('Facts on the photo: duration, recovery, results', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('Small photos of the other views', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('Progress photos badge', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('New badge', 'medical-before-after-gallery'));
    medbeafgallery_gs_close(__('Visitors see who treated the case and how long it took before they open it.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('show'), __('On each card', 'medical-before-after-gallery'));
}

/** The window of a case. */
function medbeafgallery_gs_part_window($values) {
    medbeafgallery_gs_open('window', __('When a case opens', 'medical-before-after-gallery'));
    medbeafgallery_gs_group(__('Window', 'medical-before-after-gallery'));
    medbeafgallery_gs_fixed(__('Standard', 'medical-before-after-gallery'), 'window-standard');
    medbeafgallery_gs_pro(__('Full screen', 'medical-before-after-gallery'), 'window-cinema');
    medbeafgallery_gs_pro(__('Comparison desk', 'medical-before-after-gallery'), 'window-desk');
    medbeafgallery_gs_pro(__('Case story', 'medical-before-after-gallery'), 'window-story');
    medbeafgallery_gs_group_end();

    medbeafgallery_gs_group(__('Around the photo', 'medical-before-after-gallery'), 'buttons');
    medbeafgallery_gs_radio('photo_backdrop', 'blur', $values['photo_backdrop'], __('Blurred photo', 'medical-before-after-gallery'));
    medbeafgallery_gs_radio('photo_backdrop', 'plain', $values['photo_backdrop'], __('Black', 'medical-before-after-gallery'));
    medbeafgallery_gs_group_end(__('What fills the space beside a photo that is narrower than the window.', 'medical-before-after-gallery'));

    medbeafgallery_gs_pro_switch(__('Patient and treatment details', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('Progress timeline', 'medical-before-after-gallery'), __('Your own photos of the healing, with their dates.', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('What to notice', 'medical-before-after-gallery'), __('Leads through the notes you put on the photos.', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro_switch(__('Booking button', 'medical-before-after-gallery'));
    medbeafgallery_gs_close(__('Everything about the case in one window, with a button to ask for an appointment.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('show'), __('When a case opens', 'medical-before-after-gallery'));
}

/** Colours. */
function medbeafgallery_gs_part_style($values) {
    $colours   = array(
        '#1d5fbf' => __('Blue', 'medical-before-after-gallery'),
        '#0f6c74' => __('Teal', 'medical-before-after-gallery'),
        '#a8813f' => __('Gold', 'medical-before-after-gallery'),
        '#8a3b5c' => __('Plum', 'medical-before-after-gallery'),
        '#4f7a63' => __('Sage', 'medical-before-after-gallery'),
        '#1f2933' => __('Ink', 'medical-before-after-gallery'),
    );
    $gradients = array(
        'linear-gradient(135deg, #667eea 0%, #764ba2 100%)' => __('Purple Blue', 'medical-before-after-gallery'),
        'linear-gradient(135deg, #f093fb 0%, #f5576c 100%)' => __('Pink Red', 'medical-before-after-gallery'),
        'linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)' => __('Blue Cyan', 'medical-before-after-gallery'),
        'linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)' => __('Green Teal', 'medical-before-after-gallery'),
        'linear-gradient(135deg, #fa709a 0%, #fee140 100%)' => __('Pink Yellow', 'medical-before-after-gallery'),
        'linear-gradient(135deg, #a8edea 0%, #fed6e3 100%)' => __('Mint Pink', 'medical-before-after-gallery'),
    );
    $dots      = static function ($list) use ($values) {
        foreach ($list as $colour => $label) {
            printf('<button type="button" class="medbeafgallery-gs-dot" data-gs-colour="%1$s" aria-pressed="%2$s" aria-label="%3$s" title="%3$s"><span style="background:%1$s"></span></button>', esc_attr($colour), $colour === $values['gallery_primary_color'] ? 'true' : 'false', esc_attr($label));
        }
    };

    medbeafgallery_gs_open('style', __('Colours and movement', 'medical-before-after-gallery'));
    medbeafgallery_gs_group(__('Style', 'medical-before-after-gallery'));
    medbeafgallery_gs_fixed(__('Clear', 'medical-before-after-gallery'), 'style-clear');
    medbeafgallery_gs_pro(__('Clinical', 'medical-before-after-gallery'), 'style-clinical');
    medbeafgallery_gs_pro(__('Luxury', 'medical-before-after-gallery'), 'style-luxury');
    medbeafgallery_gs_pro(__('Spa', 'medical-before-after-gallery'), 'style-spa');
    medbeafgallery_gs_pro(__('Midnight', 'medical-before-after-gallery'), 'style-midnight');
    medbeafgallery_gs_group_end();
    ?>
    <div class="medbeafgallery-gs-ctl">
        <h3 class="medbeafgallery-gs-label" id="medbeafgallery-gs-colour-title"><?php esc_html_e('Main colour', 'medical-before-after-gallery'); ?></h3>
        <div class="is-js" role="group" aria-labelledby="medbeafgallery-gs-colour-title">
            <div class="medbeafgallery-gs-dots">
                <?php $dots($colours); ?>
                <label class="medbeafgallery-gs-dot is-own"><input type="color" id="medbeafgallery-gs-colour-own" value="#3b82f6"><span></span><?php esc_html_e('Another colour', 'medical-before-after-gallery'); ?></label>
            </div>
            <p class="medbeafgallery-gs-say"><?php esc_html_e('Gradients', 'medical-before-after-gallery'); ?></p>
            <div class="medbeafgallery-gs-dots"><?php $dots($gradients); ?></div>
        </div>
        <p class="medbeafgallery-gs-code">
            <label for="gallery_primary_color"><?php esc_html_e('Colour code', 'medical-before-after-gallery'); ?></label>
            <input type="text" name="gallery_primary_color" id="gallery_primary_color" value="<?php echo esc_attr($values['gallery_primary_color']); ?>" spellcheck="false" autocomplete="off" dir="ltr" aria-describedby="medbeafgallery-gs-colour-say">
        </p>
        <p class="medbeafgallery-gs-say" id="medbeafgallery-gs-colour-say"><?php esc_html_e('For buttons, the chosen category and other accents. A hex code or a gradient.', 'medical-before-after-gallery'); ?></p>
        <p class="medbeafgallery-gs-wrong" id="medbeafgallery-gs-colour-wrong" role="alert"></p>
    </div>
    <?php
    medbeafgallery_gs_group(__('Dark mode', 'medical-before-after-gallery'), 'buttons');
    medbeafgallery_gs_fixed(__('Off', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('On', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Like the visitor', 'medical-before-after-gallery'));
    medbeafgallery_gs_group_end();
    medbeafgallery_gs_close(__('Finished colour styles that go with your practice, also a dark one.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('show'), __('Colours and movement', 'medical-before-after-gallery'));
}

/** Pro: several galleries. */
function medbeafgallery_gs_part_galleries() {
    medbeafgallery_gs_open('galleries', __('More galleries', 'medical-before-after-gallery'), __('Your website has one gallery. It can stand on as many pages as you like.', 'medical-before-after-gallery'));
    medbeafgallery_gs_group(__('Examples', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Home page with a body map', 'medical-before-after-gallery'), 'start-map-large');
    medbeafgallery_gs_pro(__('Smile page with large pairs', 'medical-before-after-gallery'), 'layout-story');
    medbeafgallery_gs_pro(__('A page for each doctor', 'medical-before-after-gallery'), 'start-doctors');
    medbeafgallery_gs_group_end();
    medbeafgallery_gs_close(__('A gallery for each treatment page, each with its own look.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('show'), __('More galleries', 'medical-before-after-gallery'));
}

/** Pro: watermark and covered photos. */
function medbeafgallery_gs_part_protect() {
    medbeafgallery_gs_open('protect', __('Protect photos', 'medical-before-after-gallery'));
    medbeafgallery_gs_group(__('On the photos', 'medical-before-after-gallery'));
    medbeafgallery_gs_pro(__('Watermark', 'medical-before-after-gallery'), 'protect-mark');
    medbeafgallery_gs_pro(__('Cover sensitive photos', 'medical-before-after-gallery'), 'protect-cover');
    medbeafgallery_gs_pro(__('Image protection', 'medical-before-after-gallery'), 'protect-copy');
    medbeafgallery_gs_group_end();
    medbeafgallery_gs_close(__('Your clinic\'s name on the photos visitors see. Your original photos stay as they are.', 'medical-before-after-gallery'), medbeafgallery_gs_pro_url('protect'), __('Protect photos', 'medical-before-after-gallery'));
}

/** Photo cropping, deleted cases, uninstalling. */
function medbeafgallery_gs_part_data($values) {
    medbeafgallery_gs_open('data', __('Photos & data', 'medical-before-after-gallery'));
    ?>
    <h3 class="medbeafgallery-gs-label"><?php esc_html_e('Image Cropping', 'medical-before-after-gallery'); ?></h3>
    <?php
    medbeafgallery_gs_switch(
        'cropping_enabled',
        !empty($values['cropping_enabled']),
        __('Enable image cropping for before/after images', 'medical-before-after-gallery'),
        esc_html__('Shows a cropping tool on upload and saves every before/after image at the exact Crop Width × Crop Height below, so both images stay the same size and line up in the comparison slider (originals are never changed). Leave this off only if you always upload the before and after at identical dimensions — mismatched sizes can misalign the slider.', 'medical-before-after-gallery')
    );
    ?>
    <div class="medbeafgallery-gs-sizes" id="medbeafgallery-gs-crop-sizes">
        <?php foreach (array('cropping_width' => __('Crop Width', 'medical-before-after-gallery'), 'cropping_height' => __('Crop Height', 'medical-before-after-gallery')) as $name => $label) : ?>
        <p><label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label> <span><input type="number" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($name); ?>" min="1" max="4000" step="1" required value="<?php echo esc_attr($values[$name]); ?>"> px</span></p>
        <?php endforeach; ?>
    </div>
    <h3 class="medbeafgallery-gs-label"><?php esc_html_e('Deleted Cases', 'medical-before-after-gallery'); ?></h3>
    <?php
    medbeafgallery_gs_switch(
        'delete_photos_with_case',
        !empty($values['delete_photos_with_case']),
        __('When a case is deleted permanently, also delete its photos', 'medical-before-after-gallery'),
        esc_html__('Only photos nothing else uses: never a photo another case, a category, a doctor, a page or a post still shows. When the plugin cannot tell, it keeps the photo.', 'medical-before-after-gallery') . ' '
        . esc_html__('The Cases screen asks each time you delete a case permanently, ticked as set here. Everywhere WordPress does not ask (the classic case list, Empty Trash, and the automatic emptying of the trash) this setting decides.', 'medical-before-after-gallery'),
        'medbeafgallery-delete-photos-setting' // The Cases screen links here.
    );
    ?>
    <h3 class="medbeafgallery-gs-label"><?php esc_html_e('On Uninstall', 'medical-before-after-gallery'); ?></h3>
    <?php
    medbeafgallery_gs_switch(
        'delete_data_on_uninstall',
        !empty($values['delete_data_on_uninstall']),
        __('Also delete all cases, categories and doctors when this plugin is deleted', 'medical-before-after-gallery'),
        '<strong>' . esc_html__('Leave this off unless you are sure.', 'medical-before-after-gallery') . '</strong> '
        . esc_html__('When off, deleting the plugin removes only its settings — every case and category is left untouched, so reinstalling restores your gallery. When on, deleting the plugin permanently erases your entire case library. This cannot be undone.', 'medical-before-after-gallery') . ' '
        . esc_html__('Deleting the plugin never deletes photos: they stay in your Media Library; delete them there if they should go too.', 'medical-before-after-gallery')
    );
    medbeafgallery_gs_close(__('The photo app shows you where to stand, so the after photo matches the before photo.', 'medical-before-after-gallery'), admin_url('admin.php?page=' . MEDBEAFGALLERY_PHOTO_APP_PAGE), __('Photo app', 'medical-before-after-gallery'));
}

/** "Put it on a page": block, Elementor, shortcode. Without JavaScript it stands under the settings. */
function medbeafgallery_gs_page_dialog() {
    $categories = medbeafgallery_embed_category_choices();
    ?>
    <dialog class="medbeafgallery-gs-dialog" id="medbeafgallery-gs-page" aria-labelledby="medbeafgallery-gs-page-title">
        <div class="medbeafgallery-gs-dialog-head">
            <h2 id="medbeafgallery-gs-page-title"><?php esc_html_e('Put it on a page', 'medical-before-after-gallery'); ?></h2>
            <button type="button" class="medbeafgallery-gs-btn is-js" data-gs-close><?php esc_html_e('Close', 'medical-before-after-gallery'); ?></button>
        </div>
        <section>
            <h3><?php esc_html_e('In the block editor', 'medical-before-after-gallery'); ?></h3>
            <p><?php esc_html_e('Open the page, press the plus sign and choose “Before & After Gallery”.', 'medical-before-after-gallery'); ?></p>
        </section>
        <section>
            <h3><?php esc_html_e('With Elementor', 'medical-before-after-gallery'); ?></h3>
            <p><?php esc_html_e('Drag “Before & After Gallery” onto the page.', 'medical-before-after-gallery'); ?></p>
        </section>
        <section>
            <h3><?php esc_html_e('Anywhere else', 'medical-before-after-gallery'); ?></h3>
            <p><?php esc_html_e('Paste this shortcode where the gallery should be.', 'medical-before-after-gallery'); ?></p>
            <div class="medbeafgallery-gs-which is-js">
                <p><label for="medbeafgallery-gs-which"><?php esc_html_e('Which cases', 'medical-before-after-gallery'); ?></label>
                    <select id="medbeafgallery-gs-which">
                        <option value=""><?php esc_html_e('All cases', 'medical-before-after-gallery'); ?></option>
                        <?php if ($categories) : ?>
                        <optgroup label="<?php esc_attr_e('All cases, starting with', 'medical-before-after-gallery'); ?>">
                            <?php foreach ($categories as $slug => $label) : ?>
                            <option value="start:<?php echo esc_attr($slug); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="<?php esc_attr_e('Only', 'medical-before-after-gallery'); ?>">
                            <?php foreach ($categories as $slug => $label) : ?>
                            <option value="only:<?php echo esc_attr($slug); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                    </select></p>
                <p><label for="medbeafgallery-gs-first"><?php esc_html_e('Cases at first', 'medical-before-after-gallery'); ?></label>
                    <input type="number" id="medbeafgallery-gs-first" min="1" max="100" step="1" value="6"></p>
            </div>
            <div class="medbeafgallery-gs-short">
                <code id="medbeafgallery-gs-code">[medbeafgallery]</code>
                <button type="button" class="medbeafgallery-gs-btn is-js" id="medbeafgallery-gs-copy"><?php esc_html_e('Copy', 'medical-before-after-gallery'); ?></button>
            </div>
        </section>
        <p class="medbeafgallery-gs-sub"><?php esc_html_e('One gallery per page. The block and Elementor ask the same questions.', 'medical-before-after-gallery'); ?></p>
    </dialog>
    <?php
}
