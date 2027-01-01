<?php
/**
 * Operations reviewed for this connector's OAuth endpoint.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionProperty;
use WP_Ability;

/** Bind public operation names to reviewed provider implementations. */
final class EditorialScope {
	/** Individually supported operations. Provider identity is checked below. */
	private const OPERATIONS = array(
		'itcabmc-content/create-draft-post',
		'itcabmc-content/create-draft-page',
		'itcabmc-content/edit-draft-post',
		'itcabmc-content/edit-draft-page',
		'itcabmc-content/edit-published-post',
		'itcabmc-content/edit-published-page',
		'itcabmc-content/publish-post',
		'itcabmc-content/publish-page',
		'itc-forms/list-field-types',
		'itc-forms/list-templates',
		'itc-forms/list-forms',
		'itc-forms/get-form',
		'itc-forms/check-form',
		'itc-forms/create-form',
		'itc-forms/add-field',
		'itc-media-workspace/find-images-missing-alt',
		'itc-media-workspace/update-image-text',
		'itc-media-workspace/list-duplicate-files',
	);

	/**
	 * Preserve only the original built-in post and page grants from 1.0.0.
	 * An old third-party grant identified a name, not the implementation.
	 *
	 * @param array $names Stored names from a pre-scope grant.
	 */
	public static function legacy_names( array $names ): array {
		$builtins = array();
		foreach ( array( 'post', 'page' ) as $type ) {
			foreach ( array( 'create-draft', 'edit-draft', 'edit-published', 'publish' ) as $action ) {
				$builtins[] = DraftAbilities::name( $action, $type );
			}
		}
		return array_intersect( array_filter( $names, 'is_string' ), $builtins );
	}

	/**
	 * Narrow multi-purpose provider tools to the reviewed editorial use.
	 *
	 * @param string $name Ability name.
	 * @param mixed  $input Tool parameters after provider scoping.
	 */
	public static function permits_input( string $name, mixed $input ): bool {
		return match ( $name ) {
			'itc-media-workspace/update-image-text' => is_array( $input ) && 'alt_text' === ( $input['field'] ?? '' ),
			'itc-forms/add-field' => is_array( $input ) && ! array_key_exists( 'confirm', $input ) && 'draft' === get_post_status( (int) ( $input['form_id'] ?? 0 ) ),
			default => true,
		};
	}

	/**
	 * Return whether this registration has a reviewed execution and permission callback.
	 *
	 * @param WP_Ability $ability Registered operation.
	 */
	public static function allows( WP_Ability $ability ): bool {
		$name = $ability->get_name();
		if ( WP_Ability::class !== get_class( $ability ) || ( ! in_array( $name, self::OPERATIONS, true ) && ! str_starts_with( $name, 'itc-work/' ) ) ) {
			return false;
		}
		// Core exposes no public callback accessor. Unknown registry layouts fail closed.
		$callbacks = array();
		foreach ( array( 'execute_callback', 'permission_callback' ) as $property ) {
			if ( ! property_exists( WP_Ability::class, $property ) ) {
				return false;
			}
			$callbacks[ $property ] = ( new ReflectionProperty( WP_Ability::class, $property ) )->getValue( $ability );
		}
		$run    = $callbacks['execute_callback'];
		$permit = $callbacks['permission_callback'];
		if ( str_starts_with( $name, 'itc-work/' ) ) {
			return is_array( $run ) && ( $run[0] ?? null ) instanceof WorkTools && $run[0]->name === $name
				&& array( $run[0], 'execute' ) === $run && array( $run[0], 'permitted' ) === $permit && in_array( $name, array_merge( WorkTools::names(), WorkTools::requests() ), true );
		}
		if ( str_starts_with( $name, 'itcabmc-content/' ) ) {
			if ( is_array( $run ) && ( $run[0] ?? null ) instanceof ContentChange ) {
				return array( $run[0], 'execute' ) === $run && array( $run[0], 'permitted' ) === $permit && $run[0]->ability_name() === $name;
			}
			$type = substr( $name, strlen( 'itcabmc-content/create-draft-' ) );
			return DraftAbilities::name( 'create-draft', $type ) === $name
				&& self::closure_matches( $run, DraftAbilities::class, __DIR__ . '/class-draft-abilities.php', array( 'type' => $type ) )
				&& self::closure_matches( $permit, DraftAbilities::class, __DIR__ . '/class-draft-abilities.php', array( 'type' => $type ) );
		}
		if ( str_starts_with( $name, 'itc-forms/' ) ) {
			if ( ! self::provider_version( 'itc-forms', array( '0.15.6' ) ) ) {
				return false;
			}
			$file = WP_PLUGIN_DIR . '/itc-forms/includes/integrations/class-mcp-server.php';
			$vars = array( 'tool_name' => 'itc_forms_' . str_replace( '-', '_', substr( $name, strlen( 'itc-forms/' ) ) ) );
			return self::reviewed_file( $file, array( 'de8eacb813d730995d1be4e1d48c988d5c94acb8604dc5130800b205bdd132e6' ) )
				&& self::closure_matches( $run, \ItouchCode\Forms\McpServer::class, $file, $vars )
				&& self::closure_matches( $permit, \ItouchCode\Forms\McpServer::class, $file, $vars );
		}
		$duplicate_hashes = match ( true ) {
			self::provider_version( 'itc-media-workspace', array( '0.3.46' ) ) => array( 'f5d88186d1f279e664c9b0bcd8a219aa7843d61f36a3c8c159a5d1764c16b750' ),
			self::provider_version( 'itc-media-workspace', array( '0.3.45' ) ) => array( '7f32187e00d04a46e202dbf53998906cc38063022a5490b4a05d01a156623d7d' ),
			self::provider_version( 'itc-media-workspace', array( '0.3.43', '0.3.44' ) ) => array( 'a99b039e4997085ca0c6f8bee57168a145c19d57ea492b95f8b8086d23d42e20', 'dcaf76c4fc9d0818c429ed4d51daadc8a2c91a99ea3059b1ffbda86843b074d7' ),
			default => array(),
		};
		if ( ! $duplicate_hashes ) {
			return false;
		}
		$directory = WP_PLUGIN_DIR . '/itc-media-workspace/includes/abilities/';
		if ( 'itc-media-workspace/list-duplicate-files' === $name ) {
			$file           = $directory . 'class-duplicate-abilities.php';
			$provider_class = \ITC_MediaWorkspace\Abilities\Duplicate_Abilities::class;
			return self::reviewed_file( $file, $duplicate_hashes )
				&& self::method_matches( $run, $provider_class, 'results', $file ) && self::closure_matches( $permit, $provider_class, $file, array() );
		}
		$file           = $directory . 'class-media-abilities.php';
		$provider_class = \ITC_MediaWorkspace\Abilities\Media_Abilities::class;
		$update         = 'itc-media-workspace/update-image-text' === $name;
		return self::reviewed_file( $file, self::provider_version( 'itc-media-workspace', array( '0.3.45', '0.3.46' ) ) ? array( 'bc691641616b62c717c6b8cba3d3e49fe8d4c4a37488b5c3e8fabe4022a596dd' ) : array( '24ffe4581940be0715b156e064563ff6bc745a5dda7b29543c7e2fa329d3f72d', 'bc691641616b62c717c6b8cba3d3e49fe8d4c4a37488b5c3e8fabe4022a596dd' ) )
			&& self::method_matches( $run, $provider_class, $update ? 'update_image' : 'find_images', $file )
			&& self::method_matches( $permit, $provider_class, $update ? 'can_update' : 'can_access', $file )
			&& $run[0] === $permit[0];
	}

