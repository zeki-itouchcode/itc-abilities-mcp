// Run from a prepared lab with: node preview-test.mjs <blueprint> <zip-directory> [reject]
import { readFileSync } from 'node:fs';
import { join, basename } from 'node:path';
import assert from 'node:assert/strict';
import { validateBlueprint } from '@wp-playground/blueprints';
import { php, run, install } from './site.mjs';
const spec=JSON.parse(readFileSync(process.argv[2]));
const checked=validateBlueprint(spec);
assert.equal(checked.valid,true,JSON.stringify(checked.errors));
assert.equal(spec.features.networking,false);
assert.equal(spec.landingPage,'/wp-admin/admin.php?page=itcabmc-work');
assert.deepEqual(spec.steps.map(x=>x.step),['defineWpConfigConsts','unzip','activatePlugin','installPlugin','runPHP','login']);
assert.equal(spec.steps[1].extractToPath,'/wordpress/wp-content/plugins');
assert.equal(spec.steps[2].pluginPath,'/wordpress/wp-content/plugins/mcp-adapter/mcp-adapter.php');
assert.equal(spec.steps[1].zipFile.url,'https://downloads.wordpress.org/plugin/mcp-adapter.0.7.4.zip');
for (const data of [spec.steps[1].zipFile,spec.steps[3].pluginData]) {
 const url=new URL(data.url);
 assert.equal(url.origin,'https://downloads.wordpress.org');
 const file=basename(url.pathname);
 assert.ok(await install(join(process.argv[3],file),file.split('.')[0]));
}
const seed=spec.steps[4].code;
const {id,key,before}=JSON.parse((await php.run({$_SERVER:{HTTPS:"on",HTTP_HOST:"demo.invalid",SERVER_PORT:"443"},code:seed+' echo json_encode(["id"=>$id,"key"=>$proposal["proposal"],"before"=>$content]);'})).text);
assert.match(key,/^[a-f0-9]{64}$/);
const inspect=()=>run('echo json_encode([get_post_status('+id+'),get_post('+id+')->post_content]);');
const decide=(action)=>run('wp_set_current_user(1); echo json_encode(true===I\\WorkQueue::decide("'+key+'","'+action+'"));');
assert.deepEqual(await inspect(),['draft',before]);
if (process.argv[4]==='reject') {
 assert.equal(await decide('reject'),true);
 assert.equal(await decide('approve'),false);
} else {
 assert.equal(await decide('approve'),true);
 assert.deepEqual(await inspect(),['draft',before.replace('We are pleased to announce that our','Our')]);
 assert.equal(await decide('undo'),true);
}
assert.deepEqual(await inspect(),['draft',before]);
console.log('Verified unchanged draft, price, booking shortcode and button through',process.argv[4]||'approval and undo');
process.exit();
