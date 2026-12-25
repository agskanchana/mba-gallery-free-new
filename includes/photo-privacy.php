<?php
/**
 * Keeps patient photos that the gallery does not show out of WordPress's own
 * public places.
 *
 * WordPress treats an image that is attached to nothing as published: anyone can
 * list it at /wp-json/wp/v2/media and open it at ?attachment_id=…. That is fine
 * for a site's pictures, not for a photo of an unpublished case, a rejected shot
 * or a case that was deleted. Photos a published case shows are left alone (except
 * photos with privacy covers, whose original file is uncovered), and people who
 * may use the Media Library see everything as before.
 *
 * This hides the photos; it does not move them. A file's direct address still
 * works for someone who already has it.
 *
 * @package MEDBEAFGALLERY
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The photos of one case.
 *
 * @param int  $case_id Case ID.
 * @param bool $shown   Only the ones the gallery shows (an extra view needs both photos).
 * @return int[] Attachment IDs.
 */
function medbeafgallery_case_photo_ids($case_id, $shown = false) {
    $ids = array(
        (int) get_post_meta($case_id, '_medbeafgallery_main_before_image', true),
        (int) get_post_meta($case_id, '_medbeafgallery_main_after_image', true),
    );

    $pairs = get_post_meta($case_id, '_medbeafgallery_additional_image_pairs', true);
    foreach (is_array($pairs) ? $pairs : array() as $pair) {
        if (!is_array($pair)) {
            continue;
        }
        $before = !empty($pair['before_id']) ? $pair['before_id'] : (!empty($pair['before_image']) ? $pair['before_image'] : 0);
        $after  = !empty($pair['after_id']) ? $pair['after_id'] : (!empty($pair['after_image']) ? $pair['after_image'] : 0);
        if (!$shown || ($before && $after)) {
            $ids[] = (int) $before;
            $ids[] = (int) $after;
        }
    }

    /**
     * Add-ons add the photos they keep in a case (Pro: progress stages).
     *
     * @param int[] $ids     Attachment IDs.
     * @param int   $case_id Case ID.
     * @param bool  $shown   Whether only photos visitors can see are wanted.
     */
    $ids = apply_filters('medbeafgallery_case_photo_ids', $ids, $case_id, $shown);

    return array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
}

/**
 * Patients' photos that no published case shows, as attachment IDs: photos of drafts, replaced
 * shots, photos left behind by a deleted case.
 *
 * Worked out once per request, and only for requests that could reveal one.
 *
 * @since 1.6.0
 * @return int[]
 */
