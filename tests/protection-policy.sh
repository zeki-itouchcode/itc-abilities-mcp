#!/bin/bash
# Prepared Mac only. Test a temporary clone of the local SQLite WordPress fixture.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
source_site=dist/site/wordpress
test -f "$source_site/.itc-lab"
test -f "$source_site/wp-content/db.php"
test -f vendor/autoload.php
lab=$(mktemp -d "$PWD/dist/protection-test.XXXXXXXX")
trap 'rm -rf -- "$lab"' EXIT
cp -cR "$source_site" "$lab/"
wp="$lab/wordpress"
plugin="$wp/wp-content/plugins/itc-abilities-mcp"
cp -R includes assets vendor itc-abilities-mcp.php "$plugin/"
touch "$wp/.itc-protection-test"
export HOME="$lab"
sandbox-exec -p '(version 1)(allow default)(deny network*)(deny process-fork)' "$(command -v php)" -d memory_limit=512M -r '
require "tests/completion-guard.php";
$_SERVER["HTTP_HOST"] = "pilot.invalid";
$_SERVER["REQUEST_URI"] = "/wp-admin/admin.php?page=itcabmc-settings";
$_SERVER["REQUEST_METHOD"] = "GET";
define( "WP_ADMIN", true );
require $argv[1] . "/wp-load.php";
require_once ABSPATH . "wp-admin/includes/admin.php";
require "tests/protection-policy.php";
protection_request( [], "GET" );
$_GET["page"] = \ItouchCode\AbilitiesMcp\Admin::SETTINGS;
\ItouchCode\AbilitiesMcp\ProtectionPolicy::assets();
\ItouchCode\AbilitiesMcp\Settings::assets( "itc-mcp_page_itcabmc-settings" );
check_protection( wp_style_is( "itcabmc-protections" ) && wp_script_is( "itcabmc-admin" ), "Settings stylesheet and copy control" );
ob_start();
\ItouchCode\AbilitiesMcp\Admin::render_settings();
$screen = ob_get_clean();
check_protection( 1 === substr_count( $screen, "id=\"itcabmc-protections\"" ) && str_contains( $screen, "itcabmc-protection-export" ), "Settings integration" );
echo "PASS WordPress " . get_bloginfo( "version" ) . " Settings integration.\n";
check_protection( has_action( "enqueue_block_editor_assets", [ \ItouchCode\AbilitiesMcp\ContentProtection::class, "editor" ] ) !== false, "Block editor integration" );
$handle = "itcabmc-protect-block";
set_current_screen( "dashboard" );
\ItouchCode\AbilitiesMcp\ContentProtection::editor();
check_protection( ! wp_script_is( $handle ), "No toggle on dashboard" );
$admin = get_current_user_id();
set_current_screen( "page" );
wp_set_current_user( 0 );
\ItouchCode\AbilitiesMcp\ContentProtection::editor();
check_protection( ! wp_script_is( $handle ), "No toggle without administrator access" );
wp_set_current_user( $admin );
\ItouchCode\AbilitiesMcp\ContentProtection::editor();
check_protection( wp_script_is( $handle ) && str_contains( wp_scripts()->get_data( $handle, "data" ), "Protect from ITC edits" ), "Page editor loads localized toggle" );
echo "PASS localized administrator control in the block editor.\n";
$checks_finished = true;
' "$wp"
