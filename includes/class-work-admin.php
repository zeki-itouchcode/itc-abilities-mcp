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
		add_action( 'wp_ajax_itcabmc_find_items', array( self::class, 'search' ) );
		add_action(
			'admin_enqueue_scripts',
			static function () {
				if ( self::PAGE === Admin::current_page() ) {
					wp_enqueue_script( 'itcabmc-agency', plugins_url( 'assets/js/agency.js', dirname( __DIR__ ) . '/itc-abilities-mcp.php' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/js/agency.js' ), true );
					wp_enqueue_script( 'itcabmc-assign', plugins_url( 'assets/js/assign.js', dirname( __DIR__ ) . '/itc-abilities-mcp.php' ), array(), (string) filemtime( dirname( __DIR__ ) . '/assets/js/assign.js' ), true );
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
					$result = $job;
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
		// Review decisions log their verified account and item inside WorkQueue::decide().
		if ( ! in_array( $action, array( 'approve', 'reject', 'undo' ), true ) ) {
			Activity::access_change( 'work_' . $action, is_array( $result ) ? ( $result['user'] ?? 0 ) : 0 );
		}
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
		if ( time() >= WorkQueue::review_until( $scope ) ) {
			return 'expired';
		}
		$post = get_post( $row['post'] );
		if ( ! $post || WorkQueue::version( $post ) !== $row['input']['version'] || is_wp_error( ContentProtection::check( $post, $row['after'], $scope['terms'] ) ) ) {
			return 'changed';
		}
		return WorkQueue::can_propose( $scope, $row['post'], $row['at'] ) ? 'pending' : 'closed';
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
		// Check only on Overview. Do not fetch the text of every proposal on every admin page.
		foreach ( WorkQueue::records() as $row ) {
			if ( 'pending' === ( $row['state'] ?? '' ) && $row['at'] >= time() - 30 * DAY_IN_SECONDS &&
				current_user_can( 'edit_post', $row['post'] ) && 'pending' === self::display_state( $row ) ) {
				echo '<p class="notice notice-info inline"><a href="' . esc_url( Admin::url( self::PAGE ) . '#itc-review' ) . '">' . esc_html__( 'Suggested edits are waiting. Compare the wording before you approve.', 'itc-abilities-mcp' ) . '</a></p>';
				break;
			}
		}
	}

	/** Never interpret an assistant message as a grant or an HTML fragment. */
	private static function requests(): void {
		$pending = self::pending();
		if ( ! $pending ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Access requests', 'itc-abilities-mcp' ) . '</h2>';
		foreach ( $pending as $row ) :
			$eligible   = AccessRequests::eligible( $row );
			$connection = ConnectionPolicy::connection( $row['user'], $row['uuid'] );
			?>
			<section class="itc-sheet">
				<small><?php echo esc_html( ( get_userdata( $row['user'] )->display_name ?? '—' ) . ' · ' . ( $connection['name'] ?? '' ) . ' · ' . wp_date( 'Y-m-d H:i T', $row['at'] ) ); ?></small>
				<h3><?php echo esc_html( $eligible ? get_the_title( $row['post'] ) : __( 'Page unavailable', 'itc-abilities-mcp' ) ); ?> <small>#<?php echo esc_html( (string) $row['post'] ); ?></small></h3>
				<p><strong><?php echo 'propose' === $row['mode'] ? esc_html__( 'Read and suggest a text change', 'itc-abilities-mcp' ) : esc_html__( 'Read only', 'itc-abilities-mcp' ); ?></strong></p>
				<p><?php esc_html_e( 'Assistant’s explanation', 'itc-abilities-mcp' ); ?> · <q><?php echo esc_html( $row['reason'] ); ?></q></p>
				<p><?php esc_html_e( 'This app will only have access to this item for up to 30 minutes. It needs a new sign-in for direct edits or another access request.', 'itc-abilities-mcp' ); ?></p>
				<?php if ( 'propose' === $row['mode'] ) : ?>
					<p><?php esc_html_e( 'Both options allow one suggestion. Choose Approve once to end reading as soon as it arrives. You have an extra day to review it. Nothing changes until you approve the wording.', 'itc-abilities-mcp' ); ?></p>
				<?php endif; ?>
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
			<div class="itc-work-grid"><div>
				<div class="itc-work-head" id="itc-review"><h2><?php esc_html_e( 'Needs review', 'itc-abilities-mcp' ); ?></h2><strong><?php echo esc_html( (string) $total ); ?></strong></div>
				<?php if ( ! $total ) : ?>
					<p class="itc-sheet"><?php esc_html_e( 'No edits waiting. To try it, assign a draft and ask your assistant to improve one paragraph.', 'itc-abilities-mcp' ); ?>
						<a href="#itc-assign"><?php esc_html_e( 'New assignment', 'itc-abilities-mcp' ); ?></a>
					</p>
				<?php endif; ?>
				<?php
				foreach ( $open as $row ) {
					self::card( $row );
				}
				self::pages( 'review_page', $page, $total );
				?>
				<h2><?php esc_html_e( 'History and undo', 'itc-abilities-mcp' ); ?></h2>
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
						<p><?php echo 'propose' === $job['mode'] ? esc_html__( 'Suggestions', 'itc-abilities-mcp' ) : esc_html__( 'Read only', 'itc-abilities-mcp' ); ?> · <?php echo esc_html( wp_date( 'Y-m-d H:i T', $job['expires'] ) ); ?></p>
						<?php if ( ! empty( $job['once'] ) && WorkQueue::spent( $job ) ) : ?>
							<strong><?php esc_html_e( 'Suggestion received · reading closed', 'itc-abilities-mcp' ); ?></strong>
						<?php endif; ?>
						<?php if ( time() >= $job['expires'] ) : ?>
							<strong><?php esc_html_e( 'Expired · access blocked', 'itc-abilities-mcp' ); ?></strong>
						<?php endif; ?>
						<?php if ( time() < WorkQueue::review_until( $job ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php self::fields( $job['id'] ); ?>
								<?php if ( 'propose' === $job['mode'] ) : ?>
									<p><?php esc_html_e( 'Ending this assignment cancels pending edits too.', 'itc-abilities-mcp' ); ?></p>
								<?php endif; ?>
								<button class="button" name="operation" value="revoke"><?php esc_html_e( 'End assignment', 'itc-abilities-mcp' ); ?></button>
							</form>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</aside></div>
			<?php self::agency(); ?>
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
			$valid = $valid && ( $scope['id'] ?? '' ) === $row['job'] && WorkQueue::can_propose( $scope, $row['post'], $row['at'] );
		}
		$states = array(
			'superseded' => __( 'Superseded', 'itc-abilities-mcp' ),
			'closed'     => __( 'Access ended', 'itc-abilities-mcp' ),
			'expired'    => __( 'Review deadline passed', 'itc-abilities-mcp' ),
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
					<span><?php echo 'post' === $post->post_type ? esc_html__( 'Live post', 'itc-abilities-mcp' ) : esc_html__( 'Live page', 'itc-abilities-mcp' ); ?></span><?php endif; ?>
			</h3>
			<?php if ( $pending && $valid ) : ?>
				<p class="itc-deadline"><strong><?php esc_html_e( 'Review before', 'itc-abilities-mcp' ); ?> <?php echo esc_html( wp_date( 'j M Y, H:i T', WorkQueue::review_until( $scope ) ) ); ?></strong>
				<?php if ( time() >= $scope['expires'] || $scope['once'] ) : ?>
					<br><?php esc_html_e( 'The assistant can no longer read this page through this assignment.', 'itc-abilities-mcp' ); ?>
				<?php endif; ?>
				</p>
			<?php elseif ( in_array( $row['state'], array( 'expired', 'changed', 'superseded' ), true ) ) : ?>
				<p><?php esc_html_e( 'This suggestion was never applied. Assign the current version for a fresh suggestion.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<div class="itc-work-diff"><div><b><?php esc_html_e( 'Before', 'itc-abilities-mcp' ); ?></b><p><?php echo esc_html( $row['input']['find'] ); ?></p></div>
			<div><b><?php echo 'approved' === $row['state'] ? esc_html__( 'Approved wording', 'itc-abilities-mcp' ) : esc_html__( 'Proposed', 'itc-abilities-mcp' ); ?></b><p><?php echo esc_html( $row['input']['replacement'] ); ?></p></div></div>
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
			<details><summary><?php esc_html_e( 'Compare exact source', 'itc-abilities-mcp' ); ?></summary>
			<code><?php echo esc_html( $row['input']['path'] ); ?></code>
			<pre><?php echo esc_html( $row['before'] ); ?></pre><pre><?php echo esc_html( $row['after'] ); ?></pre></details>
			<?php foreach ( $row['decisions'] ?? array() as $receipt ) : ?>
				<p><?php echo esc_html( Activity::access_label( 'work_' . $receipt['action'] ) . ' · ' . ( get_userdata( $receipt['by'] )->display_name ?? '—' ) . ' · ' . wp_date( 'j M Y, H:i T', $receipt['at'] ) ); ?></p>
			<?php endforeach; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php
				self::fields( $row['id'] );
				?>
				<input type="hidden" name="proposal_nonce" value="<?php echo esc_attr( wp_create_nonce( 'itcabmc_decide_' . $row['id'] ) ); ?>">
				<?php if ( $pending ) : ?>
					<?php if ( $valid ) : ?>
						<?php
						$approve = 'post' === $post->post_type ? __( 'Approve and update live post', 'itc-abilities-mcp' ) : __( 'Approve and update live page', 'itc-abilities-mcp' );
						?>
						<button class="button button-primary" name="operation" value="approve"><?php echo 'publish' === $post->post_status ? esc_html( $approve ) : esc_html__( 'Approve and save edit', 'itc-abilities-mcp' ); ?></button>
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

	/** Title search for administrators on this site. Never return page content. */
	public static function search(): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'itcabmc_find_items' );
		$title = trim( Request::field( 'title' ) );
		if ( '' === $title || strlen( $title ) > 400 ) {
			wp_send_json_error( null, 400 );
		}
		wp_send_json_success( self::choices( $title ) );
	}

	/**
	 * Use the same eligibility checks for recent items and search results.
	 * Assignment submission also checks the chosen assistant's WordPress account.
	 *
	 * @param string $title Optional title search.
	 */
	private static function choices( string $title = '' ): array {
		$items   = get_posts(
			array(
				'post_type'        => array( 'page', 'post' ),
				'post_status'      => array( 'draft', 'pending', 'publish' ),
				'numberposts'      => 30,
				'orderby'          => 'modified',
				'suppress_filters' => false,
				's'                => $title,
				'search_columns'   => array( 'post_title' ),
				'has_password'     => false,
			)
		);
		$choices = array();
		foreach ( $items as $item ) {
			if ( ! WorkQueue::item( get_current_user_id(), $item->ID ) ) {
				continue;
			}
			$choices[] = array(
				'id'    => $item->ID,
				'label' => implode(
					' · ',
					array(
						'' === trim( $item->post_title ) ? __( 'Untitled', 'itc-abilities-mcp' ) : html_entity_decode( $item->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
						get_post_type_object( $item->post_type )->labels->singular_name,
						get_post_status_object( $item->post_status )->label,
						'#' . $item->ID,
					)
				),
			);
		}
		return $choices;
	}

	/**
	 * Keep the Connections shortcut and assignment picker in sync.
	 *
	 * @param array $rows Active connections on this site.
	 */
	public static function assignment_options( array $rows ): array {
		$connections = array();
		foreach ( $rows as $session ) {
			$tools = AbilityAccess::unscoped_abilities( $session['user']->ID, $session['item']['uuid'] );
			if ( array_intersect( WorkTools::names(), $tools ) ) {
				$session['propose'] = in_array( 'itc-work/propose', $tools, true );
				$connections[]      = $session;
			}
		}
		return $connections;
	}

	/** New assignments never grant a tool. */
	private static function form(): void {
		$connections = self::assignment_options( Admin::all_connections() );
		?>
		<section class="itc-sheet" id="itc-assign">
		<h2><?php esc_html_e( 'New assignment', 'itc-abilities-mcp' ); ?></h2>
		<?php if ( ! $connections ) : ?>
			<p><?php esc_html_e( 'Connect an assistant with permission to read or suggest edits to selected pages. A drafts-only connection does not need an assignment.', 'itc-abilities-mcp' ); ?></p>
			<a href="<?php echo esc_url( Admin::url( Admin::OVERVIEW ) ); ?>"><?php esc_html_e( 'Open guided setup', 'itc-abilities-mcp' ); ?></a>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-itc-assignment>
				<?php self::fields(); ?>
				<label><?php esc_html_e( 'Assistant', 'itc-abilities-mcp' ); ?>
					<select name="connection" required><option value=""><?php esc_html_e( 'Choose a connection', 'itc-abilities-mcp' ); ?></option>
					<?php
					foreach ( $connections as $session ) :
						$item   = $session['item'];
						$person = $session['user'];
						?>
						<option data-propose="<?php echo $session['propose'] ? '1' : '0'; ?>" value="<?php echo esc_attr( $person->ID . ':' . $item['uuid'] . ':' . WorkQueue::revision( $person->ID, $item['uuid'] ) ); ?>"><?php echo esc_html( $person->display_name . ' · ' . $item['name'] . ' · ' . substr( $item['uuid'], -6 ) ); ?></option>
					<?php endforeach; ?>
					</select>
				</label>
				<p class="description" data-itc-readonly hidden><?php esc_html_e( 'This connection cannot suggest edits. To allow suggestions, review the person’s MCP access.', 'itc-abilities-mcp' ); ?></p>
				<label><?php esc_html_e( 'Access', 'itc-abilities-mcp' ); ?><select name="mode">
					<option value="inspect"><?php esc_html_e( 'Read and check', 'itc-abilities-mcp' ); ?></option>
					<option value="propose"><?php esc_html_e( 'Suggest text edits', 'itc-abilities-mcp' ); ?></option>
				</select></label>
				<p class="description" data-itc-suggestions><?php esc_html_e( 'One suggestion per item. You have 24 hours after access expires to review it. Ending or replacing the assignment cancels pending edits.', 'itc-abilities-mcp' ); ?></p>
				<fieldset class="itc-picker" data-required="<?php esc_attr_e( 'Select at least one post or page.', 'itc-abilities-mcp' ); ?>" data-limit="<?php esc_attr_e( 'Choose up to 20 items.', 'itc-abilities-mcp' ); ?>">
					<legend><?php esc_html_e( 'Select up to 20 posts or pages', 'itc-abilities-mcp' ); ?></legend>
					<div data-itc-search hidden>
						<label><?php esc_html_e( 'Search by title', 'itc-abilities-mcp' ); ?><input type="search" maxlength="100" autocomplete="off" data-nonce="<?php echo esc_attr( wp_create_nonce( 'itcabmc_find_items' ) ); ?>"></label>
						<p role="status" data-busy="<?php esc_attr_e( 'Searching…', 'itc-abilities-mcp' ); ?>" data-empty="<?php esc_attr_e( 'No matches. Try a shorter title.', 'itc-abilities-mcp' ); ?>" data-error="<?php esc_attr_e( 'Search unavailable. Clear the search for recent items or enter the ID below.', 'itc-abilities-mcp' ); ?>"><?php esc_html_e( 'Recently edited', 'itc-abilities-mcp' ); ?></p>
					</div>
					<div data-itc-selected></div>
					<div class="itc-choose">
						<?php foreach ( self::choices() as $candidate ) : ?>
							<label><input name="pick[]" type="checkbox" value="<?php echo esc_attr( (string) $candidate['id'] ); ?>"> <?php echo esc_html( $candidate['label'] ); ?></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<label><?php esc_html_e( 'Instructions for your assistant', 'itc-abilities-mcp' ); ?><input type="text" name="brief" required maxlength="500" placeholder="<?php esc_attr_e( 'Check the introduction for clarity', 'itc-abilities-mcp' ); ?>"></label>
				<label><?php esc_html_e( 'Assistant access in minutes (5 to 10,080)', 'itc-abilities-mcp' ); ?><input name="duration" type="number" value="60" min="5" max="10080" required></label>
				<details class="itc-more"><summary><?php esc_html_e( 'Protected phrases, content IDs and extra checks', 'itc-abilities-mcp' ); ?></summary>
					<label><?php esc_html_e( 'Keep these exact phrases unchanged, one per line', 'itc-abilities-mcp' ); ?><textarea name="terms" rows="2" maxlength="1024"></textarea></label>
					<label><?php esc_html_e( 'Add by ID, separated by commas', 'itc-abilities-mcp' ); ?><input name="items" type="text" pattern="[0-9, ]+"></label>
					<label><input type="checkbox" name="providers" value="1"><?php esc_html_e( 'Include page integration checks when permitted.', 'itc-abilities-mcp' ); ?></label>
				</details>
				<label><input type="checkbox" name="confirm" required value="1"><?php esc_html_e( 'Replace this connection’s current access and cancel any pending edits. Direct edits will need a new sign-in.', 'itc-abilities-mcp' ); ?></label>
				<button class="button button-primary" name="operation" value="assign"><?php esc_html_e( 'Assign selected content', 'itc-abilities-mcp' ); ?></button>
			</form>
		<?php endif; ?>
		</section>
		<?php
	}
}
