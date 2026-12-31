<?php
/**
 * Native Elementor Widget: Jixo Sports Widgets.
 *
 * Allows Elementor users to drag and drop published Jixo UFC & RAF widgets onto any page,
 * pick from saved widgets, configure optional dynamic event/matchup/division overrides,
 * control responsive width/alignment, and preview live inside the Elementor canvas.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

/**
 * Elementor widget class for Jixo Sports Widgets.
 */
class Jixo_SW_Elementor_Widget extends Widget_Base {

	/**
	 * Unique widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'jixo_sports_widget';
	}

	/**
	 * Display title in Elementor panel.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Jixo Sports Widgets', 'jixo-sports-widgets' );
	}

	/**
	 * Elementor icon class.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-table-of-contents';
	}

	/**
	 * Widget categories.
	 *
	 * @return array<int, string>
	 */
	public function get_categories(): array {
		return array( 'jixo-sports', 'general' );
	}

	/**
	 * Search keywords in Elementor widget panel.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords(): array {
		return array( 'jixo', 'sports', 'ufc', 'raf', 'mma', 'wrestling', 'rankings', 'live', 'match center' );
	}

	/**
	 * Fetch saved published widgets as Select options for Elementor controls.
	 *
	 * @return array<string, string>
	 */
	private function get_saved_widget_options(): array {
		$options = array(
			'' => __( '— Select a Published Jixo Widget —', 'jixo-sports-widgets' ),
		);
		$plugin  = jixo_sports_widgets();
		if ( ! $plugin->auth->is_connected() ) {
			return $options;
		}
		$res = $plugin->api->list_widgets();
		if ( is_wp_error( $res ) || empty( $res['widgets'] ) || ! is_array( $res['widgets'] ) ) {
			return $options;
		}
		foreach ( $res['widgets'] as $w ) {
			if ( ! empty( $w['widgetId'] ) ) {
				$wid             = (string) $w['widgetId'];
				$label           = (string) ( $w['name'] ?? $wid );
				$options[ $wid ] = $label . ' (' . $wid . ')';
			}
		}
		return $options;
	}

	/**
	 * Register native Elementor controls.
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'jixo_content_section',
			array(
				'label' => __( 'Jixo Widget Selection', 'jixo-sports-widgets' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'saved_widget_id',
			array(
				'label'       => __( 'Published Jixo Widget', 'jixo-sports-widgets' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'options'     => $this->get_saved_widget_options(),
				'default'     => '',
				'description' => __( 'Choose from your connected Jixo workspace widgets, or create a new one under Jixo → Create Widget.', 'jixo-sports-widgets' ),
			)
		);

		$this->add_control(
			'manual_widget_id',
			array(
				'label'       => __( 'Or Enter Widget ID', 'jixo-sports-widgets' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'wgt_8fk29dm4',
				'description' => __( 'Optional permanent Jixo widget ID (overrides dropdown if provided).', 'jixo-sports-widgets' ),
			)
		);

		$this->add_control(
			'dynamic_event',
			array(
				'label'       => __( 'Dynamic Event Slug (Optional)', 'jixo-sports-widgets' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'ufc-331 or raf17',
				'description' => __( 'Reuse one saved widget design across different event pages.', 'jixo-sports-widgets' ),
			)
		);

		$this->add_control(
			'dynamic_bout',
			array(
				'label'       => __( 'Dynamic Matchup / Bout ID (Optional)', 'jixo-sports-widgets' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'raf17--arman-tsarukyan--henry-cejudo',
			)
		);

		$this->add_control(
			'dynamic_division',
			array(
				'label'       => __( 'Dynamic Division (Rankings Optional)', 'jixo-sports-widgets' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'lightweight',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'jixo_layout_section',
			array(
				'label' => __( 'Layout & Responsive Sizing', 'jixo-sports-widgets' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'widget_width',
			array(
				'label'   => __( 'Container Width', 'jixo-sports-widgets' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '100%',
				'options' => array(
					'100%'  => __( 'Responsive Full (100%)', 'jixo-sports-widgets' ),
					'640px' => __( 'Article Card (640px)', 'jixo-sports-widgets' ),
					'520px' => __( 'Compact Matchup (520px)', 'jixo-sports-widgets' ),
					'340px' => __( 'Sidebar (340px)', 'jixo-sports-widgets' ),
				),
			)
		);

		$this->add_control(
			'widget_align',
			array(
				'label'   => __( 'Alignment', 'jixo-sports-widgets' ),
				'type'    => Controls_Manager::CHOOSE,
				'default' => 'center',
				'options' => array(
					'left'   => array(
						'title' => __( 'Left', 'jixo-sports-widgets' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'jixo-sports-widgets' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => __( 'Right', 'jixo-sports-widgets' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
			)
		);

		$this->add_control(
			'initial_height',
			array(
				'label'   => __( 'Initial Height (px)', 'jixo-sports-widgets' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 220,
				'max'     => 1400,
				'step'    => 20,
				'default' => 520,
			)
		);

		$this->add_control(
			'auto_resize',
			array(
				'label'        => __( 'Automatic Height Resizing', 'jixo-sports-widgets' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'On', 'jixo-sports-widgets' ),
				'label_off'    => __( 'Off', 'jixo-sports-widgets' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render Elementor output (frontend & Elementor live preview).
	 */
	protected function render(): void {
		$settings  = $this->get_settings_for_display();
		$widget_id = ! empty( $settings['manual_widget_id'] )
			? trim( (string) $settings['manual_widget_id'] )
			: trim( (string) ( $settings['saved_widget_id'] ?? '' ) );

		$embed_html = jixo_sports_widgets()->widgets->render_embed_html(
			array(
				'widgetId'   => $widget_id,
				'width'      => (string) ( $settings['widget_width'] ?? '100%' ),
				'align'      => (string) ( $settings['widget_align'] ?? 'center' ),
				'height'     => (int) ( $settings['initial_height'] ?? 520 ),
				'autoResize' => 'yes' === ( $settings['auto_resize'] ?? 'yes' ),
				'event'      => (string) ( $settings['dynamic_event'] ?? '' ),
				'bout'       => (string) ( $settings['dynamic_bout'] ?? '' ),
				'division'   => (string) ( $settings['dynamic_division'] ?? '' ),
			)
		);

		$allowed_html = array(
			'div'    => array(
				'class' => true,
				'style' => true,
			),
			'iframe' => array(
				'id'                    => true,
				'class'                 => true,
				'src'                   => true,
				'data-jixo-widget'      => true,
				'data-jixo-auto-height' => true,
				'data-skip-fitvids'     => true,
				'width'                 => true,
				'height'                => true,
				'loading'               => true,
				'title'                 => true,
				'referrerpolicy'        => true,
				'allowfullscreen'       => true,
			),
		);

		echo wp_kses( $embed_html, $allowed_html );
	}
}
