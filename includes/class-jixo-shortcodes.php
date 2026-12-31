<?php
/**
 * Classic Editor and page builder shortcode support: `[jixo_widget id="wgt_..."]`.
 *
 * Accepts strictly validated presentation attributes (`width`, `align`, `height`) and
 * optional dynamic content selectors (`event`, `bout`, `division`). Never permits manual
 * subscription, branding, or entitlement overrides.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders `[jixo_widget]`.
 */
class Jixo_SW_Shortcodes {

	/**
	 * Widgets renderer service.
	 *
	 * @var Jixo_SW_Widgets
	 */
	private Jixo_SW_Widgets $widgets;

	/**
	 * Constructor.
	 *
	 * @param Jixo_SW_Widgets $widgets Widgets service.
	 */
	public function __construct( Jixo_SW_Widgets $widgets ) {
		$this->widgets = $widgets;
		add_shortcode( 'jixo_widget', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Shortcode callback for `[jixo_widget id="wgt_8fk29dm4" width="100%" align="center"]`.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ): string {
		$parsed = shortcode_atts(
			array(
				'id'        => '',
				'width'     => '100%',
				'align'     => 'center',
				'height'    => 480,
				'title'     => '',
				'event'     => '',
				'bout'      => '',
				'matchup'   => '',
				'division'  => '',
				'source'    => '',
				'state'     => '',
				'promotion' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'jixo_widget'
		);

		return $this->widgets->render_embed_html(
			array(
				'widgetId'  => (string) $parsed['id'],
				'width'     => (string) $parsed['width'],
				'align'     => (string) $parsed['align'],
				'height'    => (int) $parsed['height'],
				'title'     => (string) $parsed['title'],
				'event'     => (string) $parsed['event'],
				'bout'      => (string) $parsed['bout'],
				'matchup'   => (string) $parsed['matchup'],
				'division'  => (string) $parsed['division'],
				'source'    => (string) $parsed['source'],
				'state'     => (string) $parsed['state'],
				'promotion' => (string) $parsed['promotion'],
			)
		);
	}
}
