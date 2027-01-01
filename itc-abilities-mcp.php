<?php
/**
 * Plugin Name: ITC Abilities MCP
 * Description: Control which WordPress actions AI assistants can use. Assign selected content, review proposed edits and revoke access.
 * Version: 1.4.0
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Requires Plugins: mcp-adapter
 * Author: iTouchCode
 * Author URI: https://itouchcode.com/
 * Plugin URI: https://github.com/zeki-itouchcode/itc-abilities-mcp
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * License: GPL-3.0-or-later
 * Text Domain: itc-abilities-mcp
 * Domain Path: /languages
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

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
require_once __DIR__ . '/includes/class-repeat-study.php';
require_once __DIR__ . '/includes/class-protection-policy.php';
require_once __DIR__ . '/includes/class-content-protection.php';
require_once __DIR__ . '/includes/class-store-protection.php';
require_once __DIR__ . '/includes/class-adapter-limits.php';
require_once __DIR__ . '/includes/class-permission-hint.php';
require_once __DIR__ . '/includes/class-adapter-screen.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-client-registry.php';
require_once __DIR__ . '/includes/class-connection-policy.php';
require_once __DIR__ . '/includes/class-adapter-policy.php';
require_once __DIR__ . '/includes/class-readiness.php';
require_once __DIR__ . '/includes/class-role-template.php';
require_once __DIR__ . '/includes/class-assistant-guide.php';
require_once __DIR__ . '/includes/class-personal-access.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-block-review.php';
require_once __DIR__ . '/includes/class-work-queue.php';
require_once __DIR__ . '/includes/class-provider-checks.php';
require_once __DIR__ . '/includes/class-work-tools.php';
require_once __DIR__ . '/includes/class-access-requests.php';
require_once __DIR__ . '/includes/class-work-admin.php';
require_once __DIR__ . '/includes/class-guided-setup.php';
require_once __DIR__ . '/includes/class-ability-contract.php';
require_once __DIR__ . '/includes/class-ability-watch.php';
require_once __DIR__ . '/includes/class-access-check.php';
\ItouchCode\AbilitiesMcp\ProtectionPolicy::register();
\ItouchCode\AbilitiesMcp\ContentProtection::register();
\ItouchCode\AbilitiesMcp\AbilityWatch::register();
\ItouchCode\AbilitiesMcp\AccessCheck::register();
\ItouchCode\AbilitiesMcp\WorkTools::register();
\ItouchCode\AbilitiesMcp\WorkAdmin::register();
\ItouchCode\AbilitiesMcp\GuidedSetup::register();

add_action( 'admin_init', array( \ItouchCode\AbilitiesMcp\NetworkSettings::class, 'register_admin' ) );
add_action( 'plugins_loaded', array( \ItouchCode\AbilitiesMcp\NetworkSettings::class, 'register' ) );
add_action( 'plugins_loaded', array( \ItouchCode\AbilitiesMcp\ConnectionPolicy::class, 'boot' ), 20 );
\ItouchCode\AbilitiesMcp\PersonalAccess::register();
\ItouchCode\AbilitiesMcp\Settings::register();
\ItouchCode\AbilitiesMcp\Admin::register();
\ItouchCode\AbilitiesMcp\DraftAbilities::register();
\ItouchCode\AbilitiesMcp\AdapterLimits::register();
\ItouchCode\AbilitiesMcp\AdapterScreen::register();

\ItouchCode\AbilitiesMcp\RepeatStudy::register();
register_deactivation_hook( __FILE__, array( \ItouchCode\AbilitiesMcp\RepeatStudy::class, 'stop' ) );
