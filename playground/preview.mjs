// Build the public Playground from two exact, tested directory packages.
// A disposable connection simulates the assistant. Nothing signs in off-site.
import { writeFileSync } from 'node:fs';
const plugin = (slug,version) => ({
 step:'installPlugin',
 pluginData:{resource:'url',url:'https://downloads.wordpress.org/plugin/'+slug+'.'+version+'.zip'},
 options:{activate:true},
});
const seed = String.raw`<?php
use ItouchCode\AbilitiesMcp as I;
if (__FILE__ !== '/internal/eval.php') {
    throw new Exception('Use WordPress Playground.');
}
// Playground runs this seed as a script, outside its HTTPS request handler.
$_SERVER['HTTPS']='on';
$_SERVER['SERVER_PORT']='443';
require_once '/wordpress/wp-load.php';
wp_set_current_user(get_user_by('login','admin')->ID);
if (username_exists('sample-reviewer')) throw new Exception('Open a fresh Playground.');
update_option('permalink_structure','/%postname%/');
update_option(I\ConnectionPolicy::ENABLED,1);
if (!I\Readiness::ready()) throw new Exception(implode(' ',I\Readiness::problems()));
$user=wp_insert_user(['user_login'=>'sample-reviewer','user_pass'=>wp_generate_password(40),'role'=>'editor']);
$tools=I\WorkTools::names();
I\AbilityAccess::save_user_override($user,$tools);
$client=I\ClientRegistry::site_client_id('mcp-remote');
$app=WP_Application_Passwords::create_new_application_password($user,[
 'name'=>'Playground example','app_id'=>I\ClientRegistry::application_id($client)
]);
if (is_wp_error($app)) throw new Exception('Cannot prepare the example.');
$uuid=$app[1]['uuid'];
unset($app);
I\AccountAccess::record_session($user,$uuid,I\AccountAccess::authorization_state($user));
update_user_meta($user,I\ConnectionPolicy::grant_key($uuid),I\AbilityAccess::selection($tools));
$content='<!-- wp:paragraph --><p>We are pleased to announce that our pottery workshop costs €49.</p><!-- /wp:paragraph -->'
 .'<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#booking">Reserve a place</a></div><!-- /wp:button --></div><!-- /wp:buttons -->'
 .'<!-- wp:shortcode -->[booking_form]<!-- /wp:shortcode -->';
$id=wp_insert_post(['post_type'=>'page','post_status'=>'draft','post_title'=>'Pottery workshop','post_content'=>$content]);
$job=I\WorkQueue::assign($user,$uuid,[$id],'propose',30,'','Playground sample. Shorten the introduction. Keep the price, button and booking shortcode.',false,I\WorkQueue::revision($user,$uuid));
if (is_wp_error($job)) throw new Exception($job->get_error_message());
wp_set_current_user($user);
$post=get_post($id);
$input=['id'=>$id,'version'=>I\WorkQueue::version($post),'path'=>'0','find'=>'We are pleased to announce that our','replacement'=>'Our'];
$proposal=I\WorkQueue::propose($post,$job,$input);
if (is_wp_error($proposal)) throw new Exception($proposal->get_error_message());
`;
const blueprint = {
 '$schema':'https://playground.wordpress.net/blueprint-schema.json',
 landingPage:'/wp-admin/admin.php?page=itcabmc-work',
 preferredVersions:{php:'8.4',wp:'7.2'},
 features:{networking:false},
 steps:[
  {step:'defineWpConfigConsts',consts:{WP_DEBUG:false,WP_DEBUG_LOG:false}},
  // Directory import rewrites installPlugin URLs to slugs. The Adapter's
  // latest-stable alias returns 404, so extract its tested official ZIP first.
  {step:'unzip',zipFile:plugin('mcp-adapter','0.7.4').pluginData,extractToPath:'/wordpress/wp-content/plugins'},
  {step:'activatePlugin',pluginPath:'/wordpress/wp-content/plugins/mcp-adapter/mcp-adapter.php'},
  plugin('itc-abilities-mcp','1.5.0'),
  {step:'runPHP',code:seed},{step:'login'}
 ],
};
writeFileSync(new URL('../.wordpress-org/blueprints/blueprint.json',import.meta.url),JSON.stringify(blueprint,null,2)+'\n');
