<?php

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

	public static function of( WP_Ability $ability ): string {
		$annotations = $ability->get_meta()['annotations'] ?? [];
		if ( true === ( $annotations['readonly'] ?? null ) ) {
			return self::READ;
		}
		// Unknown effects are treated as the strictest level.
		return false === ( $annotations['destructive'] ?? null ) ? self::EDIT : self::ADMIN;
	}

	/** @return array<string, string> Level => label. */
	public static function labels(): array {
		return [
			self::READ  => __( 'Read', 'itc-abilities-mcp' ),
			self::EDIT  => __( 'Edit', 'itc-abilities-mcp' ),
			self::ADMIN => __( 'Publish and settings', 'itc-abilities-mcp' ),
		];
	}

	/** Levels included by a role setting: Read, Read and edit, or All. */
	public static function included( string $setting ): array {
		return match ( $setting ) {
			self::READ  => [ self::READ ],
			self::EDIT  => [ self::READ, self::EDIT ],
			'all'       => [ self::READ, self::EDIT, self::ADMIN ],
			default     => [],
		};
	}

	/**
	 * Eligible abilities grouped by plugin (the ability namespace).
	 *
	 * @return array<string, array{label:string, abilities:array<string, WP_Ability>}>
	 */
	public static function groups(): array {
		$abilities = function_exists( 'wp_get_abilities' ) ? array_filter( wp_get_abilities(), [ ConnectionPolicy::class, 'eligible' ] ) : [];
		ksort( $abilities );
		$groups = [];
		foreach ( $abilities as $name => $ability ) {
			$namespace = strstr( $name, '/', true ) ?: $name;
			if ( ! isset( $groups[ $namespace ] ) ) {
				$groups[ $namespace ] = [ 'label' => self::group_label( $namespace, $ability ), 'abilities' => [] ];
			}
			$groups[ $namespace ]['abilities'][ $name ] = $ability;
		}
		uasort( $groups, static fn ( array $a, array $b ): int => strcasecmp( $a['label'], $b['label'] ) );
		return $groups;
	}

	private static function group_label( string $namespace, WP_Ability $ability ): string {
		if ( 'core' === $namespace ) {
			return __( 'WordPress', 'itc-abilities-mcp' );
		}
		$category = method_exists( $ability, 'get_category' ) && function_exists( 'wp_get_ability_category' ) ? wp_get_ability_category( (string) $ability->get_category() ) : null;
		return $category ? (string) $category->get_label() : $namespace;
	}

	/**
	 * The role setting for one group: off, read, edit, all, or custom.
	 *
	 * @param array<string, WP_Ability> $abilities Abilities in the group.
	 * @param list<string>              $granted   Ability names the role has.
	 */
	public static function setting( array $abilities, array $granted ): string {
		$have = array_intersect( array_keys( $abilities ), $granted );
		if ( ! $have ) {
			return 'off';
		}
		foreach ( [ self::READ, self::EDIT, 'all' ] as $setting ) {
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
	 * @return list<string>
	 */
	public static function names( array $abilities, string $setting ): array {
		$levels = self::included( $setting );
		return array_values( array_keys( array_filter( $abilities, static fn ( WP_Ability $ability ): bool => in_array( self::of( $ability ), $levels, true ) ) ) );
	}
}
