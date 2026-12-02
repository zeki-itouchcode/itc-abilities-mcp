<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

final class DraftAbilities {
	public const OPTION = 'itc_abilities_mcp_content_drafts';

	public static function register(): void {
		if ( ! get_option( self::OPTION, false ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', static function (): void {
			wp_register_ability_category( 'itc-content', [
				'label' => __( 'Content drafts', 'itc-abilities-mcp' ),
				'description' => __( 'Create content for editorial review.', 'itc-abilities-mcp' ),
			] );
		} );
		add_action( 'wp_abilities_api_init', [ self::class, 'abilities' ] );
	}

	public static function abilities(): void {
		foreach ( [ 'post' => __( 'Create a draft post', 'itc-abilities-mcp' ), 'page' => __( 'Create a draft page', 'itc-abilities-mcp' ) ] as $type => $label ) {
			wp_register_ability( 'itc-content/create-draft-' . $type, [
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
				'permission_callback' => static fn (): bool => current_user_can( get_post_type_object( $type )->cap->create_posts ),
				'execute_callback' => static fn ( array $input ) => self::create( $type, $input ),
				'meta' => [
					'mcp' => [ 'public' => true ],
					'annotations' => [ 'readonly' => false, 'destructive' => false, 'idempotent' => false ],
				],
			] );
		}
	}

	private static function create( string $type, array $input ): array|\WP_Error {
		$title = sanitize_text_field( $input['title'] );
		if ( '' === $title ) {
			return new \WP_Error( 'empty_title', __( 'Enter a draft title.', 'itc-abilities-mcp' ) );
		}
		$id = wp_insert_post( wp_slash( [
			'post_type' => $type,
			'post_status' => 'draft',
			'post_author' => get_current_user_id(),
			'post_title' => $title,
			'post_content' => wp_kses_post( $input['content'] ),
		] ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return [ 'id' => $id, 'edit_url' => get_edit_post_link( $id, 'raw' ) ];
	}
}
