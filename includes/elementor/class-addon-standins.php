<?php
/**
 * Elementor stand-ins for the Pro add-on's widgets. Loaded by
 * medbeafgallery_elementor_register_standins() only, when Pro does not run them.
 *
 * @package Medical_Before_After_Gallery
 * @since 1.6.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

abstract class MedBeAfGallery_Elementor_Addon_Standin extends \Elementor\Widget_Base {

    /** @return array The widget's entry in medbeafgallery_elementor_addon_widgets(). */
    private function mba_about(): array {
        $widgets = medbeafgallery_elementor_addon_widgets();
        return $widgets[$this->get_name()];
    }

    public function get_title(): string {
        return $this->mba_about()['title'];
    }

    public function get_icon(): string {
        return 'eicon-image-before-after';
    }

    public function get_categories(): array {
        return array('mba-gallery');
    }

    /** Not offered: it only looks after widgets that are already in a page. */
    public function show_in_panel(): bool {
        return false;
    }

    public function is_dynamic_content(): bool {
        return true;
    }

    protected function register_controls(): void {
        $this->start_controls_section('section_case', array('label' => $this->get_title()));
        foreach (array_keys($this->mba_about()['settings']) as $name) {
            $this->add_control($name, array('type' => \Elementor\Controls_Manager::HIDDEN, 'default' => ''));
        }
        $this->end_controls_section();
    }

    /** @return string The widget as a shortcode. */
    private function mba_shortcode(): string {
        $settings = (array) $this->get_settings_for_display();
        $atts     = array();
        foreach ($this->mba_about()['settings'] as $name => $option) {
            if (isset($settings[$name])) {
                $atts[$option] = $settings[$name];
            }
        }
        return medbeafgallery_embed_shortcode($this->mba_about()['tag'], $atts);
    }

    protected function render(): void {
        echo do_shortcode($this->mba_shortcode()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode's own output.
    }

    public function render_plain_content(): void {
        echo $this->mba_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned names and values.
    }

    /**
     * Elementor can also keep pages as text for AI crawlers. Patients' photos and
     * cases stay out of that copy.
     */
    public function render_markdown(): string {
        return '';
    }
}

class MedBeAfGallery_Elementor_Addon_Carousel extends MedBeAfGallery_Elementor_Addon_Standin {
    public function get_name(): string {
        return 'mba_gallery_pro_carousel';
    }
}

class MedBeAfGallery_Elementor_Addon_Case extends MedBeAfGallery_Elementor_Addon_Standin {
    public function get_name(): string {
        return 'mba_gallery_pro_case';
    }
}
