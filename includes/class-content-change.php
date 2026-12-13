<?php
/**
 * Preview and apply version-checked editorial changes.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_Post;

/** An ability acts on one post type and one editorial state. */
final class ContentChange {
	/**
	 * Configure the editorial operation for a post type.
	 *
	 * @param string $type WordPress post type.
	 * @param string $action Requested operation.
	 */
	public function __construct( private string $type, private string $action ) {}

	/** Return the registered name bound to this editorial operation. */
	public function ability_name(): string {
		return DraftAbilities::name( $this->action, $this->type );
	}

	/**
	 * Register the operation and its permission callback with WordPress.
	 *
	 * @param \WP_Abilities_Registry $registry WordPress ability registry.
	 * @param string                 $label Human-readable label.
	 * @param string                 $effect User-facing description of the operation.
	 */
	public function register( \WP_Abilities_Registry $registry, string $label, string $effect ): void {
		$editing    = 'publish' !== $this->action;
		$properties = array(
			'id'            => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'apply_version' => array(
				'type'        => 'string',
				'pattern'     => '^[a-f0-9]{64}$',
				'description' => 'Omit to preview. To apply, repeat the same request with the version returned by the preview.',
			),
		);
		if ( $editing ) {
			$properties['title']       = array(
				'type'      => 'string',
				'minLength' => 1,
			);
			$properties['find']        = array(
				'type'        => 'string',
				'minLength'   => 1,
				'description' => 'An exact, unique passage in the current content.',
			);
			$properties['replacement'] = array(
				'type'        => 'string',
				'description' => 'Replace only the matching passage. Send together with find.',
			);
		}
		$registry->register(
			DraftAbilities::name( $this->action, $this->type ),
			array(
				'label'               => $label,
				'description'         => $effect . ' ' . __( 'Preview first. To apply, repeat the request with its returned version.', 'itc-abilities-mcp' ),
				'category'            => 'itcabmc-content',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $properties,
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'       => array( 'type' => 'integer' ),
						'preview'  => array( 'type' => 'boolean' ),
						'status'   => array( 'type' => 'string' ),
						'edit_url' => array( 'type' => 'string' ),
						'url'      => array( 'type' => 'string' ),
						'version'  => array( 'type' => 'string' ),
						'title'    => array( 'type' => 'string' ),
						'content'  => array( 'type' => 'string' ),
					),
					'required'   => array( 'id', 'preview', 'status', 'edit_url' ),
				),
				'permission_callback' => array( $this, 'permitted' ),
				'execute_callback'    => array( $this, 'execute' ),
				'meta'                => array(
					'mcp'                   => array( 'public' => true ),
					'itcabmc_post_type'     => $this->type,
					'itcabmc_access_effect' => $effect,
					'annotations'           => array(
						'readonly'    => false,
						'destructive' => 'edit-draft' !== $this->action,
						'idempotent'  => false,
					),
				),
			)
		);
	}

	/**
	 * Check whether the user may perform this operation on the target.
	 *
	 * @param array $input Submitted operation fields.
	 */
	public function permitted( array $input ): bool {
		$post = get_post( (int) ( $input['id'] ?? 0 ) );
		return $post && $this->allowed_post( $post );
	}

	/**
	 * Check the target post type, status and current user's capabilities.
	 *
	 * @param WP_Post $post Post associated with the operation.
	 */
	private function allowed_post( WP_Post $post ): bool {
		$statuses = 'edit-published' === $this->action ? array( 'publish' ) : array( 'draft', 'pending' );
		return DraftAbilities::offered( $this->type ) && $this->type === $post->post_type && in_array( $post->post_status, $statuses, true )
			&& current_user_can( 'edit_post', $post->ID )
			&& ( 'publish' !== $this->action || current_user_can( get_post_type_object( $this->type )->cap->publish_posts ) );
	}

	/**
	 * Preview the proposed edit or apply the matching version.
	 *
	 * @param array $input Submitted operation fields.
	 */
	public function execute( array $input ): array|WP_Error {
		global $wpdb;
		$id       = (int) $input['id'];
		$applying = isset( $input['apply_version'] );
		if ( $applying && false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WordPress has no transaction API; this statement protects the preview-to-apply operation.
			return new WP_Error( 'content_busy', __( 'Could not start the update. Try again.', 'itc-abilities-mcp' ) );
		}
		try {
			// Compare the current row under a write lock, including edits saved in the same second.
			$row = $applying
				? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current database row for the version check; a cached post cannot acquire the write lock.
				: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current database row for the version check; a cached post cannot acquire the write lock.
			if ( ! $row || ! $this->allowed_post( new WP_Post( $row ) ) ) {
				return new WP_Error( 'content_unavailable', __( 'This action is unavailable for that item.', 'itc-abilities-mcp' ) );
			}
			$changes = $this->changes( $row, $input );
			if ( is_wp_error( $changes ) ) {
				return $changes;
			}
			$version = hash( 'sha256', serialize( array( get_current_blog_id(), $this->action, $row, $changes ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hash only; existing preview tokens rely on this encoding and nothing is deserialized.
			if ( ! $applying ) {
				return array(
					'preview'  => true,
					'id'       => $id,
					'version'  => $version,
					'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
					'title'    => $changes['post_title'] ?? $row->post_title,
					'content'  => $changes['post_content'] ?? $row->post_content,
					'status'   => $changes['post_status'] ?? $row->post_status,
				);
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
			$result   = $activity->write( static fn () => wp_update_post( wp_slash( array( 'ID' => $id ) + $changes ), true ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WordPress has no transaction API; this statement protects the preview-to-apply operation.
				return new WP_Error( 'save_failed', __( 'Could not confirm the save. Check the item before retrying.', 'itc-abilities-mcp' ) );
			}
			$activity->committed( DraftAbilities::name( $this->action, $this->type ), $id );
			$applying = false;
			clean_post_cache( $id );
			$status = get_post_status( $id );
			return array(
				'preview'  => false,
				'id'       => $id,
				'status'   => $status,
				'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
				'url'      => (string) ( 'publish' === $status ? get_permalink( $id ) : get_preview_post_link( $id ) ),
			);
		} finally {
			if ( $applying ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WordPress has no transaction API; this statement protects the preview-to-apply operation.
				clean_post_cache( $id );
			}
		}
	}

	/**
	 * Build the proposed post fields from the submitted change request.
	 *
	 * @param object $row Current database row.
	 * @param array  $input Submitted operation fields.
	 */
	private function changes( object $row, array $input ): array|WP_Error {
		if ( 'publish' === $this->action ) {
			return array( 'post_status' => 'publish' );
		}
		$changes = array();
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
