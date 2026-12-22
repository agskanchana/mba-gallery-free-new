<?php
/**
 * What a screen reader says for a case photo that has no alt text of its own
 * (owner decision, 22 Dec 2026).
 *
 * Built from the case: before or after, the pair's view label and the treatment
 * (the case's category), e.g. "After, Front view, Rhinoplasty". Add-ons add more
 * through one filter (the Pro add-on: the photo's view and the time after
 * treatment, "After, Front view, 6 months after Rhinoplasty"). Never the case
 * title, which can be a patient reference or a name, and no AI. Alt text a
 * person wrote in the Media Library is always used as it is, and nothing is
 * ever written to the photos.
 *
 * @package MEDBEAFGALLERY
 * @since 1.6.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plain text: no markup, no entities, one line.
 *
 * @param mixed $value
 * @return string
 */
function medbeafgallery_caption_text($value) {
    if (!is_scalar($value)) {
        return '';
    }
    $text = wp_strip_all_tags(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/**
 * The treatment to name: the case's category ("All" left out), a subcategory
 * before its parent because it says more.
 *
 * @param int $case_id
 * @return string Plain text, or '' when the case has no category.
 */
function medbeafgallery_photo_caption_treatment($case_id) {
    $terms = get_the_terms($case_id, 'medbeafgallery_category');
    if (!is_array($terms)) {
        return '';
    }
    $all  = (int) get_option('medbeafgallery_all_category_id', 0);
    $pick = null;
    foreach ($terms as $term) {
        if ((int) $term->term_id === $all) {
            continue;
        }
        if (!$pick || (!$pick->parent && $term->parent)) {
            $pick = $term;
        }
    }
    return $pick ? medbeafgallery_caption_text($pick->name) : '';
}

/**
 * The read-aloud text for one of a case's photos.
 *
 * @since 1.6.0
 * @param int   $case_id
 * @param array $args {
 *     @type string $role          'before', 'after' or 'stage' (a progress photo).
 *     @type int    $pair          0 = the main pair, 1 = the first extra pair, …
 *     @type string $view          The pair's view label, as typed in the case editor.
 *     @type int    $attachment_id The photo.
 * }
 * @return string Plain text.
 */
function medbeafgallery_photo_caption($case_id, $args = array()) {
    $args = wp_parse_args($args, array(
        'role'          => 'after',
        'pair'          => 0,
        'view'          => '',
        'attachment_id' => 0,
    ));
    $role = in_array($args['role'], array('before', 'after', 'stage'), true) ? $args['role'] : 'after';
    $args['role'] = $role;
    $args['pair'] = absint($args['pair']);

    $labels = array(
        'before' => __('Before', 'medical-before-after-gallery'),
        'after'  => __('After', 'medical-before-after-gallery'),
        'stage'  => __('Progress photo', 'medical-before-after-gallery'),
    );
    $parts = array(
        'role'      => $labels[$role],
        'view'      => medbeafgallery_caption_text($args['view']),
        'time'      => '',
        'treatment' => medbeafgallery_photo_caption_treatment($case_id),
    );

    /**
     * The pieces of a photo's read-aloud text. Add-ons fill in what the free plugin
     * does not know ('view', 'time' such as "6 months"), or blank a piece that must
     * not be read. Never put a patient's name or private reference here.
     *
     * @since 1.6.0
     * @param array $parts   role, view, time, treatment (plain text).
     * @param int   $case_id
     * @param array $args    role, pair, view, attachment_id.
     */
    $parts = apply_filters('medbeafgallery_photo_caption_parts', $parts, (int) $case_id, $args);
    $parts = is_array($parts) ? $parts : array();
    foreach (array('role', 'view', 'time', 'treatment') as $key) {
        $parts[$key] = isset($parts[$key]) ? medbeafgallery_caption_text($parts[$key]) : '';
    }

    if ('' === $parts['view'] && '' === $parts['time'] && '' === $parts['treatment']) {
        $only = array(
            'before' => __('Before photo', 'medical-before-after-gallery'),
            'after'  => __('After photo', 'medical-before-after-gallery'),
            'stage'  => __('Progress photo', 'medical-before-after-gallery'),
        );
        $caption = $parts['role'] === $labels[$role] || '' === $parts['role'] ? $only[$role] : $parts['role'];
    } else {
        $pieces = array_filter(array($parts['role'], $parts['view']), 'strlen');
        if ('' !== $parts['time'] && '' !== $parts['treatment']) {
            /* translators: 1: time since treatment, e.g. "6 months", 2: treatment, e.g. "Rhinoplasty" */
            $pieces[] = sprintf(__('%1$s after %2$s', 'medical-before-after-gallery'), $parts['time'], $parts['treatment']);
        } elseif ('' !== $parts['time']) {
            /* translators: %s: time since treatment, e.g. "6 months" */
            $pieces[] = sprintf(__('%s after treatment', 'medical-before-after-gallery'), $parts['time']);
        } elseif ('' !== $parts['treatment']) {
            $pieces[] = $parts['treatment'];
        }
        $caption = implode(', ', $pieces);
    }

    /**
     * The read-aloud text of a photo without alt text of its own.
     *
     * @since 1.6.0
     * @param string $caption Plain text.
     * @param int    $case_id
     * @param array  $args
     * @param array  $parts
     */
    return medbeafgallery_caption_text(apply_filters('medbeafgallery_photo_caption', $caption, (int) $case_id, $args, $parts));
}

/**
 * The alt text a person wrote for the photo in the Media Library, or ''.
 *
 * @param int $attachment_id
 * @return string Plain text.
 */
function medbeafgallery_photo_own_alt($attachment_id) {
    $attachment_id = absint($attachment_id);
    return $attachment_id ? medbeafgallery_caption_text(get_post_meta($attachment_id, '_wp_attachment_image_alt', true)) : '';
}

/**
 * The alt text to use for a case photo: the person's own, or the built one.
 *
 * @since 1.6.0
 * @param int   $attachment_id
 * @param int   $case_id
 * @param array $args See medbeafgallery_photo_caption().
 * @return string Plain text.
 */
function medbeafgallery_photo_alt_text($attachment_id, $case_id, $args = array()) {
    $own = medbeafgallery_photo_own_alt($attachment_id);
    if ('' !== $own) {
        return $own;
    }
    $args['attachment_id'] = absint($attachment_id);
    return medbeafgallery_photo_caption($case_id, $args);
}

/**
 * "Read aloud as: …" under a photo in the case editor (read only).
 *
 * @since 1.6.0
 * @param int   $attachment_id
 * @param int   $case_id
 * @param array $args See medbeafgallery_photo_caption().
 * @return string HTML.
 */
function medbeafgallery_photo_read_aloud_html($attachment_id, $case_id, $args = array()) {
    $attachment_id = absint($attachment_id);
    if (!$attachment_id) {
        return '';
    }
    $own  = medbeafgallery_photo_own_alt($attachment_id);
    $text = '' !== $own ? $own : medbeafgallery_photo_alt_text($attachment_id, $case_id, $args);
    $note = '' !== $own
        ? __('(your alt text from the Media Library)', 'medical-before-after-gallery')
        : '';
    return '<p class="medbeafgallery-read-aloud"><span class="medbeafgallery-read-aloud-label">' . esc_html__('Read aloud as:', 'medical-before-after-gallery') . '</span> '
        . esc_html($text)
        . ('' !== $note ? ' <span class="medbeafgallery-read-aloud-note">' . esc_html($note) . '</span>' : '')
        . '</p>';
}
