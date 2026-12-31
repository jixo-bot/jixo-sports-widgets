<?php
/**
 * Plugin Name:       Jixo Sports Widgets – Live Scores, Rankings & Results
 * Plugin URI:        https://jixo.bot/wordpress
 * Description:       Add live sports scores, rankings, upcoming events, fight cards, Match Center, and interactive match statistics to WordPress with customizable Jixo widgets.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Jixo
 * Author URI:        https://jixo.bot
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       jixo-sports-widgets
 * Domain Path:       /languages
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JIXO_SW_VERSION', '1.0.0' );
define( 'JIXO_SW_DB_VERSION', '1.0.0' );
define( 'JIXO_SW_PLUGIN_FILE', __FILE__ );
define( 'JIXO_SW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JIXO_SW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'JIXO_SW_API_ORIGIN', 'https://app.jixo.bot' );
define( 'JIXO_SW_MARKETING_ORIGIN', 'https://jixo.bot' );

require_once JIXO_SW_PLUGIN_DIR . 'includes/class-jixo-settings.php';
require_once JIXO_SW_PLUGIN_DIR . 'includes/class-jixo-auth.php';
require_once JIXO_SW_PLUGIN_DIR . 'includes/class-jixo-api.php';
require_once JIXO_SW_PLUGIN_DIR . 'includes/class-jixo-widgets.php';
require_once JIXO_SW_PLUGIN_DIR . 'includes/class-jixo-shortcodes.php';
require_once JIXO_SW_PLUGIN_DIR . 'admin/class-jixo-admin.php';
require_once JIXO_SW_PLUGIN_DIR . 'integrations/elementor/class-jixo-elementor.php';

/**
 * Main plugin coordinator singleton.
 */
final class Jixo_Sports_Widgets {

	/**
	 * Singleton instance.
	 *
	 * @var Jixo_Sports_Widgets|null
	 */
	private static ?Jixo_Sports_Widgets $instance = null;

	/**
	 * Settings service.
	 *
	 * @var Jixo_SW_Settings
	 */
	public Jixo_SW_Settings $settings;

	/**
	 * Auth service.
	 *
	 * @var Jixo_SW_Auth
	 */
	public Jixo_SW_Auth $auth;

	/**
	 * API client.
	 *
	 * @var Jixo_SW_API
	 */
	public Jixo_SW_API $api;

	/**
	 * Widgets & REST controller.
	 *
	 * @var Jixo_SW_Widgets
	 */
	public Jixo_SW_Widgets $widgets;

	/**
	 * Shortcode handler.
	 *
	 * @var Jixo_SW_Shortcodes
	 */
	public Jixo_SW_Shortcodes $shortcodes;

	/**
	 * Admin dashboard controller.
	 *
	 * @var Jixo_SW_Admin
	 */
	public Jixo_SW_Admin $admin;

	/**
	 * Elementor integration loader.
	 *
	 * @var Jixo_SW_Elementor
	 */
	public Jixo_SW_Elementor $elementor;

