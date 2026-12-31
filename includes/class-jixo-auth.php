<?php
/**
 * Secure OAuth 2.0 Authorization Code + PKCE (S256) handler for connecting WordPress to Jixo.
 *
 * Never handles or stores user passwords. Only administrators (`manage_options`) can connect
 * or disconnect accounts. Tokens are encrypted at rest and never exposed in frontend HTML or JS.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles OAuth PKCE initiation, callback verification, token storage, refresh, and revocation.
 */
class Jixo_SW_Auth {

	/**
	 * Settings service.
	 *
	 * @var Jixo_SW_Settings
	 */
	private Jixo_SW_Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Jixo_SW_Settings $settings Settings service.
	 */
	public function __construct( Jixo_SW_Settings $settings ) {
		$this->settings = $settings;
		add_action( 'admin_post_jixo_sw_start_connect', array( $this, 'handle_start_connect' ) );
		add_action( 'admin_post_jixo_sw_oauth_callback', array( $this, 'handle_oauth_callback' ) );
		add_action( 'admin_post_jixo_sw_disconnect', array( $this, 'handle_disconnect' ) );
	}

	/**
	 * Return stored connection metadata (without decrypting secrets unless requested).
	 *
	 * @return array<string, mixed>
	 */
	public function get_connection(): array {
		$raw = get_option( Jixo_SW_Settings::OPTION_CONNECTION, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Whether this WordPress site has an active stored Jixo connection.
	 *
	 * @return bool
	 */
	public function is_connected(): bool {
		$conn = $this->get_connection();
		return ! empty( $conn['connection_id'] ) && ! empty( $conn['access_token_enc'] ) && ! empty( $conn['refresh_token_enc'] );
	}

	/**
	 * Return safe public/admin display info (never returns access or refresh tokens).
	 *
	 * @return array<string, mixed>
	 */
	public function get_safe_connection_summary(): array {
		$conn = $this->get_connection();
		if ( ! $this->is_connected() ) {
			return array(
				'connected' => false,
			);
		}
		return array(
			'connected'     => true,
			'connectionId'  => (string) ( $conn['connection_id'] ?? '' ),
			'accountEmail'  => (string) ( $conn['account_email'] ?? '' ),
			'displayName'   => (string) ( $conn['display_name'] ?? '' ),
			'workspaceName' => (string) ( $conn['workspace_name'] ?? '' ),
			'domain'        => (string) ( $conn['domain'] ?? '' ),
			'verified'      => ! empty( $conn['verified'] ),
			'planTier'      => (string) ( $conn['plan_tier'] ?? 'free' ),
			'planName'      => (string) ( $conn['plan_name'] ?? 'Free' ),
			'connectedAt'   => (int) ( $conn['connected_at'] ?? 0 ),
		);
	}

	/**
	 * Return decrypted access token, automatically refreshing if expired or near expiry.
	 *
	 * @return string|WP_Error
	 */
	public function get_valid_access_token() {
		$conn = $this->get_connection();
		if ( ! $this->is_connected() ) {
			return new WP_Error( 'jixo_not_connected', __( 'This WordPress site is not connected to a Jixo account.', 'jixo-sports-widgets' ) );
		}

		$expires_at = (int) ( $conn['expires_at'] ?? 0 );
		if ( $expires_at > ( time() + 90 ) ) {
			$token = $this->settings->decrypt_secret( (string) $conn['access_token_enc'] );
			if ( '' !== $token ) {
				return $token;
			}
		}

		return $this->refresh_tokens();
	}

	/**
	 * Refresh the access token using the stored refresh token.
	 *
	 * @return string|WP_Error
	 */
	public function refresh_tokens() {
		$conn = $this->get_connection();
		if ( empty( $conn['refresh_token_enc'] ) ) {
			return new WP_Error( 'jixo_missing_refresh', __( 'Missing Jixo refresh token. Please reconnect your account.', 'jixo-sports-widgets' ) );
		}
		$refresh_token = $this->settings->decrypt_secret( (string) $conn['refresh_token_enc'] );
		if ( '' === $refresh_token ) {
			return new WP_Error( 'jixo_decrypt_failed', __( 'Could not read stored Jixo credentials. Please reconnect.', 'jixo-sports-widgets' ) );
		}

		$url      = $this->settings->get_api_origin() . '/api/v1/integrations/wordpress/token';
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'grant_type'    => 'refresh_token',
						'refresh_token' => $refresh_token,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status || ! is_array( $data ) || empty( $data['access_token'] ) ) {
			if ( 401 === $status ) {
				$this->clear_local_connection();
			}
			$msg = is_array( $data ) && ! empty( $data['error'] )
				? (string) $data['error']
				: __( 'Unable to refresh Jixo authorization. Please reconnect your account.', 'jixo-sports-widgets' );
			return new WP_Error( 'jixo_refresh_failed', $msg );
		}

		$this->persist_token_response( $data );
		return (string) $data['access_token'];
	}

	/**
	 * Build callback URL inside WordPress admin.
	 *
	 * @return string
	 */
	public function get_callback_url(): string {
		return admin_url( 'admin-post.php?action=jixo_sw_oauth_callback' );
	}

	/**
	 * Generate cryptographically secure base64url string.
	 *
	 * @param int $bytes Random byte length.
	 * @return string
	 */
	private function random_base64url( int $bytes = 32 ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by RFC 7636 OAuth 2.0 PKCE base64url encoding.
		return rtrim( strtr( base64_encode( random_bytes( $bytes ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Initiate OAuth 2.0 + PKCE (S256) connection redirect to Jixo.
	 */
	public function handle_start_connect(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only site administrators can connect a Jixo account.', 'jixo-sports-widgets' ), 403 );
		}
		check_admin_referer( 'jixo_sw_start_connect' );

		$intent = isset( $_GET['intent'] ) ? sanitize_key( wp_unslash( $_GET['intent'] ) ) : 'connect';
		if ( ! in_array( $intent, array( 'connect', 'signup' ), true ) ) {
			$intent = 'connect';
		}

		$state         = $this->random_base64url( 24 );
		$code_verifier = $this->random_base64url( 48 );
		$challenge_raw  = hash( 'sha256', $code_verifier, true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by RFC 7636 OAuth 2.0 PKCE S256 challenge.
		$code_challenge = rtrim( strtr( base64_encode( $challenge_raw ), '+/', '-_' ), '=' );

		set_transient(
			'jixo_sw_pkce_' . $state,
			array(
				'verifier'   => $code_verifier,
				'user_id'    => get_current_user_id(),
				'created_at' => time(),
			),
			15 * MINUTE_IN_SECONDS
		);

		global $wp_version;
		$connect_url = add_query_arg(
			array(
				'site_url'              => home_url(),
				'site_name'             => get_bloginfo( 'name' ),
				'redirect_uri'          => $this->get_callback_url(),
				'state'                 => $state,
				'code_challenge'        => $code_challenge,
				'code_challenge_method' => 'S256',
				'intent'                => $intent,
				'wp_version'            => is_string( $wp_version ) ? $wp_version : '',
				'plugin_version'        => JIXO_SW_VERSION,
				'php_version'           => PHP_VERSION,
			),
			$this->settings->get_api_origin() . '/api/v1/integrations/wordpress/connect'
		);

		// Allow redirect strictly to the allowlisted Jixo origin.
		add_filter(
			'allowed_redirect_hosts',
			function ( array $hosts ): array {
				$parsed = wp_parse_url( $this->settings->get_api_origin() );
				if ( ! empty( $parsed['host'] ) ) {
					$hosts[] = $parsed['host'];
				}
				return $hosts;
			}
		);

		wp_safe_redirect( $connect_url );
		exit;
	}

	/**
	 * Handle OAuth 2.0 callback from Jixo, verify state & PKCE verifier, and store scoped credentials.
	 */
	public function handle_oauth_callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only site administrators can complete Jixo account connection.', 'jixo-sports-widgets' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth 2.0 state parameter provides CSRF protection verified below.
		$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';

		$redirect_connect = admin_url( 'admin.php?page=jixo-sw-connect' );

		if ( '' !== $error ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'jixo_notice' => 'connect_cancelled',
					),
					$redirect_connect
				)
			);
			exit;
		}

		if ( '' === $state || '' === $code ) {
			wp_safe_redirect( add_query_arg( 'jixo_notice', 'connect_invalid', $redirect_connect ) );
			exit;
		}

		$pkce = get_transient( 'jixo_sw_pkce_' . $state );
		delete_transient( 'jixo_sw_pkce_' . $state );

		if ( ! is_array( $pkce ) || empty( $pkce['verifier'] ) || (int) $pkce['user_id'] !== get_current_user_id() ) {
			wp_safe_redirect( add_query_arg( 'jixo_notice', 'connect_state_mismatch', $redirect_connect ) );
			exit;
		}

		$token_url = $this->settings->get_api_origin() . '/api/v1/integrations/wordpress/token';
		$response  = wp_remote_post(
			$token_url,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'grant_type'    => 'authorization_code',
						'code'          => $code,
						'code_verifier' => (string) $pkce['verifier'],
						'redirect_uri'  => $this->get_callback_url(),
						'site_url'      => home_url(),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_safe_redirect( add_query_arg( 'jixo_notice', 'connect_network_error', $redirect_connect ) );
			exit;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status || ! is_array( $data ) || empty( $data['access_token'] ) ) {
			wp_safe_redirect( add_query_arg( 'jixo_notice', 'connect_exchange_failed', $redirect_connect ) );
			exit;
		}

		$this->persist_token_response( $data );
		$this->flush_caches();

		wp_safe_redirect(
			add_query_arg(
				'jixo_notice',
				'connected',
				admin_url( 'admin.php?page=jixo-sw-overview' )
			)
		);
		exit;
	}

	/**
	 * Revoke remote connection and remove local credentials.
	 */
	public function handle_disconnect(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only site administrators can disconnect Jixo.', 'jixo-sports-widgets' ), 403 );
		}
		check_admin_referer( 'jixo_sw_disconnect' );

		$token = $this->get_valid_access_token();
		if ( ! is_wp_error( $token ) && '' !== $token ) {
			wp_remote_post(
				$this->settings->get_api_origin() . '/api/v1/integrations/wordpress/disconnect',
				array(
					'timeout' => 10,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => '{}',
				)
			);
		}

		$this->clear_local_connection();

		wp_safe_redirect(
			add_query_arg(
				'jixo_notice',
				'disconnected',
				admin_url( 'admin.php?page=jixo-sw-connect' )
			)
		);
		exit;
	}

	/**
	 * Persist token exchange / refresh payload securely.
	 *
	 * @param array<string, mixed> $data Token endpoint JSON payload.
	 */
	public function persist_token_response( array $data ): void {
		$existing     = $this->get_connection();
		$account      = isset( $data['account'] ) && is_array( $data['account'] ) ? $data['account'] : array();
		$entitlements = isset( $data['entitlements'] ) && is_array( $data['entitlements'] ) ? $data['entitlements'] : array();
		$site         = isset( $account['connectedSite'] ) && is_array( $account['connectedSite'] ) ? $account['connectedSite'] : array();

		$expires_in = max( 300, (int) ( $data['expires_in'] ?? 43200 ) );
		$record     = array(
			'connection_id'     => sanitize_text_field( (string) ( $data['connection_id'] ?? ( $existing['connection_id'] ?? '' ) ) ),
			'access_token_enc'  => $this->settings->encrypt_secret( (string) $data['access_token'] ),
			'refresh_token_enc' => ! empty( $data['refresh_token'] )
				? $this->settings->encrypt_secret( (string) $data['refresh_token'] )
				: (string) ( $existing['refresh_token_enc'] ?? '' ),
			'expires_at'        => time() + $expires_in,
			'account_email'     => sanitize_email( (string) ( $account['email'] ?? ( $existing['account_email'] ?? '' ) ) ),
			'display_name'      => sanitize_text_field( (string) ( $account['displayName'] ?? ( $existing['display_name'] ?? '' ) ) ),
			'workspace_name'    => sanitize_text_field( (string) ( $account['workspaceName'] ?? ( $existing['workspace_name'] ?? '' ) ) ),
			'domain'            => sanitize_text_field( (string) ( $site['domain'] ?? ( $existing['domain'] ?? '' ) ) ),
			'verified'          => ! empty( $site['verified'] ),
			'plan_tier'         => sanitize_key( (string) ( $entitlements['tier'] ?? ( $existing['plan_tier'] ?? 'free' ) ) ),
			'plan_name'         => sanitize_text_field( (string) ( $entitlements['planDisplayName'] ?? ( $existing['plan_name'] ?? 'Free' ) ) ),
			'connected_at'      => ! empty( $existing['connected_at'] ) ? (int) $existing['connected_at'] : time(),
			'updated_at'        => time(),
		);

		update_option( Jixo_SW_Settings::OPTION_CONNECTION, $record, false );
	}

	/**
	 * Remove stored local tokens and cached account data.
	 */
	public function clear_local_connection(): void {
		delete_option( Jixo_SW_Settings::OPTION_CONNECTION );
		$this->flush_caches();
	}

	/**
	 * Flush cached remote responses.
	 */
	public function flush_caches(): void {
		delete_transient( 'jixo_sw_account_cache' );
		delete_transient( 'jixo_sw_entitlements_cache' );
		delete_transient( 'jixo_sw_usage_cache' );
		delete_transient( 'jixo_sw_widgets_cache' );
	}
}
