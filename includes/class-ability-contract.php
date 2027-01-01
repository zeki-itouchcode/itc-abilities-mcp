<?php
/**
 * Local developer diagnostics for native WordPress registrations.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Ability;
use WP\MCP\Abilities\McpAbilityExposure;

/** Read-only registration facts. Never use as authorization for a request. */
final class AbilityContract {
	public const VERSION = 1;

	/**
	 * Normalize only identifiers suitable for a local comparison. Missing declarations,
	 * including callback-only checks, tell us nothing about runtime permissions.
	 *
	 * @param WP_Ability $ability Registered ability.
	 * @return list<string>|null
	 */
	private static function capabilities( WP_Ability $ability ): ?array {
		if ( ! is_callable( array( $ability, 'get_required_capabilities' ) ) ) {
			return null;
		}
		$caps = $ability->get_required_capabilities();
		if ( ! $caps || ! is_array( $caps ) || ! array_is_list( $caps ) ) {
			return null;
		}
		foreach ( $caps as $cap ) {
			if ( ! is_string( $cap ) || ! preg_match( '/^[a-zA-Z0-9._:-]{1,128}$/D', $cap ) ) {
				return null;
			}
		}
		sort( $caps, SORT_STRING );
		return array_values( array_unique( $caps ) );
	}

	/**
	 * Inspect a registered ability without executing it or asking for a permission decision.
	 * The Adapter's resolved public flag can differ from an explicit MCP declaration.
	 *
	 * @param WP_Ability $ability Registered ability.
	 * @return array<string,bool|string|list<string>|null> Version 1 fields documented in docs/extend.md.
	 */
	public static function inspect( WP_Ability $ability ): array {
		$meta        = $ability->get_meta();
		$mcp         = $meta['mcp'] ?? array();
		$type        = is_array( $mcp ) ? ( $mcp['type'] ?? 'tool' ) : null;
		$annotations = $meta['annotations'] ?? array();
		return array(
			'type'                  => in_array( $type, array( 'tool', 'resource', 'prompt' ), true ) ? $type : null,
			'mcp_public'            => is_array( $mcp ) && is_bool( $mcp['public'] ?? null ) ? $mcp['public'] : null,
			'adapter_public'        => is_callable( array( McpAbilityExposure::class, 'is_public' ) ) ? AdapterLimits::exposed( $ability ) : null,
			'itc_eligible'          => ConnectionPolicy::eligible( $ability ),
			'readonly'              => is_bool( $annotations['readonly'] ?? null ) ? $annotations['readonly'] : null,
			'destructive'           => is_bool( $annotations['destructive'] ?? null ) ? $annotations['destructive'] : null,
			'idempotent'            => is_bool( $annotations['idempotent'] ?? null ) ? $annotations['idempotent'] : null,
			'required_capabilities' => self::capabilities( $ability ),
		);
	}

	/**
	 * Check the example's explicit tool conventions. A private tool can pass.
	 *
	 * @param WP_Ability $ability Registered ability.
	 * @return list<string> Advisory codes, independent of grants and provider review.
	 */
	public static function issues( WP_Ability $ability ): array {
		$facts  = self::inspect( $ability );
		$issues = array();
		if ( 'tool' !== $facts['type'] ) {
			$issues[] = 'expected_tool';
		}
		foreach ( array( 'mcp_public', 'readonly', 'destructive', 'idempotent' ) as $flag ) {
			if ( null === $facts[ $flag ] ) {
				$issues[] = 'declare_' . $flag;
			}
		}
		if ( $facts['readonly'] && $facts['destructive'] ) {
			$issues[] = 'conflicting_effects';
		}
		$input = $ability->get_input_schema();
		if ( $input && ( 'object' !== ( $input['type'] ?? null ) || false !== ( $input['additionalProperties'] ?? null ) ) ) {
			$issues[] = 'close_input_object';
		}
		if ( empty( $ability->get_output_schema()['type'] ) ) {
			$issues[] = 'declare_output_type';
		}
		return $issues;
	}
}
