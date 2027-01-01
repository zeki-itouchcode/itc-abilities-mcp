<?php
/**
 * Optional site restriction on WooCommerce tools on the Adapter default server.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use Automattic\WooCommerce\Abilities\ExtensibleAbilities;
use Automattic\WooCommerce\Internal\Abilities as Woo;
use Automattic\WooCommerce\Internal\Abilities\Domain\ProductsQuery;

/** A veto only. Neither mode supplies a grant or calls a provider. */
final class StoreProtection {
	public const QUERY = 'woocommerce/products-query';

	/** SHA-256 of the concatenated file digests, in the order in reviewed_files(). */
	private const REVIEWED = array(
		'11.3.1' => 'ce5d168b66f3d6d8f378bdb96d6cba159b0497ced57dfd81b96b01714c509fd0',
		'11.4.2' => 'a8994f429598ac6a9d9265e22c4d014e08c992f6da2da0cafb40d7204ea7b954',
	);

	/**
	 * Check the requested name even when it is absent from the current inventory.
	 *
	 * @param string $name WordPress ability name.
	 * @param string $mode Site store setting.
	 */
	public static function blocks( string $name, string $mode ): bool {
		if ( 'unchanged' === $mode ) {
			return false;
		}
		// If another plugin exposes the helpers themselves, never allow nested dispatch.
		if ( in_array( $name, array( 'mcp-adapter/execute-ability', 'mcp-adapter/get-ability-info', 'mcp-adapter/discover-abilities' ), true ) ) {
			return true;
		}
		return str_starts_with( $name, 'woocommerce/' ) && ( 'read' !== $mode || self::QUERY !== $name || ! self::reviewed_query() );
	}

	/** Check the live registration each time, including both callbacks and the provider's opt-in. */
	public static function reviewed_query(): bool {
		if ( ! defined( 'WC_VERSION' ) || ! is_string( WC_VERSION ) || ! isset( self::REVIEWED[ WC_VERSION ] )
			|| ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( self::QUERY ) ) {
			return false;
		}
		$ability = wp_get_ability( self::QUERY );
		$class   = '11.3.1' === WC_VERSION ? \WP_Ability::class : Woo\Ability::class;
		if ( ! $ability || get_class( $ability ) !== $class || ! self::reviewed_files() ) {
			return false;
		}
		// WordPress has no public callback accessor. Reject replacements and unknown layouts.
		$callbacks = array(
			'execute_callback'    => 'execute',
			'permission_callback' => 'can_query_products',
		);
		foreach ( $callbacks as $property => $method ) {
			if ( ! property_exists( \WP_Ability::class, $property )
				|| array( ProductsQuery::class, $method ) !== ( new \ReflectionProperty( \WP_Ability::class, $property ) )->getValue( $ability ) ) {
				return false;
			}
		}
		$meta = $ability->get_meta();
		return true === ( $meta['mcp']['public'] ?? null ) && 'tool' === ( $meta['mcp']['type'] ?? null )
			&& true === ( $meta['annotations']['readonly'] ?? null ) && false === ( $meta['annotations']['destructive'] ?? null )
			// Extension-provided query filters and output callbacks are outside this review.
			&& ! isset( $ability->get_input_schema()['properties']['filters'] )
			&& ! isset( $ability->get_output_schema()['properties']['products']['items']['properties']['extensions'] );
	}

	/** Verify the loaded provider classes and traits once per request. */
	private static function reviewed_files(): bool {
		static $verified = false;
		if ( $verified ) {
			return true;
		}
		$classes = array(
			ExtensibleAbilities::class,
			Woo\AbilitiesLoader::class,
			Woo\Domain\AbstractDomainAbility::class,
			ProductsQuery::class,
			Woo\Domain\Traits\ProductAbilityTrait::class,
			Woo\Domain\Traits\DomainAbilityHelpers::class,
		);
		if ( '11.4.2' === WC_VERSION ) {
			$classes[] = Woo\Ability::class;
		}
		$hash = hash_init( 'sha256' );
		foreach ( $classes as $class ) {
			$file = WP_PLUGIN_DIR . '/woocommerce/src/' . str_replace( '\\', '/', substr( $class, strlen( 'Automattic\\WooCommerce\\' ) ) ) . '.php';
			if ( ( ! class_exists( $class, false ) && ! trait_exists( $class, false ) ) || ! is_readable( $file )
				|| wp_normalize_path( (string) ( new \ReflectionClass( $class ) )->getFileName() ) !== wp_normalize_path( $file ) ) {
				return false;
			}
			$digest = hash_file( 'sha256', $file );
			if ( false === $digest ) {
				return false;
			}
			hash_update( $hash, $digest );
		}
		$verified = hash_final( $hash ) === self::REVIEWED[ WC_VERSION ];
		return $verified;
	}
}
