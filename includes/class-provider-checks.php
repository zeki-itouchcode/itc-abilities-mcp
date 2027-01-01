<?php
/**
 * Narrow assignment diagnostics for installed editorial providers.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use ItouchCode\Forms\FormTemplates;
use WP_Post;

/** Expose only bounded facts about an assigned page. No entries, order or field values. */
final class ProviderChecks {
	/** Public template catalogue only. Never promote a private Forms ability to a remote tool. */
	private static function starters(): ?array {
		$base = WP_PLUGIN_DIR . '/itc-forms/';
		$file = $base . 'includes/forms/class-form-templates.php';
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered by ITC Forms.
		if ( ! current_user_can( 'itc_forms_edit_forms' ) || ! class_exists( FormTemplates::class ) ||
			! is_readable( $file ) || ! is_readable( $base . 'itc-forms.php' ) ||
			'0.16.3' !== get_file_data( $base . 'itc-forms.php', array( 'version' => 'Version' ) )['version'] ||
			'720260342ad8c9ebabc8a636b7e3a5271734abc1e5ad8b471de18c1a7c16a6d2' !== hash_file( 'sha256', $file ) ||
			realpath( $file ) !== ( new \ReflectionClass( FormTemplates::class ) )->getFileName() ) {
			return null;
		}
		$items = array();
		foreach ( FormTemplates::template_catalog() as $template ) {
			$items[] = array(
				'key'  => sanitize_key( $template['key'] ),
				'name' => sanitize_text_field( $template['name'] ),
			);
		}
		return $items;
	}

	/**
	 * Protect checkout and cart pages even when the optional diagnostics are off.
	 *
	 * @param WP_Post $post Candidate.
	 */
	public static function protected_page( WP_Post $post ): bool {
		foreach ( array( 'cart', 'checkout' ) as $kind ) {
			if ( (int) get_option( 'woocommerce_' . $kind . '_page_id' ) === (int) $post->ID ||
				has_block( 'woocommerce/' . $kind, $post ) || has_shortcode( $post->post_content, 'woocommerce_' . $kind ) ) {
				return true;
			}
		}
		return 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true );
	}

	/**
	 * Inspect storage without evaluating page templates, dynamic blocks, or shortcodes.
	 *
	 * @param WP_Post $post Assigned post.
	 */
	public static function inspect( WP_Post $post ): array {
		$checks   = array();
		$id       = $post->ID;
		$starters = self::starters();
		if ( null !== $starters ) {
			$checks['forms'] = array(
				'starters' => $starters,
				'embedded' => has_block( 'itouchcode/forms', $post ) || has_shortcode( $post->post_content, 'itc_form' ),
			);
		}
		if ( defined( 'WC_VERSION' ) ) {
			$checks['woocommerce'] = array(
				'checkout'           => ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'checkout' ) === $id ) || has_block( 'woocommerce/checkout', $post ) || has_shortcode( $post->post_content, 'woocommerce_checkout' ),
				'cart'               => ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'cart' ) === $id ) || has_block( 'woocommerce/cart', $post ) || has_shortcode( $post->post_content, 'woocommerce_cart' ),
				'product_collection' => has_block( 'woocommerce/product-collection', $post ),
			);
		}
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$checks['elementor'] = array( 'builder_managed' => 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) );
		}
		if ( function_exists( 'acf_get_field_groups' ) ) {
			$checks['acf'] = array( 'matching_groups' => count( acf_get_field_groups( array( 'post_id' => $id ) ) ) );
		}
		foreach ( array(
			'WPSEO_VERSION'     => '_yoast_wpseo_metadesc',
			'RANK_MATH_VERSION' => 'rank_math_description',
		) as $constant => $key ) {
			if ( defined( $constant ) ) {
				$checks[ 'WPSEO_VERSION' === $constant ? 'yoast' : 'rank_math' ] = array(
					'has_custom_description' => '' !== trim( (string) get_post_meta( $id, $key, true ) ),
				);
			}
		}
		$html    = new \WP_HTML_Tag_Processor( $post->post_content );
		$missing = 0;
		$images  = 0;
		while ( $html->next_tag( 'IMG' ) ) {
			++$images;
			if ( null === $html->get_attribute( 'alt' ) ) {
				++$missing;
			}
		}
		$checks['media'] = array(
			'images'                    => $images,
			'missing_alt_attribute'     => $missing,
			'media_workspace_available' => function_exists( 'wp_has_ability' ) && wp_has_ability( 'itc-media-workspace/find-images-missing-alt' ),
		);
		return array(
			'id'     => $id,
			'checks' => $checks,
		);
	}
}
