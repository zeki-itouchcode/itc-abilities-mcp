<?php
/**
 * Local protection of existing post and page source across ITC editing routes.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_HTML_Tag_Processor;
use WP_Post;

/** Compare the stored source. Never render a block, follow a link or submit a form. */
final class ContentProtection {
	/** Show the optional block control only in the site post editor. */
	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor' ) );
	}

	/** The toggle uses the existing block class attribute and no new permissions. */
	public static function editor(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || ! in_array( $screen->post_type, array( 'post', 'page' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$asset = 'assets/js/protect-block.js';
		wp_enqueue_script(
			'itcabmc-protect-block',
			plugins_url( $asset, dirname( __DIR__ ) . '/itc-abilities-mcp.php' ),
			array( 'wp-hooks', 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-components' ),
			(string) filemtime( dirname( __DIR__ ) . '/' . $asset ),
			true
		);
		wp_localize_script(
			'itcabmc-protect-block',
			'itcabmcBlock',
			array(
				'label' => __( 'Protect from ITC edits', 'itc-abilities-mcp' ),
				'help'  => __( 'Save the page to reserve this block and its contents for manual edits. This adds the itc-protect CSS class.', 'itc-abilities-mcp' ),
			)
		);
	}

	/**
	 * Keep a stable machine key in the message as the Adapter forwards only a string.
	 * No rejected text, private rule value or admin action is sent to the assistant.
	 *
	 * @param WP_Error $failure Validation failure.
	 */
	public static function correction( WP_Error $failure ): WP_Error {
		$reason = $failure->get_error_code();
		if ( ! in_array( $reason, array( 'invalid_passage', 'block_unavailable', 'passage_mismatch', 'protected_passage', 'protected_markup', 'protected', 'quality', 'no_change', 'protected_structure', 'protected_terms' ), true ) ) {
			return $failure;
		}
		$message = '[itc-correction:' . $reason . '] ' . $failure->get_error_message() . ' ' .
			__( 'Nothing saved. Revise only the requested text within the same permissions. If that is impossible, stop for human review.', 'itc-abilities-mcp' );
		return new WP_Error(
			$reason,
			$message,
			array(
				'status'        => 422,
				'saved_to_page' => false,
				'action'        => 'revise',
			)
		);
	}

	/**
	 * Match visible text across inline markup, as well as the original source.
	 *
	 * @param string $source Stored content.
	 */
	public static function visible_text( string $source ): string {
		return html_entity_decode( wp_strip_all_tags( $source ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Check exact phrases in source and visible text, including across inline markup.
	 *
	 * @param string $before Original content.
	 * @param string $next Candidate content.
	 * @param array  $terms Protected phrases.
	 */
	private static function terms( string $before, string $next, array $terms ): bool {
		if ( ! $terms ) {
			return true;
		}
		$left  = self::visible_text( $before );
		$right = self::visible_text( $next );
		foreach ( $terms as $term ) {
			if ( '' === $term || substr_count( $before, $term ) !== substr_count( $next, $term ) ||
				substr_count( $left, $term ) !== substr_count( $right, $term ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Only allow plain text title changes preserving protected values.
	 *
	 * @param string $before Stored title.
	 * @param string $next Requested title.
	 */
	public static function title( string $before, string $next ): true|WP_Error {
		if ( $before !== $next && ( strpbrk( $before . $next, '<>[]{}' ) ||
			! self::terms( $before, $next, ProtectionPolicy::current()['terms'] ) ||
			! BlockReview::preserved( html_entity_decode( $before, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), html_entity_decode( $next, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) ) {
			return self::correction( new WP_Error( 'protected_terms', __( 'Keep the original title or preserve its phrases, links and numbers.', 'itc-abilities-mcp' ) ) );
		}
		return true;
	}

	/**
	 * Compare a single text token in context. Replace just that token in both copies
	 * with the same marker and require every remaining source byte to match.
	 *
	 * @param string $before Original source.
	 * @param string $next Proposal.
	 */
	private static function same_markup( string $before, string $next ): bool {
		$old     = new WP_HTML_Tag_Processor( $before );
		$new     = new WP_HTML_Tag_Processor( $next );
		$locked  = 0;
		$changed = false;
		while ( $old->next_token() ) {
			if ( ! $new->next_token() || $old->get_token_type() !== $new->get_token_type() ) {
				return false;
			}
			if ( in_array( $old->get_tag(), array( 'A', 'CODE' ), true ) ) {
				$locked += $old->is_tag_closer() ? -1 : 1;
			}
			if ( '#text' !== $old->get_token_type() || $old->get_modifiable_text() === $new->get_modifiable_text() ) {
				continue;
			}
			if ( $changed || $locked || ! trim( $new->get_modifiable_text() ) ||
				preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', $new->get_modifiable_text() ) ||
				! BlockReview::preserved( $old->get_modifiable_text(), $new->get_modifiable_text() ) ||
				! $old->set_modifiable_text( 'ITC' ) || ! $new->set_modifiable_text( 'ITC' ) ) {
				return false;
			}
			$changed = true;
		}
		return $changed && ! $new->next_token() && ! $old->paused_at_incomplete_token() && ! $new->paused_at_incomplete_token() &&
			$old->get_updated_html() === $new->get_updated_html();
	}

	/**
	 * Both outlines must agree on every path and the editable state of the changed block.
	 *
	 * @param array $before Original block outline.
	 * @param array $next Candidate outline.
	 */
	private static function one_block( array $before, array $next ): bool {
		if ( ! $before || count( $before ) !== count( $next ) ) {
			return false;
		}
		$changed = false;
		foreach ( $before as $i => $block ) {
			if ( $block === $next[ $i ] ) {
				continue;
			}
			if ( $changed || ! $block['editable'] || ! $next[ $i ]['editable'] || $block['path'] !== $next[ $i ]['path'] ||
				$block['type'] !== $next[ $i ]['type'] || ! BlockReview::preserved( $block['text'], $next[ $i ]['text'] ) ) {
				return false;
			}
			$changed = true;
		}
		return $changed;
	}

	/**
	 * Count observed references only. These numbers say nothing about rendering or submission.
	 *
	 * @param string $source Original source.
	 * @param array  $outline Original blocks.
	 */
	private static function counts( string $source, array $outline ): array {
		$counts = array(
			'blocks'     => count( $outline ),
			'links'      => 0,
			'buttons'    => 0,
			'forms'      => 0,
			'shortcodes' => 0,
		);
		$tags   = new WP_HTML_Tag_Processor( $source );
		while ( $tags->next_tag() ) {
			$tag = $tags->get_tag();
			if ( 'A' === $tag && null !== $tags->get_attribute( 'href' ) ) {
				++$counts['links'];
			}
			if ( 'BUTTON' === $tag || $tags->has_class( 'wp-element-button' ) || $tags->has_class( 'wp-block-button__link' ) || 'button' === strtolower( (string) $tags->get_attribute( 'role' ) ) ) {
				++$counts['buttons'];
			}
			if ( 'FORM' === $tag ) {
				++$counts['forms'];
			}
		}
		// Count known form references in addition to literal form tags.
		foreach ( $outline as $block ) {
			if ( in_array( $block['type'], array( 'itouchcode/forms', 'gravityforms/form', 'contact-form-7/contact-form-selector', 'wpforms/form-selector', 'core/form' ), true ) ) {
				++$counts['forms'];
			}
		}
		$counts['shortcodes'] = (int) preg_match_all( '/\[(?:itc_form|contact-form-7|gravityform|wpforms|formidable|fluentform)(?=[\s\]])/i', $source );
		return $counts;
	}

	/**
	 * Validate at proposal, preview, approval and restore. Never grant a permission.
	 *
	 * @param WP_Post $post Current item.
	 * @param string  $next Exact candidate body.
	 * @param array   $terms Additional phrases for this assignment.
	 */
	public static function check( WP_Post $post, string $next, array $terms = array() ): array|WP_Error {
		if ( ! ProtectionPolicy::readable() ) {
			return new WP_Error( 'invalid_policy', __( 'The administrator must restore site protections before edits can resume.', 'itc-abilities-mcp' ) );
		}
		if ( ProviderChecks::protected_page( $post ) ) {
			return new WP_Error( 'protected_page', __( 'Use the WordPress editor for cart, checkout and builder-managed pages.', 'itc-abilities-mcp' ) );
		}
		$policy = ProtectionPolicy::current();
		$before = $post->post_content;
		if ( strlen( $next ) > WorkQueue::MAX_BYTES || strlen( $before ) > WorkQueue::MAX_BYTES ) {
			return new WP_Error( 'content_limit', __( 'Review this large document in the WordPress editor.', 'itc-abilities-mcp' ) );
		}
		$outline = BlockReview::outline( $before, $policy['blocks'] );
		if ( $next !== $before ) {
			if ( ! self::terms( $before, $next, array_merge( $terms, $policy['terms'] ) ) ) {
				return self::correction( new WP_Error( 'protected_terms', __( 'Keep protected wording intact.', 'itc-abilities-mcp' ) ) );
			}
			if ( ! self::one_block( $outline, BlockReview::outline( $next, $policy['blocks'] ) ) || ! self::same_markup( $before, $next ) ) {
				return self::correction( new WP_Error( 'protected_structure', __( 'Change one ordinary text passage. Keep locked blocks, forms, buttons, markup, links and prices intact.', 'itc-abilities-mcp' ) ) );
			}
		}
		return self::counts( $before, $outline );
	}
}
