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
	public const PAGE     = 'itcabmc-research';
	private const INVITED = 'itcabmc_study_invited';
	private const KEY     = 'itcabmc_repeat_v1';
	private const HOOK    = 'itcabmc_repeat_send';
	private const URL     = 'https://itouchcode.com/wp-json/itc-observe/v1/draft';

	/** Register consent controls and a sender on single-site WordPress. */
	public static function register(): void {
		if ( is_multisite() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'menu' ), 30 );
		add_action( 'admin_init', array( self::class, 'privacy' ) );
		add_action( 'admin_post_itcabmc_repeat', array( self::class, 'consent' ) );
		add_action( self::HOOK, array( self::class, 'send' ) );
	}

	/** Add the optional study below the plugin overview. */
	public static function menu(): void {
		add_submenu_page( Admin::OVERVIEW, __( 'Product research', 'itc-abilities-mcp' ), __( 'Product research', 'itc-abilities-mcp' ), 'manage_options', self::PAGE, array( self::class, 'page' ) );
	}

	/** Suggest text for the site's privacy guide. WordPress leaves publication to its administrator. */
	public static function privacy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Include this text only if your site joins the optional draft study. Review the setting under ITC MCP → Product research.', 'itc-abilities-mcp' ) . '</p>';
		$content .= '<p>' . esc_html__( 'If our site joins the optional ITC Abilities MCP draft study, we send iTouchCode milestones across all accounts using this connector for up to 15 days to help improve assistant setup. Reports contain a random study code, UTC dates for joining and the first draft, and yes or no answers about connecting, discovery and draft errors, a first draft within 15 minutes, a repeat draft and follow-up completion.', 'itc-abilities-mcp' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Reports exclude site URLs, account and client details, post IDs, prompts and content. The receiving server sees our server’s IP address. iTouchCode keeps a digest of the code with the study results for up to 35 days. A site administrator can stop future reports and clear local study data at any time.', 'itc-abilities-mcp' ) . ' <a href="https://itouchcode.com/privacy/">' . esc_html__( 'iTouchCode privacy policy', 'itc-abilities-mcp' ) . '</a></p>';
		wp_add_privacy_policy_content( 'ITC Abilities MCP', $content );
	}

	/** Show one invitation per site during connection setup. The only local marker is a boolean. */
	public static function invitation(): void {
		if ( is_multisite() || ! current_user_can( 'manage_options' ) || Admin::OVERVIEW !== Admin::current_page() || ! get_option( ConnectionPolicy::ENABLED ) ) {
			return;
		}
		// Remember first display even if the administrator simply continues setup.
		if ( get_option( self::KEY ) || ! add_option( self::INVITED, 1, '', false ) ) {
			return;
		}
		?>
		<section class="itcabmc-card">
			<h2><?php esc_html_e( 'Optional draft study', 'itc-abilities-mcp' ); ?></h2>
			<p><?php esc_html_e( 'You can help iTouchCode improve setup by sharing whether this site connects an assistant and creates a second draft. The study lasts up to 15 days. Sharing is off and all features work either way.', 'itc-abilities-mcp' ); ?></p>
			<div class="itcabmc-actions">
				<a class="button" href="<?php echo esc_url( Admin::url( self::PAGE ) ); ?>"><?php esc_html_e( 'Review a sample report', 'itc-abilities-mcp' ); ?></a>
				<a class="button" href="<?php echo esc_url( Admin::url( Admin::OVERVIEW ) ); ?>"><?php esc_html_e( 'Dismiss permanently', 'itc-abilities-mcp' ); ?></a>
			</div>
		</section>
		<?php
	}

	/** Show what is shared before asking for a decision. */
	public static function page(): void {
		if ( is_multisite() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$run     = get_option( self::KEY );
		$now     = time();
		$enabled = is_array( $run );
		$active  = $enabled && wp_hash( home_url() ) === $run['host'] && $now >= $run['start'] && $now <= self::deadline( $run );
		?>
		<div class="wrap itcabmc-admin">
			<h1><?php esc_html_e( 'Optional draft study', 'itc-abilities-mcp' ); ?></h1>
			<p><?php esc_html_e( 'The study helps iTouchCode see where sites get stuck between connecting an assistant and creating a second draft. All features work with sharing off.', 'itc-abilities-mcp' ); ?></p>
			<section class="itcabmc-card">
				<?php if ( $enabled ) : ?>
					<?php self::status( $run, $now, $active ); ?>
				<?php else : ?>
					<h2><?php esc_html_e( 'Sharing is off', 'itc-abilities-mcp' ); ?></h2>
					<?php if ( 'production' !== wp_get_environment_type() ) : ?>
						<p><?php esc_html_e( 'This environment is not marked as production. If you join, milestones are recorded locally and sending stays paused outside production.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<p><?php esc_html_e( 'This choice covers ITC Abilities MCP on this site only, across all accounts. Other products and sites need separate permission. Earlier activity is excluded.', 'itc-abilities-mcp' ); ?></p>
				<ul class="ul-disc">
					<li><?php esc_html_e( 'During the first seven days, the study checks for a successful connection, authenticated discovery errors, draft creation failures and the first new post or page draft.', 'itc-abilities-mcp' ); ?></li>
					<li><?php esc_html_e( 'It records whether that draft came within 15 minutes of joining and whether another draft followed 24 hours to seven days later.', 'itc-abilities-mcp' ); ?></li>
					<li><?php esc_html_e( 'For up to 15 days, WordPress schedules hourly checks and sends only changed reports. They include a temporary random code, UTC dates for joining and the first draft, and yes or no answers including whether follow-up is complete.', 'itc-abilities-mcp' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Reports exclude the site URL, account and client details, post IDs, prompts and content. The receiving server sees the sending IP address. iTouchCode keeps a digest of the code with the results for up to 35 days.', 'itc-abilities-mcp' ); ?></p>
				<p><a href="https://itouchcode.com/privacy/" rel="noreferrer"><?php esc_html_e( 'iTouchCode privacy policy', 'itc-abilities-mcp' ); ?></a></p>
				<?php if ( $active || ! $enabled ) : ?>
					<?php self::preview( $active ? $run : null, $now ); ?>
				<?php endif; ?>
				<?php if ( ! $enabled ) : ?>
					<form class="itcabmc-policy-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'itcabmc_repeat' ); ?>
						<input type="hidden" name="action" value="itcabmc_repeat">
						<p><?php esc_html_e( 'Return here at any time to stop future reports and clear local study data. Reports already received remain subject to the retention period.', 'itc-abilities-mcp' ); ?></p>
						<p><label><input name="share" type="checkbox" value="1" required>
							<?php esc_html_e( 'I am authorized to share these usage statistics for this site and choose to participate.', 'itc-abilities-mcp' ); ?></label></p>
						<button class="button" type="submit"><?php esc_html_e( 'Join the study', 'itc-abilities-mcp' ); ?></button>
					</form>
				<?php endif; ?>
			</section>
			<section class="itcabmc-card">
				<h2><?php esc_html_e( 'Study history', 'itc-abilities-mcp' ); ?></h2>
				<p><?php esc_html_e( 'Version 1.4.0 introduced this optional study. No product changes based on study findings are documented yet.', 'itc-abilities-mcp' ); ?></p>
				<a href="https://wordpress.org/plugins/itc-abilities-mcp/#developers" rel="noreferrer"><?php esc_html_e( 'View the public changelog', 'itc-abilities-mcp' ); ?></a>
			</section>
		</div>
		<?php
	}

	/**
	 * Show the reporting limit and a single-step withdrawal, even before the next cron cleanup.
	 *
	 * @param array $run    Local participation record.
	 * @param int   $now    Current timestamp.
	 * @param bool  $active Whether the record is current for this site.
	 */
	private static function status( array $run, int $now, bool $active ): void {
		?>
		<h2><?php echo $active ? esc_html__( 'Sharing is on', 'itc-abilities-mcp' ) : esc_html__( 'Reporting is inactive', 'itc-abilities-mcp' ); ?></h2>
		<?php if ( $active ) : ?>
			<?php
			$days = max( 1, (int) ceil( ( self::deadline( $run ) - $now ) / DAY_IN_SECONDS ) );
			?>
			<p>
				<?php
				printf(
					/* translators: 1: remaining days, 2: local date and time with time zone. */
					esc_html( _n( 'Up to %1$s day left. Reporting ends by %2$s, or earlier when iTouchCode receives the final report.', 'Up to %1$s days left. Reporting ends by %2$s, or earlier when iTouchCode receives the final report.', $days, 'itc-abilities-mcp' ) ),
					esc_html( number_format_i18n( $days ) ),
					esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T', self::deadline( $run ) ) )
				);
				?>
			</p>
			<?php if ( 'production' !== wp_get_environment_type() || NetworkSettings::paused() ) : ?>
				<p><?php esc_html_e( 'Sending is paused in this environment.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'itcabmc_repeat' ); ?>
			<input type="hidden" name="action" value="itcabmc_repeat">
			<input type="hidden" name="share" value="0">
			<button class="button" type="submit"><?php echo $active ? esc_html__( 'Stop sharing', 'itc-abilities-mcp' ) : esc_html__( 'Clear local study data', 'itc-abilities-mcp' ); ?></button>
			<p class="description"><?php esc_html_e( 'This cancels future reports and clears local study data. Only the local preference to hide the invitation remains. Reports already received remain subject to the retention period.', 'itc-abilities-mcp' ); ?></p>
		</form>
		<hr>
		<?php
	}

	/**
	 * Render the current request body or a fixed example. Opening the preview never sends it.
	 *
	 * @param array|null $run Local participation record, if any.
	 * @param int        $now Current timestamp.
	 */
	private static function preview( ?array $run, int $now ): void {
		$data = $run ? self::snapshot( $run, $now ) : array(
			'id'             => '00000000000000000000000000000000',
			'start'          => '2025-01-01',
			'connected'      => true,
			'discoveryerror' => false,
			'failed'         => false,
			'first'          => '2025-01-01',
			'quick'          => true,
			'repeat'         => false,
			'complete'       => false,
		);
		?>
		<details class="itcabmc-connection itcabmc-guide" <?php echo $run ? '' : 'open'; ?>>
			<summary><?php echo $run ? esc_html__( 'Preview the current report', 'itc-abilities-mcp' ) : esc_html__( 'Preview a synthetic sample report', 'itc-abilities-mcp' ); ?></summary>
			<div class="itcabmc-guide-body">
				<p>
					<?php
					echo $run
						? esc_html__( 'This is the exact report body as of page load. Previewing it sends nothing. Only changes are reported.', 'itc-abilities-mcp' )
						: esc_html__( 'These values are fictional. The zeros stand in for a random code created only when you join. Previewing this sample sends nothing.', 'itc-abilities-mcp' );
					?>
				</p>
				<pre dir="ltr"><code><?php echo esc_html( wp_json_encode( $data ) ); ?></code></pre>
				<p><?php esc_html_e( 'Report destination', 'itc-abilities-mcp' ); ?> <code dir="ltr"><?php echo esc_html( self::URL ); ?></code></p>
			</div>
		</details>
		<?php
	}

	/** Handle a preference change from a site administrator. */
	public static function consent(): void {
		if ( is_multisite() || ! current_user_can( 'manage_options' ) || 'POST' !== Request::method() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ) );
		}
		check_admin_referer( 'itcabmc_repeat' );
		add_option( self::INVITED, 1, '', false );
		self::configure( isset( $_POST['share'] ) && '1' === $_POST['share'] );
		wp_safe_redirect( Admin::url( self::PAGE ) );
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
				// Also suppress the invitation for studies started before invitations existed.
				add_option( self::INVITED, 1, '', false );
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

	/**
	 * Bound the reporting window, including retries.
	 *
	 * @param array $run Local participation record.
	 */
	private static function deadline( array $run ): int {
		return $run['start'] + 15 * DAY_IN_SECONDS;
	}

	/**
	 * Build the same allowlisted report for the sender and administrator preview.
	 *
	 * @param array $run Local participation record.
	 * @param int   $now Current timestamp.
	 */
	private static function snapshot( array $run, int $now ): array {
		$key   = self::KEY . '_' . $run['key'] . '_';
		$first = (int) get_option( $key . 'first' );
		return array(
			'id'             => $run['key'],
			'start'          => gmdate( 'Y-m-d', $run['start'] ),
			'connected'      => (bool) get_option( $key . 'connected' ),
			'discoveryerror' => (bool) get_option( $key . 'discoveryerror' ),
			'failed'         => (bool) get_option( $key . 'failed' ),
			'first'          => $first ? gmdate( 'Y-m-d', $first ) : null,
			'quick'          => $first && $first - $run['start'] <= 15 * MINUTE_IN_SECONDS,
			'repeat'         => (bool) get_option( $key . 'repeat' ),
			'complete'       => $now > ( $first ? $first : $run['start'] ) + WEEK_IN_SECONDS,
		);
	}

	/** Send only changed snapshots. A late cron run cannot turn missing evidence into a negative. */
	public static function send(): void {
		$run = get_option( self::KEY );
		$now = time();
		if ( is_multisite() || ! is_array( $run ) || wp_hash( home_url() ) !== $run['host'] || $now > self::deadline( $run ) ) {
			self::stop();
			return;
		}
		if ( $now < $run['start'] || 'production' !== wp_get_environment_type() || NetworkSettings::paused() ) {
			return;
		}
		$key  = self::KEY . '_' . $run['key'] . '_';
		$data = self::snapshot( $run, $now );
		$body = wp_json_encode( $data );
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
			if ( $data['complete'] ) {
				self::stop();
			} else {
				update_option( $key . 'sent', md5( $body ), false );
			}
		}
	}
}
