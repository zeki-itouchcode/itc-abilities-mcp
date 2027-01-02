<?php
/**
 * Register editorial abilities for eligible post types.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/**
 * Register editorial abilities for eligible post types.
 */
final class DraftAbilities {
	/**
	 * Register the WordPress hooks for draft abilities.
	 */
	public static function register(): void {
		add_action(
			'wp_abilities_api_categories_init',
			static function (): void {
				wp_register_ability_category(
					'itcabmc-content',
					array(
						'label'       => __( 'ITC Abilities MCP — Content', 'itc-abilities-mcp' ),
						'description' => __( 'Create drafts, edit and publish posts and pages.', 'itc-abilities-mcp' ),
					)
				);
			}
		);
		add_action( 'wp_abilities_api_init', array( self::class, 'abilities' ) );
	}

	/**
	 * Register the plugin's content abilities with WordPress.
	 *
	 * @param \WP_Abilities_Registry $registry WordPress ability registry.
	 */
	public static function abilities( \WP_Abilities_Registry $registry ): void {
		foreach ( array( 'post', 'page' ) as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object ) {
				continue;
			}
			if ( ! empty( $object->cap->create_posts ) ) {
				self::register_creation( $registry, $type, $object );
			}
			self::register_existing_actions( $registry, $type, $object );
		}
	}

	/**
	 * Register draft creation with the post type's declared capability.
	 *
	 * @param \WP_Abilities_Registry $registry WordPress ability registry.
	 * @param string                 $type Post type key.
	 * @param object                 $post_type Registered WordPress post type.
	 */
	private static function register_creation( \WP_Abilities_Registry $registry, string $type, object $post_type ): void {
		$label = match ( $type ) {
			'post' => __( 'Create a draft post', 'itc-abilities-mcp' ),
			'page' => __( 'Create a draft page', 'itc-abilities-mcp' ),
			default => sprintf( /* translators: %s: singular post type label. */ __( 'Create draft: %s', 'itc-abilities-mcp' ), $post_type->labels->singular_name ),
		};
		$create = new ContentChange( $type, 'create-draft' );
		$args   = array(
			'label'               => $label,
			'description'         => __( 'Save a new draft for the signed-in user and return its editor link. Use plain text, simple paragraphs or WordPress paragraph blocks for easy text edits later. Each call creates a separate draft. Check the editor before retrying an uncertain save.', 'itc-abilities-mcp' ),
			'category'            => 'itcabmc-content',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'title'   => array(
						'type'      => 'string',
						'minLength' => 1,
					),
					'content' => array( 'type' => 'string' ),
				),
				'required'             => array( 'title', 'content' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'       => array( 'type' => 'integer' ),
					'edit_url' => array( 'type' => 'string' ),
				),
				'required'   => array( 'id', 'edit_url' ),
			),
			'permission_callback' => array( $create, 'permitted' ),
			'execute_callback'    => array( $create, 'execute' ),
			'meta'                => array(
				'mcp'                   => array( 'public' => true ),
				'itcabmc_post_type'     => $type,
				'itcabmc_access_effect' => __( 'Creates an unpublished draft.', 'itc-abilities-mcp' ),
				'annotations'           => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		);
		// Declare the post type's actual minimum. The permission callback remains authoritative.
		if ( method_exists( \WP_Ability::class, 'get_required_capabilities' ) ) {
			$args['required_capabilities'] = array( $post_type->cap->create_posts );
		} else {
			// WordPress 6.9–7.1 has no native capability declaration.
			$args['meta']['itcabmc_create_capability'] = $post_type->cap->create_posts;
		}
		$registry->register( $create->ability_name(), $args );
	}

	/**
	 * Register edits and publishing independently of draft creation.
	 *
	 * @param \WP_Abilities_Registry $registry WordPress ability registry.
	 * @param string                 $type Post type key.
	 * @param object                 $post_type Registered WordPress post type.
	 */
	private static function register_existing_actions( \WP_Abilities_Registry $registry, string $type, object $post_type ): void {
		( new ContentChange( $type, 'edit-draft' ) )->register(
			$registry,
			match ( $type ) {
				'post' => __( 'Edit a draft post', 'itc-abilities-mcp' ),
				'page' => __( 'Edit a draft page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Edit draft: %s', 'itc-abilities-mcp' ), $post_type->labels->singular_name ),
			},
			__( 'Edits a draft or pending item. It stays unpublished.', 'itc-abilities-mcp' )
		);
		( new ContentChange( $type, 'edit-published' ) )->register(
			$registry,
			match ( $type ) {
				'post' => __( 'Edit a published post', 'itc-abilities-mcp' ),
				'page' => __( 'Edit a published page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Edit published: %s', 'itc-abilities-mcp' ), $post_type->labels->singular_name ),
			},
			__( 'Saved changes appear on the live site immediately.', 'itc-abilities-mcp' )
		);
		( new ContentChange( $type, 'publish' ) )->register(
			$registry,
			match ( $type ) {
				'post' => __( 'Publish a post', 'itc-abilities-mcp' ),
				'page' => __( 'Publish a page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Publish: %s', 'itc-abilities-mcp' ), $post_type->labels->singular_name ),
			},
			__( 'Publishes a draft or pending item on the live site.', 'itc-abilities-mcp' )
		);
	}

	/** Site-wide veto for both MCP catalogs and execution. Keep the saved grants intact. */
	public static function blocked(): array {
		if ( ! ProtectionPolicy::current()['review'] ) {
			return array();
		}
		$blocked = array();
		foreach ( array( 'post', 'page' ) as $type ) {
			$blocked[] = self::name( 'edit-published', $type );
			$blocked[] = self::name( 'publish', $type );
		}
		return $blocked;
	}

	/**
	 * Check whether this post type can use the editorial abilities.
	 *
	 * @param string $type WordPress post type.
	 */
	public static function offered( string $type ): bool {
		$object = get_post_type_object( $type );
		return $object && in_array( $type, array( 'post', 'page' ), true );
	}

	/**
	 * Build the public ability identifier for an editorial action.
	 *
	 * @param string $action Requested operation.
	 * @param string $type WordPress post type.
	 */
	public static function name( string $action, string $type ): string {
		// Ability IDs allow hyphens but not underscores. Escape both so the mapping stays unique.
		$key = strtr(
			$type,
			array(
				'-' => '--',
				'_' => '-u',
			)
		);
		return 'itcabmc-content/' . $action . '-' . $key;
	}
}
