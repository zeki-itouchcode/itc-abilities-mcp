<?php
/**
 * Plugin Name: ITC Abilities MCP
 * Description: Let AI assistants use reviewed WordPress editorial abilities, with browser sign-in, roles and an activity log.
 * Version: 1.0.2
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Requires Plugins: mcp-adapter
 * Author: iTouchCode
 * Author URI: https://itouchcode.com/
 * Plugin URI: https://github.com/zeki-itouchcode/itc-abilities-mcp
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * License: GPL-3.0-or-later
 * Text Domain: itc-abilities-mcp
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-prefix-upgrade.php';
require_once __DIR__ . '/includes/class-request.php';
require_once __DIR__ . '/includes/class-site-context.php';
require_once __DIR__ . '/includes/class-network-settings.php';
require_once __DIR__ . '/includes/class-account-access.php';
require_once __DIR__ . '/includes/class-content-change.php';
require_once __DIR__ . '/includes/class-draft-abilities.php';
require_once __DIR__ . '/includes/class-editorial-scope.php';
require_once __DIR__ . '/includes/class-ability-access.php';
require_once __DIR__ . '/includes/class-levels.php';
require_once __DIR__ . '/includes/class-ability-picker.php';
require_once __DIR__ . '/includes/class-editorial-activity.php';
require_once __DIR__ . '/includes/class-activity.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-client-registry.php';
require_once __DIR__ . '/includes/class-connection-policy.php';
require_once __DIR__ . '/includes/class-readiness.php';
require_once __DIR__ . '/includes/class-role-template.php';
require_once __DIR__ . '/includes/class-assistant-guide.php';
require_once __DIR__ . '/includes/class-personal-access.php';
require_once __DIR__ . '/includes/class-settings.php';

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! \ItouchCode\AbilitiesMcp\PrefixUpgrade::ready() ) {
			add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false', PHP_INT_MAX );
			add_action( 'admin_notices', array( \ItouchCode\AbilitiesMcp\PrefixUpgrade::class, 'notice' ) );
			return;
		}
		add_action( 'admin_init', array( \ItouchCode\AbilitiesMcp\NetworkSettings::class, 'register_admin' ) );
		add_action( 'plugins_loaded', array( \ItouchCode\AbilitiesMcp\NetworkSettings::class, 'register' ) );
		add_action( 'plugins_loaded', array( \ItouchCode\AbilitiesMcp\ConnectionPolicy::class, 'boot' ), 20 );
		\ItouchCode\AbilitiesMcp\PersonalAccess::register();
		\ItouchCode\AbilitiesMcp\Settings::register();
		\ItouchCode\AbilitiesMcp\Admin::register();
		\ItouchCode\AbilitiesMcp\DraftAbilities::register();
	},
	0
);
