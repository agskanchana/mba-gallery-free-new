<?php
/**
 * Deleting a case permanently also deletes its photos (owner decision, 22 Dec 2026).
 *
 * A patient withdraws consent, the clinic deletes the case: the photos must not
 * stay online at addresses already shared. So when a case is deleted permanently,
 * the photos the gallery holds for it go too, with Pro's watermarked and card
 * copies (Pro removes those when an attachment is deleted). Only photos nothing
 * else uses: another case (any status), a category or doctor picture, the "All"
 * picture, a featured image, a page or post, the site logo, the watermark logo.
 * When unsure, the photo is kept.
 *
 * Where there is a screen, it asks: the Cases screen's "Delete permanently" and
 * its bulk delete show a tick, ticked by default. Where WordPress asks nothing
 * (the classic list, post.php, Empty Trash, the automatic clean-up of the trash),
 * the setting under Data & Uninstall decides; it is on unless switched off.
 * Uninstalling the plugin never deletes photos.
 *
 * @package MEDBEAFGALLERY
 * @since 1.6.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The site's choice: delete a case's photos with it. On for new and existing
 * sites until someone switches it off.
 *
 * @since 1.6.0
 * @return bool
 */
function medbeafgallery_delete_photos_with_case() {
    $settings = get_option('medbeafgallery_settings', array());
    return !is_array($settings) || !array_key_exists('delete_photos_with_case', $settings) || !empty($settings['delete_photos_with_case']);
}

/**
 * The choice for deletions in this request. A screen that asked sets it;
 * otherwise the setting applies.
 *
 * Call with an argument to set it (true, false, or null to follow the setting
 * again); without one to read it.
 *
 * @since 1.6.0
 * @param bool|null $choice
 * @return bool
 */
function medbeafgallery_case_photo_choice($choice = null) {
    static $current = null;
    if (func_num_args()) {
        $current = null === $choice ? null : (bool) $choice;
    }
    return null === $current ? medbeafgallery_delete_photos_with_case() : $current;
}

/**
 * Which cases use each gallery photo: attachment ID => case IDs. Every case of
 * every status: a draft, or a case in the trash, comes back with its photos.
 * Kept for the request; worked out again when a case's photos change.
 *
 * @since 1.6.0
 * @param string $op      'get', 'reset', or 'forget' (a deleted case).
 * @param int    $case_id For 'forget'.
 * @return array<int, int[]>
 */
