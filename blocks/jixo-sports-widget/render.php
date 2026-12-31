<?php
/**
 * Server-side dynamic render template for the `jixo/sports-widget` Gutenberg block.
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Block content.
 * @var WP_Block             $block      Block instance.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$jixo_sw_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'jixo-sw-block-root',
	)
);

$jixo_sw_html = jixo_sports_widgets()->widgets->render_embed_html(
	array(
		'widgetId'   => isset( $attributes['widgetId'] ) ? (string) $attributes['widgetId'] : '',
		'width'      => isset( $attributes['width'] ) ? (string) $attributes['width'] : '100%',
		'align'      => isset( $attributes['align'] ) ? (string) $attributes['align'] : 'center',
		'height'     => isset( $attributes['height'] ) ? (int) $attributes['height'] : 520,
		'title'      => ! empty( $attributes['widgetName'] ) ? (string) $attributes['widgetName'] : __( 'Jixo Sports Widget', 'jixo-sports-widgets' ),
		'autoResize' => ! isset( $attributes['autoResize'] ) || (bool) $attributes['autoResize'],
	)
);

$jixo_sw_allowed = array(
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

echo '<div ' . $jixo_sw_wrapper . '>' . wp_kses( $jixo_sw_html, $jixo_sw_allowed ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped HTML attributes.
