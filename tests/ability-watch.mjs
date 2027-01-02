// Copy beside playground/site.mjs and reading-time.php in an isolated offline Playground.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {handler, install, php, run} from './site.mjs';

assert.ok(await install('mcp-adapter.0.7.4.zip', 'mcp-adapter'));
assert.ok(await install('candidate.zip', 'itc-abilities-mcp'));
const name = 'reading-time-example/estimate';
const file = '/wordpress/wp-content/plugins/reading-time.php';
const source = readFileSync('reading-time.php', 'utf8');
const {cookie, wp, adapter, version} = await run(String.raw`
  update_option('permalink_structure','/%postname%/');
  $expires = time()+3600;
  $token = WP_Session_Tokens::get_instance(1)->create($expires);
  $cookie = SECURE_AUTH_COOKIE.'='.rawurlencode(wp_generate_auth_cookie(1,$expires,'secure_auth',$token))
    .'; '.LOGGED_IN_COOKIE.'='.rawurlencode(wp_generate_auth_cookie(1,$expires,'logged_in',$token));
  echo json_encode(['cookie'=>$cookie, 'wp'=>get_bloginfo('version'), 'adapter'=>WP\MCP\Core\McpAdapter::VERSION, 'version'=>PHP_VERSION]);
`);
assert.equal(wp, '7.2');
assert.equal(adapter, '0.7.4');
async function page(path, body, expected = 200) {
  const request = {url:'/wp-admin/' + path, headers:{cookie}, method:body ? 'POST' : 'GET'};
  if (body) {
    request.headers['content-type'] = 'application/x-www-form-urlencoded';
    request.body = Buffer.from(new URLSearchParams(body).toString());
  }
  const response = await handler.request(request);
  assert.equal(response.httpStatusCode, expected, 'Unexpected status on ' + path);
  return response.text;
}
const overview = () => page('admin.php?page=itcabmc');
const review = (html, expected = 302) => {
  const nonce = html.match(/name="itcabmc_watch_nonce" value="([^"]+)"/)?.[1];
  assert.ok(nonce, 'Review form on Overview');
  return page('admin-post.php', {action:'itcabmc_review_abilities', itcabmc_watch_nonce:nonce}, expected);
};

assert.ok(!(await page('plugins.php')).includes('Review ability changes'));
assert.ok(await run("echo json_encode((bool)get_option('itcabmc_ability_watch_v1'));"));
assert.ok((await overview()).includes('No changes to registered abilities'));
const settings = await page('admin.php?page=itcabmc-settings');
assert.ok(settings.includes('Reviewed Adapter builds') && settings.includes('0.7.4') && settings.includes('Product research and sharing preferences'));
const menu = settings.match(/<li[^>]*id="toplevel_page_itcabmc"[\s\S]*?<\/ul>/)?.[0];
assert.ok(menu?.includes('Permissions') && menu.includes('Requests') && menu.includes('Activity') && menu.includes('Settings'));
assert.ok(menu.indexOf('Requests') < menu.indexOf('Activity') && !menu.includes('Product research'));
assert.ok((await page('admin.php?page=itcabmc-research')).includes('Sharing is off'));
php.writeFile(file, source);
assert.ok(await run(`
  require_once ABSPATH.'wp-admin/includes/plugin.php';
  echo json_encode(!is_wp_error(activate_plugin('reading-time.php')));
`));
assert.ok((await page('plugins.php')).includes('Review ability changes'));
const added = await overview();
assert.ok(added.includes('Added</strong> <code>' + name));
assert.deepEqual(await run(String.raw`
  $ability = wp_get_ability('${name}');
  $id = wp_insert_user(['user_login'=>'reader-test','user_pass'=>wp_generate_password(40),'role'=>'subscriber']);
  wp_set_current_user($id);
  $denied = $ability->execute(['words'=>401]);
  $id = wp_insert_user(['user_login'=>'writer-test','user_pass'=>wp_generate_password(40),'role'=>'editor']);
  wp_set_current_user($id);
  $input = ['ability_name'=>'${name}','parameters'=>['words'=>401]];
  $tool = wp_get_ability('mcp-adapter/execute-ability');
  echo json_encode([
    I\AbilityContract::issues($ability), I\AbilityContract::inspect($ability),
    is_wp_error($denied), $ability->execute($input['parameters']),
    is_wp_error($ability->execute(['words'=>0])), is_wp_error($tool->execute($input))
  ]);
`), [[], {type:'tool', mcp_public:false, adapter_public:false, itc_eligible:false,
  readonly:true, destructive:false, idempotent:true, required_capabilities:['edit_posts']},
  true, {minutes:3}, true, true]);
