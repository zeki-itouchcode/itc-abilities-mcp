<?php
/** Run with wp eval-file tests/block-review.php on disposable WordPress. No writes. */

use ItouchCode\AbilitiesMcp\BlockReview;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Run this test through WP-CLI.' );
}
if ( ! class_exists( BlockReview::class ) ) {
	require_once __DIR__ . '/../includes/class-block-review.php';
}
$check = static function ( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$paragraph = static fn ( string $text ) => "<!-- wp:paragraph -->\r\n<p>$text</p>\r\n<!-- /wp:paragraph -->";
$body = '<a href="/news?topic=old&amp;lang=nl">Read our news</a> for €19,99. <strong>It’s sunny</strong> &nbsp;today.';
$first = $paragraph( $body );
$heading = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Details</h3><!-- /wp:heading -->';
$list = '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Outer<!-- wp:list --><ul><!-- wp:list-item --><li>Inner</li><!-- /wp:list-item --></ul><!-- /wp:list --></li><!-- /wp:list-item --></ul><!-- /wp:list -->';
$prefix = $first . "\n\n<!-- wp:spacer { \"height\" : \"40px\" } /-->\n\n<!-- wp:group --><div class=\"wp-block-group\">\n" . $heading . "\n";
$suffix = "\n" . $list . "\n</div><!-- /wp:group -->";
$content = $prefix . $first . $suffix;

$outline = BlockReview::outline( $content );
$check( array_column( $outline, 'path' ) === array( '0', '1', '2', '2.0', '2.1', '2.2', '2.2.0', '2.2.0.0', '2.2.0.0.0' ), 'Bad nested paths.' );
$check( $outline[0]['editable'] && ! $outline[1]['editable'] && ! $outline[2]['editable'] && 'core/heading' === $outline[3]['type'], 'Unexpected editability or type.' );
$check( 'Outer' === $outline[6]['text'] && 'Inner' === $outline[8]['text'], 'Nested list text leaked into its parent.' );
$check( BlockReview::replace( $content, '2.1', 'sunny', 'bright & clear' ) === $prefix . str_replace( 'sunny', 'bright &amp; clear', $first ) . $suffix, 'Did not preserve surrounding bytes, identical siblings, links, or prices.' );
$check( BlockReview::replace( $content, '2.0', 'Details', 'More details' ) === str_replace( 'Details', 'More details', $content ), 'Heading failed.' );
$check( BlockReview::replace( $content, '2.2.0', 'Outer', 'First' ) === str_replace( 'Outer', 'First', $content ), 'Parent list item failed.' );
$check( BlockReview::replace( $content, '2.2.0.0.0', 'Inner', 'Second' ) === str_replace( 'Inner', 'Second', $content ), 'Nested list item failed.' );

$entities = $paragraph( "Caf&#233;\r\n&quot;Tea &amp; <strong>coffee</strong>&quot;" );
$check( BlockReview::replace( $entities, '0', 'Tea &', 'Tea or' ) === str_replace( 'Tea &amp;', 'Tea or', $entities ), 'Entity or CRLF bytes changed.' );
$check( BlockReview::replace( 'Classic words', '0', 'words', 'text' ) === 'Classic text', 'Classic text failed.' );
$check( BlockReview::replace( 'One &amp; two', '0', 'One & two', 'Both' ) === 'Both', 'Classic entities failed.' );

// A reserved container prevents editing its descendants without locking a sibling.
$group = '<!-- wp:group --><div class="wp-block-group">' . $paragraph( 'Book a call' ) . '</div><!-- /wp:group -->';
foreach ( array(
	str_replace( '<!-- wp:group -->', '<!-- wp:group {"className":"hero itc-protect light"} -->', $group ),
	str_replace( 'wp-block-group', 'itc-protect wp-block-group', $group ),
	str_replace( 'wp-block-group', 'wp-element-button', $group ),
	str_replace( '<div ', '<div role="button" ', $group ),
) as $locked ) {
	$source = $locked . $paragraph( 'Open' );
	$items = BlockReview::outline( $source );
	$check( 3 === count( $items ) && ! $items[1]['editable'] && $items[2]['editable'], 'Only the marked subtree should be locked.' );
	$check( is_wp_error( BlockReview::replace( $source, '0.0', 'Book', 'Cancel' ) ), 'Cannot edit nested CTA.' );
	$check( str_ends_with( BlockReview::replace( $source, '1', 'Open', 'Next' ), $paragraph( 'Next' ) ), 'Sibling should remain editable.' );
}
$check( BlockReview::outline( $group )[1]['editable'] && ! BlockReview::outline( $group, array( 'core/group' ) )[1]['editable'], 'Reserved block types must cover nested text.' );
$check( is_wp_error( BlockReview::replace( $group, '0.0', 'Book', 'Cancel', array( 'core/group' ) ) ), 'Direct replacement must use the same block policy.' );

$denied = array(
	array( $content, '0', 'news', 'guides' ),
	array( $content, '0', 'old', 'new' ),
	array( $content, '0', '19', '29' ),
	array( $content, '0', '19', '-19' ),
	array( $content, '0', '€', '$' ),
	array( $content, '0', 'sunny', '<em>nice</em>' ),
	array( $content, '0', 'sunny', '[gallery]' ),
	array( $content, '0', 'sunny', 'https://example.test/other' ),
	array( $content, '0', 'sunny', "nice\0day" ),
	array( $content, '0', 'sunny', 'sunny' ),
	array( $content, '0', 'sunny', str_repeat( 'x', 2001 ) ),
	array( $content, '2.01', 'sunny', 'nice' ),
	array( $content, '4', 'sunny', 'nice' ),
	array( $content, '2', 'sunny', 'nice' ),
	array( $paragraph( 'aaa' ), '0', 'aa', 'b' ),
	array( $paragraph( 'Read <em>more</em>' ), '0', 'Read more', 'See' ),
	array( $paragraph( 'Read [gallery id="9"]' ), '0', 'gallery', 'embed' ),
	array( $paragraph( '<script>danger</script>' ), '0', 'danger', 'hello' ),
	array( $paragraph( '<code>code</code> text' ), '0', 'code', 'new' ),
	array( $paragraph( '<b>broken' ), '0', 'broken', 'valid' ),
	array( '<!-- wp:paragraph --><p>text</p><!-- /wp:heading -->', '0', 'text', 'safe' ),
	array( '<!-- wp:paragraph --><p>text</p>', '0', 'text', 'safe' ),
	array( '<!-- wp:paragraph {bad} --><p>text</p><!-- /wp:paragraph -->', '0', 'text', 'safe' ),
	array( '<!-- wp:html --><p>text</p><!-- /wp:html -->', '0', 'text', 'safe' ),
	array( '<!-- wp:group --><a href="/">' . $first . '</a><!-- /wp:group -->', '0.0', 'sunny', 'nice' ),
	array( '<p>text</p>', '0', 'text', 'safe' ),
	array( 'Visit https://example.test/current', '0', 'current', 'other' ),
	array( 'title ' . str_repeat( 'x', 262144 ), '0', 'title', 'other' ),
);
foreach ( $denied as $i => $request ) {
	$check( is_wp_error( BlockReview::replace( ...$request ) ), "Unsafe edit $i accepted." );
}

$no_http = static function () {
	throw new RuntimeException( 'A quality check attempted a network request.' );
};
add_filter( 'pre_http_request', $no_http );
try {
	$review = '<h2>A heading</h2><h4>A <em>heading</em></h4><img src="local.jpg"><p>Updated in 1999. <a href="?p=2147483647">Click here</a><a href="https://">Link</a></p>';
	$check( count( BlockReview::inspect( $review ) ) >= 7, 'Expected date, duplicate heading, skipped level, alt, label, unresolved internal URL and malformed URL findings.' );
	$check( ! BlockReview::inspect( '<h2>News</h2><img alt="A bookstore"><a href="https://example.test/story">Local stories</a>' ), 'Unnecessary finding for valid HTML.' );
	$check( count( BlockReview::inspect( str_repeat( '<img src="a">', 100 ) ) ) === 50, 'Issue list must be bounded.' );
} finally {
	remove_filter( 'pre_http_request', $no_http );
}
echo "Passed block review, exact byte preservation and local-only inspection checks.\n";
