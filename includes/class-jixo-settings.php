<?php
/**
 * Plugin settings storage, sanitization, and encrypted credential helpers.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages sanitized plugin settings and safe credential storage.
 */
class Jixo_SW_Settings {

	public const OPTION_SETTINGS   = 'jixo_sw_settings';
	public const OPTION_CONNECTION = 'jixo_sw_connection';

	/**
	 * Allowed Jixo API origins (strict allowlist prevents arbitrary third-party redirects/iframes).
	 *
	 * @var array<int, string>
	 */
	private const ALLOWED_API_ORIGINS = array(
		'https://app.jixo.bot',
	);

	/**
	 * Ensure default option values exist.
	 */
	public function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_SETTINGS, false ) ) {
			add_option( self::OPTION_SETTINGS, $this->get_defaults(), '', false );
		}
	}

	/**
	 * Default settings values.
	 *
	 * @return array<string, mixed>
	 */
	public function get_defaults(): array {
		return array(
			'default_sport'       => 'ufc',
			'default_theme'       => 'dark',
			'default_colorway'    => 'midnight_blue',
			'default_align'       => 'center',
			'lazy_load'           => true,
			'auto_resize'         => true,
			'telemetry_consent'   => false,
			'public_credit_optin' => false,
		);
	}

	/**
	 * Return merged settings array.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all(): array {
		$stored = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, $this->get_defaults() );
	}

	/**
	 * Sanitize and persist plugin settings.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public function update( array $input ): array {
		$current = $this->get_all();
		$sport   = isset( $input['default_sport'] ) ? sanitize_key( (string) $input['default_sport'] ) : $current['default_sport'];
		if ( ! in_array( $sport, array( 'ufc', 'raf' ), true ) ) {
			$sport = 'ufc';
		}

		$theme = isset( $input['default_theme'] ) ? sanitize_key( (string) $input['default_theme'] ) : $current['default_theme'];
		if ( ! in_array( $theme, array( 'dark', 'light' ), true ) ) {
			$theme = 'dark';
		}

		$colorway = isset( $input['default_colorway'] ) ? sanitize_key( (string) $input['default_colorway'] ) : $current['default_colorway'];
		if ( '' === $colorway ) {
			$colorway = 'midnight_blue';
		}

		$align = isset( $input['default_align'] ) ? sanitize_key( (string) $input['default_align'] ) : $current['default_align'];
		if ( ! in_array( $align, array( 'left', 'center', 'right', 'wide', 'full' ), true ) ) {
			$align = 'center';
		}

		$clean = array(
			'default_sport'       => $sport,
			'default_theme'       => $theme,
			'default_colorway'    => $colorway,
			'default_align'       => $align,
			'lazy_load'           => ! empty( $input['lazy_load'] ),
			'auto_resize'         => ! empty( $input['auto_resize'] ),
			'telemetry_consent'   => ! empty( $input['telemetry_consent'] ),
			'public_credit_optin' => ! empty( $input['public_credit_optin'] ),
		);

		update_option( self::OPTION_SETTINGS, $clean, false );
		return $clean;
	}

	/**
	 * Check whether administrator has opted in to optional plugin telemetry.
	 *
	 * @return bool
	 */
	public function is_telemetry_enabled(): bool {
		$all = $this->get_all();
		return ! empty( $all['telemetry_consent'] );
	}

	/**
	 * Return validated Jixo API origin (allows local dev override ONLY via wp-config constant `JIXO_SW_DEV_API_ORIGIN`).
	 *
	 * @return string
	 */
	public function get_api_origin(): string {
		if ( defined( 'JIXO_SW_DEV_API_ORIGIN' ) && is_string( JIXO_SW_DEV_API_ORIGIN ) ) {
			$dev = untrailingslashit( trim( JIXO_SW_DEV_API_ORIGIN ) );
			$p   = wp_parse_url( $dev );
			if (
				is_array( $p ) &&
				! empty( $p['scheme'] ) &&
				! empty( $p['host'] ) &&
				in_array( strtolower( $p['host'] ), array( 'localhost', '127.0.0.1' ), true )
			) {
				return $dev;
			}
		}
		return self::ALLOWED_API_ORIGINS[0];
	}

	/**
	 * Encrypt sensitive token strings at rest using WordPress salts + OpenSSL AES-256-GCM (hex-encoded).
	 *
	 * @param string $plaintext Plain secret string.
	 * @return string
	 */
	public function encrypt_secret( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			return 'hex:' . bin2hex( $plaintext );
		}
		$key = hash( 'sha256', wp_salt( 'auth' ) . '|jixo_sw_v1', true );
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $ct ) {
			return 'hex:' . bin2hex( $plaintext );
		}
		return 'gcmh:' . bin2hex( $iv . $tag . $ct );
	}

	/**
	 * Decrypt a secret stored via `encrypt_secret`.
	 *
	 * @param string $encoded Stored ciphertext string.
	 * @return string
	 */
	public function decrypt_secret( string $encoded ): string {
		if ( '' === $encoded ) {
			return '';
		}
		if ( str_starts_with( $encoded, 'hex:' ) ) {
			$dec = hex2bin( substr( $encoded, 4 ) );
			return false !== $dec ? $dec : '';
		}
		if ( str_starts_with( $encoded, 'gcmh:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = hex2bin( substr( $encoded, 5 ) );
			if ( false === $raw || strlen( $raw ) < 29 ) {
				return '';
			}
			$iv  = substr( $raw, 0, 12 );
			$tag = substr( $raw, 12, 16 );
			$ct  = substr( $raw, 28 );
			$key = hash( 'sha256', wp_salt( 'auth' ) . '|jixo_sw_v1', true );
			$pt  = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false !== $pt ? $pt : '';
		}
		return '';
	}
}
