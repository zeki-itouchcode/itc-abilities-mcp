<?php
/**
 * Plugin Name: ITC Abilities MCP
 * Description: Connect assistants to selected WordPress abilities through browser approval.
 * Version: 0.1.0-beta.5
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Requires Plugins: mcp-adapter
 * Author: iTouchCode
 * License: GPL-3.0-or-later
 * Text Domain: itc-abilities-mcp
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-account-access.php';
require_once __DIR__ . '/includes/class-ability-access.php';
require_once __DIR__ . '/includes/class-media-review.php';
require_once __DIR__ . '/includes/class-media-review-page.php';
require_once __DIR__ . '/includes/class-client-registry.php';
require_once __DIR__ . '/includes/class-connection-policy.php';
require_once __DIR__ . '/includes/class-readiness.php';
require_once __DIR__ . '/includes/class-settings.php';

add_action( 'plugins_loaded', [ \ItouchCode\AbilitiesMcp\ConnectionPolicy::class, 'boot' ], 20 );
\ItouchCode\AbilitiesMcp\Settings::register();
\ItouchCode\AbilitiesMcp\MediaReviewPage::register();
