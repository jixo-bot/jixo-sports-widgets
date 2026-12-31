<?php
/**
 * WordPress Administration Dashboard for Jixo Sports Widgets.
 *
 * Registers the dedicated Jixo sidebar menu:
 *  - Overview
 *  - Create Widget
 *  - My Widgets
 *  - Connect Account (Admins)
 *  - Usage & Subscription (Admins)
 *  - Settings (Admins)
 *  - Help & Documentation
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the WordPress admin screens and enqueues admin assets strictly on Jixo pages.
 */
class Jixo_SW_Admin {

	/**
	 * Settings service.
	 *
	 * @var Jixo_SW_Settings
	 */
	private Jixo_SW_Settings $settings;

	/**
	 * Auth service.
	 *
	 * @var Jixo_SW_Auth
	 */
	private Jixo_SW_Auth $auth;

	/**
	 * API client.
	 *
	 * @var Jixo_SW_API
	 */
	private Jixo_SW_API $api;

	/**
	 * Widgets service.
	 *
	 * @var Jixo_SW_Widgets
	 */
	private Jixo_SW_Widgets $widgets;

	/**
	 * Admin page hook suffixes.
	 *
	 * @var array<int, string>
	 */
	private array $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Jixo_SW_Settings $settings Settings service.
	 * @param Jixo_SW_Auth     $auth     Auth service.
	 * @param Jixo_SW_API      $api      API client.
	 * @param Jixo_SW_Widgets  $widgets  Widgets service.
	 */
	public function __construct(
		Jixo_SW_Settings $settings,
		Jixo_SW_Auth $auth,
		Jixo_SW_API $api,
		Jixo_SW_Widgets $widgets
	) {
		$this->settings = $settings;
		$this->auth     = $auth;
		$this->api      = $api;
		$this->widgets  = $widgets;

		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_jixo_sw_save_settings', array( $this, 'handle_save_settings' ) );
	}

