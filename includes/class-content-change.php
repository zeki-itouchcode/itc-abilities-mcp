<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_Post;

/** An ability acts on one post type and one editorial state. */
final class ContentChange {
	public function __construct( private string $type, private string $action ) {}

	public function register( \WP_Abilities_Registry $registry, string $label, string $effect ): void {
		$editing = 'publish' !== $this->action;
		$properties = [
			'id' => [ 'type' => 'integer', 'minimum' => 1 ],
			'apply_version' => [ 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'description' => 'Omit to preview. To apply, repeat the same request with the version returned by the preview.' ],
		];
		if ( $editing ) {
			$properties['title'] = [ 'type' => 'string', 'minLength' => 1 ];
			$properties['find'] = [ 'type' => 'string', 'minLength' => 1, 'description' => 'An exact, unique passage in the current content.' ];
			$properties['replacement'] = [ 'type' => 'string', 'description' => 'Replace only the matching passage. Send together with find.' ];
		}
		$registry->register( DraftAbilities::name( $this->action, $this->type ), [
			'label' => $label,
			'description' => $effect . ' ' . __( 'Preview first. To apply, repeat the request with its returned version.', 'itc-abilities-mcp' ),
			'category' => 'itc-content',
			'input_schema' => [ 'type' => 'object', 'properties' => $properties, 'required' => [ 'id' ], 'additionalProperties' => false ],
			'output_schema' => [
				'type' => 'object',
				'properties' => [
					'id' => [ 'type' => 'integer' ], 'preview' => [ 'type' => 'boolean' ], 'status' => [ 'type' => 'string' ],
					'edit_url' => [ 'type' => 'string' ], 'url' => [ 'type' => 'string' ],
					'version' => [ 'type' => 'string' ], 'title' => [ 'type' => 'string' ], 'content' => [ 'type' => 'string' ],
				],
				'required' => [ 'id', 'preview', 'status', 'edit_url' ],
			],
			'permission_callback' => [ $this, 'permitted' ],
			'execute_callback' => [ $this, 'execute' ],
			'meta' => [
				'mcp' => [ 'public' => true ],
				'itc_post_type' => $this->type,
				'itc_access_effect' => $effect,
				'annotations' => [ 'readonly' => false, 'destructive' => 'edit-draft' !== $this->action, 'idempotent' => false ],
			],
		] );
	}

	public function permitted( array $input ): bool {
		$post = get_post( (int) ( $input['id'] ?? 0 ) );
		return $post && $this->allowed_post( $post );
	}

	private function allowed_post( WP_Post $post ): bool {
		$statuses = 'edit-published' === $this->action ? [ 'publish' ] : [ 'draft', 'pending' ];
		return DraftAbilities::offered( $this->type ) && $this->type === $post->post_type && in_array( $post->post_status, $statuses, true )
			&& current_user_can( 'edit_post', $post->ID )
			&& ( 'publish' !== $this->action || current_user_can( get_post_type_object( $this->type )->cap->publish_posts ) );
	}

	public function execute( array $input ): array|WP_Error {
		global $wpdb;
		$id = (int) $input['id'];
		$applying = isset( $input['apply_version'] );
		if ( $applying && false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'content_busy', __( 'Could not start the update. Try again.', 'itc-abilities-mcp' ) );
		}
		try {
			// Compare the current row under a write lock, including edits saved in the same second.
			$row = $applying
				? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id ) )
				: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ) );
			if ( ! $row || ! $this->allowed_post( new WP_Post( $row ) ) ) {
				return new WP_Error( 'content_unavailable', __( 'This action is unavailable for that item.', 'itc-abilities-mcp' ) );
			}
			$changes = $this->changes( $row, $input );
			if ( is_wp_error( $changes ) ) {
				return $changes;
			}
			$version = hash( 'sha256', serialize( [ get_current_blog_id(), $this->action, $row, $changes ] ) );
			if ( ! $applying ) {
				return [
					'preview' => true, 'id' => $id, 'version' => $version, 'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
					'title' => $changes['post_title'] ?? $row->post_title, 'content' => $changes['post_content'] ?? $row->post_content,
					'status' => $changes['post_status'] ?? $row->post_status,
				];
			}
			if ( ! hash_equals( $version, $input['apply_version'] ) ) {
				return new WP_Error( 'preview_changed', __( 'The item or requested change has changed. Preview it again.', 'itc-abilities-mcp' ) );
			}
			if ( ! $changes ) {
				return new WP_Error( 'no_changes', __( 'Choose a title or a passage to update.', 'itc-abilities-mcp' ) );
			}
			require_once ABSPATH . 'wp-admin/includes/post.php';
			if ( wp_check_post_lock( $id ) ) {
				return new WP_Error( 'content_locked', __( 'Someone else is editing this item. Try again when they finish.', 'itc-abilities-mcp' ) );
			}
			clean_post_cache( $id );
			$activity = new EditorialActivity();
			$result = $activity->write( static fn () => wp_update_post( wp_slash( [ 'ID' => $id ] + $changes ), true ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				return new WP_Error( 'save_failed', __( 'Could not confirm the save. Check the item before retrying.', 'itc-abilities-mcp' ) );
			}
			$activity->committed( DraftAbilities::name( $this->action, $this->type ), $id );
			$applying = false;
			clean_post_cache( $id );
			$status = get_post_status( $id );
			return [
				'preview' => false, 'id' => $id, 'status' => $status, 'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
				'url' => (string) ( 'publish' === $status ? get_permalink( $id ) : get_preview_post_link( $id ) ),
			];
		} finally {
			if ( $applying ) {
				$wpdb->query( 'ROLLBACK' );
				clean_post_cache( $id );
			}
		}
	}

	private function changes( object $row, array $input ): array|WP_Error {
		if ( 'publish' === $this->action ) {
			return [ 'post_status' => 'publish' ];
		}
		$changes = [];
		if ( isset( $input['title'] ) ) {
			$changes['post_title'] = sanitize_text_field( $input['title'] );
			if ( '' === $changes['post_title'] ) {
				return new WP_Error( 'empty_title', __( 'Enter a title.', 'itc-abilities-mcp' ) );
			}
		}
		if ( isset( $input['find'] ) || isset( $input['replacement'] ) ) {
			if ( ! isset( $input['find'], $input['replacement'] ) || '' === $input['find'] || 1 !== substr_count( $row->post_content, $input['find'] ) ) {
				return new WP_Error( 'passage_mismatch', __( 'Choose an exact passage that occurs once and provide its replacement.', 'itc-abilities-mcp' ) );
			}
			$changes['post_content'] = str_replace( $input['find'], wp_kses_post( $input['replacement'] ), $row->post_content );
		}
		return $changes;
	}
}
