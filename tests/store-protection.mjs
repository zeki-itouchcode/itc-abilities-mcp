// Run with bash tests/store-protection.sh [--with-11.3.1].
import assert from 'node:assert/strict';
import {handler, install, php, run} from './site.mjs';

const archive = process.argv[2];
const query = 'woocommerce/products-query';
const remove = 'woocommerce/product-delete';
const info = 'mcp-adapter-get-ability-info';
const execute = 'mcp-adapter-execute-ability';
const isStore = name => name.startsWith('woocommerce/');
const setMode = async mode => assert.equal(await run(String.raw`
  update_option(I\ProtectionPolicy::OPTION, array_replace(I\ProtectionPolicy::current(), ['store'=>'${mode}']), false);
  echo json_encode(I\ProtectionPolicy::current()['store']);
`), mode);

assert.ok(await install('mcp-adapter.0.7.4.zip', 'mcp-adapter'));
assert.ok(await install('candidate.zip', 'itc-abilities-mcp'));
assert.ok(await install(archive, 'woocommerce'));

const setup = await run(String.raw`
  wp_set_current_user(1);
  update_option('permalink_structure','/%postname%/');
  $subscriber = wp_insert_user(['user_login'=>'shop-reader','user_pass'=>wp_generate_password(40),'role'=>'subscriber']);
  $product = new WC_Product_Simple();
  $product->set_name('Isolated test product');
  $product->set_status('draft');
  $product_id = $product->save();
  $credentials = static function($id) {
    $app = WP_Application_Passwords::create_new_application_password($id, ['name'=>'Store protection test']);
    if (is_wp_error($app)) throw new Exception('Synthetic account setup failed');
    return base64_encode(get_userdata($id)->user_login.':'.$app[0]);
  };
  $ability = wp_get_ability(I\StoreProtection::QUERY);
  echo json_encode([
    'wp'=>get_bloginfo('version'), 'adapter'=>WP\MCP\Core\McpAdapter::VERSION, 'wc'=>WC_VERSION,
    'mode'=>I\ProtectionPolicy::current()['store'], 'strict'=>I\AdapterLimits::active(),
    'reviewed'=>I\StoreProtection::reviewed_query(), 'oauth'=>I\ConnectionPolicy::eligible($ability),
    'hint'=>I\PermissionHint::describe($ability, get_role('subscriber')),
    'canDelete'=>wp_get_ability('woocommerce/product-delete')->check_permissions(['id'=>$product_id,'force'=>true]) === true,
    'product'=>$product_id, 'admin'=>$credentials(1), 'subscriber'=>$credentials($subscriber)
  ]);
`);
assert.equal(setup.wp, '7.2');
assert.equal(setup.adapter, '0.7.4');
assert.equal(archive, 'woocommerce.' + setup.wc + '.zip');
assert.equal(setup.mode, 'unchanged');
assert.equal(setup.strict, false);
assert.equal(setup.reviewed, true);
assert.equal(setup.oauth, false);
assert.deepEqual(setup.hint, {message:'', missing:false});
assert.ok(setup.product && setup.canDelete);

async function client(authorization) {
  let session;
  let id = 0;
  async function request(method, params, denied = false) {
    const headers = {authorization:'Basic ' + authorization, 'content-type':'application/json', accept:'application/json, text/event-stream'};
    if (session) headers['mcp-session-id'] = session;
    const response = await handler.request({
      url:'/wp-json/mcp/mcp-adapter-default-server', method:'POST', headers,
      body:Buffer.from(JSON.stringify({jsonrpc:'2.0', id:++id, method, params})),
    });
    const data = JSON.parse(response.text);
    assert.equal(response.httpStatusCode, denied ? 403 : 200, method + ' ' + (params.arguments?.ability_name || params.name || ''));
    if (denied) return assert.equal(data.code, 'itcabmc_adapter_denied');
    session ??= response.headers['mcp-session-id']?.[0];
    assert.ok(data.result, method);
    return data.result;
  }
  await request('initialize', {protocolVersion:'2025-06-18', capabilities:{}, clientInfo:{name:'store-protection', version:'1'}});
  assert.ok(session);
  return request;
}
const admin = await client(setup.admin);
const call = (name, args, denied) => admin('tools/call', {name, arguments:args}, denied);
const discover = async () => (await call('mcp-adapter-discover-abilities', {})).structuredContent.abilities.map(row => row.name);
const read = {ability_name:query, parameters:{id:setup.product}};
const baseline = await discover();
assert.ok(baseline.includes(query) && baseline.includes(remove));
assert.ok(baseline.some(name => !isStore(name)));
assert.ok((await call(info, {ability_name:remove})).structuredContent);

await setMode('read');
assert.deepEqual(await discover(), baseline.filter(name => !isStore(name) || name === query));
// A misspelled namespace must not reveal hidden tool names in the Adapter's suggestions.
await call(info, {ability_name:'woocommerc/product-delete'}, true);
assert.ok((await call(info, {ability_name:query})).structuredContent);
assert.equal((await call(execute, read)).structuredContent.data.products[0].id, setup.product);
const subscriber = await client(setup.subscriber);
assert.equal((await subscriber('tools/call', {name:execute, arguments:read})).isError, true);

