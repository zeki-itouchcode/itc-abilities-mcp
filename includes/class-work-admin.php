<?php
/**
 * Human decisions live exclusively in authenticated WordPress admin.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Assign content to an existing connection and inspect the resulting proposals. */
final class WorkAdmin {
	public const PAGE = 'itcabmc-work';

	/** Register site-local controls and a read-only summary for agency operators. */
	public static function register(): void {
		add_action(
			'admin_menu',
			static function () {
				add_submenu_page( Admin::OVERVIEW, __( 'Requests', 'itc-abilities-mcp' ), self::menu_title(), 'manage_options', self::PAGE, array( self::class, 'render' ), 3 );
			},
			19
		);
		add_action( 'admin_post_itcabmc_summary', array( self::class, 'download' ) );
		add_action( 'admin_post_itcabmc_work', array( self::class, 'submit' ) );
		add_action(
			'admin_enqueue_scripts',
			static function () {
				if ( self::PAGE === Admin::current_page() ) {
					wp_enqueue_script( 'itcabmc-agency', plugins_url( 'assets/js/agency.js', dirname( __DIR__ ) . '/itc-abilities-mcp.php' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/js/agency.js' ), true );
					wp_enqueue_style( 'itcabmc-work', plugins_url( 'assets/work.css', dirname( __DIR__ ) . '/itc-abilities-mcp.php' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/work.css' ) );
				}
			}
		);
		add_action( 'wp_scheduled_delete', array( AccessRequests::class, 'purge' ), 10, 0 );
		add_action( 'wp_scheduled_delete', array( WorkQueue::class, 'purge' ), 10, 0 );
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command(
				'itc-work summary',
				static function () {
					\WP_CLI::line( wp_json_encode( self::summary() ) );
				}
			);
		}
	}

	/** Aggregate only, for the local fleet dashboard. */
	public static function summary(): array {
		$summary = array(
			'site'        => home_url(),
			'observed'    => time(),
			'nextExpiry'  => 0,
			'roles'       => count( array_filter( array_keys( wp_roles()->roles ), array( AbilityAccess::class, 'defaults' ) ) ),
			'review'      => admin_url( 'admin.php?page=' . self::PAGE ),
			'active'      => 0,
			'pending'     => 0,
			'approved'    => 0,
			'restored'    => 0,
			'rejected'    => 0,
			'connections' => count( Admin::all_connections() ),
			'paused'      => NetworkSettings::paused() || ! get_option( ConnectionPolicy::ENABLED ) || ! Readiness::ready(),
		);
		foreach ( WorkQueue::records( true ) as $job ) {
			if ( ! $summary['paused'] && ! $job['revoked'] && $job['expires'] > time() && ConnectionPolicy::connection( $job['user'], $job['uuid'] ) && array_intersect( WorkTools::names(), AbilityAccess::connection_abilities( $job['user'], $job['uuid'] ) ) ) {
				++$summary['active'];
				$summary['nextExpiry'] = min( $summary['nextExpiry'] ? $summary['nextExpiry'] : PHP_INT_MAX, $job['expires'] );
			}
		}
		foreach ( WorkQueue::records() as $row ) {
			if ( $row['at'] >= time() - 30 * DAY_IN_SECONDS ) {
				$state = self::display_state( $row );
				if ( isset( $summary[ $state ] ) ) {
					++$summary[ $state ];
				}
			}
		}
		return $summary;
	}

	/** Download a site summary only on explicit administrator request. */
	public static function download(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== Request::method() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ) );
		}
		check_admin_referer( 'itcabmc_summary' );
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="itc-' . sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '.json"' );
		wp_send_json( self::summary() );
	}

