<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

final class MediaReviewPage {
	private const PAGE = 'itc-mcp-media-review';
	private const ACTION = 'itc_mcp_media_review';

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_post_' . self::ACTION, [ self::class, 'save' ] );
	}

	public static function screen(): string {
		return 'media_page_' . self::PAGE;
	}

	public static function menu(): void {
		if ( self::ready() ) {
			add_media_page( __( 'Assistant review', 'itc-abilities-mcp' ), __( 'Assistant review', 'itc-abilities-mcp' ), 'manage_options', self::PAGE, [ self::class, 'render' ] );
		}
	}

	private static function ready(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'upload_files' )
			&& get_option( ConnectionPolicy::ENABLED ) && ! Readiness::problems()
			&& MediaReview::available();
	}

	private static function url( array $args = [] ): string {
		return add_query_arg( [ 'page' => self::PAGE ] + $args, admin_url( 'upload.php' ) );
	}

	private static function can_limit( int $user_id, string $uuid ): bool {
		return wp_is_uuid( $uuid ) && null !== ConnectionPolicy::connection( $user_id, $uuid )
			&& AbilityAccess::FOLLOW_POLICY === AbilityAccess::connection_mode( $user_id, $uuid )
			&& in_array( MediaReview::ABILITY, AbilityAccess::user_policy( $user_id ), true );
	}

	public static function render(): void {
		if ( ! self::ready() ) {
			return;
		}
		$user_id = get_current_user_id();
		$connections = array_filter(
			WP_Application_Passwords::get_user_application_passwords( $user_id ),
			static fn ( array $item ): bool => self::can_limit( $user_id, $item['uuid'] )
		);
		$collections = MediaReview::collections();
		?>
		<div class="wrap itc-mcp-admin">
			<h1><?php esc_html_e( 'Assistant review', 'itc-abilities-mcp' ); ?></h1>
			<p><?php esc_html_e( 'Limit one of your connections to finding images missing alt text in one collection and its subcollections.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( '1' === ( $_GET['approved'] ?? '' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Connection limited to the selected collection. Ask your assistant to list images missing alt text.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<section class="itc-mcp-card">
				<h2><?php esc_html_e( 'Review missing alt text', 'itc-abilities-mcp' ); ?></h2>
				<?php if ( ! $connections ) : ?>
					<p><?php esc_html_e( 'To set up a review, connect an assistant that follows your user policy. Your policy must include the ability to find images missing alt text.', 'itc-abilities-mcp' ); ?></p>
					<a class="button" href="<?php echo esc_url( admin_url( 'options-general.php?page=itc-abilities-mcp' ) ); ?>"><?php esc_html_e( 'Open connection setup', 'itc-abilities-mcp' ); ?></a>
				<?php elseif ( ! $collections ) : ?>
					<p><?php esc_html_e( 'Create a Media Workspace collection before setting up a review.', 'itc-abilities-mcp' ); ?></p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
						<?php wp_nonce_field( self::ACTION ); ?>
						<p><label for="itc-review-connection"><strong><?php esc_html_e( 'Your connection', 'itc-abilities-mcp' ); ?></strong></label><br>
							<select id="itc-review-connection" name="connection" required>
								<option value=""><?php esc_html_e( 'Choose a connection', 'itc-abilities-mcp' ); ?></option>
								<?php foreach ( $connections as $item ) : ?>
									<option value="<?php echo esc_attr( $item['uuid'] ); ?>" <?php selected( 1, count( $connections ) ); ?>><?php echo esc_html( $item['name'] . ' · ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created'] ) . ' · ' . substr( $item['uuid'], 0, 8 ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p><label for="itc-review-collection"><strong><?php esc_html_e( 'Media collection', 'itc-abilities-mcp' ); ?></strong></label><br>
							<select id="itc-review-collection" name="collection" required>
								<option value=""><?php esc_html_e( 'Choose a collection', 'itc-abilities-mcp' ); ?></option>
								<?php foreach ( $collections as $term ) : ?>
									<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<?php submit_button( __( 'Limit to this collection', 'itc-abilities-mcp' ), 'primary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	public static function save(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::ready() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::ACTION );
		$uuid = isset( $_POST['connection'] ) && is_string( $_POST['connection'] ) ? wp_unslash( $_POST['connection'] ) : '';
		$raw = $_POST['collection'] ?? '';
		$id = is_string( $raw ) && ctype_digit( $raw ) ? (int) $raw : 0;
		$user_id = get_current_user_id();
		if ( ! self::can_limit( $user_id, $uuid ) || ! MediaReview::term( $id ) ) {
			wp_die( esc_html__( 'Choose an eligible connection and an available collection.', 'itc-abilities-mcp' ), '', [ 'response' => 400, 'back_link' => true ] );
		}
		if ( ! update_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), MediaReview::grant( $id ) ) ) {
			wp_die( esc_html__( 'Collection access could not be saved.', 'itc-abilities-mcp' ), '', [ 'response' => 500, 'back_link' => true ] );
		}
		wp_safe_redirect( self::url( [ 'approved' => 1 ] ) );
		exit;
	}
}