	/**
	 * Register the Jixo sidebar menu and submenus with proper capability separation.
	 */
	public function register_menus(): void {
		$icon_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><rect x="2" y="2" width="20" height="20" rx="5" fill="#12141A"/><rect x="5" y="6" width="2.4" height="12" fill="#FFFFFF"/><rect x="9" y="6" width="2.4" height="12" fill="#FFFFFF"/><path d="M13.2 7.5H19L13.8 16.5H19.4" stroke="#38BDF8" stroke-width="2.2" stroke-linecap="square"/></svg>';
		$icon_uri = 'data:image/svg+xml,' . rawurlencode( $icon_svg );

		$this->hooks[] = (string) add_menu_page(
			__( 'Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'Jixo', 'jixo-sports-widgets' ),
			'edit_posts',
			'jixo-sw-overview',
			array( $this, 'render_overview_page' ),
			$icon_uri,
			58
		);

		$this->hooks[] = (string) add_submenu_page(
			'jixo-sw-overview',
			__( 'Overview — Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'Overview', 'jixo-sports-widgets' ),
			'edit_posts',
			'jixo-sw-overview',
			array( $this, 'render_overview_page' )
		);

		$this->hooks[] = (string) add_submenu_page(
			'jixo-sw-overview',
			__( 'Create Widget — Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'Create Widget', 'jixo-sports-widgets' ),
			'edit_posts',
			'jixo-sw-create',
			array( $this, 'render_create_page' )
		);

		$this->hooks[] = (string) add_submenu_page(
			'jixo-sw-overview',
			__( 'My Widgets — Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'My Widgets', 'jixo-sports-widgets' ),
			'edit_posts',
			'jixo-sw-widgets',
			array( $this, 'render_my_widgets_page' )
		);

		$this->hooks[] = (string) add_submenu_page(
			'jixo-sw-overview',
			__( 'Connect Account — Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'Connect Account', 'jixo-sports-widgets' ),
			'manage_options',
			'jixo-sw-connect',
			array( $this, 'render_connect_page' )
		);

		$this->hooks[] = (string) add_submenu_page(
			'jixo-sw-overview',
			__( 'Usage & Subscription — Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'Usage & Subscription', 'jixo-sports-widgets' ),
			'manage_options',
			'jixo-sw-usage',
			array( $this, 'render_usage_page' )
		);

		$this->hooks[] = (string) add_submenu_page(
			'jixo-sw-overview',
			__( 'Settings — Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'Settings', 'jixo-sports-widgets' ),
			'manage_options',
			'jixo-sw-settings',
			array( $this, 'render_settings_page' )
		);

		$this->hooks[] = (string) add_submenu_page(
			'jixo-sw-overview',
			__( 'Help & Documentation — Jixo Sports Widgets', 'jixo-sports-widgets' ),
			__( 'Help & Documentation', 'jixo-sports-widgets' ),
			'edit_posts',
			'jixo-sw-help',
			array( $this, 'render_help_page' )
		);
	}

	/**
	 * Enqueue admin CSS and interactive studio JS strictly on Jixo admin pages.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'jixo-sw-admin',
			JIXO_SW_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			JIXO_SW_VERSION
		);

		wp_enqueue_script(
			'jixo-sw-admin-app',
			JIXO_SW_PLUGIN_URL . 'assets/js/admin-app.js',
			array(),
			JIXO_SW_VERSION,
			true
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_widget_id = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
		if ( ! $this->widgets->is_valid_widget_id( $edit_widget_id ) ) {
			$edit_widget_id = '';
		}

		wp_localize_script(
			'jixo-sw-admin-app',
			'jixoSwAdminData',
			array(
				'restRoot'       => esc_url_raw( rest_url( 'jixo/v1/' ) ),
				'nonce'          => wp_create_nonce( 'wp_rest' ),
				'connected'      => $this->auth->is_connected(),
				'canManage'      => current_user_can( 'manage_options' ),
				'editWidgetId'   => $edit_widget_id,
				'defaults'       => $this->settings->get_all(),
				'createPageUrl'  => admin_url( 'admin.php?page=jixo-sw-create' ),
				'widgetsPageUrl' => admin_url( 'admin.php?page=jixo-sw-widgets' ),
				'connectPageUrl' => admin_url( 'admin.php?page=jixo-sw-connect' ),
				'billingUrl'     => 'https://app.jixo.bot/dashboard/widgets/billing?utm_source=wordpress&utm_medium=plugin',
				'apiOrigin'      => $this->settings->get_api_origin(),
			)
		);
	}

	/**
	 * Handle sanitized settings form submission (administrators only).
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change Jixo settings.', 'jixo-sports-widgets' ), 403 );
		}
		check_admin_referer( 'jixo_sw_save_settings' );

		$raw = array(
			'default_sport'       => isset( $_POST['default_sport'] ) ? sanitize_key( wp_unslash( $_POST['default_sport'] ) ) : 'ufc',
			'default_theme'       => isset( $_POST['default_theme'] ) ? sanitize_key( wp_unslash( $_POST['default_theme'] ) ) : 'dark',
			'default_colorway'    => isset( $_POST['default_colorway'] ) ? sanitize_key( wp_unslash( $_POST['default_colorway'] ) ) : 'midnight_blue',
			'default_align'       => isset( $_POST['default_align'] ) ? sanitize_key( wp_unslash( $_POST['default_align'] ) ) : 'center',
			'lazy_load'           => ! empty( $_POST['lazy_load'] ),
			'auto_resize'         => ! empty( $_POST['auto_resize'] ),
			'telemetry_consent'   => ! empty( $_POST['telemetry_consent'] ),
			'public_credit_optin' => ! empty( $_POST['public_credit_optin'] ),
		);

		$updated = $this->settings->update( $raw );

		if ( $this->auth->is_connected() ) {
			global $wp_version;
			$this->api->send_telemetry(
				array(
					'telemetry_consent' => ! empty( $updated['telemetry_consent'] ),
					'wp_version'        => ! empty( $updated['telemetry_consent'] ) && is_string( $wp_version ) ? $wp_version : null,
					'plugin_version'    => ! empty( $updated['telemetry_consent'] ) ? JIXO_SW_VERSION : null,
					'php_version'       => ! empty( $updated['telemetry_consent'] ) ? PHP_VERSION : null,
				)
			);
		}

		wp_safe_redirect(
			add_query_arg(
				'jixo_notice',
				'settings_saved',
				admin_url( 'admin.php?page=jixo-sw-settings' )
			)
		);
		exit;
	}

	/**
	 * Build authenticated OAuth connect URL for admin buttons.
	 *
	 * @param string $intent `connect` or `signup`.
	 * @return string
	 */
	private function get_connect_action_url( string $intent = 'connect' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'jixo_sw_start_connect',
					'intent' => $intent,
				),
				admin_url( 'admin-post.php' )
			),
			'jixo_sw_start_connect'
		);
	}

	/**
	 * Render shared top header bar across all Jixo WP Admin screens.
	 *
	 * @param string $active_slug Current page slug.
	 * @param string $title       Page title.
	 */
	private function render_shell_header( string $active_slug, string $title ): void {
		$connected = $this->auth->is_connected();
		$summary   = $this->auth->get_safe_connection_summary();
		$is_admin  = current_user_can( 'manage_options' );
		$nav       = array(
			'jixo-sw-overview' => __( 'Overview', 'jixo-sports-widgets' ),
			'jixo-sw-create'   => __( 'Create Widget', 'jixo-sports-widgets' ),
			'jixo-sw-widgets'  => __( 'My Widgets', 'jixo-sports-widgets' ),
		);
		if ( $is_admin ) {
			$nav['jixo-sw-connect']  = __( 'Connect Account', 'jixo-sports-widgets' );
			$nav['jixo-sw-usage']    = __( 'Usage & Subscription', 'jixo-sports-widgets' );
			$nav['jixo-sw-settings'] = __( 'Settings', 'jixo-sports-widgets' );
		}
		$nav['jixo-sw-help'] = __( 'Help & Docs', 'jixo-sports-widgets' );

		echo '<div class="wrap jixo-admin-wrap">';
		echo '<header class="jixo-topbar">';
		echo '<div class="jixo-topbar-brand">';
		echo '<img src="' . esc_url( JIXO_SW_PLUGIN_URL . 'assets/images/jixo-mark.svg' ) . '" alt="Jixo" width="28" height="28" />';
		echo '<div><strong>JIXO Sports Widgets</strong><span class="jixo-topbar-sub">' . esc_html( $title ) . '</span></div>';
		echo '</div>';
		echo '<div class="jixo-topbar-right">';
		if ( $connected ) {
			echo '<span class="jixo-status-pill is-ok">' . esc_html( sprintf( /* translators: %s: plan name */ __( 'Connected · %s', 'jixo-sports-widgets' ), $summary['planName'] ?? 'Free' ) ) . '</span>';
		} else {
			echo '<span class="jixo-status-pill is-muted">' . esc_html__( 'Not Connected', 'jixo-sports-widgets' ) . '</span>';
		}
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-create' ) ) . '" class="jixo-btn jixo-btn-primary">' . esc_html__( 'Create Widget', 'jixo-sports-widgets' ) . '</a>';
		echo '</div>';
		echo '</header>';

		echo '<nav class="jixo-subnav" aria-label="' . esc_attr__( 'Jixo Navigation', 'jixo-sports-widgets' ) . '">';
		foreach ( $nav as $slug => $label ) {
			$cls = $slug === $active_slug ? 'jixo-subnav-link is-active' : 'jixo-subnav-link';
			echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		$this->render_notices();
	}

	/**
	 * Render status notices from query string.
	 */
	private function render_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice = isset( $_GET['jixo_notice'] ) ? sanitize_key( wp_unslash( $_GET['jixo_notice'] ) ) : '';
		if ( '' === $notice ) {
			return;
		}
		$map = array(
			'connected'               => array( 'success', __( 'Connected to Jixo successfully. Your WordPress website is verified and ready to publish widgets.', 'jixo-sports-widgets' ) ),
			'disconnected'            => array( 'info', __( 'Disconnected from Jixo. Stored authorization tokens were removed from WordPress.', 'jixo-sports-widgets' ) ),
			'settings_saved'          => array( 'success', __( 'Jixo plugin settings saved.', 'jixo-sports-widgets' ) ),
			'connect_cancelled'       => array( 'warning', __( 'Connection was cancelled on Jixo. You can reconnect at any time.', 'jixo-sports-widgets' ) ),
			'connect_state_mismatch'  => array( 'error', __( 'Connection security state check failed or expired. Please try connecting again.', 'jixo-sports-widgets' ) ),
			'connect_exchange_failed' => array( 'error', __( 'Could not complete OAuth token exchange with Jixo. Please try again.', 'jixo-sports-widgets' ) ),
			'connect_network_error'   => array( 'error', __( 'Network error contacting Jixo servers. Please verify outbound HTTPS connectivity.', 'jixo-sports-widgets' ) ),
			'connect_invalid'         => array( 'error', __( 'Invalid connection callback parameters.', 'jixo-sports-widgets' ) ),
		);
		if ( ! isset( $map[ $notice ] ) ) {
			return;
		}
		list( $type, $msg ) = $map[ $notice ];
		echo '<div class="jixo-alert is-' . esc_attr( $type ) . '"><p>' . esc_html( $msg ) . '</p></div>';
	}

	/**
	 * Close shared admin shell.
	 */
	private function render_shell_footer(): void {
		echo '</div>';
	}

	/**
	 * 1. Overview Dashboard Page.
	 */
	public function render_overview_page(): void {
		$this->render_shell_header( 'jixo-sw-overview', __( 'Overview', 'jixo-sports-widgets' ) );

		$connected = $this->auth->is_connected();
		$is_admin  = current_user_can( 'manage_options' );

		if ( ! $connected ) {
			echo '<section class="jixo-hero-card">';
			echo '<div class="jixo-hero-copy">';
			echo '<span class="jixo-eyebrow">' . esc_html__( 'Official WordPress Integration', 'jixo-sports-widgets' ) . '</span>';
			echo '<h1>' . esc_html__( 'Live Sports Widgets for WordPress — Zero Coding Required', 'jixo-sports-widgets' ) . '</h1>';
			echo '<p>' . esc_html__( 'Embed live UFC & RAF rankings, event rails, fight cards, results, Tale of the Tape, and automatic Match Center widgets inside Gutenberg, Elementor, or Classic Editor.', 'jixo-sports-widgets' ) . '</p>';
			echo '<div class="jixo-btn-row">';
			if ( $is_admin ) {
				echo '<a href="' . esc_url( $this->get_connect_action_url( 'signup' ) ) . '" class="jixo-btn jixo-btn-primary">' . esc_html__( 'Create Free Account', 'jixo-sports-widgets' ) . '</a>';
				echo '<a href="' . esc_url( $this->get_connect_action_url( 'connect' ) ) . '" class="jixo-btn jixo-btn-secondary">' . esc_html__( 'Connect Existing Account', 'jixo-sports-widgets' ) . '</a>';
			} else {
				echo '<p class="jixo-muted">' . esc_html__( 'Ask a site administrator to connect this website to Jixo, or preview live widget demos below.', 'jixo-sports-widgets' ) . '</p>';
			}
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-create' ) ) . '" class="jixo-btn jixo-btn-ghost">' . esc_html__( 'Explore Widget Demos', 'jixo-sports-widgets' ) . '</a>';
			echo '</div>';
			echo '<p class="jixo-footnote">' . esc_html__( 'Free forever plan includes 3 published widgets, 1 website, 1 sport, and 25,000 monthly views. No credit card required.', 'jixo-sports-widgets' ) . '</p>';
			echo '</div>';
			echo '<div class="jixo-hero-highlight">';
			echo '<span class="jixo-badge-new">' . esc_html__( 'FLAGSHIP · MATCH CENTER', 'jixo-sports-widgets' ) . '</span>';
			echo '<h3>' . esc_html__( 'One Widget. Every Stage of the Match.', 'jixo-sports-widgets' ) . '</h3>';
			echo '<ul class="jixo-stage-list">';
			echo '<li><strong>' . esc_html__( 'Pre-Match', 'jixo-sports-widgets' ) . '</strong><span>' . esc_html__( 'Tale of the Tape comparison', 'jixo-sports-widgets' ) . '</span></li>';
			echo '<li><strong>' . esc_html__( 'Live', 'jixo-sports-widgets' ) . '</strong><span>' . esc_html__( 'Real-time Live Fight / Live Match stats', 'jixo-sports-widgets' ) . '</span></li>';
			echo '<li><strong>' . esc_html__( 'Completed', 'jixo-sports-widgets' ) . '</strong><span>' . esc_html__( 'Official Results & Analytics', 'jixo-sports-widgets' ) . '</span></li>';
			echo '</ul>';
			echo '</div>';
			echo '</section>';
			$this->render_shell_footer();
			return;
		}

		$account_res = $this->api->get_account();
		$ent_res     = $this->api->get_entitlements();
		$widgets_res = $this->api->list_widgets();

		$acc     = ! is_wp_error( $account_res ) && ! empty( $account_res['account'] ) ? $account_res['account'] : array();
		$ent     = ! is_wp_error( $ent_res ) && ! empty( $ent_res['entitlements'] ) ? $ent_res['entitlements'] : array();
		$allow   = isset( $ent['allowances'] ) && is_array( $ent['allowances'] ) ? $ent['allowances'] : array();
		$widgets = ! is_wp_error( $widgets_res ) && ! empty( $widgets_res['widgets'] ) && is_array( $widgets_res['widgets'] ) ? $widgets_res['widgets'] : array();

		$plan_name       = (string) ( $ent['planDisplayName'] ?? 'Free' );
		$domain          = (string) ( $acc['connectedSite']['domain'] ?? wp_parse_url( home_url(), PHP_URL_HOST ) );
		$verified        = ! empty( $acc['connectedSite']['verified'] );
		$pub_used        = (int) ( $allow['publishedWidgetsUsed'] ?? count( $widgets ) );
		$pub_limit       = (int) ( $allow['publishedWidgetsLimit'] ?? 3 );
		$pub_remaining   = (int) ( $allow['publishedWidgetsRemaining'] ?? max( 0, $pub_limit - $pub_used ) );
		$imp_used        = (int) ( $allow['monthlyImpressionsUsed'] ?? 0 );
		$imp_limit       = (int) ( $allow['monthlyImpressionsLimit'] ?? 25000 );
		$auth_sports     = ! empty( $allow['authorizedSports'] ) && is_array( $allow['authorizedSports'] ) ? $allow['authorizedSports'] : array();
		$sports_display  = ! empty( $auth_sports ) ? strtoupper( implode( ', ', $auth_sports ) ) : __( 'UFC, RAF', 'jixo-sports-widgets' );
		$manage_sub_url  = (string) ( $ent['urls']['manageSubscription'] ?? 'https://app.jixo.bot/dashboard/widgets/billing?utm_source=wordpress&utm_medium=plugin' );

		if ( is_wp_error( $account_res ) || is_wp_error( $ent_res ) ) {
			echo '<div class="jixo-alert is-warning"><p>' . esc_html__( 'Live sync with Jixo is temporarily unavailable. Your published widgets continue rendering normally on your site.', 'jixo-sports-widgets' ) . '</p></div>';
		}

		echo '<section class="jixo-kpi-grid">';
		echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Subscription Tier', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( $plan_name ) . '</strong><span class="jixo-kpi-sub">' . esc_html( $is_admin ? ( $acc['email'] ?? '' ) : __( 'Connected workspace', 'jixo-sports-widgets' ) ) . '</span></div>';
		echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Connected Website', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( $domain ) . '</strong><span class="jixo-kpi-sub">' . esc_html( $verified ? __( 'Verified & Authorized', 'jixo-sports-widgets' ) : __( 'Verification Pending', 'jixo-sports-widgets' ) ) . '</span></div>';
		echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Published Widgets', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( $pub_used . ' / ' . $pub_limit ) . '</strong><span class="jixo-kpi-sub">' . esc_html( sprintf( /* translators: %d: remaining count */ __( '%d remaining', 'jixo-sports-widgets' ), $pub_remaining ) ) . '</span></div>';
		echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Monthly Impressions', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( number_format_i18n( $imp_used ) ) . '</strong><span class="jixo-kpi-sub">' . esc_html( sprintf( /* translators: %s: formatted limit */ __( 'of %s / month', 'jixo-sports-widgets' ), number_format_i18n( $imp_limit ) ) ) . '</span></div>';
		echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Authorized Sports', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( $sports_display ) . '</strong><span class="jixo-kpi-sub">' . esc_html__( '14 live UFC & RAF widgets', 'jixo-sports-widgets' ) . '</span></div>';
		echo '</section>';

		echo '<div class="jixo-action-banner">';
		echo '<div><strong>' . esc_html__( 'Match Center: One Widget. Every Stage of the Match.', 'jixo-sports-widgets' ) . '</strong><p>' . esc_html__( 'Search any UFC fighter or RAF wrestler and publish one permanent widget that transitions from Tale of the Tape → Live Stats → Final Results automatically.', 'jixo-sports-widgets' ) . '</p></div>';
		echo '<div class="jixo-btn-row">';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-create' ) ) . '" class="jixo-btn jixo-btn-primary">' . esc_html__( 'Create Widget', 'jixo-sports-widgets' ) . '</a>';
		if ( $is_admin ) {
			echo '<a href="' . esc_url( $manage_sub_url ) . '" target="_blank" rel="noopener noreferrer" class="jixo-btn jixo-btn-secondary">' . esc_html__( 'Manage Subscription', 'jixo-sports-widgets' ) . '</a>';
		}
		echo '</div>';
		echo '</div>';

		echo '<section class="jixo-panel">';
		echo '<div class="jixo-panel-head"><h2>' . esc_html__( 'Recently Created Widgets', 'jixo-sports-widgets' ) . '</h2><a href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-widgets' ) ) . '">' . esc_html__( 'View all widgets →', 'jixo-sports-widgets' ) . '</a></div>';

		if ( empty( $widgets ) ) {
			echo '<div class="jixo-empty-state"><p>' . esc_html__( 'No widgets published yet. Create your first UFC or RAF widget in seconds.', 'jixo-sports-widgets' ) . '</p><a class="jixo-btn jixo-btn-primary" href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-create' ) ) . '">' . esc_html__( 'Create Your First Widget', 'jixo-sports-widgets' ) . '</a></div>';
		} else {
			echo '<table class="widefat striped jixo-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Widget', 'jixo-sports-widgets' ) . '</th>';
			echo '<th>' . esc_html__( 'Sport / Type', 'jixo-sports-widgets' ) . '</th>';
			echo '<th>' . esc_html__( 'Shortcode', 'jixo-sports-widgets' ) . '</th>';
			echo '<th>' . esc_html__( 'Actions', 'jixo-sports-widgets' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( array_slice( $widgets, 0, 6 ) as $w ) {
				$wid = (string) ( $w['widgetId'] ?? '' );
				$sc  = '[jixo_widget id="' . $wid . '"]';
				echo '<tr>';
				echo '<td><strong>' . esc_html( (string) ( $w['name'] ?? $wid ) ) . '</strong><div class="jixo-mono-sub">' . esc_html( $wid ) . '</div></td>';
				echo '<td>' . esc_html( strtoupper( (string) ( $w['sport'] ?? '' ) ) . ' · ' . (string) ( $w['widgetType'] ?? '' ) ) . '</td>';
				echo '<td><code>' . esc_html( $sc ) . '</code></td>';
				echo '<td class="jixo-td-actions">';
				echo '<button type="button" class="button button-small jixo-copy-sc" data-shortcode="' . esc_attr( $sc ) . '">' . esc_html__( 'Copy Shortcode', 'jixo-sports-widgets' ) . '</button> ';
				echo '<a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-create&edit=' . rawurlencode( $wid ) ) ) . '">' . esc_html__( 'Edit', 'jixo-sports-widgets' ) . '</a>';
				echo '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</section>';

		$this->render_shell_footer();
	}

