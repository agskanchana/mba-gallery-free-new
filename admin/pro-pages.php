<?php
/**
 * Two information screens about the separate Pro add-on, only while Pro is not
 * licensed: "Photo App (Pro)" and "Pro Features".
 *
 * They describe and picture the add-on. Nothing on them is a control that works
 * in this plugin, or a locked copy of one, and they ask for nothing outside this
 * site: the pictures ship with the plugin and show demo photos.
 *
 * @package MEDBEAFGALLERY_Gallery
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('MEDBEAFGALLERY_PHOTO_APP_PAGE')) {
    define('MEDBEAFGALLERY_PHOTO_APP_PAGE', 'medbeafgallery-photo-app');
}

/**
 * Where the Pro add-on's plans and prices are. Prices are never written in the
 * plugin: an installed copy would keep showing an old one.
 */
function medbeafgallery_pro_pricing_url() {
    return 'https://medicalbeforeaftergallery.com/pricing/';
}

/**
 * Add the two screens at the end of the gallery's menu.
 */
function medbeafgallery_register_pro_pages() {
    if (apply_filters('medbeafgallery_has_valid_pro_license', false)) {
        return;
    }

    add_submenu_page(
        'medbeafgallery-gallery',
        esc_html__('Photo App (Pro)', 'medical-before-after-gallery'),
        esc_html__('Photo App (Pro)', 'medical-before-after-gallery'),
        'manage_options',
        MEDBEAFGALLERY_PHOTO_APP_PAGE,
        'medbeafgallery_photo_app_page'
    );
    add_submenu_page(
        'medbeafgallery-gallery',
        esc_html__('Pro Features', 'medical-before-after-gallery'),
        esc_html__('Pro Features', 'medical-before-after-gallery'),
        'manage_options',
        'medbeafgallery-gallery-pro-features',
        'medbeafgallery_pro_features_page'
    );
}

/**
 * The two screens' stylesheet.
 */
function medbeafgallery_enqueue_pro_pages_assets($hook) {
    if (strpos($hook, MEDBEAFGALLERY_PHOTO_APP_PAGE) === false && strpos($hook, 'medbeafgallery-gallery-pro-features') === false) {
        return;
    }
    wp_enqueue_style('medbeafgallery-pro-pages', MEDBEAFGALLERY_URL . 'admin/css/pro-pages.css', array(), MEDBEAFGALLERY_VERSION);
}
add_action('admin_enqueue_scripts', 'medbeafgallery_enqueue_pro_pages_assets');

/**
 * One phone picture in a plain frame.
 *
 * @param string $file    File name in admin/images/.
 * @param string $alt     What the picture shows.
 * @param string $caption Short line under the phone; empty for none.
 */
function medbeafgallery_pro_phone($file, $alt, $caption = '') {
    ?>
    <figure class="medbeafgallery-pp-phone">
        <img src="<?php echo esc_url(MEDBEAFGALLERY_URL . 'admin/images/' . $file); ?>" alt="<?php echo esc_attr($alt); ?>" width="520" height="1125" loading="lazy" decoding="async">
        <?php if ($caption !== '') : ?>
        <figcaption><?php echo esc_html($caption); ?></figcaption>
        <?php endif; ?>
    </figure>
    <?php
}

/**
 * Buttons shared by both screens.
 *
 * @param array $second Second button: array(url, label, opens a new tab).
 */
function medbeafgallery_pro_buttons($second) {
    $new_tab = !empty($second[2]);
    ?>
    <p class="medbeafgallery-pp-actions">
        <a class="button button-primary button-large" href="<?php echo esc_url(medbeafgallery_pro_pricing_url()); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('See the Pro plan', 'medical-before-after-gallery'); ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'medical-before-after-gallery'); ?></span></a>
        <a class="button button-large" href="<?php echo esc_url($second[0]); ?>"<?php echo $new_tab ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html($second[1]); ?><?php if ($new_tab) : ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'medical-before-after-gallery'); ?></span><?php endif; ?></a>
    </p>
    <?php
}

