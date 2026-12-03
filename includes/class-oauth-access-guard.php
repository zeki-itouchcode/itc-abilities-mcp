<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;
use WPMedia\MCP\OAuth\Auth\JWT;
use WPMedia\MCP\OAuth\Auth\ParseBodyTrait;
use WPMedia\MCP\OAuth\Auth\Rewrite;
use WPMedia\MCP\OAuth\Auth\SecretManager;

final class OAuthAccessGuard {
	use ParseBodyTrait;

	private const CODE_PREFIX = 'mcp_oauth_code_';

	private string $consent_state = '';

	public function register(): void {
		add_action( 'template_redirect', [ $this, 'check_request' ], 8 );
	}

	public function check_request(): void {
		$endpoint = get_query_var( Rewrite::OAUTH_QUERY_VAR );
		if ( in_array( $endpoint, [ 'authorize', 'authorize-callback', 'consent' ], true ) ) {
			$user_id = get_current_user_id();
			$state = AccountAccess::authorization_state( $user_id );
			if ( $user_id && ! AccountAccess::can_connect( $user_id ) ) {
				nocache_headers();
				wp_die( esc_html__( 'Your account cannot connect to assistants on this site.', 'itc-abilities-mcp' ), '', [ 'response' => 403 ] );
			}

			if ( 'authorize-callback' === $endpoint ) {
				add_filter( 'gettext_mcp-oauth', [ $this, 'consent_copy' ], 10, 2 );
			}

			if ( 'consent' === $endpoint && '' !== $state && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
				$this->consent_state = $state;
				add_action( 'set_transient', [ $this, 'record_consent' ], 10, 3 );
			}
		}

		if ( is_multisite() && 'revoke' === $endpoint && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$token = $this->parse_body()['token'] ?? '';
			$claims = is_string( $token ) && '' !== $token ? JWT::decode( $token, SecretManager::get_secret(), false ) : null;
			if ( '' !== $token && ( home_url() !== ( $claims['iss'] ?? '' )
				|| null === ConnectionPolicy::connection( (int) ( $claims['sub'] ?? 0 ), (string) ( $claims['app_pass_id'] ?? '' ) ) ) ) {
				nocache_headers();
				wp_send_json( new \stdClass() );
			}
		}

		if ( 'token' === $endpoint && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$this->check_exchange();
		}
	}

	public function consent_copy( string $translated, string $source ): string {
		if ( 'Verified publisher: %s' === $source ) {
			/* translators: %s: OAuth client profile identifier. */
			return __( 'Client profile: %s', 'itc-abilities-mcp' );
		}
		if ( str_starts_with( $source, '%1$s is requesting access to the MCP tools of %2$s on your behalf.' ) ) {
			/* translators: 1: app name, 2: WordPress site name. */
			return __( 'Connect %1$s to %2$s. This app can use the abilities your WordPress administrator assigned to your account.', 'itc-abilities-mcp' );
		}
		return $translated;
	}

	/** Bind the code to the account state present when the consent request began. */
	public function record_consent( string $key, mixed $data, int $expiration ): void {
		if ( ! str_starts_with( $key, self::CODE_PREFIX ) || ! is_array( $data ) || isset( $data['itc_access_state'] )
			|| get_current_user_id() !== (int) ( $data['user_id'] ?? 0 ) ) {
			return;
		}

		$data['itc_access_state'] = $this->consent_state;
		set_transient( $key, $data, $expiration );
	}

	private function check_exchange(): void {
		$body = array_map( 'sanitize_text_field', $this->parse_body() );
		switch ( $body['grant_type'] ?? '' ) {
			case 'authorization_code':
				$code_key = self::code_key( $body['code'] ?? null );
				$code     = $code_key ? get_transient( $code_key ) : false;
				if ( ! is_array( $code ) ) {
					return;
				}

				$user_id = (int) ( $code['user_id'] ?? 0 );
				$state   = (string) ( $code['itc_access_state'] ?? '' );
				if ( ! AccountAccess::can_connect( $user_id ) || $state !== AccountAccess::authorization_state( $user_id ) ) {
					$this->deny_exchange();
				}

				// Check again at credential creation in case the account changed during this exchange.
				add_action( 'wp_create_application_password', function ( int $created_for, array $item ) use ( $user_id, $state ): void {
					if ( $created_for === $user_id && ! AccountAccess::record_session( $user_id, $item['uuid'], $state ) ) {
						WP_Application_Passwords::delete_application_password( $user_id, $item['uuid'] );
						$this->deny_exchange();
					}
				}, 10, 2 );
				return;

			case 'refresh_token':
				$token = $body['refresh_token'] ?? '';
				$claims = is_string( $token ) && '' !== $token ? JWT::decode( $token, SecretManager::get_secret() ) : null;
				if ( 'refresh' === ( $claims['type'] ?? '' ) && home_url() === ( $claims['iss'] ?? '' )
					&& null === ConnectionPolicy::connection( (int) ( $claims['sub'] ?? 0 ), (string) ( $claims['app_pass_id'] ?? '' ) ) ) {
					$this->deny_exchange();
				}
				return;
		}
	}

	private static function code_key( mixed $code ): string {
		return is_string( $code ) && preg_match( '/\A[a-f0-9]{64}\z/', $code ) ? self::CODE_PREFIX . $code : '';
	}

	private function deny_exchange(): never {
		nocache_headers();
		wp_send_json( [
			'error'             => 'invalid_grant',
			'error_description' => __( 'This MCP authorization is no longer available.', 'itc-abilities-mcp' ),
		], 400 );
		exit;
	}
}