	/**
	 * 2. Create / Edit Widget Studio Page (hydrated by `assets/js/admin-app.js`).
	 */
	public function render_create_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_edit = ! empty( $_GET['edit'] );
		$this->render_shell_header(
			'jixo-sw-create',
			$is_edit ? __( 'Edit Widget', 'jixo-sports-widgets' ) : __( 'Create Widget', 'jixo-sports-widgets' )
		);

		echo '<div id="jixo-sw-studio-root" class="jixo-studio-shell">';
		echo '<div class="jixo-loading-box">' . esc_html__( 'Loading Jixo Widget Studio…', 'jixo-sports-widgets' ) . '</div>';
		echo '</div>';

		$this->render_shell_footer();
	}

	/**
	 * 3. My Widgets Library Page.
	 */
	public function render_my_widgets_page(): void {
		$this->render_shell_header( 'jixo-sw-widgets', __( 'My Widgets', 'jixo-sports-widgets' ) );

		if ( ! $this->auth->is_connected() ) {
			echo '<div class="jixo-panel"><p>' . esc_html__( 'Connect your Jixo account to view, edit, and copy shortcodes for your published widgets.', 'jixo-sports-widgets' ) . '</p>';
			if ( current_user_can( 'manage_options' ) ) {
				echo '<a class="jixo-btn jixo-btn-primary" href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-connect' ) ) . '">' . esc_html__( 'Connect Account', 'jixo-sports-widgets' ) . '</a>';
			}
			echo '</div>';
			$this->render_shell_footer();
			return;
		}

		echo '<div id="jixo-sw-library-root" class="jixo-panel">';
		echo '<div class="jixo-loading-box">' . esc_html__( 'Loading your published widgets…', 'jixo-sports-widgets' ) . '</div>';
		echo '</div>';

		$this->render_shell_footer();
	}

	/**
	 * 4. Connect Account Page (Administrators only).
	 */
	public function render_connect_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only site administrators can manage Jixo account connections.', 'jixo-sports-widgets' ), 403 );
		}
		$this->render_shell_header( 'jixo-sw-connect', __( 'Connect Account', 'jixo-sports-widgets' ) );

		$connected = $this->auth->is_connected();
		$summary   = $this->auth->get_safe_connection_summary();

		echo '<section class="jixo-panel jixo-connect-panel">';
		if ( ! $connected ) {
			echo '<h2>' . esc_html__( 'Connect WordPress to Jixo', 'jixo-sports-widgets' ) . '</h2>';
			echo '<p>' . esc_html__( 'Jixo uses secure OAuth 2.0 with PKCE (S256). You sign in directly on jixo.bot — your password is never entered into WordPress.', 'jixo-sports-widgets' ) . '</p>';
			echo '<div class="jixo-btn-row">';
			echo '<a href="' . esc_url( $this->get_connect_action_url( 'signup' ) ) . '" class="jixo-btn jixo-btn-primary">' . esc_html__( 'Create Free Account', 'jixo-sports-widgets' ) . '</a>';
			echo '<a href="' . esc_url( $this->get_connect_action_url( 'connect' ) ) . '" class="jixo-btn jixo-btn-secondary">' . esc_html__( 'Connect Existing Account', 'jixo-sports-widgets' ) . '</a>';
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=jixo-sw-create' ) ) . '" class="jixo-btn jixo-btn-ghost">' . esc_html__( 'Explore Widget Demos First', 'jixo-sports-widgets' ) . '</a>';
			echo '</div>';
			echo '<ul class="jixo-check-list">';
			echo '<li>' . esc_html__( 'Automatically authorizes your WordPress domain within your plan allowance', 'jixo-sports-widgets' ) . '</li>';
			echo '<li>' . esc_html__( 'Scoped tokens encrypted at rest; revocable anytime', 'jixo-sports-widgets' ) . '</li>';
			echo '<li>' . esc_html__( 'Editors can insert widgets in Gutenberg & Elementor without viewing billing credentials', 'jixo-sports-widgets' ) . '</li>';
			echo '</ul>';
		} else {
			echo '<h2>' . esc_html__( 'Connected Jixo Account', 'jixo-sports-widgets' ) . '</h2>';
			echo '<dl class="jixo-kv-list">';
			echo '<div><dt>' . esc_html__( 'Account', 'jixo-sports-widgets' ) . '</dt><dd>' . esc_html( (string) ( $summary['accountEmail'] ?: $summary['displayName'] ) ) . '</dd></div>';
			echo '<div><dt>' . esc_html__( 'Workspace', 'jixo-sports-widgets' ) . '</dt><dd>' . esc_html( (string) ( $summary['workspaceName'] ?: 'Default Workspace' ) ) . '</dd></div>';
			echo '<div><dt>' . esc_html__( 'Connected Website', 'jixo-sports-widgets' ) . '</dt><dd>' . esc_html( (string) $summary['domain'] ) . ( ! empty( $summary['verified'] ) ? ' · Verified' : '' ) . '</dd></div>';
			echo '<div><dt>' . esc_html__( 'Subscription Plan', 'jixo-sports-widgets' ) . '</dt><dd>' . esc_html( (string) $summary['planName'] ) . '</dd></div>';
			echo '<div><dt>' . esc_html__( 'Connection Security', 'jixo-sports-widgets' ) . '</dt><dd>' . esc_html__( 'OAuth 2.0 + PKCE (S256) · Encrypted at rest', 'jixo-sports-widgets' ) . '</dd></div>';
			echo '</dl>';

			$disconnect_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=jixo_sw_disconnect' ),
				'jixo_sw_disconnect'
			);
			echo '<div class="jixo-btn-row">';
			echo '<a href="' . esc_url( $this->get_connect_action_url( 'connect' ) ) . '" class="jixo-btn jixo-btn-secondary">' . esc_html__( 'Reconnect / Refresh Authorization', 'jixo-sports-widgets' ) . '</a>';
			echo '<a href="' . esc_url( $disconnect_url ) . '" class="jixo-btn jixo-btn-danger" onclick="return confirm(\'' . esc_js( __( 'Disconnect this WordPress site from Jixo? You can reconnect at any time.', 'jixo-sports-widgets' ) ) . '\');">' . esc_html__( 'Disconnect Account', 'jixo-sports-widgets' ) . '</a>';
			echo '</div>';
		}
		echo '</section>';

		$this->render_shell_footer();
	}

	/**
	 * 5. Usage & Subscription Page (Administrators only).
	 */
	public function render_usage_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only site administrators can view usage and billing details.', 'jixo-sports-widgets' ), 403 );
		}
		$this->render_shell_header( 'jixo-sw-usage', __( 'Usage & Subscription', 'jixo-sports-widgets' ) );

		$ent_res = $this->auth->is_connected() ? $this->api->get_entitlements( true ) : null;
		$ent     = ( is_array( $ent_res ) && ! empty( $ent_res['entitlements'] ) ) ? $ent_res['entitlements'] : array();
		$allow   = isset( $ent['allowances'] ) && is_array( $ent['allowances'] ) ? $ent['allowances'] : array();
		$tier    = (string) ( $ent['tier'] ?? 'free' );
		$sub_url = (string) ( $ent['urls']['manageSubscription'] ?? 'https://app.jixo.bot/dashboard/widgets/billing?utm_source=wordpress&utm_medium=plugin' );

		if ( $this->auth->is_connected() && ! empty( $allow ) ) {
			$used = (int) ( $allow['monthlyImpressionsUsed'] ?? 0 );
			$lim  = max( 1, (int) ( $allow['monthlyImpressionsLimit'] ?? 25000 ) );
			$pct  = min( 100, (int) round( ( $used / $lim ) * 100 ) );

			echo '<section class="jixo-panel">';
			echo '<div class="jixo-panel-head"><h2>' . esc_html( sprintf( /* translators: %s: plan name */ __( 'Current Plan: %s', 'jixo-sports-widgets' ), (string) ( $ent['planDisplayName'] ?? 'Free' ) ) ) . '</h2>';
			echo '<a href="' . esc_url( $sub_url ) . '" target="_blank" rel="noopener noreferrer" class="jixo-btn jixo-btn-primary">' . esc_html__( 'Manage Subscription on Jixo.bot', 'jixo-sports-widgets' ) . '</a></div>';
			echo '<div class="jixo-meter-row"><span>' . esc_html__( 'Monthly Production Impressions (editor previews excluded)', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( number_format_i18n( $used ) . ' / ' . number_format_i18n( $lim ) . ' (' . $pct . '%)' ) . '</strong></div>';
			echo '<div class="jixo-meter"><div class="jixo-meter-fill" style="width:' . esc_attr( (string) $pct ) . '%;"></div></div>';
			echo '<div class="jixo-kpi-grid" style="margin-top:16px;">';
			echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Published Widgets', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( (int) ( $allow['publishedWidgetsUsed'] ?? 0 ) . ' / ' . (int) ( $allow['publishedWidgetsLimit'] ?? 3 ) ) . '</strong></div>';
			echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Connected Websites', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( (int) ( $allow['websitesUsed'] ?? 0 ) . ' / ' . (int) ( $allow['websitesLimit'] ?? 1 ) ) . '</strong></div>';
			echo '<div class="jixo-kpi"><span class="jixo-kpi-lbl">' . esc_html__( 'Active Sports', 'jixo-sports-widgets' ) . '</span><strong>' . esc_html( (int) ( $allow['activeSportsUsed'] ?? 0 ) . ' / ' . ( is_numeric( $allow['activeSportsLimit'] ?? null ) ? (string) $allow['activeSportsLimit'] : __( 'All', 'jixo-sports-widgets' ) ) ) . '</strong></div>';
			echo '</div>';
			echo '</section>';
		}

		echo '<section class="jixo-panel">';
		echo '<h2>' . esc_html__( 'Jixo Widget Subscription Plans', 'jixo-sports-widgets' ) . '</h2>';
		echo '<p class="jixo-muted">' . esc_html__( 'All billing and subscription changes are securely managed through Jixo.bot. Publisher Program partners automatically receive their granted allowances.', 'jixo-sports-widgets' ) . '</p>';
		echo '<table class="widefat striped jixo-table">';
		echo '<thead><tr><th>' . esc_html__( 'Feature', 'jixo-sports-widgets' ) . '</th><th>' . esc_html__( 'Free ($0)', 'jixo-sports-widgets' ) . '</th><th>' . esc_html__( 'Pro ($14.99/mo)', 'jixo-sports-widgets' ) . '</th><th>' . esc_html__( 'Premium ($39.99/mo)', 'jixo-sports-widgets' ) . '</th></tr></thead>';
		echo '<tbody>';
		$rows = array(
			array( __( 'Websites', 'jixo-sports-widgets' ), '1', '3', '10' ),
			array( __( 'Published widgets', 'jixo-sports-widgets' ), '3', '20', '100' ),
			array( __( 'Sports', 'jixo-sports-widgets' ), '1', '6', __( 'All supported', 'jixo-sports-widgets' ) ),
			array( __( 'Monthly impressions', 'jixo-sports-widgets' ), '25,000', '250,000', '1,000,000' ),
			array( __( 'Jixo branding', 'jixo-sports-widgets' ), __( 'Required', 'jixo-sports-widgets' ), __( 'Removed', 'jixo-sports-widgets' ), __( 'Removed', 'jixo-sports-widgets' ) ),
			array( __( 'OBS overlays', 'jixo-sports-widgets' ), __( 'No', 'jixo-sports-widgets' ), __( 'Yes', 'jixo-sports-widgets' ), __( 'Yes', 'jixo-sports-widgets' ) ),
			array( __( 'Betting odds & Predictions', 'jixo-sports-widgets' ), __( 'No', 'jixo-sports-widgets' ), __( 'No', 'jixo-sports-widgets' ), __( 'Yes', 'jixo-sports-widgets' ) ),
		);
		foreach ( $rows as $r ) {
			echo '<tr><td><strong>' . esc_html( $r[0] ) . '</strong></td><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . esc_html( $r[3] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<div class="jixo-btn-row" style="margin-top:16px;">';
		if ( 'premium' !== $tier ) {
			echo '<a href="https://app.jixo.bot/dashboard/widgets/billing?upgrade=pro&amp;utm_source=wordpress&amp;utm_medium=plugin" target="_blank" rel="noopener noreferrer" class="jixo-btn jixo-btn-secondary">' . esc_html__( 'Upgrade to Pro ($14.99/mo)', 'jixo-sports-widgets' ) . '</a>';
			echo '<a href="https://app.jixo.bot/dashboard/widgets/billing?upgrade=premium&amp;utm_source=wordpress&amp;utm_medium=plugin" target="_blank" rel="noopener noreferrer" class="jixo-btn jixo-btn-primary">' . esc_html__( 'Upgrade to Premium ($39.99/mo)', 'jixo-sports-widgets' ) . '</a>';
		}
		echo '<a href="https://jixo.bot/publishers?utm_source=wordpress&amp;utm_medium=plugin" target="_blank" rel="noopener noreferrer" class="jixo-btn jixo-btn-ghost">' . esc_html__( 'Apply for Publisher Program', 'jixo-sports-widgets' ) . '</a>';
		echo '</div>';
		echo '</section>';

		$this->render_shell_footer();
	}

	/**
	 * 6. Settings Page (Administrators only).
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only site administrators can update Jixo settings.', 'jixo-sports-widgets' ), 403 );
		}
		$this->render_shell_header( 'jixo-sw-settings', __( 'Settings', 'jixo-sports-widgets' ) );

		$s = $this->settings->get_all();
		echo '<section class="jixo-panel">';
		echo '<h2>' . esc_html__( 'Default Embed & Privacy Settings', 'jixo-sports-widgets' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="jixo_sw_save_settings" />';
		wp_nonce_field( 'jixo_sw_save_settings' );

		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="jixo_default_sport">' . esc_html__( 'Default Sport', 'jixo-sports-widgets' ) . '</label></th><td>';
		echo '<select id="jixo_default_sport" name="default_sport">';
		echo '<option value="ufc"' . selected( $s['default_sport'], 'ufc', false ) . '>UFC</option>';
		echo '<option value="raf"' . selected( $s['default_sport'], 'raf', false ) . '>RAF (Real American Freestyle)</option>';
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="jixo_default_theme">' . esc_html__( 'Default Theme', 'jixo-sports-widgets' ) . '</label></th><td>';
		echo '<select id="jixo_default_theme" name="default_theme">';
		echo '<option value="dark"' . selected( $s['default_theme'], 'dark', false ) . '>' . esc_html__( 'Dark', 'jixo-sports-widgets' ) . '</option>';
		echo '<option value="light"' . selected( $s['default_theme'], 'light', false ) . '>' . esc_html__( 'Light', 'jixo-sports-widgets' ) . '</option>';
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="jixo_default_align">' . esc_html__( 'Default Alignment', 'jixo-sports-widgets' ) . '</label></th><td>';
		echo '<select id="jixo_default_align" name="default_align">';
		foreach ( array( 'center' => 'Center', 'left' => 'Left', 'right' => 'Right', 'wide' => 'Wide', 'full' => 'Full Width' ) as $k => $lbl ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['default_align'], $k, false ) . '>' . esc_html( $lbl ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Responsive & Performance', 'jixo-sports-widgets' ) . '</th><td>';
		echo '<label><input type="checkbox" name="auto_resize" value="1"' . checked( ! empty( $s['auto_resize'] ), true, false ) . ' /> ' . esc_html__( 'Enable automatic responsive iframe height resizing (recommended)', 'jixo-sports-widgets' ) . '</label><br />';
		echo '<label><input type="checkbox" name="lazy_load" value="1"' . checked( ! empty( $s['lazy_load'] ), true, false ) . ' /> ' . esc_html__( 'Enable native browser lazy loading for below-the-fold widgets', 'jixo-sports-widgets' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Optional Diagnostics Telemetry', 'jixo-sports-widgets' ) . '</th><td>';
		echo '<label><input type="checkbox" name="telemetry_consent" value="1"' . checked( ! empty( $s['telemetry_consent'] ), true, false ) . ' /> ' . esc_html__( 'Opt in to share anonymous plugin version, WordPress version, and PHP version to help improve compatibility (off by default).', 'jixo-sports-widgets' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Free Plan Service Branding', 'jixo-sports-widgets' ) . '</th><td>';
		echo '<p class="description">' . esc_html__( 'Widgets rendered by Jixo on the Free tier display a "Powered by Jixo" badge inside the hosted widget frame. Pro and Premium plans remove this branding automatically. This plugin never injects hidden or unrelated footer links into your theme.', 'jixo-sports-widgets' ) . '</p>';
		echo '</td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'Save Settings', 'jixo-sports-widgets' ), 'primary' );
		echo '</form></section>';

		$this->render_shell_footer();
	}

	/**
	 * 7. Help & Documentation Page.
	 */
	public function render_help_page(): void {
		$this->render_shell_header( 'jixo-sw-help', __( 'Help & Documentation', 'jixo-sports-widgets' ) );

		echo '<div class="jixo-help-grid">';
		echo '<section class="jixo-panel"><h2>' . esc_html__( 'Gutenberg Block Editor', 'jixo-sports-widgets' ) . '</h2><ol>';
		echo '<li>' . esc_html__( 'Open any post or page in WordPress and click + Add Block.', 'jixo-sports-widgets' ) . '</li>';
		echo '<li>' . esc_html__( 'Search for "Jixo Sports Widget" and insert the block.', 'jixo-sports-widgets' ) . '</li>';
		echo '<li>' . esc_html__( 'Choose UFC or RAF, pick a widget type (or Match Center), search for any fighter, wrestler, or event, and click Publish Widget to Block.', 'jixo-sports-widgets' ) . '</li>';
		echo '</ol></section>';

		echo '<section class="jixo-panel"><h2>' . esc_html__( 'Elementor & Classic Editor', 'jixo-sports-widgets' ) . '</h2><ul>';
		echo '<li><strong>Elementor:</strong> ' . esc_html__( 'Drag and drop the "Jixo Sports Widgets" element from the General / Jixo panel and choose a saved widget or search live.', 'jixo-sports-widgets' ) . '</li>';
		echo '<li><strong>Shortcode:</strong> ' . esc_html__( 'Use [jixo_widget id="wgt_8fk29dm4" width="100%" align="center"] anywhere shortcodes are supported.', 'jixo-sports-widgets' ) . '</li>';
		echo '<li><strong>Dynamic Reuse:</strong> ' . esc_html__( 'Optionally pass event="ufc-300" or division="lightweight" to reuse one design across articles.', 'jixo-sports-widgets' ) . '</li>';
		echo '</ul></section>';

		echo '<section class="jixo-panel"><h2>' . esc_html__( 'External Service & Legal', 'jixo-sports-widgets' ) . '</h2>';
		echo '<p>' . esc_html__( 'This plugin connects to Jixo’s hosted sports data and widget rendering service (app.jixo.bot) to serve live UFC and RAF widgets.', 'jixo-sports-widgets' ) . '</p>';
		echo '<div class="jixo-btn-row">';
		echo '<a class="jixo-btn jixo-btn-secondary" target="_blank" rel="noopener noreferrer" href="https://jixo.bot/wordpress?utm_source=wordpress&amp;utm_medium=plugin">' . esc_html__( 'WordPress Guide', 'jixo-sports-widgets' ) . '</a>';
		echo '<a class="jixo-btn jixo-btn-ghost" target="_blank" rel="noopener noreferrer" href="https://jixo.bot/terms">' . esc_html__( 'Terms of Service', 'jixo-sports-widgets' ) . '</a>';
		echo '<a class="jixo-btn jixo-btn-ghost" target="_blank" rel="noopener noreferrer" href="https://jixo.bot/privacy">' . esc_html__( 'Privacy Policy', 'jixo-sports-widgets' ) . '</a>';
		echo '<a class="jixo-btn jixo-btn-ghost" target="_blank" rel="noopener noreferrer" href="https://jixo.bot/support">' . esc_html__( 'Support Center', 'jixo-sports-widgets' ) . '</a>';
		echo '</div></section>';
		echo '</div>';

		$this->render_shell_footer();
	}
}
