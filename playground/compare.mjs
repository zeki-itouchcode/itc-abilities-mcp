import {run,install} from './site.mjs';
import {basename} from 'node:path';
import assert from 'node:assert/strict';
const archive=process.argv[2], file=basename(archive);
const slug=file==='candidate.zip'?'itc-abilities-mcp':file.split('.')[0];
let stage='adapter';
const capabilities=()=>run(`
  wp_set_current_user(1);
  $names=[];
  foreach(wp_get_abilities() as $a){
    $name=$a->get_name();
    $names[$name]=true===($a->get_meta_item('mcp')['public']??false);
  }
  echo json_encode(['abilities'=>$names,'wp'=>get_bloginfo('version'),'php'=>PHP_VERSION,'editor'=>get_role('editor')->capabilities]);
`);
try{
  assert.ok(await install('mcp-adapter.0.7.4.zip','mcp-adapter'));
  stage='control';
  const base=await capabilities();
  stage='activation';
  assert.ok(await install(archive,slug));
  stage='cold reload';
  const first=await capabilities();
  stage='second reload';
  const next=await capabilities();
  const added=Object.keys(first.abilities).filter(n=>!(n in base.abilities));
  console.log(JSON.stringify({file,wp:next.wp,php:next.php,activated:true,added:added.length,
    publicFlags:added.filter(n=>first.abilities[n]).length,
    repeat:JSON.stringify(first.abilities)===JSON.stringify(next.abilities),
    editorUnchanged:JSON.stringify(base.editor)===JSON.stringify(next.editor)}));
  process.exit(0);
}catch(e){
  console.log(JSON.stringify({file,unavailable:stage,reason:e.name}));
  process.exit(1);
}
