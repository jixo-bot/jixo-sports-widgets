<?php
/**
 * Scoped HTTP client for the Jixo v1 WordPress Integration API.
 *
 * Strictly communicates only with the allowlisted Jixo API origin and handles
 * automatic token refresh, short transient caching, and graceful downtime errors.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Communicates with `https://app.jixo.bot/api/v1/*`.
 */
class Jixo_SW_API {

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
	 * Constructor.
	 *
	 * @param Jixo_SW_Settings $settings Settings service.
	 * @param Jixo_SW_Auth     $auth     Auth service.
	 */
	public function __construct( Jixo_SW_Settings $settings, Jixo_SW_Auth $auth ) {
		$this->settings = $settings;
		$this->auth     = $auth;
	}

	/**
	 * Execute a request to Jixo v1 API.
	 *
	 * @param string               $method       HTTP method (GET, POST, PATCH, DELETE).
	 * @param string               $path         Relative path starting with `/api/v1/`.
	 * @param array<string, mixed> $args         Optional query/body/auth/headers.
	 * @param bool                 $is_retry     Internal retry flag after token refresh.
	 * @return array<string, mixed>|WP_Error
	 */
	public function request( string $method, string $path, array $args = array(), bool $is_retry = false ) {
		if ( ! str_starts_with( $path, '/api/v1/' ) ) {
			return new WP_Error( 'jixo_invalid_endpoint', __( 'Invalid Jixo API endpoint.', 'jixo-sports-widgets' ) );
		}

		$require_auth = ! isset( $args['auth'] ) || (bool) $args['auth'];
		$headers      = array(
			'Accept'       => 'application/json',
			'User-Agent'   => 'JixoSportsWidgetsWP/' . JIXO_SW_VERSION . '; ' . home_url(),
		);

		if ( ! empty( $args['headers'] ) && is_array( $args['headers'] ) ) {
			foreach ( $args['headers'] as $hk => $hv ) {
				$headers[ (string) $hk ] = (string) $hv;
			}
		}

		if ( $require_auth || ( ! empty( $args['optional_auth'] ) && $this->auth->is_connected() ) ) {
			$token = $this->auth->get_valid_access_token();
			if ( is_wp_error( $token ) ) {
				if ( $require_auth ) {
					return $token;
				}
			} elseif ( '' !== $token ) {
				$headers['Authorization'] = 'Bearer ' . $token;
			}
		}

		$url = $this->settings->get_api_origin() . $path;
		if ( ! empty( $args['query'] ) && is_array( $args['query'] ) ) {
			$url = add_query_arg( $args['query'], $url );
		}

		$http_args = array(
			'method'  => strtoupper( $method ),
			'timeout' => (int) ( $args['timeout'] ?? 15 ),
			'headers' => $headers,
		);

		if ( isset( $args['body'] ) && in_array( strtoupper( $method ), array( 'POST', 'PATCH', 'PUT' ), true ) ) {
			$http_args['headers']['Content-Type'] = 'application/json';
			$http_args['body']                    = wp_json_encode( $args['body'] );
		}

		$response = wp_remote_request( $url, $http_args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'jixo_api_unreachable',
				__( 'Unable to reach Jixo servers right now. Existing published embeds continue running independently.', 'jixo-sports-widgets' ),
				array( 'status' => 503 )
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		// Automatically refresh expired token once on 401.
		if ( 401 === $status && ! $is_retry && $require_auth && $this->auth->is_connected() ) {
			$refreshed = $this->auth->refresh_tokens();
			if ( ! is_wp_error( $refreshed ) ) {
				return $this->request( $method, $path, $args, true );
			}
		}

		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'jixo_bad_response',
				__( 'Unexpected response received from Jixo API.', 'jixo-sports-widgets' ),
				array( 'status' => $status > 0 ? $status : 502 )
			);
		}

		if ( $status >= 400 ) {
			$code = ! empty( $body['code'] ) ? sanitize_key( (string) $body['code'] ) : 'jixo_api_error';
			$msg  = ! empty( $body['error'] ) ? (string) $body['error'] : __( 'Jixo API request failed.', 'jixo-sports-widgets' );
			return new WP_Error(
				$code,
				$msg,
				array(
					'status'    => $status,
					'code'      => $body['code'] ?? $code,
					'preflight' => $body['preflight'] ?? null,
				)
			);
		}

