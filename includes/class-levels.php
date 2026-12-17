<?php
/**
 * Group abilities by provider and classify their effects.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Ability;

/**
 * Sorts abilities into three levels using only the standard ability annotations,
 * so abilities from any plugin work without extra metadata. Each ability's own
 * permission callback still decides what a user may do.
 */
final class Levels {
	public const READ  = 'read';
	public const EDIT  = 'edit';
	public const ADMIN = 'admin';

	/**
	 * Classify an ability using its declared effects.
	 *
	 * @param WP_Ability $ability Ability being evaluated.
	 */
	public static function of( WP_Ability $ability ): string {
		$annotations = $ability->get_meta()['annotations'] ?? array();
		if ( true === ( $annotations['readonly'] ?? null ) ) {
			return self::READ;
		}
		// Unknown effects are treated as the strictest level.
		return false === ( $annotations['destructive'] ?? null ) ? self::EDIT : self::ADMIN;
	}

	/**
	 * Return translated labels for ability access levels.
	 *
	 * @return array<string, string> Level => label.
	 */
	public static function labels(): array {
		return array(
			self::READ  => __( 'Read', 'itc-abilities-mcp' ),
			self::EDIT  => __( 'Edit', 'itc-abilities-mcp' ),
			self::ADMIN => __( 'Publish or change live content', 'itc-abilities-mcp' ),
		);
	}

	/**
	 * Levels included by a role setting: Read, Read and edit, or All.
	 *
	 * @param string $setting Setting.
	 */
	public static function included( string $setting ): array {
		return match ( $setting ) {
			self::READ  => array( self::READ ),
			self::EDIT  => array( self::READ, self::EDIT ),
			'all'       => array( self::READ, self::EDIT, self::ADMIN ),
			default     => array(),
		};
	}

	/**
	 * Eligible abilities grouped by plugin (the ability namespace).
	 *
	 * @return array<string, array{label:string, abilities:array<string, WP_Ability>}>
	 */
	public static function groups(): array {
		$abilities = function_exists( 'wp_get_abilities' ) ? array_filter( wp_get_abilities(), array( ConnectionPolicy::class, 'eligible' ) ) : array();
		ksort( $abilities );
		$groups = array();
		foreach ( $abilities as $name => $ability ) {
			$provider = explode( '/', $name, 2 )[0];
			if ( ! isset( $groups[ $provider ] ) ) {
				$groups[ $provider ] = array(
					'label'     => self::group_label( $provider, $ability ),
					'abilities' => array(),
				);
			}
			$groups[ $provider ]['abilities'][ $name ] = $ability;
		}
		uasort( $groups, static fn ( array $a, array $b ): int => strcasecmp( $a['label'], $b['label'] ) );
		return $groups;
	}

	/**
	 * Display-only inventory. Never use these groups to grant ITC access.
	 */
	public static function display_groups(): array {
		$groups = self::groups();
		$extra  = array();
		foreach ( AdapterLimits::inventory( false, true ) as $name => $label ) {
			$provider = explode( '/', $name, 2 )[0];
			if ( isset( $groups[ $provider ]['abilities'][ $name ] ) ) {
				continue;
			}
			$ability                             = wp_get_ability( $name );
			$pending                             = ! AdapterLimits::exposed( $ability );
			$key                                 = ( $pending ? 'pending-' : 'adapter-' ) . $provider;
			$extra[ $key ]['pending']            = $pending;
			$extra[ $key ]['label']            ??= self::group_label( $provider, $ability );
			$extra[ $key ]['adapter']            = $provider;
			$extra[ $key ]['abilities'][ $name ] = $ability;
		}
		uasort( $extra, static fn( $a, $b ) => count( $b['abilities'] ) <=> count( $a['abilities'] ) );
		$first = array_intersect_key( $groups, array( 'itcabmc-content' => true ) );
		return $first + $extra + $groups;
	}

	/**
	 * Resolve a display name for an ability provider.
	 *
	 * @param string     $provider Provider.
	 * @param WP_Ability $ability Ability being evaluated.
	 */
	private static function group_label( string $provider, WP_Ability $ability ): string {
		if ( 'core' === $provider ) {
			return __( 'WordPress', 'itc-abilities-mcp' );
		}
		$category = method_exists( $ability, 'get_category' ) && function_exists( 'wp_get_ability_category' ) ? wp_get_ability_category( (string) $ability->get_category() ) : null;
		return $category ? (string) $category->get_label() : $provider;
	}

	/**
	 * The role setting for one group: off, read, edit, all, or custom.
	 *
	 * @param array<string, WP_Ability> $abilities Abilities in the group.
	 * @param string[]                  $granted   Ability names the role has.
	 */
	public static function setting( array $abilities, array $granted ): string {
		$have = array_intersect( array_keys( $abilities ), $granted );
		if ( ! $have ) {
			return 'off';
		}
		foreach ( array( self::READ, self::EDIT, 'all' ) as $setting ) {
			if ( self::names( $abilities, $setting ) === array_values( $have ) ) {
				return $setting;
			}
		}
		return 'custom';
	}

	/**
	 * Ability names a setting includes, in the group's order.
	 *
	 * @param array<string, WP_Ability> $abilities Abilities in the group.
	 * @param string                    $setting Setting.
	 * @return list<string>
	 */
	public static function names( array $abilities, string $setting ): array {
		$levels = self::included( $setting );
		return array_values( array_keys( array_filter( $abilities, static fn ( WP_Ability $ability ): bool => in_array( self::of( $ability ), $levels, true ) ) ) );
	}
}
