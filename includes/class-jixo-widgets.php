<?php
/**
 * WordPress REST API proxy (`/wp-json/jixo/v1/*`) and responsive widget renderer.
 *
 * Keeps all Jixo credentials strictly server-side inside WordPress while allowing
 * authorized editors (`edit_posts`) to search content, preview widgets, create independent
 * widgets, and embed them in Gutenberg, Elementor, and Classic Editor without exposing
 * billing settings or private tokens.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides WP REST routes and frontend/editor iframe HTML rendering.
 */
class Jixo_SW_Widgets {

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
	 * Constructor.
	 *
	 * @param Jixo_SW_Settings $settings Settings service.
	 * @param Jixo_SW_Auth     $auth     Auth service.
	 * @param Jixo_SW_API      $api      API client.
	 */
	public function __construct( Jixo_SW_Settings $settings, Jixo_SW_Auth $auth, Jixo_SW_API $api ) {
		$this->settings = $settings;
		$this->auth     = $auth;
		$this->api      = $api;

		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Register internal WordPress REST API endpoints under `jixo/v1`.
	 */
	public function register_rest_routes(): void {
		$ns = 'jixo/v1';

		// Editors (`edit_posts`) can view catalog, search, request non-billable preview tokens, list & publish widgets.
		register_rest_route(
			$ns,
			'/catalog',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_get_catalog' ),
				'permission_callback' => array( $this, 'can_edit_content' ),
			)
		);

		register_rest_route(
			$ns,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_search' ),
				'permission_callback' => array( $this, 'can_edit_content' ),
			)
		);