// Neither the review nor the site setting can supply or restore authorization.
assert.deepEqual(await run(String.raw`
  wp_set_current_user(1);
  rest_get_server();
  $server = WP\MCP\Core\McpAdapter::instance()->get_server(I\AdapterLimits::SERVER);
  $denied = static function() use ($server) {
    $args = ['ability_name'=>'${query}', 'parameters'=>['id'=>${setup.product}]];
    $catalog = I\AdapterLimits::filter_result(['abilities'=>[['name'=>'${query}']]], [], 'mcp-adapter-discover-abilities', null, $server);
    return !$catalog['abilities'] && is_wp_error(I\AdapterLimits::check($args, '${execute}', null, $server));
  };
  update_option('itcabmc_disabled_providers', ['woocommerce']);
  $results = [$denied()];
  delete_option('itcabmc_disabled_providers');
  update_option(I\AdapterLimits::BLOCKS.'administrator', ['${query}']);
  $results[] = $denied();
  delete_option(I\AdapterLimits::BLOCKS.'administrator');
  update_user_meta(1, I\AdapterLimits::personal_key(), ['${query}']);
  $results[] = $denied();
  delete_user_meta(1, I\AdapterLimits::personal_key());
  update_option(I\AdapterLimits::role_key('administrator'), ['${query}']);
  update_option(I\AdapterLimits::OPTION, 1);
  $results[] = $denied();
  delete_option(I\AdapterLimits::OPTION);
  delete_option(I\AdapterLimits::role_key('administrator'));
  $results[] = $denied();
  $other = new class { public function get_server_id(){ return 'other'; } };
  $args = ['ability_name'=>'${remove}'];
  $results[] = I\AdapterLimits::check($args, '${execute}', null, $other) === $args;
  echo json_encode($results);
`), [true, true, true, true, false, true]);

for (const mode of ['read', 'block']) {
  await setMode(mode);
  const blocked = baseline.filter(name => isStore(name) && (mode === 'block' || name !== query));
  assert.ok(blocked.includes('woocommerce/order-update-status'));
  if (setup.wc === '11.4.2') {
    for (const action of ['coupon-create', 'settings-update', 'order-delete', 'customer-update']) {
      assert.ok(blocked.includes('woocommerce/' + action), action);
    }
  }
  assert.deepEqual(await discover(), baseline.filter(name => !blocked.includes(name)));
  const checked = await run(String.raw`
    wp_set_current_user(1);
    rest_get_server();
    $server = WP\MCP\Core\McpAdapter::instance()->get_server(I\AdapterLimits::SERVER);
    $disabled = I\AdapterLimits::disabled_tools();
    $names = json_decode('${JSON.stringify(blocked)}', true);
    $passed = [];
    foreach ($names as $name) {
      if (!in_array($name, $disabled, true)) continue;
      foreach (['${info}', '${execute}'] as $tool) {
        $args = ['ability_name'=>$name, 'parameters'=>[]];
        if (!is_wp_error(I\AdapterLimits::check($args, $tool, null, $server))) continue 2;
      }
      $passed[] = $name;
    }
    echo json_encode($passed);
  `);
  assert.deepEqual(checked, blocked);
  for (const name of [remove, 'woocommerce/order-update-status', 'woocommerce/coupon-update', 'woocommerce/settings-update', 'woocommerce/future-query']) {
    await call(info, {ability_name:name}, true);
    await call(execute, {ability_name:name, parameters:{id:setup.product, force:true}}, true);
  }
  await call('woocommerce-product-delete', {id:setup.product, force:true}, true);
}
await call(info, {ability_name:query}, true);
await call(execute, read, true);
assert.equal(await run(`echo json_encode(get_post_status(${setup.product}));`), 'draft');
await setMode('unchanged');
assert.deepEqual(await discover(), baseline);

// The independent live-edit review switch hides publication without changing the store.
const review = enabled => run(String.raw`
  update_option(I\ProtectionPolicy::OPTION, array_replace(I\ProtectionPolicy::current(), ['review'=>${enabled}]), false);
  echo json_encode(I\DraftAbilities::blocked());
`);
const liveEdits = await review(true);
assert.equal(liveEdits.length, 4);
assert.deepEqual(await discover(), baseline.filter(name => !liveEdits.includes(name)));
await call(info, {ability_name:'itcabmc-content/publish-page'}, true);
assert.deepEqual(await review(false), []);

// On this disposable site only, exercise a direct registration and a changed callback.
assert.ok(await run('echo json_encode(wp_mkdir_p(WPMU_PLUGIN_DIR));'));
php.writeFile('/wordpress/wp-content/mu-plugins/store-test.php', `<?php
add_filter('mcp_adapter_default_server_config', static function ($config) {
  $config['tools'][] = '${remove}';
  return $config;
});
add_filter('wp_register_ability_args', static function ($args, $name) {
  if ('${query}' === $name) $args['execute_callback'] = '__return_true';
  if ('mcp-adapter/execute-ability' === $name) $args['meta']['mcp']['public'] = true;
  return $args;
}, 10, 2);
`);
const tools = async () => (await admin('tools/list', {})).tools.map(tool => tool.name);
assert.ok((await tools()).includes('woocommerce-product-delete'));
const expanded = await discover();
assert.ok(expanded.includes(query) && expanded.includes('mcp-adapter/execute-ability'));
await setMode('read');
assert.ok(!(await tools()).includes('woocommerce-product-delete'));
const narrowed = await discover();
assert.ok(!narrowed.includes(query) && !narrowed.includes('mcp-adapter/execute-ability'));
await call('woocommerce-product-delete', {id:setup.product, force:true}, true);
await call(execute, read, true);
await call(execute, {ability_name:'mcp-adapter/execute-ability', parameters:read}, true);
assert.equal(await run(`echo json_encode(get_post_status(${setup.product}));`), 'draft');
console.log(`PASS WordPress ${setup.wp}, Adapter ${setup.adapter}, WooCommerce ${setup.wc} · ${baseline.filter(isStore).length} registered store tools, synthetic administrator and subscriber`);
process.exit(0);
