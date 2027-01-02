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
						'id'         => array( 'type' => 'integer' ),
						'preview'    => array( 'type' => 'boolean' ),
						'status'     => array( 'type' => 'string' ),
						'edit_url'   => array( 'type' => 'string' ),
						'url'        => array( 'type' => 'string' ),
						'version'    => array( 'type' => 'string' ),
						'title'      => array( 'type' => 'string' ),
						'content'    => array( 'type' => 'string' ),
						'protection' => array(
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => 'integer' ),
						),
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
	 * @param array|null $input Submitted operation fields.
	 */
	public function permitted( ?array $input = null ): bool {
		if ( 'create-draft' === $this->action ) {
			return DraftAbilities::offered( $this->type ) && current_user_can( get_post_type_object( $this->type )->cap->create_posts );
		}
		$id   = (int) ( $input['id'] ?? 0 );
		$post = $id > 0 ? get_post( $id ) : null;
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
			&& ! in_array( $this->ability_name(), DraftAbilities::blocked(), true )
			&& current_user_can( 'edit_post', $post->ID )
			&& ( 'publish' !== $this->action || current_user_can( get_post_type_object( $this->type )->cap->publish_posts ) );
	}

	/**
	 * Use an uncached row for previews, locked comparisons and save verification.
	 *
	 * @param int  $id Post ID.
	 * @param bool $lock Acquire the write lock for apply.
	 */
	private static function read( int $id, bool $lock = false ): ?object {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Neither the lock nor a persisted value can come from the post cache.
		return $lock
			? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id ) )
			: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Preview an edit or perform one checked write, including creation of new drafts.
	 *
	 * @param array $input Submitted operation fields.
	 */
	public function execute( array $input ): array|WP_Error {
		$preview = 'create-draft' !== $this->action && ! isset( $input['apply_version'] );
		try {
			return $preview ? $this->prepare( self::read( (int) $input['id'] ), $input ) : $this->apply( $input );
		} catch ( \Throwable ) {
			// Do not return hook exceptions, database details or the submitted text.
			return $preview ? new WP_Error( 'content_unavailable', __( 'This action is unavailable for that item.', 'itc-abilities-mcp' ) ) : self::unconfirmed();
		}
	}

	/**
	 * Recheck an existing item under lock, then verify the saved fields before committing.
	 *
	 * @param array $input Validated ability parameters.
	 */
	private function apply( array $input ): array|WP_Error {
		global $wpdb;
		$creating  = 'create-draft' === $this->action;
		$id        = $creating ? 0 : (int) $input['id'];
		$committed = false;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress provides no transaction API.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'content_busy', __( 'Could not start the update. Try again.', 'itc-abilities-mcp' ) );
		}
		try {
			$row = $creating ? null : self::read( $id, true );
			if ( $row ) {
				// Capability checks, lock checks and WordPress's save all need the latest item.
				clean_post_cache( $id );
			}
			$fields = $creating ? $this->draft( $input ) : $this->prepare( $row, $input );
			if ( is_wp_error( $fields ) ) {
				return $fields;
			}
			$expected = $this->expected( $row, $fields );
			$activity = new EditorialActivity();
			$result   = $activity->write(
				static fn () => $creating
					? wp_insert_post( wp_slash( $fields ), true )
					: wp_update_post( wp_slash( array( 'ID' => $id ) + $fields ), true )
			);
			if ( ! is_int( $result ) || $result < 1 || ( ! $creating && $result !== $id ) ) {
				return self::unconfirmed();
			}
			$id     = $result;
			$stored = self::read( $id );
			if ( ! $stored || in_array( $this->ability_name(), DraftAbilities::blocked(), true ) ) {
				return self::unconfirmed();
			}
			foreach ( $expected as $field => $value ) {
				if ( ! isset( $stored->$field ) || (string) $stored->$field !== (string) $value ) {
					return new WP_Error( 'verification', __( 'WordPress did not preserve the requested change. Check the item before trying again.', 'itc-abilities-mcp' ) );
				}
			}
			$committed = false !== $wpdb->query( 'COMMIT' );
			if ( ! $committed ) {
				return self::unconfirmed();
			}
			clean_post_cache( $id );
			// A hook or a lost transaction may have changed the outcome. Never replay a write.
			if ( (array) self::read( $id ) !== (array) $stored ) {
				return self::unconfirmed();
			}
			$activity->committed( $this->ability_name(), $id );
			$response = array(
				'id'       => $id,
				'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
			);
			if ( ! $creating ) {
				$response['preview'] = false;
				$response['status']  = $stored->post_status;
				$response['url']     = (string) ( 'publish' === $stored->post_status ? get_permalink( $id ) : get_preview_post_link( $id ) );
			}
			return $response;
		} finally {
			if ( ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
				if ( $id ) {
					clean_post_cache( $id );
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/** Mask untrusted save errors and require an independent check before retrying. */
	private static function unconfirmed(): WP_Error {
		return new WP_Error( 'save_failed', __( 'Could not confirm the save. Check the item before retrying.', 'itc-abilities-mcp' ) );
	}

	/**
	 * Predict only core KSES entity normalization. Never trust a save hook's output
	 * as the expected title, even when updating just the body or status.
	 *
	 * @param string $title Unslashed title before WordPress saves the post.
	 */
	public static function stored_title( string $title ): string {
		if ( false === has_filter( 'title_save_pre', 'wp_filter_kses' ) || ! str_contains( $title, '&' ) ) {
			return $title;
		}
		$normalized = wp_kses_normalize_entities( $title );
		return html_entity_decode( $normalized, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) === html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ? $normalized : $title;
	}

	/**
	 * WordPress resubmits all existing fields on update. Refuse a lossy core filter
	 * before any save hooks run. The actual row still requires exact verification.
	 *
	 * @param WP_Post     $post Original post.
	 * @param string      $content Proposed body, including all untouched markup.
	 * @param string|null $title Requested title, or null to retain the original.
	 */
	public static function preflight( WP_Post $post, string $content, ?string $title = null ): true|WP_Error {
		$title ??= $post->post_title;
		$unsafe = ( false !== has_filter( 'title_save_pre', 'trim' ) && trim( $title ) !== $title ) ||
			( false !== has_filter( 'title_save_pre', 'wp_filter_kses' ) && wp_kses( $title, 'title_save_pre' ) !== self::stored_title( $title ) );
		$fields = array(
			'content_save_pre'          => $content,
			'excerpt_save_pre'          => $post->post_excerpt,
			'content_filtered_save_pre' => $post->post_content_filtered,
		);
		foreach ( $fields as $hook => $value ) {
			if ( '' !== $value && false !== has_filter( $hook, 'wp_filter_post_kses' ) && wp_kses_post( $value ) !== $value ) {
				$unsafe = true;
				break;
			}
		}
		if ( $unsafe ) {
			return new WP_Error( 'filtered_content', __( 'WordPress would change other text or markup when this account saves the item. Nothing was saved. Ask an editor to review it in WordPress.', 'itc-abilities-mcp' ) );
		}
		return true;
	}

	/**
	 * Match the original row plus exactly the approved changes.
	 *
	 * @param object|null $row Original post, or null for a new draft.
	 * @param array       $fields Sanitized fields being written.
	 */
	private function expected( ?object $row, array $fields ): array {
		$fields['post_title'] = self::stored_title( $fields['post_title'] ?? $row->post_title );
		if ( ! $row ) {
			return $fields + array(
				'post_password' => '',
				'post_excerpt'  => '',
				'post_name'     => '',
				'post_parent'   => 0,
			);
		}
		$expected = $fields + (array) $row;
		unset( $expected['post_modified'], $expected['post_modified_gmt'] );
		// Core assigns floating draft dates on update and a unique slug on publication.
		if ( '0000-00-00 00:00:00' === $row->post_date_gmt ) {
			unset( $expected['post_date'] );
			if ( 'publish' === $this->action ) {
				unset( $expected['post_date_gmt'] );
			}
		}
		if ( 'publish' === $this->action ) {
			$slug                  = $row->post_name ? $row->post_name : sanitize_title( $fields['post_title'], (string) $row->ID );
			$expected['post_name'] = wp_unique_post_slug( $slug, (int) $row->ID, 'publish', $this->type, (int) $row->post_parent );
		}
		return $expected;
	}

	/**
	 * Prepare a new, unpublished item owned by the current user.
	 *
	 * @param array $input Draft fields.
	 */
	private function draft( array $input ): array|WP_Error {
		if ( ! $this->permitted( $input ) ) {
			return new WP_Error( 'content_unavailable', __( 'This action is unavailable for that item.', 'itc-abilities-mcp' ) );
		}
		$title = sanitize_text_field( $input['title'] );
		if ( '' === $title ) {
			return new WP_Error( 'empty_title', __( 'Enter a draft title.', 'itc-abilities-mcp' ) );
		}
		return array(
			'post_type'    => $this->type,
			'post_status'  => 'draft',
			'post_author'  => get_current_user_id(),
			'post_title'   => $title,
			'post_content' => wp_kses_post( $input['content'] ),
		);
	}

	/**
	 * Return the checked preview or the matching fields to write under lock.
	 *
	 * @param object|null $row Current database row.
	 * @param array       $input Submitted operation fields.
	 */
	private function prepare( ?object $row, array $input ): array|WP_Error {
		$post = $row ? new WP_Post( $row ) : null;
		if ( ! $post || ! $this->allowed_post( $post ) ) {
			return new WP_Error( 'content_unavailable', __( 'This action is unavailable for that item.', 'itc-abilities-mcp' ) );
		}
		$changes = $this->changes( $row, $input );
		if ( is_wp_error( $changes ) ) {
			return ContentProtection::correction( $changes );
		}
		$content    = $changes['post_content'] ?? $row->post_content;
		$protection = ContentProtection::check( $post, $content );
		if ( is_wp_error( $protection ) ) {
			return $protection;
		}
		$preflight = self::preflight( $post, $content, $changes['post_title'] ?? null );
		if ( is_wp_error( $preflight ) ) {
			return $preflight;
		}
		$requested = $changes['post_title'] ?? $row->post_title;
		$title     = self::stored_title( $requested );
		if ( isset( $changes['post_title'] ) ) {
			$allowed = ContentProtection::title( $row->post_title, $title );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}
		// Bind the exact preview to the active title filter as well as the requested fields.
		$preview = array( get_current_blog_id(), $this->action, $row, $changes );
		if ( $title !== $requested ) {
			$preview[] = $title;
		}
		$id      = (int) $row->ID;
		$version = hash( 'sha256', serialize( $preview ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hash only; existing preview tokens rely on this encoding and nothing is deserialized.
		if ( ! isset( $input['apply_version'] ) ) {
			return array(
				'preview'    => true,
				'id'         => $id,
				'version'    => $version,
				'edit_url'   => (string) get_edit_post_link( $id, 'raw' ),
				'title'      => $title,
				'content'    => $content,
				'status'     => $changes['post_status'] ?? $row->post_status,
				'protection' => $protection,
			);
		}
		if ( ! hash_equals( $version, $input['apply_version'] ) ) {
			return new WP_Error( 'preview_changed', __( 'The item or requested change has changed. Preview it again.', 'itc-abilities-mcp' ) );
		}
		if ( $title === $row->post_title ) {
			unset( $changes['post_title'] );
		}
		if ( ! array_diff_assoc( $changes, (array) $row ) ) {
			return new WP_Error( 'no_changes', __( 'Choose a title or a passage to update.', 'itc-abilities-mcp' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		if ( wp_check_post_lock( $id ) ) {
			return new WP_Error( 'content_locked', __( 'Someone else is editing this item. Try again when they finish.', 'itc-abilities-mcp' ) );
		}
		return $changes;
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