// All credentials are temporary, synthetic and confined to this in-memory site.
const credentials = await run(`
  $id = get_user_by('login','writer-test')->ID;
  $app = WP_Application_Passwords::create_new_application_password($id,['name'=>'Reading time test']);
  if (is_wp_error($app)) throw new Exception('Cannot create test account session');
  echo json_encode(base64_encode('writer-test:'.$app[0]));
`);
let session;
let id = 0;
async function request(method, params) {
  const headers = {authorization:'Basic ' + credentials, 'content-type':'application/json', accept:'application/json, text/event-stream'};
  if (session) headers['mcp-session-id'] = session;
  const response = await handler.request({
    url:'/wp-json/mcp/mcp-adapter-default-server', method:'POST', headers,
    body:Buffer.from(JSON.stringify({jsonrpc:'2.0', id:++id, method, params})),
  });
  assert.equal(response.httpStatusCode, 200);
  session ??= response.headers['mcp-session-id']?.[0];
  const {result} = JSON.parse(response.text);
  assert.ok(result && !result.isError, method);
  return result.structuredContent;
}
const call = (action, args) => request('tools/call', {name:'mcp-adapter-' + action, arguments:args});
const discovers = async () => (await call('discover-abilities', {})).abilities.some(row => row.name === name);
await request('initialize', {protocolVersion:'2025-06-18', capabilities:{}, clientInfo:{name:'reading-time-test', version:'1'}});
assert.ok(session);
assert.equal(await discovers(), false);
await review(added);
assert.ok((await overview()).includes('No changes to registered abilities'));

// Simulate replacing the provider file. A new request must see the new declarations.
php.writeFile(file, source.replace("defined( 'ABSPATH' ) || exit;", "define( 'READING_TIME_EXAMPLE_PUBLIC', true );"));
assert.equal(await discovers(), true);
assert.deepEqual(await call('execute-ability', {ability_name:name, parameters:{words:401}}), {success:true, data:{minutes:3}});
const changed = await overview();
assert.ok(changed.includes('Changed</strong> <code>' + name));
assert.ok(changed.includes('Default Adapter public flag <strong>No → Yes'));
assert.deepEqual(await run(String.raw`
  wp_set_current_user(get_user_by('login','writer-test')->ID);
  $ability=wp_get_ability('${name}');
  $tool=wp_get_ability('mcp-adapter/execute-ability');
  $input=['ability_name'=>'${name}','parameters'=>['words'=>401]];
  echo json_encode([I\AbilityContract::inspect($ability)['adapter_public'], I\ConnectionPolicy::eligible($ability), $tool->execute($input)]);
`), [true, false, {success:true, data:{minutes:3}}]);

assert.ok(await run(`
  require_once ABSPATH.'wp-admin/includes/plugin.php';
  deactivate_plugins('reading-time.php');
  echo json_encode(!is_plugin_active('reading-time.php'));
`));
assert.equal(await discovers(), false);
await review(changed, 409);
const removed = await overview();
assert.ok(removed.includes('Removed</strong> <code>' + name));
await review(removed);
assert.ok(!(await page('plugins.php')).includes('Review ability changes'));
console.log(`PASS WordPress ${wp}, PHP ${version}, Adapter ${adapter}: native sample, permissions, Adapter helper and HTTP, Overview, Plugins and review POST`);
process.exit(0);
