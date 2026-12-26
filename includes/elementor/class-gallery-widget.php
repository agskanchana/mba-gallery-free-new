<?php
/**
 * Elementor widget: the gallery. Loaded by medbeafgallery_elementor_register() only.
 *
 * @package Medical_Before_After_Gallery
 * @since 1.6.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class MedBeAfGallery_Elementor_Gallery extends \Elementor\Widget_Base {

    // Stored in pages: never change.
    public function get_name(): string {
        return 'medbeafgallery_gallery';
    }

    public function get_title(): string {
        return __('Before & After Gallery', 'medical-before-after-gallery');
    }

    public function get_icon(): string {
        return 'eicon-image-before-after';
    }

    public function get_categories(): array {
        return array('mba-gallery');
    }

    public function get_keywords(): array {
        return array('mba', 'medical', 'before', 'after', 'cases', 'gallery');
    }

    /**
     * Never kept as a finished copy: a photo that is withdrawn or covered must be
     * gone from the page at once.
     */
    public function is_dynamic_content(): bool {
        return true;
    }

    /** One setting per option of a page, the add-on's among them while it runs. */
    protected function register_controls(): void {
        $options  = medbeafgallery_gallery_embed_options();
        $sections = array_filter(medbeafgallery_gallery_embed_sections(), function ($section) use ($options) {
            return in_array($section, array_column($options, 'section'), true);
        }, ARRAY_FILTER_USE_KEY);
        $last   = array_key_last($sections);
        $hidden = array_diff(medbeafgallery_gallery_embed_reserved_names(), array_keys($options));

        foreach ($sections as $section => $label) {
            $this->start_controls_section('section_' . $section, array('label' => $label));
            foreach ($options as $name => $option) {
                if ($option['section'] !== $section) {
                    continue;
                }
                if ('select' === $option['type'] && !$option['choices']) {
                    // Nothing to choose from: say what it is.
                    $this->mba_text($name . '_is', '<strong>' . esc_html($option['label']) . '</strong><br>' . esc_html($option['unset']));
                    $hidden[] = $name;
                } else {
                    $this->add_control($name, medbeafgallery_elementor_control($option));
                }
                if ('gallery' === $name) {
                    $this->mba_edit_links((bool) $option['choices']);
                }
            }
            if ($section === $last) {
                if (!isset($options['gallery'])) {
                    $this->mba_edit_links(false);
                }
                // Known, so that Elementor keeps what is stored, also while the add-on is off.
                foreach ($hidden as $name) {
                    $this->add_control($name, array('type' => \Elementor\Controls_Manager::HIDDEN, 'default' => ''));
                }
            }
            $this->end_controls_section();
        }
    }

    /** A line in the settings that stores nothing. */
    private function mba_text(string $name, string $html, array $more = array()): void {
        $this->add_control($name, array('type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => $html) + $more);
    }

    /**
     * "Edit this gallery", for people who may change it.
     *
     * @param bool $several Whether a gallery can be chosen: each has a link of its own then.
     */
    private function mba_edit_links(bool $several): void {
        $links = medbeafgallery_gallery_embed_edit_links();
        $number = 0;
        foreach ($several ? $links : array_intersect_key($links, array('' => '')) as $gallery => $address) {
            $this->mba_text('edit_gallery_' . (++$number), sprintf(
                '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
                esc_url($address),
                esc_html__('Edit this gallery', 'medical-before-after-gallery')
            ), $several ? array('condition' => array('gallery' => (string) $gallery)) : array());
        }
    }

    /** @return array The chosen shortcode options. */
    private function mba_atts(): array {
        $settings = (array) $this->get_settings_for_display();
        $names    = array_merge(medbeafgallery_gallery_embed_core_names(), medbeafgallery_gallery_embed_reserved_names(), array_keys(medbeafgallery_gallery_embed_options()));

        return medbeafgallery_embed_clean_atts(array_intersect_key($settings, array_flip($names)));
    }

    protected function render(): void {
        $atts = $this->mba_atts();
        if (medbeafgallery_elementor_is_editing()) {
            echo medbeafgallery_embed_preview_frame('gallery', $atts, __('Preview of the gallery', 'medical-before-after-gallery')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there.
            return;
        }
        echo do_shortcode(medbeafgallery_embed_shortcode('medbeafgallery', $atts)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode's own output.
    }

    /**
     * Elementor also stores a page as plain content, for when it is switched off.
     * The shortcode goes there, not a copy of the photos.
     */
    public function render_plain_content(): void {
        echo medbeafgallery_embed_shortcode('medbeafgallery', $this->mba_atts()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned names and values.
    }

    /**
     * Elementor can also keep pages as text for AI crawlers. Patients' photos and
     * cases stay out of that copy.
     */
    public function render_markdown(): string {
        return '';
    }
}
