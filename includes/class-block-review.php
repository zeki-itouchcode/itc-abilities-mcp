<?php
/**
 * Local checks and text-only changes to stored editor content.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_HTML_Decoder;
use WP_HTML_Processor;
use WP_HTML_Tag_Processor;

/** Inspect source without rendering blocks, expanding shortcodes or fetching links. */
final class BlockReview {
	private const MAX_BYTES  = 262144;
	private const MAX_BLOCKS = 400;
	private const MAX_CHECKS = 20;
	private const MAX_ISSUES = 50;
	private const ROOTS      = array(
		'core/paragraph' => array( 'P' ),
		'core/heading'   => array( 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' ),
		'core/list-item' => array( 'LI' ),
	);
	private const CONTAINERS = array( 'core/group', 'core/columns', 'core/column', 'core/list', 'core/list-item', 'core/quote', 'core/pullquote', 'core/cover', 'core/media-text' );
	private const INLINE     = array( 'STRONG', 'EM', 'B', 'I', 'MARK', 'S', 'U', 'SUB', 'SUP', 'SPAN', 'SMALL', 'BR', 'A', 'CODE', 'IMG' );

	/**
	 * Byte offset of the next unconsumed source fragment.
	 *
	 * @var int
	 */
	private int $offset = 0;

	/**
	 * Ordered public block descriptions.
	 *
	 * @var array
	 */
	private array $items = array();

	/**
	 * Source data for just the requested block.
	 *
	 * @var array
	 */
	private array $target = array();

	/**
	 * Keep source offsets private and local to one request.
	 *
	 * @param string $source Original post content.
	 * @param string $path   Optional target path.
	 * @param array  $reserved_types Block types reserved by the site.
	 */
	private function __construct( private string $source, private string $path = '', private array $reserved_types = array() ) {}

	/**
	 * List zero-based block paths. Whitespace between siblings does not count.
	 *
	 * @param string $content Original post content.
	 * @param array  $reserved_types Block types reserved by the site.
	 */
	public static function outline( string $content, array $reserved_types = array() ): array {
		$review = new self( $content, '', $reserved_types );
		return $review->read() ? $review->items : array();
	}

	/** Bound parsing cost before handing the document to core. */
	private function read(): bool {
		if ( strlen( $this->source ) > self::MAX_BYTES || substr_count( $this->source, '<' ) > 4096 ||
			substr_count( $this->source, '<!--' ) > 2 * self::MAX_BLOCKS || str_contains( $this->source, "\0" ) || ! preg_match( '//u', $this->source ) ) {
			return false;
		}
		$blocks = parse_blocks( $this->source );

		// Classic drafts have no block delimiters. Only split a complete run
		// of bare paragraphs, keeping original whitespace and entities intact.
		$paragraphs = 1 === count( $blocks ) && null === $blocks[0]['blockName'] && $blocks[0]['innerHTML'] === $this->source &&
			preg_match_all( '~\G[ \t\r\n\f]*+<p>[^<\[\]{}]*+</p>[ \t\r\n\f]*+~i', $this->source, $matches ) &&
			implode( '', $matches[0] ) === $this->source;
		if ( $paragraphs ) {
			$blocks = array_map(
				static fn ( $html ) => array(
					'blockName'    => 'core/paragraph',
					'attrs'        => array(),
					'innerHTML'    => $html,
					'innerContent' => array( $html ),
					'innerBlocks'  => array(),
				),
				$matches[0]
			);
		}
		$allowed = ! $paragraphs || ! in_array( 'core/freeform', $this->reserved_types, true );
		return $this->walk( $blocks, '', $allowed, 0, $paragraphs ) && strlen( $this->source ) === $this->offset;
	}

	/**
	 * Core tolerates mismatched and missing closers. Require exact delimiters
	 * and consume every byte in parse order instead of serializing the tree.
	 *
	 * @param string $name   Fully qualified block name.
	 * @param bool   $closer Whether a closing delimiter is expected.
	 * @return string Empty on failure, otherwise open, void or close.
	 */
	private function delimiter( string $name, bool $closer ): string {
		$end = strpos( $this->source, '-->', $this->offset );
		if ( false === $end ) {
			return '';
		}
		$comment = substr( $this->source, $this->offset, $end - $this->offset );
		if ( ! preg_match( '~^<!--\s+(/?)wp:([a-z][a-z0-9_/-]*)(?:\s+({.*}))?\s+(/?)$~sD', $comment, $match ) ) {
			return '';
		}
		$type = str_contains( $match[2], '/' ) ? $match[2] : 'core/' . $match[2];
		if ( $name !== $type || ( '/' === $match[1] ) !== $closer || ( $closer && ( $match[3] || $match[4] ) ) ) {
			return '';
		}
		$this->offset = $end + 3;
		return $closer ? 'close' : ( $match[4] ? 'void' : 'open' );
	}

	/**
	 * Record the byte span of each fragment; nested blocks belong to their own paths.
	 *
	 * @param array  $blocks     Parsed blocks or classic paragraphs.
	 * @param string $prefix     Parent path followed by a dot.
	 * @param bool   $allowed    Whether all ancestors permit text edits.
	 * @param int    $index      First sibling number.
	 * @param bool   $paragraphs Whether these are bare classic paragraphs.
	 */
	private function walk( array $blocks, string $prefix, bool $allowed, int $index = 0, bool $paragraphs = false ): bool {
		foreach ( $blocks as $block ) {
			$free = null === $block['blockName'];
			$type = $block['blockName'] ?? 'core/freeform';
			if ( $free && '' === trim( $block['innerHTML'] ) ) {
				$this->offset += strlen( $block['innerHTML'] );
				continue;
			}
			$kind = ( $free || $paragraphs ) ? 'free' : $this->delimiter( $type, false );
			if ( '' === $kind || ! is_array( $block['attrs'] ) || count( $this->items ) >= self::MAX_BLOCKS || substr_count( $prefix, '.' ) >= 16 ) {
				return false;
			}
			$path   = $prefix . ( $index++ );
			$plain  = $free && $block['innerHTML'] === $this->source && ! str_contains( $this->source, '<' );
			$markup = self::markup( $block, $plain );
			if ( ! $markup ) {
				return false;
			}
			$classes       = $block['attrs']['className'] ?? '';
			$locked        = ! $allowed || in_array( $type, $this->reserved_types, true ) || ! is_string( $classes ) ||
				preg_match( '/(?:^|\s)itc-protect(?:\s|$)/', $classes ) || $markup['protected'] ||
				isset( $block['attrs']['metadata']['bindings'] ) || ! empty( $block['attrs']['lock'] ) || isset( $block['attrs']['templateLock'] );
			$editable      = ! $locked && $markup['editable'];
			$this->items[] = array(
				'path'     => $path,
				'type'     => $type,
				'text'     => trim( $markup['text'] ),
				'editable' => $editable,
			);
			$child         = 0;
			$cursor        = 0;
			$positions     = array();
			foreach ( $block['innerContent'] as $fragment ) {
				if ( null === $fragment ) {
					$children = ! $locked && $markup['container'];
					if ( ! isset( $block['innerBlocks'][ $child ] ) || ! $this->walk( array( $block['innerBlocks'][ $child ] ), $path . '.', $children, $child ) ) {
						return false;
					}
					++$child;
					$cursor += strlen( self::CHILD );
					continue;
				}
				$length = strlen( $fragment );
				if ( substr( $this->source, $this->offset, $length ) !== $fragment ) {
					return false;
				}
				$positions[]   = array( $cursor, $this->offset, $length );
				$cursor       += $length;
				$this->offset += $length;
			}
			if ( count( $block['innerBlocks'] ) !== $child || ( 'open' === $kind && 'close' !== $this->delimiter( $type, true ) ) ) {
				return false;
			}
			if ( $editable && $path === $this->path ) {
				$this->target = $markup + array( 'positions' => $positions );
			}
		}
		return true;
	}

	/** Placeholder used only while examining a parent's HTML. */
	private const CHILD = '<!--itcabmc-child-->';

	/**
	 * Read a block's own text and check wrapper, inline and child contexts.
	 *
	 * @param array $block A parsed block.
	 * @param bool  $plain This is the whole, unmarked classic document.
	 */
	private static function markup( array $block, bool $plain ): array {
		$type = $block['blockName'] ?? '';
		if ( str_contains( $block['innerHTML'], self::CHILD ) || preg_match( '~<!--\s*/?wp:~i', $block['innerHTML'] ) ) {
			return array();
		}
		$html      = implode( '', array_map( static fn ( $chunk ) => $chunk ?? self::CHILD, $block['innerContent'] ) );
		$processor = new WP_HTML_Tag_Processor( $html );
		$editable  = $plain || isset( self::ROOTS[ $type ] );
		$container = in_array( $type, self::CONTAINERS, true );
		$tags      = array();
		$roots     = 0;
		$children  = 0;
		$text      = '';
		$writable  = false;
		$protected = false;
		while ( $processor->next_token() ) {
			$token = $processor->get_token_type();
			if ( '#text' === $token ) {
				$part  = $processor->get_modifiable_text();
				$text .= $part;
				if ( '' !== trim( $part ) ) {
					if ( ! $plain && ! $tags ) {
						$editable = false;
					}
					$writable = $writable || ! array_intersect( array( 'A', 'CODE' ), $tags );
				}
				continue;
			}
			if ( '#comment' === $token && 'itcabmc-child' === $processor->get_modifiable_text() ) {
				++$children;
				if ( array_diff( $tags, array( 'DIV', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'SECTION', 'HEADER', 'FOOTER', 'ASIDE', 'ARTICLE', 'MAIN', 'NAV', 'FIGURE' ) ) ) {
					$container = false;
				}
				continue;
			}
			$tag = $processor->get_tag();
			if ( null === $tag ) {
				$editable = false;
				continue;
			}
			if ( $processor->is_tag_closer() ) {
				if ( array_pop( $tags ) !== $tag ) {
					return array();
				}
				continue;
			}
			if ( $processor->has_class( 'itc-protect' ) || $processor->has_class( 'wp-element-button' ) ||
				$processor->has_class( 'wp-block-button__link' ) || 'button' === strtolower( (string) $processor->get_attribute( 'role' ) ) ) {
				$protected = true;
			}
			if ( ! $tags ) {
				++$roots;
				$editable = $editable && in_array( $tag, self::ROOTS[ $type ] ?? array(), true );
			} elseif ( ! in_array( $tag, self::INLINE, true ) ) {
				$editable = false;
			}
			if ( 'BR' === $tag ) {
				$text .= "\n";
			}
			if ( ! WP_HTML_Processor::is_void( $tag ) && ! in_array( $tag, array( 'SCRIPT', 'STYLE', 'IFRAME', 'TITLE', 'TEXTAREA', 'XMP', 'NOFRAMES', 'NOEMBED' ), true ) ) {
				$tags[] = $tag;
			}
			if ( count( $tags ) > 64 ) {
				return array();
			}
		}
		if ( $tags || $processor->paused_at_incomplete_token() || count( $block['innerBlocks'] ) !== $children ) {
			return array();
		}
		$editable = $editable && $writable && ( $plain || 1 === $roots ) && ( ! $children || $container ) && ! strpbrk( $text, '[]{}<>' );
		return compact( 'html', 'text', 'editable', 'container', 'protected' );
	}

	/**
	 * Change one unique passage within one writable text node. The caller
	 * handles permissions, version checks and persistence.
	 *
	 * @param string $content     Original post content.
	 * @param string $path        Path returned by outline().
	 * @param string $find        Exact visible text, without markup.
	 * @param string $replacement Plain text to insert.
	 * @param array  $reserved_types Block types reserved by the site.
	 */
	public static function replace( string $content, string $path, string $find, string $replacement, array $reserved_types = array() ): string|WP_Error {
		if ( strlen( $path ) > 64 || strlen( $find ) > 2000 || strlen( $replacement ) > 2000 || '' === trim( $find ) ||
			$find === $replacement || ! preg_match( '//u', $find ) || ! preg_match( '//u', $replacement ) ||
			preg_match( '/[\x00-\x1f\x7f<>\[\]{}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', $replacement ) ) {
			return new WP_Error( 'invalid_passage', __( 'Choose a short passage and provide different plain text without markup or shortcodes.', 'itc-abilities-mcp' ) );
		}
		$review = new self( $content, $path, $reserved_types );
		if ( ! $review->read() || ! $review->target ) {
			return new WP_Error( 'block_unavailable', __( 'Choose an editable block from the current outline.', 'itc-abilities-mcp' ) );
		}
		$target = $review->target;
		$text   = $target['text'];
		$at     = strpos( $text, $find );
		if ( false === $at || false !== strpos( $text, $find, $at + 1 ) ) {
			return new WP_Error( 'passage_mismatch', __( 'Choose text that occurs exactly once in this block.', 'itc-abilities-mcp' ) );
		}
		$next = substr_replace( $text, $replacement, $at, strlen( $find ) );
		if ( '' === trim( $next ) || ! self::preserved( $text, $next ) ) {
			return new WP_Error( 'protected_passage', __( 'Keep the block text, links, numbers and currency values intact.', 'itc-abilities-mcp' ) );
		}

		$processor = new WP_HTML_Tag_Processor( $target['html'] );
		$protected = 0;
		while ( $processor->next_token() ) {
			if ( in_array( $processor->get_tag(), array( 'A', 'CODE' ), true ) ) {
				$protected += $processor->is_tag_closer() ? -1 : 1;
			}
			if ( $protected || '#text' !== $processor->get_token_type() ) {
				continue;
			}
			$node  = $processor->get_modifiable_text();
			$start = strpos( $node, $find );
			if ( false === $start ) {
				continue;
			}
			// A temporary marker locates the token using core's public API.
			// Never store the re-encoded node: unrelated entities must survive.
			$marker = wp_generate_uuid4();
			if ( str_contains( $target['html'], $marker ) || ! $processor->set_modifiable_text( $marker ) ) {
				break;
			}
			$marked = $processor->get_updated_html();
			$pos    = strpos( $marked, $marker );
			if ( false === $pos ) {
				break;
			}
			$size = strlen( $target['html'] ) - strlen( $marked ) + strlen( $marker );
			$raw  = substr( $target['html'], $pos, $size );
			$from = self::source_offset( $raw, $start );
			$to   = self::source_offset( $raw, $start + strlen( $find ) );
			if ( null === $from || null === $to ) {
				break;
			}
			$insert  = htmlspecialchars( $replacement, ENT_NOQUOTES, 'UTF-8' );
			$updated = substr_replace( $raw, $insert, $from, $to - $from );
			$visible = WP_HTML_Decoder::decode_text_node( str_replace( array( "\r\n", "\r" ), "\n", $updated ) );
			if ( substr_replace( $node, $replacement, $start, strlen( $find ) ) !== $visible ) {
				break;
			}
			foreach ( $target['positions'] as list( $cursor, $source, $length ) ) {
				if ( $cursor <= $pos && $pos + $size <= $cursor + $length ) {
					$result = substr_replace( $content, $insert, $source + $pos - $cursor + $from, $to - $from );
					if ( strlen( $result ) <= self::MAX_BYTES ) {
						return $result;
					}
				}
			}
			break;
		}
		return new WP_Error( 'protected_markup', __( 'Choose one text passage outside links, code and formatting boundaries.', 'itc-abilities-mcp' ) );
	}

	/**
	 * Map a decoded text offset to a byte boundary without splitting an entity.
	 *
	 * @param string $raw    Original HTML text token.
	 * @param int    $length Number of decoded bytes to consume.
	 */
	private static function source_offset( string $raw, int $length ): ?int {
		$pos   = 0;
		$bytes = strlen( $raw );
		while ( $length > 0 && $pos < $bytes ) {
			$plain = strcspn( $raw, "&\r", $pos );
			if ( $length <= $plain ) {
				return $pos + $length;
			}
			$length -= $plain;
			$pos    += $plain;
			$size    = substr( $raw, $pos, 2 ) === "\r\n" ? 2 : 1;
			$decoded = WP_HTML_Decoder::read_character_reference( 'data', $raw, $pos, $size );
			$length -= strlen( $decoded ?? ' ' );
			$pos    += $size;
		}
		return 0 === $length ? $pos : null;
	}

	/**
	 * Keep numeric values and currency markers even for unfamiliar price formats.
	 *
	 * @param string $before Original visible text.
	 * @param string $after  Proposed visible text.
	 */
	public static function preserved( string $before, string $after ): bool {
		// Require uppercase TRY so the verb in "Try 3 sessions" stays editable.
		$number   = '[+−-]?\p{N}++(?:[.,\x{a0}\x{202f}\x27’ ]\p{N}++)*+';
		$currency = '(?:\p{Sc}|(?<!\p{L})(?:USD|EUR|GBP|JPY|CAD|AUD|CHF|(?-i:TRY)|INR|dollars?|euros?|pounds?)(?!\p{L}))';
		$patterns = array(
			"~[+−-]?$currency\\h*+$number|$number(?:\\h*+$currency)?|\\p{Sc}~iu",
			'~(?:\b[a-z][a-z0-9+.-]{0,30}://|\bwww\.|\b(?:mailto|tel|data|javascript):|//|(?<![\w.+-])[\w.+-]++@)\S+~iu',
		);
		foreach ( $patterns as $pattern ) {
			if ( false === preg_match_all( $pattern, $before, $original ) || false === preg_match_all( $pattern, $after, $proposed ) || $original[0] !== $proposed[0] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Return editorial prompts, not proof that a URL or date is wrong.
	 *
	 * @param string $content Original post content.
	 */
	public static function inspect( string $content ): array {
		$review = new self( $content );
		if ( ! $review->read() ) {
			return array( __( 'Review block delimiters, HTML structure and content size in the editor. This document could not be checked safely.', 'itc-abilities-mcp' ) );
		}
		$issues = array();
		$year   = (int) wp_date( 'Y' );
		foreach ( $review->items as $item ) {
			if ( preg_match( '/(?<![\p{Sc}\d])\b(?:19|20)\d{2}\b/u', $item['text'], $match ) && (int) $match[0] < $year ) {
				/* translators: 1: block path, 2: year mentioned in the text. */
				$issues[] = sprintf( __( 'Block %1$s mentions %2$s. Check whether this date is still current.', 'itc-abilities-mcp' ), $item['path'], $match[0] );
			}
			if ( count( $issues ) >= self::MAX_ISSUES ) {
				return $issues;
			}
		}

		$html     = new WP_HTML_Tag_Processor( $content );
		$headings = array();
		$previous = 1;
		$heading  = null;
		$link     = null;
		$links    = 0;
		$images   = 0;
		$checked  = array();
		while ( $html->next_token() ) {
			if ( count( $issues ) >= self::MAX_ISSUES ) {
				break;
			}
			if ( '#text' === $html->get_token_type() ) {
				if ( null !== $heading ) {
					$heading .= $html->get_modifiable_text();
				}
				if ( null !== $link ) {
					$link .= $html->get_modifiable_text();
				}
				continue;
			}
			$tag = $html->get_tag();
			if ( 'IMG' === $tag ) {
				++$images;
				$alt = trim( (string) $html->get_attribute( 'alt' ) );
				if ( '' === $alt && 'true' !== $html->get_attribute( 'aria-hidden' ) && 'presentation' !== $html->get_attribute( 'role' ) ) {
					/* translators: %d: image number in source order. */
					$issues[] = sprintf( __( 'Image %d has no alt text. Describe it unless it is decorative.', 'itc-abilities-mcp' ), $images );
				}
				if ( null !== $link ) {
					$link .= $alt;
				}
			} elseif ( 'A' === $tag ) {
				if ( $html->is_tag_closer() ) {
					if ( null !== $link && in_array( strtolower( trim( $link ) ), array( '', 'here', 'click here', 'read more', 'learn more' ), true ) ) {
						/* translators: %d: link number in source order. */
						$issues[] = sprintf( __( 'Link %d needs descriptive link text or an accessible label.', 'itc-abilities-mcp' ), $links );
					}
					$link = null;
					continue;
				}
				if ( null === $html->get_attribute( 'href' ) && null !== $html->get_attribute( 'name' ) ) {
					continue;
				}
				++$links;
				$link  = (string) $html->get_attribute( 'aria-label' );
				$issue = self::check_link( $html->get_attribute( 'href' ), $checked );
				if ( $issue ) {
					/* translators: 1: link number in source order, 2: suggested check. */
					$issues[] = sprintf( __( 'Link %1$d: %2$s', 'itc-abilities-mcp' ), $links, $issue );
				}
			} elseif ( $tag && preg_match( '/^H([1-6])$/D', $tag, $match ) ) {
				if ( ! $html->is_tag_closer() ) {
					$heading = '';
					continue;
				}
				$label = strtolower( trim( (string) preg_replace( '/\s+/u', ' ', (string) $heading ) ) );
				$level = (int) $match[1];
				if ( '' === $label ) {
					$issues[] = __( 'Fill in or remove the empty heading.', 'itc-abilities-mcp' );
				} elseif ( isset( $headings[ $label ] ) ) {
					/* translators: %s: repeated heading. */
					$issues[] = sprintf( __( 'Review the repeated heading “%s”.', 'itc-abilities-mcp' ), wp_html_excerpt( $label, 80, '…' ) );
				}
				if ( $level > $previous + 1 ) {
					/* translators: 1: previous heading level, 2: current heading level. */
					$issues[] = sprintf( __( 'Review the skipped heading level from H%1$d to H%2$d.', 'itc-abilities-mcp' ), $previous, $level );
				}
				$headings[ $label ] = true;
				$previous           = $level;
				$heading            = null;
			}
		}
		return array_slice( $issues, 0, self::MAX_ISSUES );
	}

	/**
	 * Inspect syntax and resolve same-site post links against local data only.
	 * Archives and custom routes may work even when no post is found.
	 *
	 * @param mixed $href    Attribute value from the HTML API.
	 * @param array $checked Local URL results already computed for this post.
	 */
	private static function check_link( mixed $href, array &$checked ): string {
		$malformed = __( 'Fix the missing or malformed destination.', 'itc-abilities-mcp' );
		if ( ! is_string( $href ) || '' === $href || '#' === $href || strlen( $href ) > 2048 || preg_match( '~[\s\x00-\x1f<>\\\\]|%(?![\da-f]{2})~iu', $href ) ) {
			return $malformed;
		}
		if ( preg_match( '/^(?:mailto|tel):.+/i', $href ) || str_starts_with( $href, '#' ) ) {
			return '';
		}
		$url  = wp_parse_url( $href );
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! $url || isset( $url['user'] ) || isset( $url['pass'] ) ||
			( isset( $url['scheme'] ) && ( ! in_array( strtolower( $url['scheme'] ), array( 'http', 'https' ), true ) || empty( $url['host'] ) ) ) ) {
			return $malformed;
		}
		if ( isset( $url['host'] ) && ( 0 !== strcasecmp( $url['host'], $home['host'] ) || ( $url['port'] ?? null ) !== ( $home['port'] ?? null ) ) ) {
			return '';
		}
		$path  = $url['path'] ?? '/';
		$base  = $home['path'] ?? '/';
		$query = $url['query'] ?? '';
		$by_id = preg_match( '/(?:^|&)(?:p|page_id|attachment_id)=(\d+)(?:&|$)/', $query, $id );
		if ( ! $by_id && ( ! str_starts_with( $path, $base ) || $path === $base || preg_match( '~\.[a-z0-9]{2,6}$~i', $path ) ) ) {
			return '';
		}
		if ( isset( $checked[ $href ] ) ) {
			return $checked[ $href ];
		}
		if ( count( $checked ) >= self::MAX_CHECKS ) {
			return '';
		}
		if ( $by_id ) {
			$post_id = (int) $id[1];
		} elseif ( get_option( 'rewrite_rules' ) ) {
			$post_id = url_to_postid( home_url( substr( $path, strlen( $base ) ) ) );
		} else {
			$page    = get_page_by_path( trim( substr( $path, strlen( $base ) ), '/' ), OBJECT, array( 'page', 'post' ) );
			$post_id = $page->ID ?? 0;
		}
		$checked[ $href ] = $post_id && is_post_publicly_viewable( $post_id ) ? '' : __( 'Check this internal link. No public WordPress post or page was found for it.', 'itc-abilities-mcp' );
		return $checked[ $href ];
	}
}
