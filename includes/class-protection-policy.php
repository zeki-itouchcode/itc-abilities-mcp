<?php
/**
 * Site protections and portable settings for agency administrators.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** A site can restrict existing permissions without copying or changing grants. */
final class ProtectionPolicy {
	public const OPTION    = 'itcabmc_protection_policy_v1';
	private const DEFAULTS = array(
		'review' => false,
		'store'  => 'unchanged',
		'blocks' => array(),
		'terms'  => array(),
	);

	/** Preview stays on Settings. Only the authenticated action can write. */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_itcabmc_protections', array( self::class, 'save' ) );
	}

	/** Keep the form and preview responsive on the Settings screen only. */
	public static function assets(): void {
		if ( Admin::SETTINGS === Admin::current_page() && current_user_can( 'manage_options' ) ) {
			$base = dirname( __DIR__ );
			$css  = 'assets/css/protection.css';
			wp_enqueue_style( 'itcabmc-protections', plugins_url( $css, $base . '/itc-abilities-mcp.php' ), array( 'itcabmc-admin' ), (string) filemtime( $base . '/' . $css ) );
		}
	}

	/** Read this site's policy, including after a Multisite context switch. */
	public static function current(): array {
		$saved = get_option( self::OPTION );
		if ( false === $saved ) {
			return self::DEFAULTS;
		}
		return self::validate( $saved ) ?? array(
			'review' => true,
			'store'  => 'block',
			'blocks' => array(),
			'terms'  => array(),
		);
	}

	/** Damaged lists cannot safely be treated as an instruction to allow all text edits. */
	public static function readable(): bool {
		$saved = get_option( self::OPTION );
		return false === $saved || null !== self::validate( $saved );
	}

	/**
	 * Reject malformed or partial documents. Never quietly discard a restriction.
	 *
	 * @param mixed $policy Settings without the transport version.
	 */
	private static function validate( mixed $policy ): ?array {
		if ( ! is_array( $policy ) || count( $policy ) !== count( self::DEFAULTS ) || ! is_bool( $policy['review'] ?? null )
			|| ! in_array( $policy['store'] ?? null, array( 'unchanged', 'read', 'block' ), true ) ) {
			return null;
		}
		foreach ( array( 'blocks', 'terms' ) as $key ) {
			$list = $policy[ $key ] ?? null;
			if ( ! is_array( $list ) || ! array_is_list( $list ) || count( $list ) > 32 ) {
				return null;
			}
			foreach ( $list as $item ) {
				if ( ! is_string( $item ) || ! preg_match( '/\A[^\p{Cc}\p{Cf}\p{Zl}\p{Zp}<>]{1,120}\z/u', $item )
					|| preg_match( '/\A\s|\s\z/u', $item ) || ( 'blocks' === $key && ! preg_match( '~\A[a-z0-9-]+/[a-z0-9-]+\z~', $item ) ) ) {
					return null;
				}
			}
			if ( count( array_unique( $list ) ) !== count( $list ) ) {
				return null;
			}
		}
		return array_replace( self::DEFAULTS, $policy );
	}

	/**
	 * Encode the four reviewed fields only. Escape ampersands for HTML form round trips.
	 *
	 * @param array $policy Validated policy.
	 */
	private static function document( array $policy ): string {
		return (string) wp_json_encode( array( 'version' => 1 ) + $policy, JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Multiline fields and JSON need their own validation, including missing inputs.
	 *
	 * @param string $key Form field.
	 */
	private static function input( string $key ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preview and save verify their own nonces and strictly validate every field.
		$value = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : null;
		return null !== $value && strlen( $value ) <= 32768 ? $value : null;
	}

	/** Decode a bounded, versioned object. Nested objects must never become lists. */
	private static function imported(): ?array {
		$json   = self::input( 'itcabmc_document' ) ?? '';
		$parsed = json_decode( $json, false, 4 );
		if ( ! is_object( $parsed ) || 1 !== ( $parsed->version ?? null ) ) {
			return null;
		}
		// json_decode silently overwrites duplicate keys. Count separators outside quoted strings.
		$structure = preg_replace( '/"(?:[^"\\\\]++|\\\\.)*+"/s', '', $json );
		if ( null === $structure || 5 !== substr_count( $structure, ':' ) ) {
			return null;
		}
		unset( $parsed->version );
		return self::validate( (array) $parsed );
	}

	/**
	 * Validate the controls separately so an administrator can correct an invalid line.
	 *
	 * @param array $fields Form values before validation.
	 */
	private static function edited( array $fields ): ?array {
		if ( ! in_array( $fields['review'], array( '0', '1' ), true ) ) {
			return null;
		}
		$fields['review'] = '1' === $fields['review'];
		foreach ( array( 'blocks', 'terms' ) as $key ) {
			if ( null === $fields[ $key ] ) {
				return null;
			}
			$fields[ $key ] = preg_split( '/\r\n?|\n/', $fields[ $key ], -1, PREG_SPLIT_NO_EMPTY );
		}
		return self::validate( $fields );
	}

	/**
	 * Bind preview to this site and its saved settings, and confirmation to both sides.
	 *
	 * @param string $step   Form being submitted.
	 * @param array  $saved  Policy when the form opened.
	 * @param array  $next   Policy in the confirmation table.
	 */
	private static function action( string $step, array $saved, array $next = array() ): string {
		return 'itcabmc_protections_' . get_current_blog_id() . '_' . $step . '_' . hash( 'sha256', (string) wp_json_encode( array( $saved, $next ) ) );
	}

	/** Require an explicit decision on the exact settings shown in preview. */
	public static function save(): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		$next = self::imported();
		if ( ! $next || '1' !== Request::field( 'confirm' ) ) {
			wp_die( esc_html__( 'Preview and confirm a valid protection policy.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}
		$saved = self::current();
		if ( ! wp_verify_nonce( Request::field( 'itcabmc_confirm_nonce' ), self::action( 'confirm', $saved, $next ) ) ) {
			wp_die( esc_html__( 'The preview expired or the protections changed. Return to Settings and preview the changes again.', 'itc-abilities-mcp' ), '', array( 'response' => 409 ) );
		}
		update_option( self::OPTION, $next, false );
		if ( get_option( self::OPTION ) !== $next ) {
			wp_die( esc_html__( 'Could not save the site protections.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
		}
		foreach ( array( 'review', 'store', 'blocks', 'terms' ) as $key ) {
			if ( $saved[ $key ] !== $next[ $key ] ) {
				Activity::access_change( 'protection_' . $key );
			}
		}
		wp_safe_redirect( Admin::url( Admin::SETTINGS, array( 'saved' => '1' ) ) . '#itcabmc-protections' );
		exit;
	}

	/** Shared labels for the controls and confirmation table. */
	private static function choices(): array {
		return array(
			'review' => array(
				__( 'Follow existing permissions', 'itc-abilities-mcp' ),
				__( 'Require review in WordPress', 'itc-abilities-mcp' ),
			),
			'store'  => array(
				'unchanged' => __( 'Follow existing limits', 'itc-abilities-mcp' ),
				'read'      => __( 'Reviewed product lookup only', 'itc-abilities-mcp' ),
				'block'     => __( 'Block all WooCommerce tools', 'itc-abilities-mcp' ),
			),
		);
	}

	/** Names for the settings and rows of the local comparison. */
	private static function labels(): array {
		return array(
			'review' => __( 'Publishing and live edits', 'itc-abilities-mcp' ),
			'store'  => __( 'WooCommerce on the default Adapter server', 'itc-abilities-mcp' ),
			'blocks' => __( 'Additional protected block types', 'itc-abilities-mcp' ),
			'terms'  => __( 'Protected phrases', 'itc-abilities-mcp' ),
		);
	}

	/**
	 * Show what will change before offering a separate signed confirmation.
	 *
	 * @param array $saved Current settings.
	 * @param array $next  Proposed settings.
	 */
	private static function preview( array $saved, array $next ): void {
		$choices = self::choices();
		?>
		<h3><?php esc_html_e( 'Review changes to site protections', 'itc-abilities-mcp' ); ?></h3>
		<table class="widefat striped fixed">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Protection', 'itc-abilities-mcp' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Current', 'itc-abilities-mcp' ); ?></th>
				<th scope="col"><?php esc_html_e( 'After saving', 'itc-abilities-mcp' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( self::labels() as $key => $label ) : ?>
				<?php if ( $saved[ $key ] !== $next[ $key ] ) : ?>
					<tr><th scope="row"><?php echo esc_html( $label ); ?></th>
						<?php foreach ( array( $saved[ $key ], $next[ $key ] ) as $index => $value ) : ?>
							<td>
								<strong class="itcabmc-mobile-label" aria-hidden="true"><?php echo $index ? esc_html__( 'After saving', 'itc-abilities-mcp' ) : esc_html__( 'Current', 'itc-abilities-mcp' ); ?></strong>
								<?php if ( isset( $choices[ $key ] ) ) : ?>
									<?php echo esc_html( $choices[ $key ][ $value ] ); ?>
								<?php elseif ( $value ) : ?>
									<ul>
									<?php foreach ( $value as $item ) : ?>
										<li><?php echo esc_html( str_replace( '&', '&amp;', $item ) ); ?></li>
									<?php endforeach; ?>
									</ul>
								<?php else : ?>
									<?php esc_html_e( 'None', 'itc-abilities-mcp' ); ?>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endif; ?>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( 'read' === $next['store'] && ! StoreProtection::reviewed_query() ) : ?>
			<p class="notice notice-warning inline"><?php esc_html_e( 'The reviewed product lookup is unavailable here. This setting will block all WooCommerce tools on the default Adapter server until the lookup can be verified.', 'itc-abilities-mcp' ); ?></p>
		<?php endif; ?>
		<p><?php esc_html_e( 'Nothing has changed yet. Removing a restriction can restore access under existing permissions, including for connected assistants.', 'itc-abilities-mcp' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="itcabmc_protections">
			<input type="hidden" name="itcabmc_document" value="<?php echo esc_attr( self::document( $next ) ); ?>">
			<?php wp_nonce_field( self::action( 'confirm', $saved, $next ), 'itcabmc_confirm_nonce', false ); ?>
			<p><label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'Apply the changes above to this site.', 'itc-abilities-mcp' ); ?></label></p>
			<p class="itcabmc-actions">
				<button class="button button-primary" type="submit"><?php esc_html_e( 'Save site protections', 'itc-abilities-mcp' ); ?></button>
				<a href="<?php echo esc_url( Admin::url( Admin::SETTINGS ) . '#itcabmc-protections' ); ?>"><?php esc_html_e( 'Cancel', 'itc-abilities-mcp' ); ?></a>
			</p>
		</form>
		<?php
	}

	/** Show current controls or a read-only comparison. Never write on this screen. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$saved    = self::current();
		$step     = 'POST' === Request::method() ? Request::field( 'itcabmc_preview' ) : '';
		$url      = Admin::url( Admin::SETTINGS ) . '#itcabmc-protections';
		$labels   = self::labels();
		$choices  = self::choices();
		$controls = array(
			'review' => (int) $saved['review'],
			'store'  => $saved['store'],
			'blocks' => implode( "\n", $saved['blocks'] ),
			'terms'  => implode( "\n", $saved['terms'] ),
		);
		?>
		<section class="itcabmc-card" id="itcabmc-protections">
			<h2><?php esc_html_e( 'Site protections', 'itc-abilities-mcp' ); ?></h2>
			<?php if ( ! self::readable() ) : ?>
				<p role="alert"><?php esc_html_e( 'The stored protections could not be read. Changes to existing content are paused. Review the fallback settings and restore your lists from a known copy before saving.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<p><?php esc_html_e( 'ITC edits preserve markup, buttons, forms and links. These additional limits apply across this site without changing role or user permissions.', 'itc-abilities-mcp' ); ?></p>
			<?php
			if ( in_array( $step, array( 'edit', 'import' ), true ) ) {
				if ( ! wp_verify_nonce( Request::field( 'itcabmc_' . $step . '_nonce' ), self::action( $step, $saved ) ) ) {
					$error = __( 'The form expired or the protections changed. Review the current settings below and try again.', 'itc-abilities-mcp' );
				} else {
					if ( 'edit' === $step ) {
						$fields = array();
						foreach ( array_keys( $controls ) as $key ) {
							$fields[ $key ]   = self::input( $key );
							$controls[ $key ] = $fields[ $key ] ?? $controls[ $key ];
						}
						$next = self::edited( $fields );
					} else {
						$next = self::imported();
					}
					if ( ! $next ) {
						$error = 'edit' === $step
							? __( 'Check the block names and phrases. Use up to 32 unique lines per list and 120 characters per line, without markup or spaces at the ends.', 'itc-abilities-mcp' )
							: __( 'Paste a complete version 1 protection policy. Role policies, unknown fields and invalid lists cannot be imported.', 'itc-abilities-mcp' );
					} elseif ( $saved === $next && self::readable() ) {
						echo '<p role="status">' . esc_html__( 'These protections already match this site.', 'itc-abilities-mcp' ) . '</p>';
					} else {
						self::preview( $saved, $next );
						echo '</section>';
						return;
					}
				}
				if ( isset( $error ) ) {
					echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
				}
			}
			?>
			<form method="post" action="<?php echo esc_url( $url ); ?>">
				<input type="hidden" name="itcabmc_preview" value="edit">
				<?php wp_nonce_field( self::action( 'edit', $saved ), 'itcabmc_edit_nonce', false ); ?>
				<div class="itcabmc-protection-fields">
					<?php foreach ( $choices as $key => $options ) : ?>
						<div>
							<label for="itcabmc-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $labels[ $key ] ); ?></strong></label>
							<select id="itcabmc-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" aria-describedby="itcabmc-<?php echo esc_attr( $key ); ?>-help">
								<?php foreach ( $options as $value => $label ) : ?>
									<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) $value, $controls[ $key ] ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php if ( 'review' === $key ) : ?>
								<p class="description" id="itcabmc-review-help"><?php esc_html_e( 'Require review to block direct publishing and live edits to posts and pages. Drafts and Media Workspace image alt text can still change directly if granted. Turning review off restores existing permissions.', 'itc-abilities-mcp' ); ?></p>
							<?php else : ?>
								<p class="description" id="itcabmc-store-help"><?php esc_html_e( 'Product lookup can include private data when permitted. Only a verified lookup can run in that mode. Separate WooCommerce routes are unaffected.', 'itc-abilities-mcp' ); ?></p>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<?php foreach ( array( 'blocks', 'terms' ) as $key ) : ?>
						<div><label for="itcabmc-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $labels[ $key ] ); ?></strong></label>
							<textarea class="large-text" id="itcabmc-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" rows="3" aria-describedby="itcabmc-list-help"><?php echo esc_textarea( $controls[ $key ] ); ?></textarea>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="description" id="itcabmc-list-help"><?php esc_html_e( 'Enter one block type (such as agency/lead) or exact phrase per line. Use up to 32 unique lines per list and 120 characters per line. Copied policies include phrases, so use public wording only.', 'itc-abilities-mcp' ); ?></p>
				<button type="submit" class="button"><?php esc_html_e( 'Preview changes', 'itc-abilities-mcp' ); ?></button>
			</form>
			<details class="itcabmc-template itcabmc-connection" <?php echo 'import' === $step ? 'open' : ''; ?>>
				<summary><?php esc_html_e( 'Reuse a protection policy', 'itc-abilities-mcp' ); ?></summary>
				<form method="post" action="<?php echo esc_url( $url ); ?>">
					<input type="hidden" name="itcabmc_preview" value="import">
					<?php wp_nonce_field( self::action( 'import', $saved ), 'itcabmc_import_nonce', false ); ?>
					<p><?php esc_html_e( 'Copy the saved settings and lists to another site. Permissions, accounts and connections stay on this site. Review any client wording before sharing.', 'itc-abilities-mcp' ); ?></p>
					<label for="itcabmc-protection-export"><?php esc_html_e( 'Saved protection policy', 'itc-abilities-mcp' ); ?></label>
					<p class="itcabmc-actions" data-mcp-copy>
						<input type="text" id="itcabmc-protection-export" class="large-text code" readonly value="<?php echo esc_attr( self::document( $saved ) ); ?>">
						<button type="button" class="button" hidden><?php esc_html_e( 'Copy saved policy', 'itc-abilities-mcp' ); ?></button>
						<span role="status" data-copied="<?php esc_attr_e( 'Saved policy copied.', 'itc-abilities-mcp' ); ?>" data-failed="<?php esc_attr_e( 'Copy the selected policy text.', 'itc-abilities-mcp' ); ?>"></span>
					</p>
					<label for="itcabmc-protection-import"><?php esc_html_e( 'Protection policy from another site', 'itc-abilities-mcp' ); ?></label>
					<textarea id="itcabmc-protection-import" class="large-text code" name="itcabmc_document" rows="3" maxlength="32768" required spellcheck="false"></textarea>
					<p><button type="submit" class="button"><?php esc_html_e( 'Preview pasted policy', 'itc-abilities-mcp' ); ?></button></p>
				</form>
			</details>
		</section>
		<?php
	}
}
