import {bootWordPressAndRequestHandler} from '@wp-playground/wordpress';
import {loadNodeRuntime} from '@php-wasm/node';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const file = path => new File([readFileSync(path)],path.split('/').pop());
export const handler = await bootWordPressAndRequestHandler({
  siteUrl:'https://demo.invalid', phpVersion:'8.4', maxPhpInstances:1, cookieStore:false,
  createPhpRuntime:()=>loadNodeRuntime('8.4',{emscriptenOptions:{processId:1}}),
  wordPressZip:file('wordpress.zip'),
  sqliteIntegrationPluginZip:file('node_modules/@wp-playground/cli/sqlite-database-integration.zip'),
  constants:{WP_DEBUG:false,WP_DEBUG_LOG:false,DISABLE_WP_CRON:true,WP_HTTP_BLOCK_EXTERNAL:true}
});
export const php = await handler.getPrimaryPhp();
export async function run(code){
  const res=await php.run({$_SERVER:{HTTPS:'on',HTTP_HOST:'demo.invalid',SERVER_PORT:'443'},code:'<?php use ItouchCode\\AbilitiesMcp as I; require "/wordpress/wp-load.php"; '+code});
  if(res.errors) throw new Error('PHP diagnostics during the isolated run');
  return JSON.parse(res.text);
}

export async function install(archive, slug){
  php.writeFile('/tmp/plugin.zip', readFileSync(archive));
  assert.match(slug,/^[a-z0-9-]+$/);
  return run(`
    require_once ABSPATH.'wp-admin/includes/plugin.php';
    $z=new ZipArchive;
    if (true!==$z->open('/tmp/plugin.zip') || !$z->extractTo(WP_PLUGIN_DIR)) throw new Exception('archive');
    $z->close();
    $main=array_keys(get_plugins('/${slug}'));
    if(count($main)!==1) throw new Exception('entry point');
    $file='${slug}/'.$main[0];
    $r=activate_plugin($file);
    echo json_encode(!is_wp_error($r) && is_plugin_active($file));
  `);
}
