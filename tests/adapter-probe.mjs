// Run beside playground/site.mjs in a disposable, offline Playground only.
import assert from 'node:assert/strict';
import {handler, install, php, run} from './site.mjs';

const version = process.argv[2];
assert.match(version, /^0\.7\.[1-9][0-9]{0,8}$/);
assert.ok(await install(`mcp-adapter.${version}.zip`, 'mcp-adapter'));
assert.ok(await install('candidate.zip', 'itc-abilities-mcp'));
assert.deepEqual(await run(String.raw`
  update_option('permalink_structure','/%postname%/');
  update_option(I\ConnectionPolicy::ENABLED,1);
  echo json_encode([get_bloginfo('version'),WP\MCP\Core\McpAdapter::VERSION,I\Readiness::problems()]);
`), ['7.2', version, []]);

// Seed a disposable Editor connection. No account data or credentials leave this process.
const draft = 'itcabmc-content/create-draft-post';
const publish = 'itcabmc-content/publish-post';
const {user, token} = await run(String.raw`
  $id=wp_insert_user(['user_login'=>'adapter-probe','user_pass'=>wp_generate_password(40),'role'=>'editor']);
  if(!user_can($id,'publish_posts')) throw new Exception('Editor fixture');
  I\AbilityAccess::save_user_override($id,['${draft}','${publish}']);
  $client=I\ClientRegistry::site_client_id('mcp-remote');
  $app=WP_Application_Passwords::create_new_application_password($id, [
    'name'=>'Adapter probe','app_id'=>I\ClientRegistry::application_id($client)
  ]);
  $uuid=$app[1]['uuid'];
  I\AccountAccess::record_session($id,$uuid,I\AccountAccess::authorization_state($id));
  update_user_meta($id,I\ConnectionPolicy::grant_key($uuid),I\AbilityAccess::selection(['${draft}']));
  $token=WPMedia\MCP\OAuth\Auth\JWT::encode([
    'iss'=>home_url(),'aud'=>I\ConnectionPolicy::endpoint(),'sub'=>(string)$id,
    'app_pass_id'=>$uuid,'client_id'=>$client,'scope'=>'mcp','iat'=>time(),'exp'=>time()+1800
  ],WPMedia\MCP\OAuth\Auth\SecretManager::get_secret());
  echo json_encode(['token'=>$token,'user'=>$id]);
`);
assert.ok(Number.isSafeInteger(user) && user > 1);

let session, sequence = 0;
async function request(method, params, status = 200) {
  const response = await handler.request({
    url: '/wp-json/mcp/mcp-oauth-server', method: 'POST',
    headers: {
      'content-type': 'application/json', accept: 'application/json, text/event-stream',
      authorization: 'Bearer ' + token, ...(session ? {'mcp-session-id': session} : {})
    },
    body: Buffer.from(JSON.stringify({jsonrpc:'2.0', id:++sequence, method, params}))
  });
  assert.equal(response.httpStatusCode, status);
  session ??= response.headers['mcp-session-id']?.[0];
  const body = JSON.parse(response.text);
  if (status === 403) assert.equal(body.code, 'itcabmc_denied');
  if (status === 200) assert.ok(body.result && !body.result.isError);
  return body.result?.structuredContent;
}
const call = (action, args, status) => request('tools/call',
  {name:'mcp-adapter-' + action, arguments:args}, status);
const create = status => call('execute-ability',
  {ability_name:draft, parameters:{title:'Adapter probe', content:'Test draft'}}, status);

await request('initialize', {protocolVersion:'2025-06-18', capabilities:{}, clientInfo:{name:'probe', version:'1'}});
assert.ok(session);
const discovery = await call('discover-abilities', {});
assert.deepEqual(discovery.abilities.map(item => item.name), [draft]);
await call('get-ability-info', {ability_name:draft});
await call('get-ability-info', {ability_name:publish}, 403);
const created = await create(200);
assert.equal(created.success, true);
const id = created.data.id;
assert.ok(Number.isSafeInteger(id) && id > 0);
await call('execute-ability', {ability_name:publish, parameters:{id}}, 403);
assert.deepEqual(await run(String.raw`
  I\AbilityAccess::save_user_override(${user},[]);
  $post=get_post(${id});
  echo json_encode([$post->post_status,(int)$post->post_author]);
`), ['draft', user]);
await create(403);
// Expiry must not fall through to the user's earlier publishing grant.
const scope = String.raw`
  wp_set_current_user(1);
  $u=${user};
  $uuid=WP_Application_Passwords::get_user_application_passwords($u)[0]['uuid'];
`;
assert.ok(await run(scope+String.raw`
  $names=array_merge(I\WorkTools::names(),['${publish}','${draft}']);
  I\AbilityAccess::save_user_override($u,$names);
  if(true!==I\WorkQueue::save_grant($u,$uuid,I\AbilityAccess::selection($names))) throw new Exception('grant');
  $job=I\WorkQueue::assign($u,$uuid,[${id}],'inspect',5,'','Review draft');
  echo json_encode(!is_wp_error($job));
`));
const inspect = status => call('execute-ability', {ability_name:'itc-work/inspect',parameters:{id}},status);
assert.equal((await inspect(200)).success,true);
await create(403);
assert.ok(await run(scope+String.raw`
  $job=I\WorkQueue::scope($u,$uuid);
  $job['expires']=time()-1;
  $key='itcabmc_work_'.hash('sha256',get_current_blog_id().':'.$u.':'.$uuid);
  echo json_encode(update_option($key,$job,false) && user_can($u,'publish_posts'));
`));
await inspect(403);
await create(403);
assert.deepEqual((await call('discover-abilities',{})).abilities,[]);
assert.equal(await run(`
  $uuid=WP_Application_Passwords::get_user_application_passwords(${user})[0]['uuid'];
  echo json_encode(WP_Application_Passwords::delete_application_password(${user},$uuid));
`), true);
await call('discover-abilities', {}, 401);
// Mutate only the in-memory installation. Both holds must stop the OAuth bootstrap.
const root = '/wordpress/wp-content/plugins/mcp-adapter/';
const header = root + 'mcp-adapter.php';
const original = php.readFileAsText(header);
async function hold(reason) {
  assert.deepEqual(await run(String.raw`
    echo json_encode([I\Readiness::adapter_problem(),apply_filters('wpmedia_mcp_oauth_server_enabled',true),
      has_filter('mcp_adapter_pre_tool_call',[I\ConnectionPolicy::class,'check_tool'])]);
  `), [reason, false, false]);
}
php.writeFile(header, original.replace(/(\* Version:\s+)\S+/, (_, prefix) => prefix + '0.8.0'));
await hold('version');
php.writeFile(header, original);
const core = root + 'includes/Core/McpAdapter.php';
php.writeFile(core, php.readFileAsText(core) + '\n// Verification fixture\n');
await hold('contract');
console.log(`PASS Adapter ${version} on WordPress 7.2`);
process.exit(0);
