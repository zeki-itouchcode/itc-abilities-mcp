<?php
/**
 * Explain prerequisites without invoking tools or impersonating users.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Compare provider-declared requirements with a role or user. */
final class PermissionHint {
	/**
	 * Show minimum capabilities only. The provider can still refuse a request.
	 *
	 * @param \WP_Ability       $ability Registered tool.
	 * @param \WP_Role|\WP_User $subject Selected role or user.
	 * @return array{message:string,missing:bool}
	 */
	public static function describe( \WP_Ability $ability, \WP_Role|\WP_User $subject ): array {
		if ( is_callable( array( $ability, 'get_required_capabilities' ) ) ) {
			$caps = $ability->get_required_capabilities();
		} else {
			// Older WordPress versions expose our draft requirement through registered metadata.
			$cap  = $ability->get_meta()['itcabmc_create_capability'] ?? '';
			$caps = is_string( $cap ) && '' !== $cap ? array( $cap ) : array();
		}
		$caps    = array_unique( $caps );
		$missing = array();
		foreach ( $caps as $cap ) {
			if ( ! $subject->has_cap( $cap ) ) {
				$missing[] = $cap;
			}
		}
		$message = '';
		if ( $missing ) {
			$template = $subject instanceof \WP_Role
				/* translators: %s: missing capability names. */
				? __( 'This role alone lacks %s.', 'itc-abilities-mcp' )
				/* translators: %s: missing capability names. */
				: __( 'This user lacks %s.', 'itc-abilities-mcp' );
			$message = sprintf( $template, implode( ', ', $missing ) );
		} elseif ( $caps ) {
			/* translators: %s: minimum capability names. */
			$message = sprintf( __( 'Requires %s.', 'itc-abilities-mcp' ), implode( ', ', $caps ) );
		}
		return array(
			'message' => $message,
			'missing' => ! empty( $missing ),
		);
	}
}
