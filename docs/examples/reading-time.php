<?php
/**
 * Plugin Name: Reading time ability (development example)
 * Description: Demonstrate one private, read-only WordPress ability using a word count.
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * License: GPL-3.0-or-later
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_abilities_api_categories_init',
	static function (): void {
		wp_register_ability_category(
			'reading-time-example',
			array(
				'label'       => 'Reading time',
				'description' => 'Estimates for editors.',
			)
		);
	}
);

add_action(
	'wp_abilities_api_init',
	static function (): void {
		$args = array(
			'label'               => 'Estimate reading time',
			'description'         => 'Estimate whole minutes from a word count at 200 words per minute.',
			'category'            => 'reading-time-example',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'words' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 1000000,
					),
				),
				'required'             => array( 'words' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'                 => 'object',
				'properties'           => array( 'minutes' => array( 'type' => 'integer' ) ),
				'required'             => array( 'minutes' ),
				'additionalProperties' => false,
			),
			'permission_callback' => static fn (): bool => current_user_can( 'edit_posts' ),
			'execute_callback'    => static fn ( array $input ): array => array( 'minutes' => (int) ceil( $input['words'] / 200 ) ),
			'meta'                => array(
				'show_in_rest' => false,
				'mcp'          => array(
					'type'   => 'tool',
					'public' => defined( 'READING_TIME_EXAMPLE_PUBLIC' ) && true === READING_TIME_EXAMPLE_PUBLIC,
				),
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		);
		if ( method_exists( WP_Ability::class, 'get_required_capabilities' ) ) {
			$args['required_capabilities'] = array( 'edit_posts' );
		}
		wp_register_ability( 'reading-time-example/estimate', $args );
	}
);
