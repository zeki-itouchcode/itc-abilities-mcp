<?php
/** Offline registration-contract test. Pass the plugin root and the provider directories as arguments. */
namespace ItouchCode\Forms {
	final class DraftPlanner { public static function properties(): array { return []; } }
	final class FormTemplates { public static function template_catalog(): array { return [ "contact" => [] ]; } }
	final class Assistants { public static function enabled(): bool { return true; } }
	final class FormDefinition { public static function templates(): array { return [ 'contact' => [] ]; } }
}
namespace ITC_MediaWorkspace\Abilities {
	final class Assistant_Settings {
		const ENABLED = 'itc_mw_assistant_abilities';
		const ADMIN_BATCH = 10;
		public static function enabled(): bool { return true; }
	}
}
namespace {
	use ItouchCode\AbilitiesMcp\ConnectionPolicy;
	use ItouchCode\AbilitiesMcp\EditorialScope;
	$root = $argv[1] ?? dirname( __DIR__ );
	foreach ( [ 'content-change', 'draft-abilities', 'editorial-scope', 'ability-access', 'connection-policy' ] as $file ) {
		require $root . '/includes/class-' . $file . '.php';
	}
	class WP_Ability {
		protected $execute_callback;
		protected $permission_callback;
		public function __construct( private string $name, private array $args ) {
			$this->execute_callback = $args['execute_callback'];
			$this->permission_callback = $args['permission_callback'];
		}
		public function get_name(): string { return $this->name; }
		public function get_meta(): array { return $this->args['meta']; }
	}
	final class WP_Abilities_Registry {
		public function register( $name, $args ) { return wp_register_ability( $name, $args ); }
	}
	function wp_register_ability( $name, $args ) {
		$GLOBALS['registrations'][$name] = $args;
		return new WP_Ability( $name, $args );
	}
	function __( $s, $domain ) { return $s; }
	function get_file_data( $file, $headers ) {
		preg_match( '/^ \* Version:\s*(\S+)/m', file_get_contents( $file ), $match );
		return [ 'version' => $match[1] ?? '' ];
	}
	function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? true; }
	function wp_get_ability( $name ) {
		$args = $GLOBALS['registrations'][$name] ?? null;
		return $args ? new WP_Ability( $name, $args ) : null;
	}
	function get_post_type_object( $type ) { return (object) [ 'cap' => (object) [ 'create_posts' => 'post' === $type ? 'edit_posts' : 'edit_pages' ], 'labels' => (object) [ 'singular_name' => $type ] ]; }
	function get_post_types( $args ) { return [ 'custom' => 'custom' ]; }
	function add_action( ...$args ) {}
	function get_post_status( $id ) { return 100 === $id ? 'draft' : 'publish'; }
	function check( $condition, $why ) { if ( ! $condition ) { throw new \RuntimeException( $why ); } }
	\ItouchCode\AbilitiesMcp\DraftAbilities::abilities( new WP_Abilities_Registry() );
	$expected = array_fill_keys( EditorialScope::legacy_names( array_keys( $GLOBALS['registrations'] ) ), true );
	check( 8 === count( $expected ), 'Expected four post and four page operations.' );
	check( [] === EditorialScope::legacy_names( [ 'itc-forms/create-form', 'unrelated/tool' ] ), 'A third-party grant from before the review must be reselected.' );

	if ( isset( $argv[2] ) ) {
		define( 'WP_PLUGIN_DIR', $argv[2] );
		require WP_PLUGIN_DIR . '/itc-forms/includes/integrations/class-mcp-server.php';
		\ItouchCode\Forms\McpServer::register_abilities();
		foreach ( [ 'media', 'duplicate' ] as $kind ) {
			require WP_PLUGIN_DIR . '/itc-media-workspace/includes/abilities/class-' . $kind . '-abilities.php';
		}
		( new \ReflectionClass( \ITC_MediaWorkspace\Abilities\Media_Abilities::class ) )->newInstanceWithoutConstructor()->register_abilities();
		( new \ReflectionClass( \ITC_MediaWorkspace\Abilities\Duplicate_Abilities::class ) )->newInstanceWithoutConstructor()->register();
		$media = [ 'itc-media-workspace/find-images-missing-alt','itc-media-workspace/update-image-text','itc-media-workspace/list-duplicate-files' ];
		$forms = [ 'itc-forms/list-field-types','itc-forms/list-templates','itc-forms/list-forms','itc-forms/get-form','itc-forms/check-form','itc-forms/create-form','itc-forms/add-field' ];
		$local_only = isset( $GLOBALS['registrations']['itc-forms/simulate-form'] );
		if ( $local_only ) {
			foreach ( [ 'itc-forms/simulate-form', 'itc-forms/create-draft', 'itc-forms/list-templates' ] as $private ) {
				check( isset( $GLOBALS['registrations'][$private] ) && ! ConnectionPolicy::eligible( wp_get_ability( $private ) ), 'Local Forms ability exposed: ' . $private );
			}
		}
		foreach ( $local_only ? $media : array_merge( $media, $forms ) as $name ) {
			check( isset( $GLOBALS['registrations'][$name] ), $name );
			$expected[$name] = true;
		}
		$key = \ItouchCode\AbilitiesMcp\AbilityAccess::role_key( 'administrator' );
		$reviewed = $local_only ? $media[0] : 'itc-forms/create-form';
		$old = [ 'itcabmc-content/edit-draft-post', $reviewed, 'itc-forms/set-retention' ];
		$GLOBALS['options'][$key] = $old;
		check( [ 'itcabmc-content/edit-draft-post' ] === \ItouchCode\AbilitiesMcp\AbilityAccess::defaults( 'administrator' ), 'Existing admin grants must lose legacy provider actions.' );
		$GLOBALS['options'][$key] = \ItouchCode\AbilitiesMcp\AbilityAccess::selection( $old );
		check( [ 'itcabmc-content/edit-draft-post', $reviewed ] === \ItouchCode\AbilitiesMcp\AbilityAccess::defaults( 'administrator' ), 'Fresh admin approval restores the reviewed provider operation only.' );
		$wrong = new WP_Ability( $reviewed, $GLOBALS['registrations'][ $local_only ? $media[1] : 'itc-forms/set-retention' ] );
		check( ! ConnectionPolicy::eligible( $wrong ), 'A different callback from the same provider file must be refused.' );
	}
	foreach ( $GLOBALS['registrations'] as $name => $args ) {
		check( isset( $expected[$name] ) === ConnectionPolicy::eligible( new WP_Ability( $name, $args ) ), $name );
	}
	$wrong = new WP_Ability( 'itcabmc-content/edit-draft-post', $GLOBALS['registrations']['itcabmc-content/publish-post'] );
	check( ! ConnectionPolicy::eligible( $wrong ), 'Reject a mismatched built-in operation.' );
	check( EditorialScope::permits_input( 'itc-media-workspace/update-image-text', [ 'field' => 'alt_text' ] ), 'Alt text allowed.' );
	check( ! EditorialScope::permits_input( 'itc-media-workspace/update-image-text', [ 'field' => 'title' ] ), 'Other fields denied.' );
	check( EditorialScope::permits_input( 'itc-forms/add-field', [ 'form_id' => 100 ] ), 'Draft field allowed.' );
	check( ! EditorialScope::permits_input( 'itc-forms/add-field', [ 'form_id' => 100, 'confirm' => 'example' ] ), 'Confirmation input denied.' );
	check( ! EditorialScope::permits_input( 'itc-forms/add-field', [ 'form_id' => 101 ] ), 'Published form change denied.' );
	echo count( $expected ) . " reviewed registrations verified.\n";
}
