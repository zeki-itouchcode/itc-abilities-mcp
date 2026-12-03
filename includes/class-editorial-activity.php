<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Correlates a completed MCP call with WordPress's revision hook for that specific save. */
final class EditorialActivity {
	private static string $ability = '';
	private static int $site = 0;
	private static array $reference = [];
	private array $revisions = [];

	public static function begin( string $ability ): void {
		self::$ability = $ability;
		self::$site = get_current_blog_id();
		self::$reference = [];
	}

	public function write( callable $write ): mixed {
		$site = get_current_blog_id();
		$capture = function ( int $revision, int $parent ) use ( $site ): void {
			if ( $site === get_current_blog_id() && ! wp_is_post_autosave( $revision ) ) {
				// Ambiguous if a third-party save hook produced multiple revisions of the same item.
				$this->revisions[ $parent ] = isset( $this->revisions[ $parent ] ) ? 0 : $revision;
			}
		};
		add_action( '_wp_put_post_revision', $capture, 10, 2 );
		try {
			return $write();
		} finally {
			remove_action( '_wp_put_post_revision', $capture, 10 );
		}
	}

	public function committed( string $ability, int $post ): void {
		if ( self::$ability === $ability && self::$site === get_current_blog_id() ) {
			// A status-only publish has no editorial diff, even if core creates a first revision.
			$revision = str_starts_with( $ability, 'itc-content/publish-' ) ? 0 : ( $this->revisions[ $post ] ?? 0 );
			self::$reference = [ 'post' => $post, 'revision' => $revision ];
		}
	}

	public static function finish( string $ability, string $outcome ): array {
		$reference = 'done' === $outcome && self::$ability === $ability && self::$site === get_current_blog_id() ? self::$reference : [];
		self::$ability = '';
		self::$reference = [];
		return $reference;
	}

	public static function render( array $entry ): void {
		if ( empty( $entry['post'] ) || 'done' !== $entry['outcome'] ) {
			return;
		}
		$post = get_post( (int) $entry['post'] );
		if ( ! $post || ! DraftAbilities::offered( $post->post_type ) || 'trash' === $post->post_status || ! current_user_can( get_post_type_object( $post->post_type )->cap->edit_post, $post->ID ) ) {
			return;
		}
		$edit = get_edit_post_link( $post->ID, 'raw' );
		if ( ! $edit ) {
			return;
		}
		$label = match ( $post->post_type ) {
			'post' => __( 'Open post', 'itc-abilities-mcp' ),
			'page' => __( 'Open page', 'itc-abilities-mcp' ),
			default => sprintf( /* translators: %s: singular post type label. */ __( 'Open %s', 'itc-abilities-mcp' ), get_post_type_object( $post->post_type )->labels->singular_name ),
		};
		printf( '<br><a href="%s">%s</a>', esc_url( $edit ), esc_html( $label ) );
		$id = (int) ( $entry['revision'] ?? 0 );
		$revision = $id > 0 && wp_revisions_enabled( $post ) ? wp_get_post_revision( $id ) : null;
		if ( $revision && (int) $revision->post_parent === $post->ID && ! wp_is_post_autosave( $id ) && current_user_can( 'read_post', $id ) ) {
			printf( ' · <a href="%s">%s</a>', esc_url( add_query_arg( 'revision', $id, admin_url( 'revision.php' ) ) ), esc_html__( 'View this change', 'itc-abilities-mcp' ) );
		} else {
			echo ' · <span class="description">' . esc_html__( 'No revision comparison available.', 'itc-abilities-mcp' ) . '</span>';
		}
	}
}