	/**
	 * Return the singleton plugin instance.
	 *
	 * @return Jixo_Sports_Widgets
	 */
	public static function instance(): Jixo_Sports_Widgets {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire plugin services and WordPress hooks.
	 */
	private function __construct() {
		$this->settings   = new Jixo_SW_Settings();
		$this->auth       = new Jixo_SW_Auth( $this->settings );
		$this->api        = new Jixo_SW_API( $this->settings, $this->auth );
		$this->widgets    = new Jixo_SW_Widgets( $this->settings, $this->auth, $this->api );
		$this->shortcodes = new Jixo_SW_Shortcodes( $this->widgets );
		$this->admin      = new Jixo_SW_Admin( $this->settings, $this->auth, $this->api, $this->widgets );
		$this->elementor  = new Jixo_SW_Elementor( $this->widgets );

		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
		add_action( 'jixo_sw_daily_telemetry', array( $this, 'run_optional_telemetry' ) );

		add_filter( 'plugin_action_links_' . plugin_basename( JIXO_SW_PLUGIN_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Register official Gutenberg block (`jixo/sports-widget`).
	 */
	public function register_blocks(): void {
		$block_dir = JIXO_SW_PLUGIN_DIR . 'blocks/jixo-sports-widget';
		if ( ! file_exists( $block_dir . '/block.json' ) ) {
			return;
		}

		wp_register_script(
			'jixo-sw-block-editor',
			JIXO_SW_PLUGIN_URL . 'blocks/jixo-sports-widget/index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-data' ),
			JIXO_SW_VERSION,
			true
		);

		wp_localize_script(
			'jixo-sw-block-editor',
			'jixoSwEditorData',
			array(
				'restRoot'       => esc_url_raw( rest_url( 'jixo/v1/' ) ),
				'nonce'          => wp_create_nonce( 'wp_rest' ),
				'connected'      => $this->auth->is_connected(),
				'canManage'      => current_user_can( 'manage_options' ),
				'siteUrl'        => home_url(),
				'connectPageUrl' => admin_url( 'admin.php?page=jixo-sw-connect' ),
				'billingUrl'     => 'https://app.jixo.bot/dashboard/widgets/billing?utm_source=wordpress&utm_medium=plugin',
				'apiOrigin'      => $this->settings->get_api_origin(),
			)
		);

		register_block_type( $block_dir );
	}

	/**
	 * Register lightweight frontend responsive resizer & layout CSS (enqueued only when a widget renders).
	 */
	public function register_frontend_assets(): void {
		wp_register_style(
			'jixo-sw-frontend',
			JIXO_SW_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			JIXO_SW_VERSION
		);

		wp_register_script(
			'jixo-sw-resizer',
			JIXO_SW_PLUGIN_URL . 'assets/js/embed-resizer.js',
			array(),
			JIXO_SW_VERSION,
			true
		);

		wp_localize_script(
			'jixo-sw-resizer',
			'jixoSwResizerConfig',
			array(
				'trustedOrigins' => array(
					$this->settings->get_api_origin(),
					'https://app.jixo.bot',
					'https://jixo.bot',
				),
				'minHeight'      => 180,
				'maxHeight'      => 2600,
			)
		);
	}

	/**
	 * Handle plugin version upgrades while preserving existing connections & embeds.
	 */
	public function maybe_upgrade(): void {
		$stored = get_option( 'jixo_sw_db_version', '' );
		if ( JIXO_SW_DB_VERSION !== $stored ) {
			$this->settings->ensure_defaults();
			update_option( 'jixo_sw_db_version', JIXO_SW_DB_VERSION, false );
		}
	}

	/**
	 * Send optional telemetry heartbeat strictly when the site administrator explicitly opted in.
	 */
	public function run_optional_telemetry(): void {
		if ( ! $this->settings->is_telemetry_enabled() || ! $this->auth->is_connected() ) {
			return;
		}
		global $wp_version;
		$this->api->send_telemetry(
			array(
				'telemetry_consent' => true,
				'wp_version'        => is_string( $wp_version ) ? $wp_version : '',
				'plugin_version'    => JIXO_SW_VERSION,
				'php_version'       => PHP_VERSION,
			)
		);
	}

	/**
	 * Add quick action links on the WordPress Plugins screen.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public function plugin_action_links( array $links ): array {
		$dashboard_link = '<a href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-overview' ) ) . '">' . esc_html__( 'Dashboard', 'jixo-sports-widgets' ) . '</a>';
		$settings_link  = '<a href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-settings' ) ) . '">' . esc_html__( 'Settings', 'jixo-sports-widgets' ) . '</a>';
		array_unshift( $links, $dashboard_link, $settings_link );
		return $links;
	}

	/**
	 * Activation hook: initialize defaults and schedule optional telemetry cron.
	 */
	public static function activate(): void {
		$settings = new Jixo_SW_Settings();
		$settings->ensure_defaults();
		update_option( 'jixo_sw_db_version', JIXO_SW_DB_VERSION, false );
		if ( ! wp_next_scheduled( 'jixo_sw_daily_telemetry' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'jixo_sw_daily_telemetry' );
		}
	}

	/**
	 * Deactivation hook: clear scheduled cron without deleting customer connection or post embeds.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'jixo_sw_daily_telemetry' );
	}
}

register_activation_hook( __FILE__, array( 'Jixo_Sports_Widgets', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Jixo_Sports_Widgets', 'deactivate' ) );

/**
 * Global accessor for the Jixo Sports Widgets plugin instance.
 *
 * @return Jixo_Sports_Widgets
 */
function jixo_sports_widgets(): Jixo_Sports_Widgets {
	return Jixo_Sports_Widgets::instance();
}

jixo_sports_widgets();
