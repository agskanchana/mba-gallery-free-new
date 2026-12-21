<?php
/**
 * Keeps patient photos that the gallery does not show out of WordPress's own
 * public places.
 *
 * WordPress treats an image that is attached to nothing as published: anyone can
 * list it at /wp-json/wp/v2/media and open it at ?attachment_id=…. That is fine
 * for a site's pictures, not for a photo of an unpublished case, a rejected shot
 * or a case that was deleted. Photos a published case shows are left alone, and
 * people who may use the Media Library see everything as before.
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
 * Every gallery photo that visitors are not shown, as attachment IDs.
 *
 * Worked out once per request, and only for requests that could reveal one.
 */
function medbeafgallery_private_photo_ids() {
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

    $private = array_diff(array_unique(array_map('absint', $known)), array_map('absint', $public));

    /**
     * Gallery photos hidden from visitors in WordPress's media list and attachment pages.
     *
     * @param int[] $private Attachment IDs.
     */
    $cache[$blog] = array_values(array_filter(array_map('absint', (array) apply_filters('medbeafgallery_private_photo_ids', array_values($private)))));

    return $cache[$blog];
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