function medbeafgallery_unpublished_photo_ids() {
    static $cache = array();
    $blog = get_current_blog_id();
    if (isset($cache[$blog])) {
        return $cache[$blog];
    }

    global $wpdb;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- read once per request, only on the requests guarded below.
    $cases  = $wpdb->get_results("SELECT ID, post_status, post_password FROM {$wpdb->posts} WHERE post_type = 'medbeafgallery_case' AND post_status <> 'auto-draft'");
    $known  = array();
    $public = array();
    update_meta_cache('post', wp_list_pluck($cases, 'ID'));
    foreach ($cases as $case) {
        $known = array_merge($known, medbeafgallery_case_photo_ids((int) $case->ID));
        if ('publish' === $case->post_status && '' === (string) $case->post_password) {
            $public = array_merge($public, medbeafgallery_case_photo_ids((int) $case->ID, true));
        }
    }

    // Attached to a case without being one of its photos (a replaced shot, a retake waiting for review).
    $known = array_merge($known, $wpdb->get_col("SELECT a.ID FROM {$wpdb->posts} a INNER JOIN {$wpdb->posts} c ON c.ID = a.post_parent WHERE a.post_type = 'attachment' AND c.post_type = 'medbeafgallery_case'"));

    // Marked as a patient photo: cropped in the case editor, or left behind by a deleted case.
    $markers = array_filter(array_map('strval', (array) apply_filters('medbeafgallery_case_photo_markers', array('_medbeafgallery_cropped_image', '_medbeafgallery_case_photo'))));
    if ($markers) {
        $holders = implode(',', array_fill(0, count($markers), '%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $holders is a list of %s.
        $known = array_merge($known, $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($holders)", array_values($markers))));
    }

    // Also the featured image of something published: the site itself shows it.
    $public = array_merge($public, $wpdb->get_col("SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_thumbnail_id' AND p.post_status = 'publish'"));
    // phpcs:enable

    $cache[$blog] = array_values(array_filter(array_diff(array_unique(array_map('absint', $known)), array_map('absint', $public))));

    return $cache[$blog];
}

/**
 * Every gallery photo that visitors are not shown, as attachment IDs.
 */
function medbeafgallery_private_photo_ids() {
    static $cache = array();
    $blog = get_current_blog_id();
    if (isset($cache[$blog])) {
        return $cache[$blog];
    }

    // Also photos with privacy covers (Pro add-on): here the original, uncovered file
    // would be linked, even when a published case shows the covered copy.
    $private = array_unique(array_merge(medbeafgallery_unpublished_photo_ids(), medbeafgallery_covered_photo_ids()));

    /**
     * Gallery photos hidden from visitors in WordPress's media list and attachment pages.
     *
     * @param int[] $private Attachment IDs.
     */
    $cache[$blog] = array_values(array_filter(array_map('absint', (array) apply_filters('medbeafgallery_private_photo_ids', array_values($private)))));

    return $cache[$blog];
}

/**
 * The photos a case had when this request began. Moving one of them inside the case (from an
 * extra view to the main photos, say) is not adding a photo.
 *
 * @since 1.6.0
 * @param int $case_id Case ID.
 * @return int[]
 */
function medbeafgallery_case_photos_so_far($case_id) {
    static $photos = array();
    if (!isset($photos[$case_id])) {
        $photos[$case_id] = medbeafgallery_case_photo_ids($case_id);
    }

    return $photos[$case_id];
}

/**
 * Whether the current person may put a photo into a case.
 *
 * The case editor sends a photo's number, and any number can be typed in. The photos of a case
 * the person cannot edit (a colleague's draft, a case that was deleted) are not theirs to open,
 * and in a case of their own they could.
 *
 * @since 1.6.0
 * @param int $photo_id Attachment ID.
 * @param int $case_id  Case ID.
 * @return bool
 */
function medbeafgallery_user_may_use_photo($photo_id, $case_id) {
    $photo_id = absint($photo_id);
    if (!$photo_id
        || in_array($photo_id, medbeafgallery_case_photos_so_far((int) $case_id), true)
        || ($case_id && (int) wp_get_post_parent_id($photo_id) === (int) $case_id)
        || current_user_can('edit_post', $photo_id)) {
        return true;
    }

    // Anything else comes from the Media Library, where a patient's unpublished photo is off limits.
    return current_user_can('upload_files') && !in_array($photo_id, medbeafgallery_unpublished_photo_ids(), true);
}

/**
 * Whether this visitor must not be shown the attachment.
 */
function medbeafgallery_hides_photo($attachment_id) {
    return !current_user_can('upload_files') && in_array((int) $attachment_id, medbeafgallery_private_photo_ids(), true);
}

/**
 * /wp/v2/media: leave them out of the list. An "include" list wins over
 * "post__not_in" in WP_Query, so it is shortened instead.
 */
function medbeafgallery_hide_photos_from_media_list($args) {
    if (current_user_can('upload_files')) {
        return $args;
    }
    $private = medbeafgallery_private_photo_ids();
    if (!$private) {
        return $args;
    }
    if (!empty($args['post__in'])) {
        $args['post__in'] = array_values(array_diff(array_map('absint', (array) $args['post__in']), $private)) ?: array(0);
    } else {
        $args['post__not_in'] = array_merge(isset($args['post__not_in']) ? (array) $args['post__not_in'] : array(), $private);
    }
    return $args;
}
add_filter('rest_attachment_query', 'medbeafgallery_hide_photos_from_media_list', 20);

/**
 * /wp/v2/media/<id>: answer as if the photo did not exist.
 */
function medbeafgallery_hide_photo_from_media_item($response, $handler, $request) {
    if (is_wp_error($response) || !$request instanceof WP_REST_Request || !in_array($request->get_method(), array('GET', 'HEAD'), true)) {
        return $response;
    }
    if (preg_match('#^/wp/v2/media/(\d+)/?$#', $request->get_route(), $match) && medbeafgallery_hides_photo((int) $match[1])) {
        return new WP_Error('rest_post_invalid_id', __('Invalid post ID.', 'medical-before-after-gallery'), array('status' => 404));
    }
    return $response;
}
add_filter('rest_request_before_callbacks', 'medbeafgallery_hide_photo_from_media_item', 10, 3);

/**
 * Attachment pages (?attachment_id=…): not found. Runs before WordPress's
 * canonical redirect, which would send the visitor to the file itself.
 */
function medbeafgallery_hide_photo_page() {
    if (!is_attachment() || !medbeafgallery_hides_photo(get_queried_object_id())) {
        return;
    }
    global $wp_query;
    remove_action('template_redirect', 'redirect_canonical');
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
}
add_action('template_redirect', 'medbeafgallery_hide_photo_page', 0);

/**
 * oEmbed answers for an attachment page carry its picture.
 */
function medbeafgallery_hide_photo_embed($post_id) {
    return $post_id && 'attachment' === get_post_type($post_id) && medbeafgallery_hides_photo($post_id) ? 0 : $post_id;
}
add_filter('oembed_request_post_id', 'medbeafgallery_hide_photo_embed');

/**
 * Deleting a case leaves its photos in the Media Library, attached to nothing.
 * Mark them, so they stay hidden from visitors.
 */
function medbeafgallery_mark_photos_of_deleted_case($post_id) {
    if ('medbeafgallery_case' !== get_post_type($post_id)) {
        return;
    }
    $attached = get_posts(array(
        'post_type'   => 'attachment',
        'post_status' => 'any',
        'post_parent' => $post_id,
        'numberposts' => -1,
        'fields'      => 'ids',
    ));
    foreach (array_unique(array_merge(medbeafgallery_case_photo_ids($post_id), $attached)) as $photo_id) {
        if ('attachment' === get_post_type($photo_id)) {
            update_post_meta($photo_id, '_medbeafgallery_case_photo', '1');
        }
    }
}
add_action('before_delete_post', 'medbeafgallery_mark_photos_of_deleted_case');

/**
 * The gallery's own images that one person uploaded: photos a case uses, photos
 * attached to a case or marked as patient photos, category pictures and doctor
 * portraits. WordPress deletes everything a person uploaded when their account
 * is deleted with "Delete all content", including the photos of live cases;
 * these are kept instead (see medbeafgallery_keep_photos_of_deleted_user()).
 *
 * @since 1.6.0
 * @param int $user_id User ID.
 * @return int[] Attachment IDs owned by that user.
 */
function medbeafgallery_user_gallery_photo_ids($user_id) {
    global $wpdb;
    $user_id = absint($user_id);
    if (!$user_id) {
        return array();
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- runs only while an account is deleted or its deletion is confirmed.
    $owned = $wpdb->get_results($wpdb->prepare("SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_author = %d", $user_id));
    if (!$owned) {
        return array();
    }
    $owned_ids = array_map('absint', wp_list_pluck($owned, 'ID'));
    $keep      = array();

    // Attached to a case.
    $parents = array_values(array_unique(array_filter(array_map('absint', wp_list_pluck($owned, 'post_parent')))));
    $cases   = array();
    foreach (array_chunk($parents, 500) as $chunk) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- integers only.
        $cases = array_merge($cases, array_map('absint', $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'medbeafgallery_case' AND ID IN (" . implode(',', $chunk) . ')')));
    }
    foreach ($owned as $attachment) {
        if (in_array((int) $attachment->post_parent, $cases, true)) {
            $keep[] = (int) $attachment->ID;
        }
    }

    // Marked as a patient photo (cropped in the case editor, left by a deleted case, taken with an add-on's app).
    $markers = array_values(array_filter(array_map('strval', (array) apply_filters('medbeafgallery_case_photo_markers', array('_medbeafgallery_cropped_image', '_medbeafgallery_case_photo')))));
    if ($markers) {
        $holders = implode(',', array_fill(0, count($markers), '%s'));
        foreach (array_chunk($owned_ids, 500) as $chunk) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $holders is a list of %s, the IDs are integers.
            $keep = array_merge($keep, $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($holders) AND post_id IN (" . implode(',', $chunk) . ')', $markers)));
        }
    }

    // Used by a case, in any state (a draft or a case in the trash comes back with its photos).
    $all_cases = array_map('absint', $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'medbeafgallery_case' AND post_status <> 'auto-draft'"));
    $used      = array();
    foreach (array_chunk($all_cases, 200) as $chunk) {
        update_meta_cache('post', $chunk);
        foreach ($chunk as $case_id) {
            $used = array_merge($used, medbeafgallery_case_photo_ids($case_id));
        }
    }

    // Category pictures and doctor portraits, and the "All" tile.
    $term_keys = array_values(array_filter(array_map('strval', (array) apply_filters('medbeafgallery_gallery_image_term_meta_keys', array('medbeafgallery_category_image', 'medbeafgallery_doctor_photo')))));
    if ($term_keys) {
        $holders = implode(',', array_fill(0, count($term_keys), '%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $holders is a list of %s.
        $used = array_merge($used, $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ($holders)", $term_keys)));
    }
    $used[] = get_option('medbeafgallery_all_category_image', '');
    // phpcs:enable

    $keep = array_merge($keep, array_intersect($owned_ids, array_map('absint', $used)));

    /**
     * Images of this person's that the gallery needs and that must outlive the account.
     *
     * @since 1.6.0
     * @param int[] $keep    Attachment IDs.
     * @param int   $user_id User ID.
     */
    $keep = (array) apply_filters('medbeafgallery_user_gallery_photo_ids', array_values(array_unique(array_map('absint', $keep))), $user_id);

    return array_values(array_intersect($owned_ids, array_unique(array_filter(array_map('absint', $keep)))));
}

/**
 * Who receives the gallery photos of a deleted account: the person deleting it,
 * else (WP-CLI, a scheduled clean-up) the first administrator. 0 = nobody, which
 * still keeps them: WordPress deletes only what the deleted account owns.
 *
 * @since 1.6.0
 * @param int $user_id The account being deleted.
 * @return int
 */
function medbeafgallery_gallery_photos_new_owner($user_id) {
    $user_id = (int) $user_id;
    $owner   = (int) get_current_user_id();
    if ($owner && $owner !== $user_id) {
        return $owner;
    }
    $admins = get_users(array('role' => 'administrator', 'exclude' => array($user_id), 'orderby' => 'ID', 'order' => 'ASC', 'number' => 1, 'fields' => 'ID'));
    if ($admins) {
        return (int) $admins[0];
    }
    if (is_multisite()) {
        foreach (get_super_admins() as $login) {
            $super = get_user_by('login', $login);
            if ($super && (int) $super->ID !== $user_id) {
                return (int) $super->ID;
            }
        }
    }
    return 0;
}

/**
 * Give one account's gallery photos (and, when asked, its cases) to someone else.
 *
 * @since 1.6.0
 * @param int  $user_id    The account being deleted.
 * @param bool $with_cases Also its cases (a network deletion removes every post of the account).
 * @return int[] The IDs that changed owner.
 */
function medbeafgallery_give_away_gallery_photos($user_id, $with_cases = false) {
    global $wpdb;
    $user_id = absint($user_id);
    $ids     = medbeafgallery_user_gallery_photo_ids($user_id);
    if ($with_cases) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $ids = array_merge($ids, array_map('absint', $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'medbeafgallery_case' AND post_author = %d", $user_id))));
    }
    $ids = array_values(array_unique(array_filter($ids)));
    if (!$ids) {
        return array();
    }
    $owner = medbeafgallery_gallery_photos_new_owner($user_id);
    foreach (array_chunk($ids, 500) as $chunk) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- integers only.
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->posts} SET post_author = %d WHERE post_author = %d AND ID IN (" . implode(',', $chunk) . ')', $owner, $user_id));
    }
    foreach ($ids as $id) {
        clean_post_cache($id);
    }

    /**
     * Gallery photos of a deleted account were given to another account.
     *
     * @since 1.6.0
     * @param int[] $ids     Attachment (and case) IDs.
     * @param int   $user_id The deleted account.
     * @param int   $owner   The new owner (0 = none).
     */
    do_action('medbeafgallery_gallery_photos_kept', $ids, $user_id, $owner);
    return $ids;
}

/**
 * "Delete all content" must not take the gallery's photos with it. Runs before
 * WordPress deletes anything (wp_delete_user() fires delete_user first). With
 * "Attribute all content to…" WordPress gives everything to that person itself.
 *
 * @since 1.6.0
 */
function medbeafgallery_keep_photos_of_deleted_user($user_id, $reassign = null, $user = null) {
    if (null !== $reassign) {
        return;
    }
    medbeafgallery_give_away_gallery_photos($user_id);
}
add_action('delete_user', 'medbeafgallery_keep_photos_of_deleted_user', 5, 3);

/**
 * Deleting an account from a whole network removes everything it owns on every
 * site (wpmu_delete_user() takes no "attribute to" choice for posts it still
 * owns), cases included. Keep the gallery's photos and cases on each site.
 *
 * @since 1.6.0
 */
function medbeafgallery_keep_photos_of_network_user($user_id, $user = null) {
    foreach (get_blogs_of_user($user_id, true) as $blog) {
        switch_to_blog($blog->userblog_id);
        medbeafgallery_give_away_gallery_photos($user_id, true);
        restore_current_blog();
    }
}
add_action('wpmu_delete_user', 'medbeafgallery_keep_photos_of_network_user', 5, 2);

/**
 * Say so on the "Delete Users" confirmation screen, one line per person with photos.
 *
 * @since 1.6.0
 * @param WP_User $current_user The person deleting.
 * @param int[]   $user_ids     The accounts being deleted.
 */
function medbeafgallery_delete_user_form_note($current_user, $user_ids) {
    $lines = array();
    foreach (array_map('absint', (array) $user_ids) as $user_id) {
        $user = get_userdata($user_id);
        if (!$user) {
            continue;
        }
        $count = 0;
        if (is_network_admin()) {
            foreach (get_blogs_of_user($user_id, true) as $blog) {
                switch_to_blog($blog->userblog_id);
                $count += count(medbeafgallery_user_gallery_photo_ids($user_id));
                restore_current_blog();
            }
        } else {
            $count = count(medbeafgallery_user_gallery_photo_ids($user_id));
        }
        if ($count) {
            $lines[] = sprintf(
                /* translators: 1: user name, 2: number of photos. */
                _n('%1$s uploaded %2$s photo that the before and after gallery uses. It is kept, also with “Delete all content”, and given to you.', '%1$s uploaded %2$s photos that the before and after gallery uses. They are kept, also with “Delete all content”, and given to you.', $count, 'medical-before-after-gallery'),
                $user->display_name,
                number_format_i18n($count)
            );
        }
    }
    if ($lines) {
        echo '<div class="notice notice-info inline medbeafgallery-keep-photos-note"><p>' . implode('</p><p>', array_map('esc_html', $lines)) . '</p></div>';
    }
}
add_action('delete_user_form', 'medbeafgallery_delete_user_form_note', 10, 2);
