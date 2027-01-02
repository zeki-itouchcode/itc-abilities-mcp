<?php
/**
 * Associate successful editorial changes with their WordPress revisions.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Correlates a completed MCP call with WordPress's revision hook for that specific save. */
final class EditorialActivity {
	/**
	 * Ability being tracked for the current call.
	 *
	 * @var string
	 */
	private static string $ability = '';
	/**
	 * Site where the tracked write started.
	 *
	 * @var int
	 */
	private static int $site = 0;
	/**
	 * Object references for the completed write.
	 *
	 * @var array
	 */
	private static array $reference = array();
	/**
	 * Revision IDs indexed by parent post ID.
	 *
	 * @var array
	 */
	private array $revisions = array();

	/**
	 * Start tracking the current ability call on this site.
	 *
	 * @param string $ability Ability being evaluated.
	 */
	public static function begin( string $ability ): void {
		self::$ability   = $ability;
		self::$site      = get_current_blog_id();
		self::$reference = array();
	}

	/**
	 * Capture revision IDs created during the supplied write.
	 *
	 * @param callable $write Write.
	 */
	public function write( callable $write ): mixed {
		$site    = get_current_blog_id();
		$capture = function ( int $revision, int $parent_id ) use ( $site ): void {
			if ( get_current_blog_id() === $site && ! wp_is_post_autosave( $revision ) ) {
				// Ambiguous if a third-party save hook produced multiple revisions of the same item.
				$this->revisions[ $parent_id ] = isset( $this->revisions[ $parent_id ] ) ? 0 : $revision;
			}
		};
		add_action( '_wp_put_post_revision', $capture, 10, 2 );
		try {
			return $write();
		} finally {
			remove_action( '_wp_put_post_revision', $capture, 10 );
		}
	}

	/**
	 * Associate the committed post and its revision with the active call.
	 *
	 * @param string $ability Ability being evaluated.
	 * @param int    $post Post associated with the operation.
	 */
	public function committed( string $ability, int $post ): void {
		if ( self::$ability === $ability && get_current_blog_id() === self::$site ) {
			// A status-only publish has no editorial diff, even if core creates a first revision.
			$revision        = str_starts_with( $ability, 'itcabmc-content/publish-' ) ? 0 : ( $this->revisions[ $post ] ?? 0 );
			self::$reference = array(
				'post'     => $post,
				'revision' => $revision,
			);
		}
	}

	/**
	 * Consume the editorial reference when the matching call succeeds.
	 *
	 * @param string $ability Ability being evaluated.
	 * @param string $outcome Recorded execution outcome.
	 */
	public static function finish( string $ability, string $outcome ): array {
		$reference       = 'done' === $outcome && self::$ability === $ability && get_current_blog_id() === self::$site ? self::$reference : array();
		self::$ability   = '';
		self::$reference = array();
		return $reference;
	}

	/**
	 * Associate successful editorial changes with their WordPress revisions.
	 *
	 * @param array $entry Site activity record.
	 */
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
		if ( isset( $entry['event'] ) ) {
			return;
		}
		$id       = (int) ( $entry['revision'] ?? 0 );
		$revision = $id > 0 && wp_revisions_enabled( $post ) ? wp_get_post_revision( $id ) : null;
		if ( $revision && (int) $revision->post_parent === $post->ID && ! wp_is_post_autosave( $id ) && current_user_can( 'read_post', $id ) ) {
			printf( ' · <a href="%s">%s</a>', esc_url( add_query_arg( 'revision', $id, admin_url( 'revision.php' ) ) ), esc_html__( 'View this change', 'itc-abilities-mcp' ) );
		} else {
			echo ' · <span class="description">' . esc_html__( 'No revision comparison available.', 'itc-abilities-mcp' ) . '</span>';
		}
	}
}
