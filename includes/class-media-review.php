<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_Term;

final class MediaReview {
	public const ABILITY = 'itc-media-workspace/find-images-missing-alt';
	private const TAXONOMY = 'itc_mw_collection';
	private const WORKFLOW = 'media-alt-review';

	public static function available(): bool {
		$ability = wp_get_ability( self::ABILITY );
		return $ability && ConnectionPolicy::eligible( $ability )
			&& true === ( $ability->get_meta()['annotations']['readonly'] ?? false );
	}

	public static function collections(): array {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) || ! self::available() ) {
			return [];
		}
		$terms = get_terms( [ 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ] );
		return is_array( $terms ) ? $terms : [];
	}

	public static function term( int $id ): ?WP_Term {
		$term = $id > 0 ? get_term( $id, self::TAXONOMY ) : null;
		return $term instanceof WP_Term ? $term : null;
	}

	public static function grant( int $id ): array {
		return [ 'workflow' => self::WORKFLOW, 'collection_id' => $id ];
	}

	public static function collection_id( mixed $grant ): ?int {
		if ( ! is_array( $grant ) || self::WORKFLOW !== ( $grant['workflow'] ?? null ) ) {
			return null;
		}

		$id = $grant['collection_id'] ?? 0;
		return is_int( $id ) && $id > 0 ? $id : 0;
	}

	public static function scope_arguments( array $args, int $id ): array|WP_Error {
		$input = $args['parameters'] ?? [];
		if ( ! self::term( $id ) || ! is_array( $input )
			|| ( array_key_exists( 'collection_id', $input ) && $id !== $input['collection_id'] ) ) {
			return new WP_Error( 'itc_mcp_collection_scope', __( 'This connection can only review the approved media collection.', 'itc-abilities-mcp' ) );
		}
		$input['collection_id'] = $id;
		$args['parameters'] = $input;
		return $args;
	}

	public static function filter_results( array $result, int $id ): array {
		$descendants = self::term( $id ) ? get_term_children( $id, self::TAXONOMY ) : new WP_Error();
		$terms       = is_array( $descendants ) ? array_merge( [ $id ], array_map( 'intval', $descendants ) ) : [];
		$items       = $result['items'] ?? [];
		$visible     = array_values( array_filter( is_array( $items ) ? $items : [], static function ( mixed $item ) use ( $terms ): bool {
			return $terms && is_array( $item ) && isset( $item['id'] ) && has_term( $terms, self::TAXONOMY, (int) $item['id'] );
		} ) );
		// The provider index can lag behind a collection edit. Never return stale results or their cursor.
		if ( ! $terms || $visible !== $items ) {
			$result['next_cursor'] = '';
		}
		$result['items'] = $visible;
		return $result;
	}
}
