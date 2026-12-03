<?php
/**
 * Read the scalar inputs used by the connector's WordPress screens.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Access individual request fields without passing the whole request to a handler. */
final class Request {
	/**
	 * Read a display parameter or OAuth client identifier.
	 *
	 * @param string $key Parameter name.
	 * @param string $fallback Value used when the field is absent.
	 */
	public static function query( string $key, string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check only.
		if ( ! isset( $_GET[ $key ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only; plain_text rejects malformed identifiers.
		return is_string( $_GET[ $key ] ) ? self::plain_text( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * Read one scalar from a form. Each action verifies its own nonce before writing.
	 *
	 * @param string $key Posted field name.
	 * @param string $fallback Value for an absent field.
	 */
	public static function field( string $key, string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Presence check only.
		if ( ! isset( $_POST[ $key ] ) ) {
			return $fallback;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- plain_text validates the input; the action checks its nonce and allowed values.
		return is_string( $_POST[ $key ] ) ? self::plain_text( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Preserve exact identifiers, including percent-encoded OAuth URLs. Reject malformed text.
	 *
	 * @param string $value Unslashed request field.
	 */
	private static function plain_text( string $value ): string {
		return 1 === preg_match( '/\A[^<>\p{Cc}]*\z/u', $value ) ? $value : '';
	}

	/**
	 * Return the HTTP verb for routing and method checks.
	 */
	public static function method(): string {
		return sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
	}
}
