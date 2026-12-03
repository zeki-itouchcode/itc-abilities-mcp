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
					'itc-content',
					array(
						'label'       => __( 'ITC Abilities MCP — Content', 'itc-abilities-mcp' ),
						'description' => __( 'Create drafts, edit and publish posts, pages and public custom post types.', 'itc-abilities-mcp' ),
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
		$types = array_merge(
			array( 'post', 'page' ),
			array_keys(
				get_post_types(
					array(
						'public'   => true,
						'_builtin' => false,
					)
				)
			)
		);
		foreach ( $types as $type ) {
			self::register_type( $registry, $type );
		}
		// Some plugins register their types after the first ability lookup in this request.
		$sync = static function ( string $type ) use ( $registry ): void {
			foreach ( array( 'create-draft', 'edit-draft', 'edit-published', 'publish' ) as $action ) {
				$name = self::name( $action, $type );
				if ( $registry->is_registered( $name ) && ( $registry->get_registered( $name )->get_meta()['itc_post_type'] ?? null ) === $type ) {
					$registry->unregister( $name );
				}
			}
			if ( self::offered( $type ) ) {
				self::register_type( $registry, $type );
			}
		};
		add_action( 'registered_post_type', $sync );
		add_action( 'unregistered_post_type', $sync );
	}

	/**
	 * Register the individual editorial actions for one post type.
	 *
	 * @param \WP_Abilities_Registry $registry WordPress ability registry.
	 * @param string                 $type WordPress post type.
	 */
	private static function register_type( \WP_Abilities_Registry $registry, string $type ): void {
		$object = get_post_type_object( $type );
		$label  = match ( $type ) {
			'post' => __( 'Create a draft post', 'itc-abilities-mcp' ),
			'page' => __( 'Create a draft page', 'itc-abilities-mcp' ),
			default => sprintf( /* translators: %s: singular post type label. */ __( 'Create draft: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
		};
		$registry->register(
			self::name( 'create-draft', $type ),
			array(
				'label'               => $label,
				'description'         => __( 'Save a new draft for the signed-in user and return its editor link. Each call creates a separate draft.', 'itc-abilities-mcp' ),
				'category'            => 'itc-content',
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
				'permission_callback' => static fn (): bool => self::offered( $type ) && current_user_can( get_post_type_object( $type )->cap->create_posts ),
				'execute_callback'    => static fn ( array $input ) => self::create( $type, $input ),
				'meta'                => array(
					'mcp'               => array( 'public' => true ),
					'itc_post_type'     => $type,
					'itc_access_effect' => __( 'Creates an unpublished draft.', 'itc-abilities-mcp' ),
					'annotations'       => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);
		( new ContentChange( $type, 'edit-draft' ) )->register(
			$registry,
			match ( $type ) {
				'post' => __( 'Edit a draft post', 'itc-abilities-mcp' ),
				'page' => __( 'Edit a draft page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Edit draft: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
			},
			__( 'Edits a draft or pending item. It stays unpublished.', 'itc-abilities-mcp' )
		);
		( new ContentChange( $type, 'edit-published' ) )->register(
			$registry,
			match ( $type ) {
				'post' => __( 'Edit a published post', 'itc-abilities-mcp' ),
				'page' => __( 'Edit a published page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Edit published: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
			},
			__( 'Saved changes appear on the live site immediately.', 'itc-abilities-mcp' )
		);
		( new ContentChange( $type, 'publish' ) )->register(
			$registry,
			match ( $type ) {
				'post' => __( 'Publish a post', 'itc-abilities-mcp' ),
				'page' => __( 'Publish a page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Publish: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
			},
			__( 'Publishes a draft or pending item on the live site.', 'itc-abilities-mcp' )
		);
	}

	/**
	 * Check whether this post type can use the editorial abilities.
	 *
	 * @param string $type WordPress post type.
	 */
	public static function offered( string $type ): bool {
		$object = get_post_type_object( $type );
		return $object && ( in_array( $type, array( 'post', 'page' ), true ) || ( $object->public && ! $object->_builtin ) );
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
		return 'itc-content/' . $action . '-' . $key;
	}

	/**
	 * Create a draft after validating its type and fields.
	 *
	 * @param string $type WordPress post type.
	 * @param array  $input Submitted operation fields.
	 */
	private static function create( string $type, array $input ): array|\WP_Error {
		$title = sanitize_text_field( $input['title'] );
		if ( '' === $title ) {
			return new \WP_Error( 'empty_title', __( 'Enter a draft title.', 'itc-abilities-mcp' ) );
		}
		$activity = new EditorialActivity();
		$id       = $activity->write(
			static fn () => wp_insert_post(
				wp_slash(
					array(
						'post_type'    => $type,
						'post_status'  => 'draft',
						'post_author'  => get_current_user_id(),
						'post_title'   => $title,
						'post_content' => wp_kses_post( $input['content'] ),
					)
				),
				true
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$activity->committed( self::name( 'create-draft', $type ), $id );
		return array(
			'id'       => $id,
			'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
		);
	}
}