		return $body;
	}

	/**
	 * Fetch dynamic sports catalog (cached 15 minutes).
	 *
	 * @param bool $force_refresh Bypass transient cache.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_sports( bool $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'jixo_sw_sports_cache' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = $this->request( 'GET', '/api/v1/sports', array( 'auth' => false ) );
		if ( ! is_wp_error( $res ) ) {
			set_transient( 'jixo_sw_sports_cache', $res, 15 * MINUTE_IN_SECONDS );
		}
		return $res;
	}

	/**
	 * Fetch dynamic widget catalog (cached 15 minutes).
	 *
	 * @param bool $force_refresh Bypass transient cache.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_catalog( bool $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'jixo_sw_catalog_cache' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = $this->request( 'GET', '/api/v1/widgets/catalog', array( 'auth' => false ) );
		if ( ! is_wp_error( $res ) ) {
			set_transient( 'jixo_sw_catalog_cache', $res, 15 * MINUTE_IN_SECONDS );
		}
		return $res;
	}

	/**
	 * Fetch connected account details (cached 5 minutes).
	 *
	 * @param bool $force_refresh Bypass transient cache.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_account( bool $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'jixo_sw_account_cache' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = $this->request( 'GET', '/api/v1/account' );
		if ( ! is_wp_error( $res ) ) {
			set_transient( 'jixo_sw_account_cache', $res, 5 * MINUTE_IN_SECONDS );
		}
		return $res;
	}

	/**
	 * Fetch authoritative subscription entitlements (cached 2 minutes).
	 *
	 * @param bool $force_refresh Bypass transient cache.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_entitlements( bool $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'jixo_sw_entitlements_cache' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = $this->request( 'GET', '/api/v1/entitlements' );
		if ( ! is_wp_error( $res ) ) {
			set_transient( 'jixo_sw_entitlements_cache', $res, 2 * MINUTE_IN_SECONDS );
		}
		return $res;
	}

	/**
	 * Fetch monthly/daily usage analytics (cached 2 minutes).
	 *
	 * @param bool $force_refresh Bypass transient cache.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_usage( bool $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'jixo_sw_usage_cache' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = $this->request( 'GET', '/api/v1/usage' );
		if ( ! is_wp_error( $res ) ) {
			set_transient( 'jixo_sw_usage_cache', $res, 2 * MINUTE_IN_SECONDS );
		}
		return $res;
	}

	/**
	 * List published widgets belonging to the connected Jixo workspace.
	 *
	 * @param bool $force_refresh Bypass cache.
	 * @return array<string, mixed>|WP_Error
	 */
	public function list_widgets( bool $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'jixo_sw_widgets_cache' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = $this->request( 'GET', '/api/v1/widgets' );
		if ( ! is_wp_error( $res ) ) {
			set_transient( 'jixo_sw_widgets_cache', $res, 60 );
		}
		return $res;
	}

	/**
	 * Create a brand-new independent published widget with an idempotency key.
	 *
	 * @param array<string, mixed> $payload         Widget creation fields.
	 * @param string               $idempotency_key Client idempotency key.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_widget( array $payload, string $idempotency_key = '' ) {
		$headers = array();
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = sanitize_text_field( $idempotency_key );
		}
		$res = $this->request(
			'POST',
			'/api/v1/widgets',
			array(
				'body'    => $payload,
				'headers' => $headers,
			)
		);
		if ( ! is_wp_error( $res ) ) {
			$this->auth->flush_caches();
		}
		return $res;
	}

	/**
	 * Explicitly update an existing saved widget by ID.
	 *
	 * @param string               $widget_id Persistent widget ID (`wgt_...`).
	 * @param array<string, mixed> $payload   Updated fields.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_widget( string $widget_id, array $payload ) {
		if ( ! preg_match( '/^wgt_[a-zA-Z0-9_-]{6,40}$/', $widget_id ) ) {
			return new WP_Error( 'jixo_invalid_widget_id', __( 'Invalid Jixo widget identifier.', 'jixo-sports-widgets' ) );
		}
		$res = $this->request(
			'PATCH',
			'/api/v1/widgets/' . rawurlencode( $widget_id ),
			array( 'body' => $payload )
		);
		if ( ! is_wp_error( $res ) ) {
			$this->auth->flush_caches();
		}
		return $res;
	}

	/**
	 * Permanently delete/revoke a widget in the connected workspace.
	 *
	 * @param string $widget_id Persistent widget ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function delete_widget( string $widget_id ) {
		if ( ! preg_match( '/^wgt_[a-zA-Z0-9_-]{6,40}$/', $widget_id ) ) {
			return new WP_Error( 'jixo_invalid_widget_id', __( 'Invalid Jixo widget identifier.', 'jixo-sports-widgets' ) );
		}
		$res = $this->request( 'DELETE', '/api/v1/widgets/' . rawurlencode( $widget_id ) );
		if ( ! is_wp_error( $res ) ) {
			$this->auth->flush_caches();
		}
		return $res;
	}

	/**
	 * Search UFC & RAF athletes, matchups, historical bouts, events, and divisions.
	 *
	 * @param string $query       Search string.
	 * @param string $sport       Sport filter (`ufc`, `raf`, `all`).
	 * @param string $widget_type Optional active widget preset.
	 * @param string $category    Optional category filter.
	 * @return array<string, mixed>|WP_Error
	 */
	public function search_content( string $query, string $sport = 'all', string $widget_type = '', string $category = 'all' ) {
		return $this->request(
			'GET',
			'/api/v1/search',
			array(
				'auth'          => false,
				'optional_auth' => true,
				'query'         => array(
					'q'          => $query,
					'sport'      => $sport,
					'widgetType' => $widget_type,
					'category'   => $category,
					'limit'      => 20,
				),
			)
		);
	}

	/**
	 * Request a short-lived, origin-bound, non-billable preview token for WP editor previews.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_editor_preview_token() {
		return $this->request(
			'POST',
			'/api/v1/widgets/preview-token',
			array(
				'auth'          => false,
				'optional_auth' => true,
				'body'          => array(
					'site_url' => home_url(),
				),
			)
		);
	}

	/**
	 * Send optional consent-gated telemetry heartbeat.
	 *
	 * @param array<string, mixed> $payload Telemetry data.
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_telemetry( array $payload ) {
		return $this->request(
			'POST',
			'/api/v1/integrations/wordpress/telemetry',
			array( 'body' => $payload )
		);
	}
}
