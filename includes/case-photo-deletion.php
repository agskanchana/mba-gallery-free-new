<?php
/**
 * Deleting a case permanently also deletes its photos (owner decision, 22 Dec 2026).
 *
 * A patient withdraws consent, the clinic deletes the case: the photos must not
 * stay online at addresses already shared. So when a case is deleted permanently,
 * the photos the gallery holds for it go too, with Pro's watermarked and card
 * copies (Pro removes those when an attachment is deleted). Only photos nothing
 * else uses: another case (any status), a category or doctor picture, the "All"
 * picture, a featured image, a page or post that shows or names the photo, a
 * widget, the site logo, the watermark logo. When unsure, the photo is kept.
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
 * How a photo can be named in a text: words for the database's first look, and
 * the pattern that decides.
 *
 * A text names the photo with its number ("wp-image-12"), with its address or
 * path from the month's folder on (any size of it; "/" also as a page builder's
 * data or a link's address writes it), or with its file name alone in quotes.
 * The words "before" and "after" in a sentence do not name before.jpg, and
 * neither does before.jpg from another month's folder.
 *
 * @param int $photo_id
 * @return array|null array(words, pattern); null when the photo has no file name.
 */
function medbeafgallery_photo_text_signs($photo_id) {
    $file = (string) get_post_meta($photo_id, '_wp_attached_file', true);
    $name = wp_basename($file);
    $stem = (string) preg_replace('/(?:-scaled|-rotated|-e\d{10,13})+$/', '', (string) preg_replace('/\.[^.]+$/', '', $name));
    if ('' === $stem) {
        return null;
    }

    // As it stands, in an address, and in JSON (letters with accents).
    $spellings = array_unique(array($stem, rawurlencode($stem), trim((string) wp_json_encode($stem), '"')));
    $words     = array('wp-image-' . $photo_id);
    foreach ($spellings as $spelling) {
        if (strlen($stem) > 5 && preg_match('/\d/', $stem)) {
            $words[] = $spelling; // IMG_1234: rare enough on its own.
        } else {
            array_push($words, '/' . $spelling, '%2F' . $spelling, '"' . $spelling, "'" . $spelling);
        }
    }

    $quote = function ($text) {
        return preg_quote($text, '~');
    };
    $slash = '(?:\\\\*/|%2F)';
    $types = array_unique(array_merge(array(strtolower((string) pathinfo($name, PATHINFO_EXTENSION))), array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic')));
    $names = '(?:' . implode('|', array_map($quote, $spellings)) . ')(?:-pdf|-\d+x\d+|-scaled|-rotated|-e\d{10,13}|@\d+x)*\.(?:' . implode('|', array_map($quote, array_filter($types))) . ')(?![\w-])';
    // The month's folder. An uploads folder without months, or a file kept somewhere else: any folder.
    $dir    = preg_match('~^(?:[a-z]:|/)|://~i', $file) || !strpos($file, '/') ? '' : dirname($file);
    $folder = '' === $dir ? '' : '(?:(?<![\w-])|(?<=%2F))' . implode($slash, array_map($quote, explode('/', $dir)));

    return array($words, '~wp-image-' . (int) $photo_id . '(?!\d)|' . $folder . $slash . $names . '|["\']' . $names . '\\\\*["\']~i');
}

/**
 * Where pages, posts, page builders' and other plugins' post data, widgets and
 * the theme's settings name these photos. Remembered for the request.
 *
 * Not looked at: revisions, media entries and cases (their photos have fields of
 * their own). A photo without a file name counts as used.
 *
 * @since 1.6.0
 * @param int[] $photo_ids Attachment IDs.
 * @param bool  $reset     Forget what is remembered.
 * @return array<int, array[]> Attachment ID => places (type, id), five at most; only photos that are named somewhere.
 */
function medbeafgallery_photos_named_elsewhere($photo_ids, $reset = false) {
    static $known = array();
    static $lists = array();
    global $wpdb;
    $blog = get_current_blog_id();
    if ($reset) {
        unset($known[$blog], $lists[$blog]);
        return array();
    }
    if (!isset($known[$blog])) {
        $known[$blog] = array();
        $lists[$blog] = medbeafgallery_photos_in_shortcode_lists();
    }

    $photo_ids = array_values(array_unique(array_filter(array_map('absint', (array) $photo_ids))));
    $signs     = array();
    foreach (array_diff($photo_ids, array_keys($known[$blog])) as $id) {
        $known[$blog][$id] = array();
        foreach (isset($lists[$blog][$id]) ? array_slice($lists[$blog][$id], 0, 5) : array() as $post_id) {
            $known[$blog][$id]['post:' . $post_id] = array('type' => 'post', 'id' => $post_id);
        }
        $signs[$id] = medbeafgallery_photo_text_signs($id);
        if (null === $signs[$id]) {
            unset($signs[$id]);
            $known[$blog][$id]['unknown:0'] = array('type' => 'unknown', 'id' => 0);
        }
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- fixed table and column names, prepared words, whole numbers; runs only while cases are deleted or a delete is prepared.
    $types   = "'revision', 'attachment', 'medbeafgallery_case'";
    $sources = array(
        array("SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ($types) AND ", 'post_content', "SELECT 'post' AS type, ID AS id, post_content AS text FROM {$wpdb->posts} WHERE ID"),
        array("SELECT m.meta_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type NOT IN ($types) AND m.meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_edit_lock') AND ", 'm.meta_value', "SELECT 'post' AS type, post_id AS id, meta_value AS text FROM {$wpdb->postmeta} WHERE meta_id"),
        array("SELECT option_id FROM {$wpdb->options} WHERE (option_name LIKE 'widget\\_%' OR option_name LIKE 'theme\\_mods\\_%') AND ", 'option_value', "SELECT IF(option_name LIKE 'widget\\_%', 'widget', 'theme') AS type, 0 AS id, option_value AS text FROM {$wpdb->options} WHERE option_id"),
    );
    foreach (array_chunk($signs, 25, true) as $chunk) {
        $words = array();
        foreach ($chunk as $sign) {
            $words = array_merge($words, $sign[0]);
        }
        foreach ($sources as $source) {
            $likes = array();
            foreach (array_unique($words) as $word) {
                $likes[] = $wpdb->prepare($source[1] . ' LIKE %s', '%' . $wpdb->esc_like($word) . '%');
            }
            $rows = array_map('absint', $wpdb->get_col($source[0] . '(' . implode(' OR ', $likes) . ')'));
            foreach (array_chunk($rows, 20) as $some) {
                foreach ($wpdb->get_results($source[2] . ' IN (' . implode(',', $some) . ')') as $row) {
                    foreach ($chunk as $id => $sign) {
                        if (count($known[$blog][$id]) < 5 && 0 !== preg_match($sign[1], $row->text)) { // An error counts as found.
                            $known[$blog][$id][$row->type . ':' . $row->id] = array('type' => $row->type, 'id' => (int) $row->id);
                        }
                    }
                }
            }
        }
    }
    // phpcs:enable

    return array_map('array_values', array_filter(array_intersect_key($known[$blog], array_flip($photo_ids))));
}

/**
 * Photos named only by their number in a shortcode: [gallery ids="1,2"] and the
 * galleries and pictures of page builders that write shortcodes (WPBakery, Divi).
 *
 * @return array<int, int[]> Attachment ID => IDs of the posts.
 */
function medbeafgallery_photos_in_shortcode_lists() {
    global $wpdb;
    $lists = array();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- fixed text; runs only while cases are deleted or a delete is prepared.
    $rows = array_map('absint', $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision', 'attachment', 'medbeafgallery_case') AND (post_content LIKE '%[gallery%' OR post_content LIKE '%[vc\\_%' OR post_content LIKE '%[et\\_pb\\_gallery%')"));
    foreach (array_chunk($rows, 20) as $some) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
        foreach ($wpdb->get_results("SELECT ID, post_content FROM {$wpdb->posts} WHERE ID IN (" . implode(',', $some) . ')') as $row) {
            preg_match_all('/\[(?:gallery|vc_\w+|et_pb_gallery)\b([^\]]*)\]/i', $row->post_content, $found);
            foreach ($found[1] as $attributes) {
                preg_match_all('/\b(?:\w*ids|include|\w*images?)\s*=\s*["\']?([0-9,\s]+)/i', $attributes, $numbers);
                foreach (wp_parse_id_list(implode(',', $numbers[1])) as $id) {
                    $lists[$id][(int) $row->ID] = (int) $row->ID;
                }
            }
        }
    }
    return $lists;
}

/**
 * A page or post was saved: look again next time.
 */
function medbeafgallery_photos_named_elsewhere_reset() {
    medbeafgallery_photos_named_elsewhere(array(), true);
}
add_action('save_post', 'medbeafgallery_photos_named_elsewhere_reset');

/**
 * What uses these photos besides these cases.
 *
 * A place has a type and an ID: 'case' (another case, in any state), 'term' (a
 * category or doctor), 'site' (the "All" tile, watermark logo, site logo, site
 * icon), 'post' (shown in or the featured image of a page or post), 'widget',
 * 'theme', 'attached' (uploaded from another page or case), 'other' (another
 * plugin says so) or 'unknown' (the photo has no file name to look for).
 *
 * @since 1.6.0
 * @param int[] $photo_ids Attachment IDs.
 * @param int[] $case_ids  The cases that do not count.
 * @return array<int, array[]> Attachment ID => places; only photos in use elsewhere.
 */
function medbeafgallery_photo_places($photo_ids, $case_ids = array()) {
    global $wpdb;
    $photo_ids = array_values(array_unique(array_filter(array_map('absint', (array) $photo_ids))));
    $case_ids  = array_values(array_unique(array_filter(array_map('absint', (array) $case_ids))));
    if (!$photo_ids) {
        return array();
    }
    $places = array_fill_keys($photo_ids, array());
    $add    = function ($photo_id, $type, $id = 0) use (&$places) {
        if (isset($places[(int) $photo_id])) {
            $places[(int) $photo_id][$type . ':' . (int) $id] = array('type' => $type, 'id' => (int) $id);
        }
    };

    // Another case, in any state.
    $users = medbeafgallery_case_photo_users();
    foreach ($photo_ids as $photo_id) {
        foreach (array_diff(isset($users[$photo_id]) ? $users[$photo_id] : array(), $case_ids) as $case_id) {
            $add($photo_id, 'case', $case_id);
        }
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- integer lists only; runs only while cases are deleted or a delete is prepared.
    $in = implode(',', $photo_ids);

    // Category pictures, doctor portraits, add-ons' term pictures (Pro: category icons):
    // any term field holding the photo's ID, so an add-on that does not say which
    // fields hold photos (Pro before 1.7.0) never loses one.
    foreach ($wpdb->get_results("SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_value IN ($in)") as $row) {
        $add($row->meta_value, 'term', $row->term_id);
    }

    // Site-wide pictures: the "All" tile, the watermark logo, the site logo and icon.
    $settings = get_option('medbeafgallery_settings', array());
    $site     = array(
        get_option('medbeafgallery_all_category_image', 0),
        is_array($settings) && isset($settings['watermark_image']) ? $settings['watermark_image'] : 0,
        get_theme_mod('custom_logo', 0),
        get_option('site_icon', 0),
    );
    foreach (array_filter($site, 'is_scalar') as $photo_id) {
        $add($photo_id, 'site');
    }

    // The featured image of any post, in any state.
    foreach ($wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ($in)") as $row) {
        if (!in_array((int) $row->post_id, $case_ids, true)) {
            $add($row->meta_value, 'post', $row->post_id);
        }
    }

    // Attached to (uploaded from) another post or case.
    foreach ($wpdb->get_results("SELECT ID, post_parent FROM {$wpdb->posts} WHERE ID IN ($in) AND post_parent > 0") as $row) {
        if (!in_array((int) $row->post_parent, $case_ids, true)) {
            $add($row->ID, 'attached', $row->post_parent);
        }
    }
    // phpcs:enable

    // Shown in a page or post, named in a page builder's data, a widget or the theme's settings.
    foreach (medbeafgallery_photos_named_elsewhere($photo_ids) as $photo_id => $named) {
        foreach ($named as $place) {
            $add($photo_id, $place['type'], $place['id']);
        }
    }

    /**
     * Photos that must outlive the deleted cases because something else uses them.
     * Add the IDs another plugin uses by ID alone (a shop's product gallery, say).
     *
     * @since 1.6.0
     * @param int[] $used      Attachment IDs in use elsewhere.
     * @param int[] $photo_ids The photos the cases hold.
     * @param int[] $case_ids  The cases being deleted.
     */
    $used = array_map('absint', (array) apply_filters('medbeafgallery_photos_used_elsewhere', array_keys(array_filter($places)), $photo_ids, $case_ids));
    foreach ($photo_ids as $photo_id) {
        if (!in_array($photo_id, $used, true)) {
            unset($places[$photo_id]);
        } elseif (!$places[$photo_id]) {
            $add($photo_id, 'other');
        }
    }

    return array_map('array_values', $places);
}

/**
 * Of these photos, the ones something other than these cases uses.
 *
 * @since 1.6.0
 * @param int[] $photo_ids Attachment IDs.
 * @param int[] $case_ids  The cases being deleted.
 * @return int[] Attachment IDs in use elsewhere.
 */
function medbeafgallery_photos_used_elsewhere($photo_ids, $case_ids) {
    return array_keys(medbeafgallery_photo_places($photo_ids, $case_ids));
}

/**
 * A place in words, with a link to it for people who may edit it.
 *
 * @since 1.6.0
 * @param array $place One of medbeafgallery_photo_places().
 * @return array label, url ('' = no link)
 */
function medbeafgallery_photo_place_label($place) {
    $id = (int) $place['id'];
    switch ($place['type']) {
        case 'case':
        case 'post':
        case 'attached':
            $type = get_post_type_object((string) get_post_type($id));
            $kind = $type ? $type->labels->singular_name : __('Content', 'medical-before-after-gallery');
            $mine = current_user_can('edit_post', $id);
            if (!$mine && 'publish' !== get_post_status($id)) {
                /* translators: %s: kind of content (Page, Post, Case) */
                return array('label' => sprintf(__('%s (someone else’s, not published)', 'medical-before-after-gallery'), $kind), 'url' => '');
            }
            $title = wp_strip_all_tags(get_the_title($id));
            /* translators: 1: kind of content (Page, Post, Case), 2: its title */
            $label = sprintf(__('%1$s “%2$s”', 'medical-before-after-gallery'), $kind, '' !== $title ? $title : __('(no title)', 'medical-before-after-gallery'));
            return array('label' => $label, 'url' => $mine ? (string) get_edit_post_link($id, 'raw') : '');
        case 'term':
            $term = get_term($id);
            if (!$term instanceof WP_Term) {
                break;
            }
            $taxonomy = get_taxonomy($term->taxonomy);
            /* translators: 1: kind of group (Category, Doctor), 2: its name */
            $label = sprintf(__('%1$s “%2$s”', 'medical-before-after-gallery'), $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy, $term->name);
            return array('label' => $label, 'url' => current_user_can('edit_term', $id) ? (string) get_edit_term_link($term) : '');
        case 'widget':
            return array('label' => __('A widget', 'medical-before-after-gallery'), 'url' => current_user_can('edit_theme_options') ? admin_url('widgets.php') : '');
        case 'theme':
            return array('label' => __('The theme’s settings', 'medical-before-after-gallery'), 'url' => current_user_can('edit_theme_options') ? admin_url('customize.php') : '');
        case 'site':
            return array('label' => __('The site’s logo, icon, watermark or “All” picture', 'medical-before-after-gallery'), 'url' => '');
    }
    return array('label' => __('Another plugin or theme', 'medical-before-after-gallery'), 'url' => '');
}

/**
 * The photos that stay when these cases go, because something else uses them.
 *
 * @since 1.6.0
 * @param int[] $case_ids Case IDs.
 * @return array[] id, name, where (label and url of each place), can_delete (false while another
 *                 case or the site itself uses it, and for people who may not delete the photo)
 */
function medbeafgallery_case_photos_in_use($case_ids) {
    $photos = array();
    foreach (array_filter(array_map('absint', (array) $case_ids)) as $case_id) {
        $photos = array_merge($photos, medbeafgallery_case_photo_ids($case_id));
    }
    $out = array();
    foreach (medbeafgallery_photo_places($photos, $case_ids) as $photo_id => $places) {
        if ('attachment' !== get_post_type($photo_id)) {
            continue;
        }
        $title = wp_strip_all_tags(get_the_title($photo_id));
        $out[] = array(
            'id'         => $photo_id,
            'name'       => '' !== $title ? $title : '#' . $photo_id,
            'where'      => array_map('medbeafgallery_photo_place_label', $places),
            'can_delete' => current_user_can('delete_post', $photo_id) && !array_intersect(wp_list_pluck($places, 'type'), array('case', 'site', 'other')),
        );
    }
    return $out;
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