	/** Display local, untrusted snapshots separately from active assignments. */
	private static function agency(): void {
		?>
		<details class="itc-sheet" data-itc-agency>
			<summary><?php esc_html_e( 'Agency overview · compare sites', 'itc-abilities-mcp' ); ?></summary>
			<p><?php esc_html_e( 'Download a summary on each site. Select the files here to compare counts in this browser. Snapshots are unverified and can go out of date. Confirm decisions on the original site.', 'itc-abilities-mcp' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itcabmc_summary">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'itcabmc_summary' ) ); ?>">
				<button class="button"><?php esc_html_e( 'Download this site’s summary', 'itc-abilities-mcp' ); ?></button>
			</form>
			<label><?php esc_html_e( 'Compare summary files locally', 'itc-abilities-mcp' ); ?>
				<input type="file" accept=".json,application/json" multiple>
			</label>
			<p role="alert" hidden><?php esc_html_e( 'Some summaries could not be read. Use up to 100 original JSON files.', 'itc-abilities-mcp' ); ?></p>
			<div class="itc-sites" aria-live="polite"></div>
			<template><article class="itc-sheet">
				<h3></h3><time></time>
				<strong hidden><?php esc_html_e( 'Paused or unavailable', 'itc-abilities-mcp' ); ?></strong>
				<mark hidden><?php esc_html_e( 'Refresh this snapshot', 'itc-abilities-mcp' ); ?></mark>
				<dl>
				<?php
				foreach ( array(
					'pending'     => __( 'Pending review', 'itc-abilities-mcp' ),
					'active'      => __( 'Active assignments', 'itc-abilities-mcp' ),
					'connections' => __( 'Connections', 'itc-abilities-mcp' ),
					'roles'       => __( 'Roles with grants', 'itc-abilities-mcp' ),
					'approved'    => __( 'Approved', 'itc-abilities-mcp' ),
					'rejected'    => __( 'Rejected', 'itc-abilities-mcp' ),
					'restored'    => __( 'Restored', 'itc-abilities-mcp' ),
				) as $key => $label ) :
					?>
					<dt><?php echo esc_html( $label ); ?></dt><dd data-count="<?php echo esc_attr( $key ); ?>"></dd>
				<?php endforeach; ?>
				</dl>
			</article></template>
		</details>
		<?php
	}

	/** Redirect after a single nonce-bound decision. */
	public static function submit(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== Request::method() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ) );
		}
		check_admin_referer( 'itcabmc_work' );
		$action = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$key    = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$result = WorkQueue::denied();
		if ( 'assign' === $action && '1' === Request::field( 'confirm' ) && isset( $_POST['connection'], $_POST['items'], $_POST['duration'], $_POST['brief'], $_POST['mode'], $_POST['confirm'] ) ) {
			$parts = explode( ':', sanitize_text_field( wp_unslash( $_POST['connection'] ) ) );
			$ids   = preg_split( '/[\s,]+/', trim( sanitize_text_field( wp_unslash( $_POST['items'] ) ) ), -1, PREG_SPLIT_NO_EMPTY );
			if ( isset( $_POST['pick'] ) && is_array( $_POST['pick'] ) ) {
				$ids = array_unique( array_merge( $ids, array_map( 'sanitize_text_field', wp_unslash( $_POST['pick'] ) ) ) );
			}
			if ( 3 === count( $parts ) && '' !== $parts[2] && ctype_digit( $parts[0] ) && wp_is_uuid( $parts[1] ) && ctype_digit( Request::field( 'duration' ) ) && ! preg_grep( '/^[1-9][0-9]{0,16}$/D', $ids, PREG_GREP_INVERT ) ) {
				$result = WorkQueue::assign(
					(int) $parts[0],
					$parts[1],
					array_map( 'intval', $ids ),
					sanitize_key( wp_unslash( $_POST['mode'] ) ),
					(int) $_POST['duration'],
					isset( $_POST['terms'] ) ? sanitize_textarea_field( wp_unslash( $_POST['terms'] ) ) : '',
					sanitize_text_field( wp_unslash( $_POST['brief'] ) ),
					'1' === Request::field( 'providers' ),
					$parts[2]
				);
			}
		} elseif ( in_array( $action, array( 'allow', 'decline', 'once' ), true ) ) {
			check_admin_referer( 'itcabmc_request_' . $key, 'request_nonce' );
			$result = AccessRequests::decide( $key, $action );
		} elseif ( 'revoke' === $action ) {
			foreach ( WorkQueue::records( true ) as $job ) {
				if ( $job['id'] === $key && WorkQueue::revoke( $job ) ) {
					$result = true;
					break;
				}
			}
		} elseif ( in_array( $action, array( 'approve', 'reject', 'undo' ), true ) ) {
			check_admin_referer( 'itcabmc_decide_' . $key, 'proposal_nonce' );
			$result = WorkQueue::decide( $key, $action );
		}
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'back_link' => true,
					'response'  => 409,
				)
			);
		}
		Activity::access_change( 'work_' . $action, is_array( $result ) ? ( $result['user'] ?? 0 ) : 0 );
		wp_safe_redirect( Admin::url( self::PAGE ) );
		exit;
	}

	/**
	 * Optional target.
	 *
	 * @param string $key Input.
	 */
	private static function fields( string $key = '' ): void {
		?>
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'itcabmc_work' ) ); ?>">
		<input type="hidden" name="action" value="itcabmc_work">
		<input type="hidden" name="key" value="<?php echo esc_attr( $key ); ?>">
		<?php
	}

	/**
	 * Page through pending changes and history independently.
	 *
	 * @param string $key Page parameter.
	 * @param int    $current Current page.
	 * @param int    $count Available records.
	 */
	private static function pages( string $key, int $current, int $count ): void {
		if ( $count > 10 ) {
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => Admin::url( self::PAGE ) . '&' . $key . '=%#%',
						'format'  => '',
						'current' => $current,
						'total'   => ceil( $count / 10 ),
					)
				)
			);
		} elseif ( $current > 1 ) {
			echo '<a href="' . esc_url( Admin::url( self::PAGE ) ) . '">' . esc_html__( 'Show latest', 'itc-abilities-mcp' ) . '</a>';
		}
	}

	/**
	 * Keep unapprovable proposals in history only.
	 *
	 * @param array $row Stored proposal.
	 */
	private static function display_state( array $row ): string {
		if ( 'pending' !== $row['state'] ) {
			return $row['state'];
		}
		$scope = WorkQueue::scope( $row['user'], $row['uuid'] );
		if ( ( $scope['id'] ?? '' ) !== $row['job'] ) {
			return 'superseded';
		}
		$post = get_post( $row['post'] );
		if ( ! $post || WorkQueue::version( $post ) !== $row['input']['version'] || is_wp_error( ContentProtection::check( $post, $row['after'], $scope['terms'] ) ) ) {
			return 'changed';
		}
		return WorkQueue::can_propose( $scope, $row['post'], true ) ? 'pending' : 'closed';
	}

	/** Requests awaiting an administrator decision. */
	private static function pending(): array {
		$pending = array();
		if ( current_user_can( 'manage_options' ) ) {
			foreach ( WorkQueue::records( false, true ) as $row ) {
				if ( 'pending' === AccessRequests::state( $row ) ) {
					$pending[] = $row;
				}
			}
		}
		return $pending;
	}

	/** Menu badge counts open assistant access requests. */
	public static function menu_title(): string {
		$count = count( self::pending() );
		return __( 'Requests', 'itc-abilities-mcp' ) . ( $count ? ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $count ) ) . '</span>' : '' );
	}

	/** Local notice only. */
	public static function notice(): void {
		if ( self::pending() ) {
			echo '<p class="notice notice-warning inline"><a href="' . esc_url( Admin::url( self::PAGE ) ) . '">' . esc_html__( 'An assistant requested access. Review requests.', 'itc-abilities-mcp' ) . '</a></p>';
		}
	}

	/** Never interpret an assistant message as a grant or an HTML fragment. */
	private static function requests(): void {
		?>
		<h2><?php esc_html_e( 'Access requests', 'itc-abilities-mcp' ); ?></h2>
		<p><?php esc_html_e( 'For unassigned connections only. Enable both request tools, Find and Inspect in Permissions. Suggestions also require Propose. Requests expire in 24 hours.', 'itc-abilities-mcp' ); ?></p>
		<?php
		$pending = self::pending();
		if ( ! $pending ) {
			echo '<p>' . esc_html__( 'No access requests waiting.', 'itc-abilities-mcp' ) . '</p>';
		}
		foreach ( $pending as $row ) :
			$eligible   = AccessRequests::eligible( $row );
			$connection = ConnectionPolicy::connection( $row['user'], $row['uuid'] );
			?>
			<section class="itc-sheet">
				<small><?php echo esc_html( ( get_userdata( $row['user'] )->display_name ?? '—' ) . ' · ' . ( $connection['name'] ?? '' ) . ' · ' . wp_date( 'Y-m-d H:i T', $row['at'] ) ); ?></small>
				<h3><?php echo esc_html( '#' . $row['post'] . ' ' . ( $eligible ? get_the_title( $row['post'] ) : __( 'Page unavailable', 'itc-abilities-mcp' ) ) ); ?></h3>
				<p><strong><?php echo 'propose' === $row['mode'] ? esc_html__( 'Read and suggest a text change', 'itc-abilities-mcp' ) : esc_html__( 'Read only', 'itc-abilities-mcp' ); ?></strong></p>
				<p><?php esc_html_e( 'Assistant’s explanation', 'itc-abilities-mcp' ); ?> · <q><?php echo esc_html( $row['reason'] ); ?></q></p>
				<p><?php esc_html_e( 'Approval reserves this connection for the selected item. Direct writes require a new sign-in. Access ends after 30 minutes. Approving once ends reading after the first proposal. Every edit still needs separate review.', 'itc-abilities-mcp' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php self::fields( $row['id'] ); ?>
					<input type="hidden" name="request_nonce" value="<?php echo esc_attr( wp_create_nonce( 'itcabmc_request_' . $row['id'] ) ); ?>">
					<?php if ( $eligible ) : ?>
						<?php if ( 'propose' === $row['mode'] ) : ?>
							<button class="button button-primary" name="operation" value="once"><?php esc_html_e( 'Approve once', 'itc-abilities-mcp' ); ?></button>
						<?php endif; ?>
						<button class="button" name="operation" value="allow"><?php esc_html_e( 'Approve for 30 minutes', 'itc-abilities-mcp' ); ?></button>
					<?php endif; ?>
					<button class="button" name="operation" value="decline"><?php esc_html_e( 'Decline', 'itc-abilities-mcp' ); ?></button>
				</form>
			</section>
			<?php
		endforeach;
	}

	/** Render one inbox for the current site. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$jobs = WorkQueue::records( true );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$page = max( 1, absint( $_GET['review_page'] ?? 1 ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$history   = max( 1, absint( $_GET['history_page'] ?? 1 ) );
		$decisions = 0;
		$total     = 0;
		$open      = array();
		$changes   = array();
		foreach ( WorkQueue::records() as $row ) {
			if ( $row['at'] < time() - 30 * DAY_IN_SECONDS || ! current_user_can( 'edit_post', $row['post'] ) ) {
				continue;
			}
			$row['state'] = self::display_state( $row );
			if ( 'pending' === $row['state'] ) {
				++$total;
				if ( $total > ( $page - 1 ) * 10 && $total <= $page * 10 ) {
					$open[] = $row;
				}
			} else {
				++$decisions;
				if ( $decisions > ( $history - 1 ) * 10 && $decisions <= $history * 10 ) {
					$changes[] = $row;
				}
			}
		}
		?>
		<div class="wrap itc-work">
			<h1><?php esc_html_e( 'Requests', 'itc-abilities-mcp' ); ?></h1>
			<p><?php echo esc_html( SiteContext::label() ); ?> · <?php esc_html_e( 'Your assistant proposes text. You decide what changes.', 'itc-abilities-mcp' ); ?></p>
			<?php self::requests(); ?>
			<?php self::agency(); ?>
			<div class="itc-work-grid"><div>
				<div class="itc-work-head"><h2><?php esc_html_e( 'Needs review', 'itc-abilities-mcp' ); ?></h2><strong><?php echo esc_html( (string) $total ); ?></strong></div>
				<?php if ( ! $total ) : ?>
					<p class="itc-sheet"><?php esc_html_e( 'No proposals to review. Assign a page and ask your assistant to suggest a text change.', 'itc-abilities-mcp' ); ?></p>
				<?php endif; ?>
				<?php
				foreach ( $open as $row ) {
					self::card( $row );
				}
				self::pages( 'review_page', $page, $total );
				?>
				<h2><?php esc_html_e( 'Recent decisions', 'itc-abilities-mcp' ); ?></h2>
				<?php
				foreach ( $changes as $row ) {
					self::card( $row );
				}
				if ( ! $decisions ) {
					echo '<p>' . esc_html__( 'No decisions yet.', 'itc-abilities-mcp' ) . '</p>';
				}
				self::pages( 'history_page', $history, $decisions );
				?>
				<p><?php esc_html_e( 'Receipts include before and after text for up to 30 days. Undo is available while the exact reviewed version is current. Each page lists up to 10 receipts in proposal order.', 'itc-abilities-mcp' ); ?></p>
			</div><aside>
				<?php self::form(); ?>
				<h2><?php esc_html_e( 'Connection limits', 'itc-abilities-mcp' ); ?></h2>
				<?php
				foreach ( $jobs as $job ) :
					if ( $job['revoked'] || ! ConnectionPolicy::connection( $job['user'], $job['uuid'] ) ) {
						continue;
					}
					?>
					<section class="itc-sheet">
						<b><?php echo esc_html( $job['brief'] ); ?></b>
						<p><?php echo esc_html( get_userdata( $job['user'] )->display_name ?? '—' ); ?> · <?php echo esc_html( implode( ', ', $job['ids'] ) ); ?></p>
						<p><?php echo esc_html( $job['mode'] ); ?> · <?php echo esc_html( wp_date( 'Y-m-d H:i T', $job['expires'] ) ); ?></p>
						<?php if ( ! empty( $job['once'] ) && WorkQueue::spent( $job ) ) : ?>
							<strong><?php esc_html_e( 'Suggestion received · reading closed', 'itc-abilities-mcp' ); ?></strong>
						<?php endif; ?>
						<?php if ( time() >= $job['expires'] ) : ?>
							<strong><?php esc_html_e( 'Expired · access blocked', 'itc-abilities-mcp' ); ?></strong>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php self::fields( $job['id'] ); ?>
								<button class="button" name="operation" value="revoke"><?php esc_html_e( 'End assignment', 'itc-abilities-mcp' ); ?></button>
							</form>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</aside></div>
		</div>
		<?php
	}

	/**
	 * Previously saved proposal.
	 *
	 * @param array $row Input.
	 */
	private static function card( array $row ): void {
		$post    = get_post( $row['post'] );
		$pending = 'pending' === $row['state'];
		$scope   = WorkQueue::scope( $row['user'], $row['uuid'] );
		$valid   = $post && WorkQueue::version( $post ) === ( $pending ? $row['input']['version'] : ( $row['written'] ?? '' ) );
		$valid   = $valid && ! ProviderChecks::protected_page( $post );
		if ( $pending ) {
			$valid = $valid && ( $scope['id'] ?? '' ) === $row['job'] && WorkQueue::can_propose( $scope, $row['post'], true );
		}
		$states = array(
			'superseded' => __( 'Superseded', 'itc-abilities-mcp' ),
			'closed'     => __( 'Access ended', 'itc-abilities-mcp' ),
			'changed'    => __( 'Content or protections changed', 'itc-abilities-mcp' ),
			'pending'    => __( 'Pending', 'itc-abilities-mcp' ),
			'approved'   => __( 'Approved', 'itc-abilities-mcp' ),
			'rejected'   => __( 'Rejected', 'itc-abilities-mcp' ),
			'restored'   => __( 'Restored', 'itc-abilities-mcp' ),
		);
		?>
		<article class="itc-sheet">
			<small><?php echo esc_html( $states[ $row['state'] ] ); ?> · <?php echo esc_html( wp_date( 'Y-m-d H:i T', $row['at'] ) ); ?> · <?php echo esc_html( get_userdata( $row['user'] )->display_name ?? '—' ); ?></small>
			<h3><a href="<?php echo esc_url( get_edit_post_link( $row['post'] ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a>
				<?php
				if ( 'publish' === $post->post_status ) :
					?>
					<span><?php esc_html_e( 'Live page', 'itc-abilities-mcp' ); ?></span><?php endif; ?>
			</h3>
			<div class="itc-work-diff"><div><b><?php esc_html_e( 'Before', 'itc-abilities-mcp' ); ?></b><p><?php echo esc_html( $row['input']['find'] ); ?></p></div>
			<div><b><?php esc_html_e( 'Proposed', 'itc-abilities-mcp' ); ?></b><p><?php echo esc_html( $row['input']['replacement'] ); ?></p></div></div>
			<?php if ( $valid && ( $pending || 'approved' === $row['state'] ) && isset( $row['checks'] ) ) : ?>
				<p><strong><?php echo $pending ? esc_html__( 'Source checks passed', 'itc-abilities-mcp' ) : esc_html__( 'Saved text matches the approved change', 'itc-abilities-mcp' ); ?></strong>
				<?php
				$checks = $row['checks'];
				$forms  = (int) $checks['forms'] + (int) $checks['shortcodes'];
				echo ' · ' . esc_html(
					implode(
						' · ',
						array(
							/* translators: %d is the number of links in the stored source. */
							sprintf( _n( '%d link', '%d links', $checks['links'], 'itc-abilities-mcp' ), $checks['links'] ),
							/* translators: %d is the number of buttons in the stored source. */
							sprintf( _n( '%d button', '%d buttons', $checks['buttons'], 'itc-abilities-mcp' ), $checks['buttons'] ),
							/* translators: %d is the number of form references in the stored source. */
							sprintf( _n( '%d form reference', '%d form references', $forms, 'itc-abilities-mcp' ), $forms ),
						)
					)
				);
				?>
				</p>
			<?php endif; ?>
			<?php if ( $pending && $valid ) : ?>
				<?php $issues = BlockReview::inspect( $row['after'] ); ?>
				<details><summary><?php esc_html_e( 'Local checks and context', 'itc-abilities-mcp' ); ?></summary>
				<p><?php echo esc_html( $scope['brief'] ); ?></p>
				<p><?php esc_html_e( 'Review meaning, accuracy and tone. These checks compare stored content. They do not open links, render blocks or submit forms.', 'itc-abilities-mcp' ); ?></p>
				<?php foreach ( $issues as $issue ) : ?>
					<p><?php echo esc_html( $issue ); ?></p>
				<?php endforeach; ?>
				</details>
			<?php endif; ?>
			<details><summary><?php esc_html_e( 'Compare exact source', 'itc-abilities-mcp' ); ?> · <?php echo esc_html( $row['input']['path'] ); ?></summary>
			<pre><?php echo esc_html( $row['before'] ); ?></pre><pre><?php echo esc_html( $row['after'] ); ?></pre></details>
			<?php foreach ( $row['decisions'] ?? array() as $receipt ) : ?>
				<p><?php echo esc_html( wp_date( 'Y-m-d H:i T', $receipt['at'] ) . ' · ' . $receipt['action'] . ' · ' . ( get_userdata( $receipt['by'] )->display_name ?? '—' ) ); ?></p>
			<?php endforeach; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php
				self::fields( $row['id'] );
				?>
				<input type="hidden" name="proposal_nonce" value="<?php echo esc_attr( wp_create_nonce( 'itcabmc_decide_' . $row['id'] ) ); ?>">
				<?php if ( $pending ) : ?>
					<?php if ( $valid ) : ?>
						<button class="button button-primary" name="operation" value="approve"><?php echo 'publish' === $post->post_status ? esc_html__( 'Approve and update live page', 'itc-abilities-mcp' ) : esc_html__( 'Approve and save edit', 'itc-abilities-mcp' ); ?></button>
					<?php else : ?>
						<p><?php esc_html_e( 'Access or content changed. Request a fresh review.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
					<button class="button" name="operation" value="reject"><?php esc_html_e( 'Reject', 'itc-abilities-mcp' ); ?></button>
				<?php elseif ( $valid && 'approved' === $row['state'] ) : ?>
					<?php if ( is_wp_error( ContentProtection::check( $post, $row['before'] ) ) ) : ?>
						<p><?php esc_html_e( 'Current protections prevent undo. Review the saved version in WordPress.', 'itc-abilities-mcp' ); ?></p>
					<?php else : ?>
						<button class="button" name="operation" value="undo"><?php esc_html_e( 'Undo this edit', 'itc-abilities-mcp' ); ?></button>
					<?php endif; ?>
				<?php endif; ?>
			</form>
		</article>
		<?php
	}

	/** New assignments never grant a tool. */
	private static function form(): void {
		$connections = Admin::all_connections();
		?>
		<section class="itc-sheet" id="itc-assign">
		<h2><?php esc_html_e( 'New assignment', 'itc-abilities-mcp' ); ?></h2>
		<?php if ( ! $connections ) : ?>
			<a href="<?php echo esc_url( Admin::url( Admin::OVERVIEW ) ); ?>"><?php esc_html_e( 'Set up an assistant first', 'itc-abilities-mcp' ); ?></a>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::fields(); ?>
				<label><?php esc_html_e( 'Connection', 'itc-abilities-mcp' ); ?>
					<select name="connection" required><option value=""><?php esc_html_e( 'Choose a session', 'itc-abilities-mcp' ); ?></option>
					<?php
					foreach ( $connections as $session ) :
						$item   = $session['item'];
						$person = $session['user'];
						?>
						<option value="<?php echo esc_attr( $person->ID . ':' . $item['uuid'] . ':' . WorkQueue::revision( $person->ID, $item['uuid'] ) ); ?>"><?php echo esc_html( $person->display_name . ' · ' . $item['name'] . ' · ' . substr( $item['uuid'], -6 ) ); ?></option>
					<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Task', 'itc-abilities-mcp' ); ?><input type="text" name="brief" required maxlength="500"></label>
				<details class="itc-choose"><summary><?php esc_html_e( 'Choose recent posts and pages', 'itc-abilities-mcp' ); ?></summary>
				<?php
				foreach ( get_posts(
					array(
						'post_type'        => array( 'page', 'post' ),
						'post_status'      => array( 'draft', 'pending', 'publish' ),
						'numberposts'      => 30,
						'orderby'          => 'modified',
						'suppress_filters' => false,
					)
				) as $candidate ) :
					if ( ! WorkQueue::item( get_current_user_id(), $candidate->ID ) ) {
						continue;
					}
					?>
					<label><input name="pick[]" type="checkbox" value="<?php echo esc_attr( (string) $candidate->ID ); ?>"> <?php echo esc_html( '#' . $candidate->ID . ' · ' . $candidate->post_title . ' · ' . $candidate->post_status ); ?></label>
				<?php endforeach; ?>
				</details>
				<label><?php esc_html_e( 'Or add IDs, separated by commas · 20 items total', 'itc-abilities-mcp' ); ?><input name="items" type="text" pattern="[0-9, ]+"></label>
				<label><?php esc_html_e( 'Access', 'itc-abilities-mcp' ); ?><select name="mode">
					<option value="inspect"><?php esc_html_e( 'Read and check', 'itc-abilities-mcp' ); ?></option>
					<option value="propose"><?php esc_html_e( 'Suggest text edits', 'itc-abilities-mcp' ); ?></option>
				</select></label>
				<label><?php esc_html_e( 'Duration in minutes · up to one week', 'itc-abilities-mcp' ); ?><input name="duration" type="number" value="60" min="5" max="10080" required></label>
				<label><?php esc_html_e( 'Keep these phrases unchanged · one per line', 'itc-abilities-mcp' ); ?><textarea name="terms" rows="2" maxlength="1024"></textarea></label>
				<label><input type="checkbox" name="providers" value="1"><?php esc_html_e( 'Include page integration checks when permitted.', 'itc-abilities-mcp' ); ?></label>
				<label><input type="checkbox" name="confirm" required value="1"><?php esc_html_e( 'Reserve this connection for assignments and replace its current scope. Direct writes require a new sign-in. At expiry access stops. Other connections are separate.', 'itc-abilities-mcp' ); ?></label>
				<button class="button button-primary" name="operation" value="assign"><?php esc_html_e( 'Assign selected content', 'itc-abilities-mcp' ); ?></button>
			</form>
		<?php endif; ?>
		</section>
		<?php
	}
}