/**
 * "Photo App (Pro)": what the add-on's phone app does.
 */
function medbeafgallery_photo_app_page() {
    $steps = array(
        array(
            __('Take the before photo', 'medical-before-after-gallery'),
            __('An outline shows where the patient should be. The app checks that the face is centred, the eyes are level and the light is good.', 'medical-before-after-gallery'),
        ),
        array(
            __('Follow the directions for the after photo', 'medical-before-after-gallery'),
            __('"Step closer", "Move left", "Turn the head slightly". The frame turns green when the position matches the before photo, and the app can take the photo by itself.', 'medical-before-after-gallery'),
        ),
        array(
            __('Check, then send', 'medical-before-after-gallery'),
            __('The two photos are lined up and cut to the same frame, ready for the slider. Send the case for review, or publish it once you confirm the patient agreed.', 'medical-before-after-gallery'),
        ),
    );
    $facts = array(
        array('smartphone', __('No app store', 'medical-before-after-gallery'), __('It opens from your own website and can be added to the Home Screen of an Android phone, iPhone or iPad. Your website needs a secure (https) address.', 'medical-before-after-gallery')),
        array('format-image', __('Already have the before photo?', 'medical-before-after-gallery'), __('Pick it from the phone, or use the one in the case on your website, and take only the after photo.', 'medical-before-after-gallery')),
        array('cloud-saved', __('Safe when the Wi-Fi drops', 'medical-before-after-gallery'), __('Photos you have taken wait in the app and are sent when the phone is online again.', 'medical-before-after-gallery')),
        array('lock', __('Photos stay between the phone and your website', 'medical-before-after-gallery'), __('Matching happens on the phone. Photos are not sent to an AI company and are not saved in the phone\'s photo gallery. The app removes its copy after your website has received it.', 'medical-before-after-gallery')),
        array('admin-users', __('For your staff', 'medical-before-after-gallery'), __('Connect a phone with a code. A photographer account can take photos and send them for review, but cannot publish.', 'medical-before-after-gallery')),
        array('visibility', __('Only the position is matched', 'medical-before-after-gallery'), __('The app never retouches skin, colour or light. If the lighting is different, it tells you.', 'medical-before-after-gallery')),
    );
    ?>
    <div class="wrap medbeafgallery-pp">
        <h1 class="medbeafgallery-pp-title"><?php echo medbeafgallery_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there. ?><?php esc_html_e('Photo app', 'medical-before-after-gallery'); ?> <span class="medbeafgallery-pp-tag"><?php esc_html_e('Pro add-on', 'medical-before-after-gallery'); ?></span></h1>

        <section class="medbeafgallery-pp-hero">
            <div>
                <h2><?php esc_html_e('After photos that match the before photo', 'medical-before-after-gallery'); ?></h2>
                <p class="medbeafgallery-pp-lead"><?php esc_html_e('Your phone shows you where to stand, so the after photo has the same distance, angle and position. No more pairs that jump when a visitor moves the slider.', 'medical-before-after-gallery'); ?></p>
                <p><?php esc_html_e('The photo app is part of the separate Pro add-on. This page only shows what it does; everything you use in the free plugin stays as it is.', 'medical-before-after-gallery'); ?></p>
                <?php medbeafgallery_pro_buttons(array(admin_url('admin.php?page=medbeafgallery-gallery-pro-features'), __('Everything in Pro', 'medical-before-after-gallery'))); ?>
            </div>
            <div class="medbeafgallery-pp-phones">
                <?php
                medbeafgallery_pro_phone('app-guide.webp', __('The app shows the before photo\'s outline over the camera and says "Step closer".', 'medical-before-after-gallery'), __('It tells you what to change', 'medical-before-after-gallery'));
                medbeafgallery_pro_phone('app-match.webp', __('The frame is green and the app says "Good, hold steady".', 'medical-before-after-gallery'), __('Green means it matches', 'medical-before-after-gallery'));
                medbeafgallery_pro_phone('app-review.webp', __('The before and after photo in one slider, cut to the same frame.', 'medical-before-after-gallery'), __('Ready for the slider', 'medical-before-after-gallery'));
                ?>
            </div>
        </section>

        <h2><?php esc_html_e('How it works', 'medical-before-after-gallery'); ?></h2>
        <ol class="medbeafgallery-pp-steps">
            <?php foreach ($steps as $step) : ?>
            <li>
                <h3><?php echo esc_html($step[0]); ?></h3>
                <p><?php echo esc_html($step[1]); ?></p>
            </li>
            <?php endforeach; ?>
        </ol>

        <h2><?php esc_html_e('Good to know', 'medical-before-after-gallery'); ?></h2>
        <ul class="medbeafgallery-pp-facts">
            <?php foreach ($facts as $fact) : ?>
            <li>
                <span class="dashicons dashicons-<?php echo esc_attr($fact[0]); ?>" aria-hidden="true"></span>
                <div>
                    <h3><?php echo esc_html($fact[1]); ?></h3>
                    <p><?php echo esc_html($fact[2]); ?></p>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <p class="medbeafgallery-pp-note"><?php esc_html_e('Views: face, smile, nose, body, hair and skin close-ups. The pictures on this page show a demo photo, not a patient.', 'medical-before-after-gallery'); ?></p>
    </div>
    <?php
}

