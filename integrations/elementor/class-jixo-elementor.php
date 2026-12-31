<?php
/**
 * Conditional Elementor integration loader for Jixo Sports Widgets.
 *
 * Gracefully does nothing when Elementor is not installed or activated.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Jixo category and native Elementor widget when Elementor is active.
 */
class Jixo_SW_Elementor {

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
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
	}

	/**
	 * Add dedicated Jixo category to the Elementor widget panel.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elementor category manager.
	 */
	public function register_category( $elements_manager ): void {
		if ( ! method_exists( $elements_manager, 'add_category' ) ) {
			return;
		}
		$elements_manager->add_category(
			'jixo-sports',
			array(
				'title' => __( 'Jixo Sports Widgets', 'jixo-sports-widgets' ),
				'icon'  => 'eicon-trophy',
			)
		);
	}

	/**
	 * Register the native Jixo Sports Widgets Elementor element.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	public function register_widgets( $widgets_manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once JIXO_SW_PLUGIN_DIR . 'integrations/elementor/class-jixo-elementor-widget.php';
		$widgets_manager->register( new Jixo_SW_Elementor_Widget() );
	}
}
