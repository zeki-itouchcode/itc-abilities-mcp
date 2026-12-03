<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

final class DraftAbilities {
	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', static function (): void {
			wp_register_ability_category( 'itc-content', [
				'label' => __( 'ITC Abilities MCP — Content', 'itc-abilities-mcp' ),
				'description' => __( 'Create drafts, edit and publish posts, pages and public custom post types.', 'itc-abilities-mcp' ),
			] );
		} );
		add_action( 'wp_abilities_api_init', [ self::class, 'abilities' ] );
	}

	public static function abilities( \WP_Abilities_Registry $registry ): void {
		$types = array_merge( [ 'post', 'page' ], array_keys( get_post_types( [ 'public' => true, '_builtin' => false ] ) ) );
		foreach ( $types as $type ) {
			self::register_type( $registry, $type );
		}
		// Some plugins register their types after the first ability lookup in this request.
		$sync = static function ( string $type ) use ( $registry ): void {
			foreach ( [ 'create-draft', 'edit-draft', 'edit-published', 'publish' ] as $action ) {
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

	private static function register_type( \WP_Abilities_Registry $registry, string $type ): void {
		$object = get_post_type_object( $type );
		$label = match ( $type ) {
			'post' => __( 'Create a draft post', 'itc-abilities-mcp' ),
			'page' => __( 'Create a draft page', 'itc-abilities-mcp' ),
			default => sprintf( /* translators: %s: singular post type label. */ __( 'Create draft: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
		};
		$registry->register( self::name( 'create-draft', $type ), [
			'label' => $label,
			'description' => __( 'Save a new draft for the signed-in user and return its editor link. Each call creates a separate draft.', 'itc-abilities-mcp' ),
			'category' => 'itc-content',
			'input_schema' => [
				'type' => 'object',
				'properties' => [
					'title' => [ 'type' => 'string', 'minLength' => 1 ],
					'content' => [ 'type' => 'string' ],
				],
				'required' => [ 'title', 'content' ],
				'additionalProperties' => false,
			],
			'output_schema' => [
				'type' => 'object',
				'properties' => [
					'id' => [ 'type' => 'integer' ],
					'edit_url' => [ 'type' => 'string' ],
				],
				'required' => [ 'id', 'edit_url' ],
			],
			'permission_callback' => static fn (): bool => self::offered( $type ) && current_user_can( get_post_type_object( $type )->cap->create_posts ),
			'execute_callback' => static fn ( array $input ) => self::create( $type, $input ),
			'meta' => [
				'mcp' => [ 'public' => true ],
				'itc_post_type' => $type,
				'itc_access_effect' => __( 'Creates an unpublished draft.', 'itc-abilities-mcp' ),
				'annotations' => [ 'readonly' => false, 'destructive' => false, 'idempotent' => false ],
			],
		] );
		( new ContentChange( $type, 'edit-draft' ) )->register( $registry,
			match ( $type ) {
				'post' => __( 'Edit a draft post', 'itc-abilities-mcp' ),
				'page' => __( 'Edit a draft page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Edit draft: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
			},
			__( 'Edits a draft or pending item. It stays unpublished.', 'itc-abilities-mcp' )
		);
		( new ContentChange( $type, 'edit-published' ) )->register( $registry,
			match ( $type ) {
				'post' => __( 'Edit a published post', 'itc-abilities-mcp' ),
				'page' => __( 'Edit a published page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Edit published: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
			},
			__( 'Saved changes appear on the live site immediately.', 'itc-abilities-mcp' )
		);
		( new ContentChange( $type, 'publish' ) )->register( $registry,
			match ( $type ) {
				'post' => __( 'Publish a post', 'itc-abilities-mcp' ),
				'page' => __( 'Publish a page', 'itc-abilities-mcp' ),
				default => sprintf( /* translators: %s: singular post type label. */ __( 'Publish: %s', 'itc-abilities-mcp' ), $object->labels->singular_name ),
			},
			__( 'Publishes a draft or pending item on the live site.', 'itc-abilities-mcp' )
		);
	}

	public static function offered( string $type ): bool {
		$object = get_post_type_object( $type );
		return $object && ( in_array( $type, [ 'post', 'page' ], true ) || ( $object->public && ! $object->_builtin ) );
	}

	public static function name( string $action, string $type ): string {
		// Ability IDs allow hyphens but not underscores. Escape both so the mapping stays unique.
		$key = strtr( $type, [ '-' => '--', '_' => '-u' ] );
		return 'itc-content/' . $action . '-' . $key;
	}

	private static function create( string $type, array $input ): array|\WP_Error {
		$title = sanitize_text_field( $input['title'] );
		if ( '' === $title ) {
			return new \WP_Error( 'empty_title', __( 'Enter a draft title.', 'itc-abilities-mcp' ) );
		}
		$activity = new EditorialActivity();
		$id = $activity->write( static fn () => wp_insert_post( wp_slash( [
			'post_type' => $type,
			'post_status' => 'draft',
			'post_author' => get_current_user_id(),
			'post_title' => $title,
			'post_content' => wp_kses_post( $input['content'] ),
		] ), true ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$activity->committed( self::name( 'create-draft', $type ), $id );
		return [ 'id' => $id, 'edit_url' => (string) get_edit_post_link( $id, 'raw' ) ];
	}
}