/**
 * "Request a feature": what it is for, and a link to the form on our website. The Pro add-on
 * says the same under Help & account.
 *
 * @param string $class Class of the link.
 */
function medbeafgallery_feature_request($class) {
    ?>
    <p><?php esc_html_e('Is something missing? Tell us what would help your clinic. A short form opens on our website; nothing from your site is sent.', 'medical-before-after-gallery'); ?></p>
    <p><a class="<?php echo esc_attr($class); ?>" href="https://medicalbeforeaftergallery.com/request-a-feature/?from=free" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Request a feature', 'medical-before-after-gallery'); ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', 'medical-before-after-gallery'); ?></span></a></p>
    <?php
}

/**
 * "Pro Features": the add-on in groups and one short comparison.
 */
function medbeafgallery_pro_features_page() {
    $groups = array(
        array(
            'id'    => 'show',
            'title' => __('Show your cases', 'medical-before-after-gallery'),
            'image' => 'pro-show.webp',
            'alt'   => __('A wall of before photos with one switch that turns them all to after photos.', 'medical-before-after-gallery'),
            'items' => array(
                __('Several galleries, each with its own name and design', 'medical-before-after-gallery'),
                __('More layouts: photo wall, collage grid, open rows, scroll story and more', 'medical-before-after-gallery'),
                __('Case windows: cinema, comparison desk, case story', 'medical-before-after-gallery'),
                __('Progress timeline with your own dated photos', 'medical-before-after-gallery'),
                __('Several photo pairs per case, and markers that point out what changed', 'medical-before-after-gallery'),
            ),
        ),
        array(
            'id'    => 'find',
            'title' => __('Help visitors find the right case', 'medical-before-after-gallery'),
            'image' => 'pro-find.webp',
            'alt'   => __('A face map: the forehead is chosen and three matching cases are shown.', 'medical-before-after-gallery'),
            'items' => array(
                __('A large body map, or a dental map for dentists: choose an area and see its cases', 'medical-before-after-gallery'),
                __('Filters for age, gender, treatment, doctor or your own fields', 'medical-before-after-gallery'),
                __('"Someone like you": the closest results come first', 'medical-before-after-gallery'),
                __('Search, sorting, subcategories and links to a single case', 'medical-before-after-gallery'),
            ),
        ),
        array(
            'id'    => 'protect',
            'title' => __('Protect patients\' photos', 'medical-before-after-gallery'),
            'image' => 'pro-protect.webp',
            'alt'   => __('Blurred photos with the label "Sensitive photo, Show".', 'medical-before-after-gallery'),
            'items' => array(
                __('Your watermark on the photos visitors see; the originals are not changed', 'medical-before-after-gallery'),
                __('Sensitive photos stay covered until the visitor chooses to see them', 'medical-before-after-gallery'),
                __('Image protection against easy copying', 'medical-before-after-gallery'),
            ),
        ),
        array(
            'id'    => 'time',
            'title' => __('Save time', 'medical-before-after-gallery'),
            'image' => 'pro-time.webp',
            'alt'   => __('A gallery with one of the ready-made designs.', 'medical-before-after-gallery'),
            'items' => array(
                __('Setup guide, fourteen ready-made looks and a preview with your own cases', 'medical-before-after-gallery'),
                __('A checklist that shows what a case still needs before you publish it', 'medical-before-after-gallery'),
                __('Line up photos you already have, and make short before-and-after videos', 'medical-before-after-gallery'),
                __('No limit on cases and categories', 'medical-before-after-gallery'),
            ),
        ),
    );
    // true / false = included or not; text = shown as it is.
    $rows = array(
        array(__('Cases and categories', 'medical-before-after-gallery'), __('Up to 12 cases, 4 categories', 'medical-before-after-gallery'), __('No limit', 'medical-before-after-gallery')),
        array(__('Before and after slider, side by side and hover cards', 'medical-before-after-gallery'), true, true),
        array(__('Doctors, photo cropping, brand colour', 'medical-before-after-gallery'), true, true),
        array(__('Phone app for matching photos', 'medical-before-after-gallery'), false, true),
        array(__('Several galleries, each with its own design', 'medical-before-after-gallery'), false, true),
        array(__('More layouts, category styles and case windows', 'medical-before-after-gallery'), false, true),
        array(__('Several photo pairs and a progress timeline', 'medical-before-after-gallery'), false, true),
        array(__('Live map, filters, search and links to a case', 'medical-before-after-gallery'), false, true),
        array(__('Watermarks and covered sensitive photos', 'medical-before-after-gallery'), false, true),
        array(__('Booking button in the case window', 'medical-before-after-gallery'), false, true),
    );
    // Real, public WordPress.org reviews of the free plugin, quoted verbatim and
    // linked. Not translatable on purpose: they are quotes.
    $reviews = array(
        array('Really happy with this plugin! I run a small clinic and needed a clean way to show before-and-after results. Setup was super easy, the slider looks professional, and it works great on mobile too.', __('Anonymous reviewer', 'medical-before-after-gallery'), 'https://wordpress.org/support/topic/best-before-after-plugin-ive-tried/'),
        array('This is by far the best WordPress before and after image tool i found on the internet. Easy to use, reliable, and low impact on site.', 'yourguru16', 'https://wordpress.org/support/topic/most-complete-before-and-after-gallery-tool/'),
        array('I love how it displays on mobile, way it shows before afters with split view, before only view and after only view. just love this plugin', 'alex7087', 'https://wordpress.org/support/topic/love-it-4303/'),
    );
    $cell = static function ($value) {
        if (is_bool($value)) {
            printf(
                '<span class="dashicons dashicons-%s" aria-hidden="true"></span><span class="screen-reader-text">%s</span>',
                $value ? 'yes' : 'minus',
                $value ? esc_html__('Included', 'medical-before-after-gallery') : esc_html__('Not included', 'medical-before-after-gallery')
            );
            return;
        }
        echo esc_html($value);
    };
    ?>
    <div class="wrap medbeafgallery-pp">
        <h1 class="medbeafgallery-pp-title"><?php echo medbeafgallery_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there. ?><?php esc_html_e('Pro Features', 'medical-before-after-gallery'); ?></h1>
        <p class="medbeafgallery-pp-lead"><?php esc_html_e('Pro is a separate add-on for this plugin. Your cases, photos and settings stay where they are, and the free plugin keeps working without it.', 'medical-before-after-gallery'); ?></p>
        <?php medbeafgallery_pro_buttons(array('https://medicalbeforeaftergallery.com/demo/', __('Try the live demos', 'medical-before-after-gallery'), true)); ?>

        <section class="medbeafgallery-pp-hero">
            <div>
                <h2><?php esc_html_e('New: the photo app', 'medical-before-after-gallery'); ?></h2>
                <p class="medbeafgallery-pp-lead"><?php esc_html_e('Take the after photo with your phone. The app guides you to the same distance, angle and position as the before photo, so the pair lines up in the slider.', 'medical-before-after-gallery'); ?></p>
                <p><a href="<?php echo esc_url(admin_url('admin.php?page=' . MEDBEAFGALLERY_PHOTO_APP_PAGE)); ?>"><?php esc_html_e('See how the photo app works', 'medical-before-after-gallery'); ?></a></p>
            </div>
            <div class="medbeafgallery-pp-phones">
                <?php
                medbeafgallery_pro_phone('app-guide.webp', __('The app shows the before photo\'s outline over the camera and says "Step closer".', 'medical-before-after-gallery'));
                medbeafgallery_pro_phone('app-match.webp', __('The frame is green and the app says "Good, hold steady".', 'medical-before-after-gallery'));
                ?>
            </div>
        </section>

        <div class="medbeafgallery-pp-groups">
            <?php foreach ($groups as $group) : ?>
            <section class="medbeafgallery-pp-group" id="medbeafgallery-pp-<?php echo esc_attr($group['id']); ?>">
                <img src="<?php echo esc_url(MEDBEAFGALLERY_URL . 'admin/images/' . $group['image']); ?>" alt="<?php echo esc_attr($group['alt']); ?>" width="800" height="450" loading="lazy" decoding="async">
                <div>
                    <h2><?php echo esc_html($group['title']); ?></h2>
                    <ul>
                        <?php foreach ($group['items'] as $item) : ?>
                        <li><?php echo esc_html($item); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>
            <?php endforeach; ?>
        </div>

        <h2 id="medbeafgallery-pp-compare"><?php esc_html_e('Free and Pro', 'medical-before-after-gallery'); ?></h2>
        <table class="widefat striped medbeafgallery-pp-table" aria-labelledby="medbeafgallery-pp-compare">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Feature', 'medical-before-after-gallery'); ?></th>
                    <th scope="col"><?php esc_html_e('Free', 'medical-before-after-gallery'); ?></th>
                    <th scope="col"><?php esc_html_e('Pro add-on', 'medical-before-after-gallery'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) : ?>
                <tr>
                    <th scope="row"><?php echo esc_html($row[0]); ?></th>
                    <td><?php $cell($row[1]); ?></td>
                    <td><?php $cell($row[2]); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2><?php esc_html_e('What users say about the free plugin', 'medical-before-after-gallery'); ?></h2>
        <div class="medbeafgallery-pp-reviews">
            <?php foreach ($reviews as $review) : ?>
            <blockquote>
                <p>&ldquo;<?php echo esc_html($review[0]); ?>&rdquo;</p>
                <footer><a href="<?php echo esc_url($review[2]); ?>" target="_blank" rel="noopener noreferrer"><?php
                    /* translators: %s: reviewer's WordPress.org username */
                    echo esc_html(sprintf(__('%s on WordPress.org', 'medical-before-after-gallery'), $review[1]));
                ?></a></footer>
            </blockquote>
            <?php endforeach; ?>
        </div>

        <h2 id="medbeafgallery-pp-wish"><?php esc_html_e('Request a feature', 'medical-before-after-gallery'); ?></h2>
        <?php medbeafgallery_feature_request('button'); ?>
    </div>
    <?php
}