		register_rest_route(
			$ns,
			'/preview-token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_preview_token' ),
				'permission_callback' => array( $this, 'can_edit_content' ),
			)
		);

		register_rest_route(
			$ns,
			'/widgets',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_list_widgets' ),
					'permission_callback' => array( $this, 'can_edit_content' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_create_widget' ),
					'permission_callback' => array( $this, 'can_edit_content' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/widgets/(?P<id>wgt_[a-zA-Z0-9_-]{6,40})',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'rest_update_widget' ),
					'permission_callback' => array( $this, 'can_edit_content' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'rest_delete_widget' ),
					'permission_callback' => array( $this, 'can_manage_account' ),
				),
			)
		);

		// Safe entitlement summary (plan tier & feature flags only; hides billing emails from non-admins).
		register_rest_route(
			$ns,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_get_status' ),
				'permission_callback' => array( $this, 'can_edit_content' ),
			)
		);
	}

	/**
	 * Permission callback: Editors & Authors who can insert widgets into posts.
	 *
	 * @return bool
	 */
	public function can_edit_content(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission callback: Site administrators only.
	 *
	 * @return bool
	 */
	public function can_manage_account(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * REST: Return dynamic sports + widget catalog.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_get_catalog() {
		$res = $this->api->get_catalog();
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * REST: Search UFC & RAF athletes, matchups, historical bouts, and events.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_search( WP_REST_Request $request ) {
		$q           = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$sport       = sanitize_key( (string) ( $request->get_param( 'sport' ) ?: 'all' ) );
		$widget_type = sanitize_key( (string) ( $request->get_param( 'widgetType' ) ?: '' ) );
		$category    = sanitize_key( (string) ( $request->get_param( 'category' ) ?: 'all' ) );

		$res = $this->api->search_content( $q, $sport, $widget_type, $category );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * REST: Request a non-billable origin-bound editor preview token.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_preview_token() {
		$res = $this->api->get_editor_preview_token();
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * REST: Return safe connection + entitlement status (never leaks credentials or admin billing PII to editors).
	 *
	 * @return WP_REST_Response
	 */
	public function rest_get_status(): WP_REST_Response {
		$connected = $this->auth->is_connected();
		$is_admin  = current_user_can( 'manage_options' );
		$summary   = $this->auth->get_safe_connection_summary();

		$out = array(
			'connected'  => $connected,
			'canManage'  => $is_admin,
			'planTier'   => $connected ? ( $summary['planTier'] ?? 'free' ) : 'free',
			'planName'   => $connected ? ( $summary['planName'] ?? 'Free' ) : 'Not Connected',
			'domain'     => $connected ? ( $summary['domain'] ?? '' ) : '',
			'verified'   => $connected && ! empty( $summary['verified'] ),
		);

		if ( $connected ) {
			$ent = $this->api->get_entitlements();
			if ( ! is_wp_error( $ent ) && ! empty( $ent['entitlements'] ) && is_array( $ent['entitlements'] ) ) {
				$e                   = $ent['entitlements'];
				$out['planTier']     = (string) ( $e['tier'] ?? $out['planTier'] );
				$out['planName']     = (string) ( $e['planDisplayName'] ?? $out['planName'] );
				$out['features']     = $e['features'] ?? array();
				$out['allowances']   = $e['allowances'] ?? array();
				$out['plansMatrix']  = $e['plansMatrix'] ?? array();
				if ( $is_admin ) {
					$out['urls'] = $e['urls'] ?? array();
				}
			}
		}

		return rest_ensure_response( $out );
	}

	/**
	 * REST: List saved published widgets for this connected workspace.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_list_widgets( WP_REST_Request $request ) {
		if ( ! $this->auth->is_connected() ) {
			return rest_ensure_response(
				array(
					'ok'        => true,
					'connected' => false,
					'widgets'   => array(),
				)
			);
		}
		$force = (bool) $request->get_param( 'refresh' );
		$res   = $this->api->list_widgets( $force );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * REST: Create a new independent published widget on Jixo (never overwrites existing widgets).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_create_widget( WP_REST_Request $request ) {
		if ( ! $this->auth->is_connected() ) {
			return new WP_Error(
				'jixo_not_connected',
				__( 'Connect a free Jixo account before publishing widgets.', 'jixo-sports-widgets' ),
				array( 'status' => 401 )
			);
		}

		$params  = (array) $request->get_json_params();
		$payload = $this->sanitize_widget_payload( $params );
		$idem    = sanitize_text_field( (string) ( $request->get_header( 'idempotency-key' ) ?: ( $params['idempotencyKey'] ?? '' ) ) );

		$res = $this->api->create_widget( $payload, $idem );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 201 );
	}

	/**
	 * REST: Explicitly update an existing saved widget ID.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_update_widget( WP_REST_Request $request ) {
		if ( ! $this->auth->is_connected() ) {
			return new WP_Error( 'jixo_not_connected', __( 'Connect a Jixo account first.', 'jixo-sports-widgets' ), array( 'status' => 401 ) );
		}
		$widget_id = sanitize_text_field( (string) $request->get_param( 'id' ) );
		$params    = (array) $request->get_json_params();
		$payload   = $this->sanitize_widget_payload( $params );

		$res = $this->api->update_widget( $widget_id, $payload );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * REST: Delete a saved widget (administrators only).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_delete_widget( WP_REST_Request $request ) {
		$widget_id = sanitize_text_field( (string) $request->get_param( 'id' ) );
		$res       = $this->api->delete_widget( $widget_id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * Sanitize create/update widget payload strictly before forwarding to Jixo v1 API.
	 *
	 * @param array<string, mixed> $params Raw request body.
	 * @return array<string, mixed>
	 */
	private function sanitize_widget_payload( array $params ): array {
		$sport = sanitize_key( (string) ( $params['sport'] ?? 'ufc' ) );
		if ( ! in_array( $sport, array( 'ufc', 'raf' ), true ) ) {
			$sport = 'ufc';
		}

		$theme = sanitize_key( (string) ( $params['theme'] ?? 'dark' ) );
		if ( ! in_array( $theme, array( 'dark', 'light' ), true ) ) {
			$theme = 'dark';
		}

		$mode = sanitize_key( (string) ( $params['contentSelectionMode'] ?? 'automatic' ) );
		if ( ! in_array( $mode, array( 'automatic', 'specific', 'follow_athlete' ), true ) ) {
			$mode = 'automatic';
		}

		$out = array(
			'name'                     => isset( $params['name'] ) ? sanitize_text_field( (string) $params['name'] ) : '',
			'selectedSummaryTitle'     => isset( $params['selectedSummaryTitle'] ) ? sanitize_text_field( (string) $params['selectedSummaryTitle'] ) : '',
			'sport'                    => $sport,
			'widgetType'               => sanitize_key( (string) ( $params['widgetType'] ?? ( 'raf' === $sport ? 'raf-match-center' : 'ufc-match-center' ) ) ),
			'theme'                    => $theme,
			'colorway'                 => sanitize_key( (string) ( $params['colorway'] ?? 'midnight_blue' ) ),
			'contentSelectionMode'     => $mode,
			'combatEventSelectionMode' => ( 'specific' === $mode && ! empty( $params['combatEventSlug'] ) ) ? 'manual' : 'auto',
			'combatEventSlug'          => ! empty( $params['combatEventSlug'] ) ? sanitize_text_field( (string) $params['combatEventSlug'] ) : null,
			'rafBoutId'                => ! empty( $params['rafBoutId'] ) ? sanitize_text_field( (string) $params['rafBoutId'] ) : null,
			'combatDefaultDivision'    => ! empty( $params['combatDefaultDivision'] ) ? sanitize_text_field( (string) $params['combatDefaultDivision'] ) : null,
			'followAthleteSlug'        => ! empty( $params['followAthleteSlug'] ) ? sanitize_title( (string) $params['followAthleteSlug'] ) : null,
			'followAthleteName'        => ! empty( $params['followAthleteName'] ) ? sanitize_text_field( (string) $params['followAthleteName'] ) : null,
			'combatShowHeadshots'      => ! isset( $params['combatShowHeadshots'] ) || (bool) $params['combatShowHeadshots'],
			'combatShowRankings'       => ! isset( $params['combatShowRankings'] ) || (bool) $params['combatShowRankings'],
			'combatAutoTransition'     => ! isset( $params['combatAutoTransition'] ) || (bool) $params['combatAutoTransition'],
			'showCurrentOdds'          => ! empty( $params['showCurrentOdds'] ),
			'showPredictions'          => ! empty( $params['showPredictions'] ),
		);

		if ( ! empty( $params['multiPromoRail'] ) && is_array( $params['multiPromoRail'] ) ) {
			$promos = array();
			if ( ! empty( $params['multiPromoRail']['promotions'] ) && is_array( $params['multiPromoRail']['promotions'] ) ) {
				foreach ( $params['multiPromoRail']['promotions'] as $p ) {
					$pk = sanitize_key( (string) $p );
					if ( in_array( $pk, array( 'ufc', 'raf' ), true ) ) {
						$promos[] = $pk;
					}
				}
			}
			if ( ! empty( $promos ) ) {
				$out['multiPromoRail'] = array( 'promotions' => array_values( array_unique( $promos ) ) );
			}
		}

		return $out;
	}

	/**
	 * Validate a persistent Jixo widget ID (`wgt_...`).
	 *
	 * @param string $widget_id Raw widget identifier.
	 * @return bool
	 */
	public function is_valid_widget_id( string $widget_id ): bool {
		return 1 === preg_match( '/^wgt_[a-zA-Z0-9_-]{6,40}$/', trim( $widget_id ) );
	}

	/**
	 * Sanitize CSS width attribute (accepts `%`, `px`, `rem`, `vw` only).
	 *
	 * @param string $raw Raw width value.
	 * @return string
	 */
	public function sanitize_width( string $raw ): string {
		$w = trim( $raw );
		if ( preg_match( '/^(\d{1,4})(px|%|rem|vw)$/', $w ) ) {
			return $w;
		}
		return '100%';
	}

	/**
	 * Render a validated, responsive, auto-resizing production Jixo widget embed.
	 *
	 * Strictly allows canonical `https://app.jixo.bot/embed/{widgetId}` URLs only — never
	 * allows arbitrary third-party iframe URLs or manual plan/entitlement overrides.
	 *
	 * @param array<string, mixed> $attrs Presentation & identifier attributes.
	 * @return string Safe HTML markup.
	 */
	public function render_embed_html( array $attrs ): string {
		$widget_id = isset( $attrs['widgetId'] ) ? trim( (string) $attrs['widgetId'] ) : '';
		if ( ! $this->is_valid_widget_id( $widget_id ) ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return '<div class="jixo-sw-notice">' . esc_html__( 'Jixo Sports Widget: Please select or publish a valid Jixo widget ID (wgt_...).', 'jixo-sports-widgets' ) . '</div>';
			}
			return '';
		}

		$settings    = $this->settings->get_all();
		$width       = $this->sanitize_width( (string) ( $attrs['width'] ?? '100%' ) );
		$align       = sanitize_key( (string) ( $attrs['align'] ?? $settings['default_align'] ) );
		if ( ! in_array( $align, array( 'left', 'center', 'right', 'wide', 'full' ), true ) ) {
			$align = 'center';
		}
		$min_height  = max( 220, min( 1600, (int) ( $attrs['height'] ?? 480 ) ) );
		$title       = ! empty( $attrs['title'] )
			? sanitize_text_field( (string) $attrs['title'] )
			: __( 'Jixo Live Sports Widget', 'jixo-sports-widgets' );
		$auto_resize = isset( $attrs['autoResize'] ) ? (bool) $attrs['autoResize'] : ! empty( $settings['auto_resize'] );
		$lazy_load   = isset( $attrs['lazyLoad'] ) ? (bool) $attrs['lazyLoad'] : ! empty( $settings['lazy_load'] );

		// Canonical permanent production embed URL — never leaks preview tokens or arbitrary hosts.
		$embed_url = $this->settings->get_api_origin() . '/embed/' . rawurlencode( $widget_id );

		// Optional dynamic content parameters (strictly allowlisted, validated server-side by Jixo).
		$dynamic_query = array();
		$allowed_dyn   = array( 'event', 'bout', 'matchup', 'division', 'source', 'state', 'promotion' );
		foreach ( $allowed_dyn as $dk ) {
			if ( ! empty( $attrs[ $dk ] ) && is_string( $attrs[ $dk ] ) ) {
				$clean_val = sanitize_text_field( $attrs[ $dk ] );
				if ( '' !== $clean_val && strlen( $clean_val ) <= 120 ) {
					$dynamic_query[ $dk ] = $clean_val;
				}
			}
		}
		if ( ! empty( $dynamic_query ) ) {
			$embed_url = add_query_arg( $dynamic_query, $embed_url );
		}

		// Enqueue lightweight frontend stylesheet and cross-origin auto-resizer only when needed.
		wp_enqueue_style( 'jixo-sw-frontend' );
		if ( $auto_resize ) {
			wp_enqueue_script( 'jixo-sw-resizer' );
		}

		$instance_id   = 'jixo-w-' . wp_unique_id();
		$wrapper_class = 'jixo-sw-embed-wrap jixo-sw-align-' . $align;
		$wrap_style    = '100%' === $width ? 'width:100%;max-width:100%;' : 'width:' . $width . ';max-width:100%;';

		$html  = '<div class="' . esc_attr( $wrapper_class ) . '" style="' . esc_attr( $wrap_style ) . '">';
		$html .= '<iframe';
		$html .= ' id="' . esc_attr( $instance_id ) . '"';
		$html .= ' class="jixo-sw-iframe"';
		$html .= ' src="' . esc_url( $embed_url ) . '"';
		$html .= ' data-jixo-widget="' . esc_attr( $widget_id ) . '"';
		$html .= ' data-jixo-auto-height="' . ( $auto_resize ? 'true' : 'false' ) . '"';
		$html .= ' data-skip-fitvids="1"';
		$html .= ' width="100%"';
		$html .= ' height="' . esc_attr( (string) $min_height ) . '"';
		if ( $lazy_load ) {
			$html .= ' loading="lazy"';
		}
		$html .= ' title="' . esc_attr( $title ) . '"';
		$html .= ' referrerpolicy="strict-origin-when-cross-origin"';
		$html .= ' allowfullscreen';
		$html .= '></iframe>';
		$html .= '</div>';

		return $html;
	}
}
