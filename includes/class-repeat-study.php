<?php
/**
 * Optional, time-limited, site-level first draft study.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

defined( 'ABSPATH' ) || exit;

/** No backfill from the activity log. No network request on an MCP call. */
final class RepeatStudy {
	private const KEY  = 'itcabmc_repeat_v1';
	private const HOOK = 'itcabmc_repeat_send';
	private const URL  = 'https://itouchcode.com/wp-json/itc-observe/v1/draft';

	/** Register consent controls and a sender on single-site WordPress. */
	public static function register(): void {
		if ( is_multisite() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 30 );
		add_action( 'admin_post_itcabmc_repeat', array( self::class, 'consent' ) );
		add_action( self::HOOK, array( self::class, 'send' ) );
	}

	/** Add the optional study below the plugin overview. */
	public static function menu(): void {
		add_submenu_page( Admin::OVERVIEW, __( 'Product research', 'itc-abilities-mcp' ), __( 'Product research', 'itc-abilities-mcp' ), 'manage_options', 'itcabmc-research', array( self::class, 'page' ) );
	}

	/** Show what is shared before asking for a decision. */
	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$enabled = is_array( get_option( self::KEY ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Optional draft study', 'itc-abilities-mcp' ); ?></h1>
			<p><?php esc_html_e( 'Help us find out whether sites can connect and create another draft in their first week. All features work with sharing off.', 'itc-abilities-mcp' ); ?></p>
			<p><?php esc_html_e( 'For up to 15 days, this site can send iTouchCode a temporary random study code, start and first draft dates, connection, discovery error and draft error flags, whether the first draft took at most 15 minutes from joining, and whether another draft was saved 24 hours to 7 days later. This includes activity across accounts on this site.', 'itc-abilities-mcp' ); ?></p>
			<p><?php esc_html_e( 'No URL, content, account, client or post IDs are included. The receiving server sees the sending IP. The study keeps a digest of the code with the flags for up to 35 days. Turning sharing off cancels future reports and removes local study data.', 'itc-abilities-mcp' ); ?></p>
			<p><a href="https://itouchcode.com/privacy/"><?php esc_html_e( 'Privacy policy', 'itc-abilities-mcp' ); ?></a></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'itcabmc_repeat' ); ?>
				<input type="hidden" name="action" value="itcabmc_repeat">
				<label><input name="share" type="checkbox" value="1" <?php checked( $enabled ); ?>>
				<?php esc_html_e( 'I am authorized to share these usage statistics for this site and choose to participate.', 'itc-abilities-mcp' ); ?></label>
				<?php submit_button( __( 'Save preference', 'itc-abilities-mcp' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Handle a preference change from a site administrator. */
	public static function consent(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== Request::method() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ) );
		}
		check_admin_referer( 'itcabmc_repeat' );
		self::configure( isset( $_POST['share'] ) && '1' === $_POST['share'] );
		wp_safe_redirect( admin_url( 'admin.php?page=itcabmc-research' ) );
		exit;
	}

	/**
	 * Start or cancel one bounded study.
	 *
	 * @param bool $enabled Whether participation was requested.
	 */
	private static function configure( bool $enabled ): void {
		if ( ! $enabled ) {
			$old = get_option( self::KEY );
			delete_option( self::KEY );
			wp_clear_scheduled_hook( self::HOOK );
			if ( is_array( $old ) ) {
				foreach ( array( 'connected', 'discoveryerror', 'failed', 'first', 'repeat', 'sent' ) as $flag ) {
					delete_option( self::KEY . '_' . $old['key'] . '_' . $flag );
				}
			}
			return;
		}
		if ( ! get_option( self::KEY ) ) {
			add_option(
				self::KEY,
				array(
					'key'   => bin2hex( random_bytes( 16 ) ),
					'start' => time(),
					'host'  => wp_hash( home_url() ),
				),
				'',
				false
			);
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/** Cancel future reports and clear local study flags. */
	public static function stop(): void {
		self::configure( false );
	}

	/**
	 * Record a flag on the authenticated connection or completed write path.
	 *
	 * @param string $event Observed discovery or draft outcome.
	 */
	public static function note( string $event ): void {
		$run = get_option( self::KEY );
		if ( is_multisite() || ! is_array( $run ) || wp_hash( home_url() ) !== $run['host'] ) {
			return;
		}
		$now = time();
		$key = self::KEY . '_' . $run['key'] . '_';
		if ( $now < $run['start'] || $now > $run['start'] + 14 * DAY_IN_SECONDS ) {
			return;
		}
		if ( $now < $run['start'] + WEEK_IN_SECONDS ) {
			if ( 'discoveryerror' === $event ) {
				add_option( $key . 'discoveryerror', 1, '', false );
				return;
			}
			add_option( $key . 'connected', 1, '', false );
			if ( 'failed' === $event ) {
				add_option( $key . 'failed', 1, '', false );
			}
		}
		if ( 'draft' !== $event ) {
			return;
		}
		$first = (int) get_option( $key . 'first' );
		if ( ! $first && $now < $run['start'] + WEEK_IN_SECONDS ) {
			add_option( $key . 'first', $now, '', false );
		} elseif ( $first && $now >= $first + DAY_IN_SECONDS && $now <= $first + WEEK_IN_SECONDS ) {
			add_option( $key . 'repeat', 1, '', false );
		}
	}

	/** Send only changed snapshots. A late cron run cannot turn missing evidence into a negative. */
	public static function send(): void {
		$run = get_option( self::KEY );
		$now = time();
		if ( is_multisite() || ! is_array( $run ) || wp_hash( home_url() ) !== $run['host'] || $now > $run['start'] + 15 * DAY_IN_SECONDS ) {
			self::stop();
			return;
		}
		if ( $now < $run['start'] || 'production' !== wp_get_environment_type() || NetworkSettings::paused() ) {
			return;
		}
		$key   = self::KEY . '_' . $run['key'] . '_';
		$first = (int) get_option( $key . 'first' );
		$done  = $now > ( $first ? $first : $run['start'] ) + WEEK_IN_SECONDS;
		$data  = array(
			'id'             => $run['key'],
			'start'          => gmdate( 'Y-m-d', $run['start'] ),
			'connected'      => (bool) get_option( $key . 'connected' ),
			'discoveryerror' => (bool) get_option( $key . 'discoveryerror' ),
			'failed'         => (bool) get_option( $key . 'failed' ),
			'first'          => $first ? gmdate( 'Y-m-d', $first ) : null,
			'quick'          => $first && $first - $run['start'] <= 15 * MINUTE_IN_SECONDS,
			'repeat'         => (bool) get_option( $key . 'repeat' ),
			'complete'       => $done,
		);
		$body  = wp_json_encode( $data );
		if ( ! $body || get_option( $key . 'sent' ) === md5( $body ) || get_option( self::KEY ) !== $run ) {
			return;
		}
		$response = wp_safe_remote_post(
			self::URL,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'user-agent'          => 'ITC-Opt-In/1',
				'headers'             => array( 'Content-Type' => 'application/json' ),
				'body'                => $body,
				'limit_response_size' => 128,
			)
		);
		if ( 204 === wp_remote_retrieve_response_code( $response ) && get_option( self::KEY ) === $run ) {
			if ( $done ) {
				self::stop();
			} else {
				update_option( $key . 'sent', md5( $body ), false );
			}
		}
	}
}