	/**
	 * A new provider release needs review even when the registration file is unchanged.
	 *
	 * @param string $slug Provider plugin slug.
	 * @param array  $versions Versions reviewed for this integration.
	 */
	private static function provider_version( string $slug, array $versions ): bool {
		static $headers = array();
		if ( ! isset( $headers[ $slug ] ) ) {
			$file             = WP_PLUGIN_DIR . '/' . $slug . '/' . $slug . '.php';
			$headers[ $slug ] = is_readable( $file ) ? get_file_data( $file, array( 'version' => 'Version' ) ) : array();
		}
		return in_array( $headers[ $slug ]['version'] ?? '', $versions, true );
	}

	/**
	 * Match an installed provider file once per request.
	 *
	 * @param string $file Expected implementation file.
	 * @param array  $hashes Reviewed source digests.
	 */
	private static function reviewed_file( string $file, array $hashes ): bool {
		static $digests     = array();
		$digests[ $file ] ??= is_readable( $file ) ? hash_file( 'sha256', $file ) : false;
		return in_array( $digests[ $file ], $hashes, true );
	}

	/**
	 * Match a provider method and its source file.
	 *
	 * @param mixed  $callback Registered callback.
	 * @param string $provider_class Expected provider class.
	 * @param string $method Expected method.
	 * @param string $file Expected implementation file.
	 */
	private static function method_matches( mixed $callback, string $provider_class, string $method, string $file ): bool {
		return is_array( $callback ) && is_object( $callback[0] ?? null ) && get_class( $callback[0] ) === $provider_class
			&& ( $callback[1] ?? null ) === $method && realpath( $file ) === ( new ReflectionMethod( $provider_class, $method ) )->getFileName();
	}

	/**
	 * Match a provider closure and its bound operation or post type.
	 *
	 * @param mixed  $callback Registered callback.
	 * @param string $provider_class Expected provider class.
	 * @param string $file Expected implementation file.
	 * @param array  $vars Expected closure bindings.
	 */
	private static function closure_matches( mixed $callback, string $provider_class, string $file, array $vars ): bool {
		if ( ! $callback instanceof Closure ) {
			return false;
		}
		$reflection = new ReflectionFunction( $callback );
		return $provider_class === $reflection->getClosureScopeClass()?->getName() && realpath( $file ) === $reflection->getFileName()
			&& $vars === $reflection->getClosureUsedVariables();
	}
}