function medbeafgallery_case_photo_users($op = 'get', $case_id = 0) {
    static $maps = array();
    $blog = get_current_blog_id();
    if ('reset' === $op) {
        unset($maps[$blog]);
        return array();
    }
    if ('forget' === $op) {
        if (isset($maps[$blog])) {
            foreach ($maps[$blog] as $photo_id => $users) {
                $maps[$blog][$photo_id] = array_values(array_diff($users, array((int) $case_id)));
            }
        }
        return array();
    }
    if (isset($maps[$blog])) {
        return $maps[$blog];
    }

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read only while a case is deleted or a delete is confirmed.
    $cases = array_map('absint', $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'medbeafgallery_case'"));
    $map   = array();
    foreach (array_chunk($cases, 200) as $chunk) {
        update_meta_cache('post', $chunk);
        foreach ($chunk as $id) {
            foreach (medbeafgallery_case_photo_ids($id) as $photo_id) {
                $map[$photo_id][] = $id;
            }
        }
    }
    $maps[$blog] = $map;
    return $map;
}

/**
 * Cases being deleted on this request (their meta is going, which is no change of use).
 *
 * @param string $op 'add', 'remove' or 'has'.
 * @param int    $case_id
 * @return bool
 */
function medbeafgallery_case_being_deleted($op, $case_id) {
    static $ids = array();
    $key = get_current_blog_id() . ':' . (int) $case_id;
    if ('add' === $op) {
        $ids[$key] = true;
    } elseif ('remove' === $op) {
        unset($ids[$key]);
    }
    return isset($ids[$key]);
}

/**
 * A case's photos changed meanwhile: work the map out again.
 */
function medbeafgallery_case_photo_users_changed($meta_id, $object_id, $meta_key) {
    // Any field of a case (add-ons keep photos in their own fields), but not the editor's lock.
    if (!is_string($meta_key) || in_array($meta_key, array('_edit_lock', '_edit_last'), true)) {
        return;
    }
    if ('medbeafgallery_case' === get_post_type($object_id) && !medbeafgallery_case_being_deleted('has', $object_id)) {
        medbeafgallery_case_photo_users('reset');
    }
}
add_action('added_post_meta', 'medbeafgallery_case_photo_users_changed', 10, 3);
add_action('updated_post_meta', 'medbeafgallery_case_photo_users_changed', 10, 3);
add_action('deleted_post_meta', 'medbeafgallery_case_photo_users_changed', 10, 3);

/**
 * Whether any of these words appears in a page or post (not a revision, a photo
 * or a case), in a page builder's or another plugin's post data, in a widget or
 * in the theme's settings.
 *
 * @param array $needles id => array('content' => string[], 'data' => string[])
 * @return bool
 */
function medbeafgallery_photo_text_found($needles) {
    global $wpdb;
    $content = array();
    $data    = array();
    foreach ($needles as $words) {
        $content = array_merge($content, $words['content']);
        $data    = array_merge($data, $words['data']);
    }
    $like = function ($column, $words) use ($wpdb) {
        $parts = array();
        foreach (array_unique($words) as $word) {
            $parts[] = $wpdb->prepare("{$column} LIKE %s", '%' . $wpdb->esc_like($word) . '%'); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column name
        }
        return '(' . implode(' OR ', $parts) . ')';
    };
    $types = "'revision', 'attachment', 'medbeafgallery_case'";

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared above; runs only while cases are deleted.
    if ($content && $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ($types) AND " . $like('post_content', $content) . ' LIMIT 1')) {
        return true;
    }
    if (!$data) {
        return false;
    }
    if ($wpdb->get_var("SELECT m.meta_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type NOT IN ($types) AND m.meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_edit_lock') AND " . $like('m.meta_value', $data) . ' LIMIT 1')) {
        return true;
    }
    return (bool) $wpdb->get_var("SELECT option_id FROM {$wpdb->options} WHERE (option_name LIKE 'widget\\_%' OR option_name LIKE 'theme\\_mods\\_%') AND " . $like('option_value', $data) . ' LIMIT 1');
    // phpcs:enable
}

/**
 * Which photos the words find: halves the group until each hit is one photo.
 *
 * @param array $needles id => words
 * @return int[]
 */
function medbeafgallery_photo_text_hits($needles) {
    if (!$needles || !medbeafgallery_photo_text_found($needles)) {
        return array();
    }
    if (1 === count($needles)) {
        return array_keys($needles);
    }
    $half = (int) ceil(count($needles) / 2);
    return array_merge(
        medbeafgallery_photo_text_hits(array_slice($needles, 0, $half, true)),
        medbeafgallery_photo_text_hits(array_slice($needles, $half, null, true))
    );
}

/**
 * Photos a page, post, widget or theme setting shows or names: by "wp-image-ID",
 * a [gallery] list, or the file name (which finds every size and an escaped URL
 * in a page builder's data). A photo without a file name is counted as used.
 * Remembered for the request.
 *
 * @since 1.6.0
 * @param int[] $photo_ids
 * @return int[]
 */
function medbeafgallery_photos_named_elsewhere($photo_ids, $reset = false) {
    static $known = array();
    static $galleries = array();
    global $wpdb;
    $blog = get_current_blog_id();
    if ($reset) {
        unset($known[$blog], $galleries[$blog]);
        return array();
    }
    if (!isset($known[$blog])) {
        $known[$blog] = array();
    }

    if (!isset($galleries[$blog])) {
        $galleries[$blog] = array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- runs only while cases are deleted.
        $rows = $wpdb->get_col("SELECT post_content FROM {$wpdb->posts} WHERE post_type NOT IN ('revision', 'attachment', 'medbeafgallery_case') AND post_content LIKE '%[gallery%'");
        foreach ($rows as $text) {
            if (preg_match_all('/\[gallery\b([^\]]*)\]/i', $text, $found)) {
                foreach ($found[1] as $atts) {
                    if (preg_match_all('/\b(?:ids|include)\s*=\s*["\']?([0-9,\s]+)/i', $atts, $lists)) {
                        foreach ($lists[1] as $list) {
                            foreach (wp_parse_id_list($list) as $id) {
                                $galleries[$blog][$id] = true;
                            }
                        }
                    }
                }
            }
        }
    }

    $todo    = array_diff(array_map('absint', (array) $photo_ids), array_keys($known[$blog]));
    $needles = array();
    foreach ($todo as $id) {
        $file = (string) get_post_meta($id, '_wp_attached_file', true);
        $stem = preg_replace('/\.[^.]+$/', '', wp_basename($file));
        $stem = (string) preg_replace('/(?:-scaled|-rotated|-e\d{13})+$/', '', $stem);
        if ('' === $stem || isset($galleries[$blog][$id])) {
            $known[$blog][$id] = true;
            continue;
        }
        $known[$blog][$id] = false;
        $needles[$id]      = array('content' => array('wp-image-' . $id, $stem), 'data' => array($stem));
    }
    foreach (array_chunk($needles, 25, true) as $chunk) {
        foreach (medbeafgallery_photo_text_hits($chunk) as $id) {
            $known[$blog][$id] = true;
        }
    }

    $out = array();
    foreach ((array) $photo_ids as $id) {
        if (!empty($known[$blog][absint($id)])) {
            $out[] = absint($id);
        }
    }
    return $out;
}

/**
 * A page or post was saved: look again next time.
 */
function medbeafgallery_photos_named_elsewhere_reset() {
    medbeafgallery_photos_named_elsewhere(array(), true);
}
add_action('save_post', 'medbeafgallery_photos_named_elsewhere_reset');

/**
 * Of these photos, the ones something other than these cases uses.
 *
 * @since 1.6.0
 * @param int[] $photo_ids Attachment IDs.
 * @param int[] $case_ids  The cases being deleted.
 * @return int[] Attachment IDs in use elsewhere.
 */
function medbeafgallery_photos_used_elsewhere($photo_ids, $case_ids) {
    global $wpdb;
    $photo_ids = array_values(array_unique(array_filter(array_map('absint', (array) $photo_ids))));
    $case_ids  = array_values(array_unique(array_filter(array_map('absint', (array) $case_ids))));
    if (!$photo_ids) {
        return array();
    }
    $used = array();

    // Another case, in any state.
    $users = medbeafgallery_case_photo_users();
    foreach ($photo_ids as $photo_id) {
        if (isset($users[$photo_id]) && array_diff($users[$photo_id], $case_ids)) {
            $used[] = $photo_id;
        }
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- integer lists and placeholders only; runs only while cases are deleted.
    $in       = implode(',', $photo_ids);
    $not_mine = $case_ids ? ' AND post_id NOT IN (' . implode(',', $case_ids) . ')' : '';

    // Category pictures, doctor portraits, add-ons' term pictures (Pro: category icons):
    // any term field holding the photo's ID, so an add-on that does not say which
    // fields hold photos (Pro before 1.7.0) never loses one.
    $used = array_merge($used, $wpdb->get_col("SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_value IN ($in)"));

    // Site-wide pictures: the "All" tile, the watermark logo, the site logo and icon.
    $settings = get_option('medbeafgallery_settings', array());
    $used[]   = get_option('medbeafgallery_all_category_image', 0);
    $used[]   = is_array($settings) && isset($settings['watermark_image']) ? $settings['watermark_image'] : 0;
    $used[]   = get_theme_mod('custom_logo', 0);
    $used[]   = get_option('site_icon', 0);

    // The featured image of any post, in any state.
    $used = array_merge($used, $wpdb->get_col("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ($in){$not_mine}"));

    // Attached to (uploaded from) another post or case.
    $not_cases = $case_ids ? ' AND post_parent NOT IN (' . implode(',', $case_ids) . ')' : '';
    $used      = array_merge($used, $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE ID IN ($in) AND post_parent > 0{$not_cases}"));
    // phpcs:enable

    // Shown in a page or post, named in a page builder's data, a widget or the theme's settings.
    $used = array_map('absint', $used);
    $used = array_merge($used, medbeafgallery_photos_named_elsewhere(array_diff($photo_ids, $used)));

    /**
     * Photos that must outlive the deleted cases because something else uses them.
     * Add the IDs another plugin uses by ID alone (a shop's product gallery, say).
     *
     * @since 1.6.0
     * @param int[] $used      Attachment IDs in use elsewhere.
     * @param int[] $photo_ids The photos the cases hold.
     * @param int[] $case_ids  The cases being deleted.
     */
    $used = (array) apply_filters('medbeafgallery_photos_used_elsewhere', $used, $photo_ids, $case_ids);

    return array_values(array_intersect($photo_ids, array_unique(array_filter(array_map('absint', $used)))));
}

/**
 * The photos that go if these cases are deleted together, with their photos.
 *
 * @since 1.6.0
 * @param int[] $case_ids Case IDs.
 * @return int[] Attachment IDs.
 */
function medbeafgallery_case_photos_to_delete($case_ids) {
    $case_ids = array_values(array_unique(array_filter(array_map('absint', (array) $case_ids))));
    $photos   = array();
    foreach ($case_ids as $case_id) {
        if ('medbeafgallery_case' === get_post_type($case_id)) {
            $photos = array_merge($photos, medbeafgallery_case_photo_ids($case_id));
        }
    }
    $photos = array_values(array_unique($photos));
    $photos = array_values(array_filter($photos, function ($photo_id) {
        if ('attachment' !== get_post_type($photo_id)) {
            return false;
        }
        // Someone who may not delete the photo never deletes it with a case. Nobody
        // signed in (WordPress's own clean-up of the trash, WP-CLI) follows the setting.
        return !get_current_user_id() || current_user_can('delete_post', $photo_id);
    }));
    $photos = array_values(array_diff($photos, medbeafgallery_photos_used_elsewhere($photos, $case_ids)));

    /**
     * The photos deleted together with these cases.
     *
     * @since 1.6.0
     * @param int[] $photos   Attachment IDs.
     * @param int[] $case_ids The cases being deleted.
     */
    return array_values(array_unique(array_filter(array_map('absint', (array) apply_filters('medbeafgallery_case_photos_to_delete', $photos, $case_ids)))));
}

/**
 * Photos waiting to be deleted once their case is gone, and how many went.
 *
 * @param string     $op      'add' (case, photos), 'take' (case), 'deleted' (adds
 *                            $photos as a number), 'count' or 'reset'.
 * @param int        $case_id
 * @param int[]|null $photos
 * @return mixed
 */
function medbeafgallery_case_photo_queue($op, $case_id = 0, $photos = null) {
    static $queue = array();
    static $deleted = 0;
    $key = get_current_blog_id() . ':' . (int) $case_id;
    switch ($op) {
        case 'add':
            $queue[$key] = (array) $photos;
            return null;
        case 'take':
            $out = isset($queue[$key]) ? $queue[$key] : array();
            unset($queue[$key]);
            return $out;
        case 'deleted':
            $deleted += (int) $photos;
            return $deleted;
        case 'count':
            return $deleted;
        case 'reset':
            $deleted = 0;
            return 0;
    }
    return null;
}

/**
 * Whether photos may go with a case on this request at all.
 */
function medbeafgallery_case_photo_deletion_allowed() {
    // Uninstalling deletes cases (when asked to) but never photos.
    if (did_action('pre_uninstall_plugin')) {
        return false;
    }
    // A deleted account keeps the gallery's photos (medbeafgallery_keep_photos_of_deleted_user()).
    if (did_action('delete_user') || did_action('wpmu_delete_user')) {
        return false;
    }
    return medbeafgallery_case_photo_choice();
}

/**
 * Before WordPress deletes a case (its photo fields are still there): note which
 * photos go with it.
 *
 * @param int     $post_id
 * @param WP_Post $post
 */
function medbeafgallery_plan_case_photo_deletion($post_id, $post = null) {
    $post = $post instanceof WP_Post ? $post : get_post($post_id);
    if (!$post || 'medbeafgallery_case' !== $post->post_type) {
        return;
    }
    medbeafgallery_case_being_deleted('add', $post_id);
    if (!medbeafgallery_case_photo_deletion_allowed()) {
        return;
    }
    $photos = medbeafgallery_case_photos_to_delete(array((int) $post_id));
    if ($photos) {
        medbeafgallery_case_photo_queue('add', $post_id, $photos);
    }
}
add_action('before_delete_post', 'medbeafgallery_plan_case_photo_deletion', 20, 2);

/**
 * The case is gone: delete its photos. WordPress deletes each file and its sizes,
 * and Pro its watermarked and card copies (delete_attachment).
 *
 * @param int     $post_id
 * @param WP_Post $post
 */
function medbeafgallery_delete_planned_case_photos($post_id, $post = null) {
    if (!medbeafgallery_case_being_deleted('has', $post_id)) {
        return;
    }
    medbeafgallery_case_being_deleted('remove', $post_id);
    medbeafgallery_case_photo_users('forget', $post_id);
    $photos = medbeafgallery_case_photo_queue('take', $post_id);
    if (!$photos) {
        return;
    }
    $count = 0;
    foreach ($photos as $photo_id) {
        if ('attachment' === get_post_type($photo_id) && wp_delete_attachment($photo_id, true)) {
            $count++;
        }
    }
    medbeafgallery_case_photo_queue('deleted', 0, $count);

    /**
     * Photos were deleted together with their case.
     *
     * @since 1.6.0
     * @param int[] $photos  Attachment IDs.
     * @param int   $post_id The deleted case.
     */
    do_action('medbeafgallery_case_photos_deleted', $photos, (int) $post_id);
}
add_action('deleted_post', 'medbeafgallery_delete_planned_case_photos', 10, 2);

/**
 * Settings URL (Data & Uninstall).
 *
 * @since 1.6.0
 * @return string
 */
function medbeafgallery_photo_deletion_settings_url() {
    /**
     * Where the setting is (the Pro add-on moves the settings into its workspace).
     *
     * @since 1.6.0
     * @param string $url
     */
    return (string) apply_filters('medbeafgallery_photo_deletion_settings_url', admin_url('admin.php?page=medbeafgallery-gallery#medbeafgallery-delete-photos-setting'));
}

/**
 * The classic case list's trash view says what happens: WordPress asks nothing there.
 */
function medbeafgallery_classic_trash_photo_notice() {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check
    $status = isset($_GET['post_status']) ? sanitize_key(wp_unslash($_GET['post_status'])) : '';
    if (!$screen || 'edit-medbeafgallery_case' !== $screen->id || 'trash' !== $status) {
        return;
    }
    $text = medbeafgallery_delete_photos_with_case()
        ? __('Deleting cases here permanently also deletes their photos that nothing else uses (no other case, category, doctor, page or post).', 'medical-before-after-gallery')
        : __('Deleting cases here permanently keeps their photos in the Media Library.', 'medical-before-after-gallery');
    $link = current_user_can('manage_options')
        ? ' <a href="' . esc_url(medbeafgallery_photo_deletion_settings_url()) . '">' . esc_html__('Change this in the gallery settings', 'medical-before-after-gallery') . '</a>'
        : '';
    echo '<div class="notice notice-info medbeafgallery-trash-photos-note"><p>' . esc_html($text) . $link . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is escaped above
}
add_action('admin_notices', 'medbeafgallery_classic_trash_photo_notice');
