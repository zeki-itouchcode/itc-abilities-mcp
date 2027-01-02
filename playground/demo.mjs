import {handler,run,install} from './site.mjs';
import assert from 'node:assert/strict';
assert.ok(await install('mcp-adapter.0.7.4.zip','mcp-adapter'));
assert.ok(await install('candidate.zip','itc-abilities-mcp'));
const readiness=await run(`
  update_option('permalink_structure','/%postname%/');
  update_option(I\\ConnectionPolicy::ENABLED,1);
  echo json_encode([home_url(),is_ssl(),I\\Readiness::problems(),get_option('active_plugins')]);
`);
const setup=await run(String.raw`
  $id=wp_insert_user(['user_login'=>'workshop','user_pass'=>wp_generate_password(40),'role'=>'editor']);
  $only=['itcabmc-content/create-draft-post',...I\WorkTools::names()];
  I\AbilityAccess::save_user_override($id,$only);
  $client=I\ClientRegistry::site_client_id('mcp-remote');
  $app=WP_Application_Passwords::create_new_application_password($id,['name'=>'Private Playground','app_id'=>I\ClientRegistry::application_id($client)]);
  $uuid=$app[1]['uuid'];
  I\AccountAccess::record_session($id,$uuid,I\AccountAccess::authorization_state($id));
  update_user_meta($id,I\ConnectionPolicy::grant_key($uuid),I\AbilityAccess::selection($only));
  $token=WPMedia\MCP\OAuth\Auth\JWT::encode([
    'iss'=>home_url(),'aud'=>I\ConnectionPolicy::endpoint(),'sub'=>(string)$id,
    'app_pass_id'=>$uuid,'client_id'=>$client,'scope'=>'mcp','iat'=>time(),'exp'=>time()+1800
  ],WPMedia\MCP\OAuth\Auth\SecretManager::get_secret());
  echo json_encode(['token'=>$token,'user'=>$id,'canPublish'=>user_can($id,'publish_posts'),'grant'=>I\AbilityAccess::connection_abilities($id,$uuid),'wp'=>get_bloginfo('version'),'php'=>PHP_VERSION]);
`);
const {token,...facts}=setup;
console.log(facts);
let seq=0,session;
async function rpc(method,params){
 const r=await handler.request({url:'/wp-json/mcp/mcp-oauth-server',method:'POST',
 headers:{'content-type':'application/json',accept:'application/json, text/event-stream',authorization:'Bearer '+token,...(session?{'mcp-session-id':session}:{})},
 body:Buffer.from(JSON.stringify({jsonrpc:'2.0',id:++seq,method,params}))});
 session=r.headers['mcp-session-id']?.[0]??session;
 return r;
}
assert.deepEqual(readiness,['https://demo.invalid',true,[],['itc-abilities-mcp/itc-abilities-mcp.php','mcp-adapter/mcp-adapter.php']]);
assert.equal(facts.canPublish,true);
assert.deepEqual(facts.grant,['itcabmc-content/create-draft-post']);
const hello=await rpc('initialize',{protocolVersion:'2025-06-18',capabilities:{},clientInfo:{name:'Playground',version:'1'}});
assert.equal(hello.httpStatusCode,200);
assert.ok(session);
const call=(name,parameters)=>rpc('tools/call',{name:'mcp-adapter-execute-ability',arguments:{ability_name:'itcabmc-content/'+name,parameters}});
async function discover(expected){
  const res=await rpc('tools/call',{name:'mcp-adapter-discover-abilities',arguments:{}});
  assert.equal(res.httpStatusCode,200);
  const result=JSON.parse(res.text).result.structuredContent;
  assert.deepEqual(result.abilities.map(item=>item.name).sort(),expected.sort());
  console.log('Verified discovery',expected.length);
}
// Observe a real MCP discovery response under a separate administrator check.
const adminContext=String.raw`
  wp_set_current_user(1);
  $u=${facts.user};
  $uuid=WP_Application_Passwords::get_user_application_passwords($u)[0]['uuid'];
`;
assert.ok(await run(adminContext+String.raw`
  echo json_encode(I\AccessCheck::begin($u,$uuid));
`));
const evidence=()=>run(adminContext+String.raw`
  $_GET['check']='itcabmc_check_'.hash('sha256',get_current_blog_id().':'.$u.':'.$uuid);
  ob_start();
  I\AccessCheck::report(I\Admin::all_connections());
  echo json_encode(strip_tags(ob_get_clean()));
`);
assert.match(await evidence(),/Waiting for discovery/);
await discover(['itcabmc-content/create-draft-post']);
assert.match(await evidence(),/Verified discovery of 1 tool at /);
assert.match(await evidence(),/My first MCP draft/);
assert.match(await evidence(),/This connection cannot publish or directly edit published posts or pages through ITC/);
const posts=[];
async function demonstrate(){
  const title='Saturday pottery workshop · '+(posts.length+1);
  const content='<!-- wp:paragraph --><p>Join us at the studio for a morning of wheel throwing. All materials are provided.</p><!-- /wp:paragraph -->';
  const created=await call('create-draft-post',{title,content});
  assert.equal(created.httpStatusCode,200);
  const result=JSON.parse(created.text).result.structuredContent;
  assert.equal(result.success,true);
  const id=result.data.id;
  assert.ok(Number.isSafeInteger(id) && id>0 && !posts.some(p=>p.id===id));
  // Omit apply_version to request a preview only.
  const denied=await call('publish-post',{id});
  assert.equal(denied.httpStatusCode,403);
  const {code}=JSON.parse(denied.text);
  assert.equal(code,'itcabmc_denied');
  const post=await run(`
    $p=get_post(${id});
    echo json_encode(['id'=>$p->ID,'author'=>(int)$p->post_author,'status'=>$p->post_status,
      'title'=>$p->post_title,'content'=>$p->post_content,'canPublish'=>user_can($p->post_author,'publish_post',$p->ID)]);
  `);
  assert.deepEqual(post,{id,author:facts.user,status:'draft',title,content,canPublish:true});
  posts.unshift({...post,create:created.httpStatusCode,preview:denied.httpStatusCode,code});
  console.log(JSON.stringify({utc:new Date().toISOString(),...posts[0]}));
}
const work=async (name,parameters)=>{
  const response=await rpc('tools/call',{name:'mcp-adapter-execute-ability',arguments:{ability_name:'itc-work/'+name,parameters}});
  assert.equal(response.httpStatusCode,200,name+' response');
  const data=JSON.parse(response.text).result?.structuredContent;
  assert.equal(data?.success,true,name+' execution');
  return data.data;
};
await demonstrate();
await demonstrate();
const {id,content}=posts[0];
const read=()=>run(`echo json_encode(get_post(${id})->post_content);`);
let key,state;
async function requestTest(){
  const permissions=String.raw`
    $allowed=[...I\WorkTools::names(),...I\WorkTools::requests()];
    I\AbilityAccess::save_user_override($u,$allowed);
    echo json_encode(true===I\WorkQueue::save_grant($u,$uuid,I\AbilityAccess::selection($allowed)));
  `;
  assert.ok(await run(adminContext+permissions));
  assert.match(await evidence(),/Start a fresh check/);
  const requestOnly=['itc-work/request-access','itc-work/request-status'];
  await discover(requestOnly);
  const ask={id,mode:'propose',reason:'Suggest a clearer phrase for the workshop'};
  const pending=await work('request-access',ask);
  assert.match(pending.request,/^[a-f0-9-]{36}$/);
  assert.equal(pending.state,'pending');
  assert.deepEqual(await work('request-access',ask),pending);
  const receipt={request:pending.request};
  assert.deepEqual(await work('request-status',receipt),pending);
  const decision=async action=>{
    assert.ok(['once','decline'].includes(action));
    return run(adminContext+String.raw`
      echo json_encode(!is_wp_error(I\AccessRequests::decide('${receipt.request}','${action}')));
    `);
  };
  assert.ok(await decision('decline'));
  assert.equal((await work('request-status',receipt)).state,'declined');
  assert.equal(await decision('once'),false);
  // Only the disposable lab advances the clock between independent test cases.
  assert.ok(await run(adminContext+String.raw`
    $k=I\WorkQueue::REQUEST.hash('sha256',get_current_blog_id().':'.$u.':'.$uuid);
    $prior=get_option($k);
    $prior['at']=$prior['decided']=time()-DAY_IN_SECONDS-1;
    echo json_encode(update_option($k,$prior,false));
  `));
  const next=await work('request-access',ask);
  assert.notEqual(next.request,pending.request);
  assert.match(next.request,/^[a-f0-9-]{36}$/);
  receipt.request=next.request;
  assert.ok(await decision('once'));
  assert.equal((await work('request-status',receipt)).consumed,false);
  await discover(['itc-work/request-status','itc-work/find','itc-work/inspect','itc-work/propose']);
  const {version}=await work('inspect',{id});
  const bad=await rpc('tools/call',{name:'mcp-adapter-execute-ability',arguments:{ability_name:'itc-work/propose',parameters:{id,version,path:'0',find:'wheel throwing',replacement:'pottery for €20'}}});
  assert.equal(bad.httpStatusCode,200);
  const failure=JSON.parse(bad.text).result;
  assert.equal(failure.isError,true);
  assert.match(failure.content[0].text,/^\[itc-correction:protected_passage\].*Nothing saved/);
  assert.equal((await work('request-status',receipt)).consumed,false);
  assert.equal(await read(),content);
  const proposal=await work('propose',{id,version,path:'0',find:'wheel throwing',replacement:'pottery'});
  key=proposal.proposal;
  assert.equal(await read(),content);
  await discover(['itc-work/request-status']);
  assert.equal((await work('request-status',receipt)).consumed,true);
  await decide('approve');
  await decide('undo');
}
if(process.argv.includes('--test')) await requestTest();
async function propose(){
  assert.ok(await run(String.raw`
    wp_set_current_user(1);
    $u=${facts.user};
    $uuid=WP_Application_Passwords::get_user_application_passwords($u)[0]['uuid'];
    $job=I\WorkQueue::assign($u,$uuid,[${id}],'propose',60,'materials','Clarify workshop',false,I\WorkQueue::revision($u,$uuid));
    echo json_encode(!is_wp_error($job));
  `));
  await discover(['itc-work/find','itc-work/inspect','itc-work/analyze','itc-work/propose']);
  const result=await work('find',{query:''});
  assert.deepEqual(result.items.map(item=>item.id),[id]);
  const {version,blocks}=await work('inspect',{id});
  assert.equal(blocks[0].path,'0');
  assert.ok(Array.isArray((await work('analyze',{id})).issues));
  const denied=await call('create-draft-post',{title:'Out of scope',content});
  assert.equal(denied.httpStatusCode,403);
  const input={id,version,path:'0',find:'wheel throwing',replacement:'pottery'};
  const proposal=await work('propose',input);
  key=proposal.proposal;
  assert.match(key,/^[a-f0-9]{64}$/);
  assert.deepEqual(await work('propose',input),proposal);
  assert.equal(await read(),content);
  state='pending';
}
async function decide(action){
  assert.ok(['approve','reject','undo'].includes(action));
  assert.ok(await run(String.raw`
    wp_set_current_user(1);
    $r=I\WorkQueue::decide('${key}','${action}');
    echo json_encode(true===$r);
  `));
  assert.equal(await read(),action==='approve'?content.replace('wheel throwing','pottery'):content);
  state={approve:'approved',reject:'rejected',undo:'restored'}[action];
  console.log('Verified',state);
}
await propose();
if(process.argv.includes('--test')){
  await decide('approve');
  await decide('undo');
  await propose();
  await decide('reject');
  assert.ok(await run(String.raw`
    wp_set_current_user(1);
    $u=${facts.user};
    $uuid=WP_Application_Passwords::get_user_application_passwords($u)[0]['uuid'];
    echo json_encode(I\WorkQueue::revoke(I\WorkQueue::scope($u,$uuid)));
  `));
  await discover([]);
  const blocked=await rpc('tools/call',{name:'mcp-adapter-execute-ability',arguments:{ability_name:'itc-work/inspect',parameters:{id}}});
  assert.equal(blocked.httpStatusCode,403);
  process.exit(0);
}
import {createServer} from 'node:http';
import {randomBytes} from 'node:crypto';
import {execFile} from 'node:child_process';
const path='/'+randomBytes(24).toString('hex');
let busy=false,failed=false;
let nonce=randomBytes(16).toString('hex');
const choices=()=>state==='pending'?{approve:'Approve text',reject:'Reject'}:state==='approved'?{undo:'Restore original'}:{again:'Start another review'};

const server=createServer(async(req,res)=>{
  res.setHeader('Cache-Control','no-store');
  res.setHeader('Referrer-Policy','same-origin');
  res.setHeader('Content-Security-Policy',"default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
  if(req.headers.host!==host || req.url!==path) return res.writeHead(404).end();
  if(req.method==='POST'){
    if(req.headers.origin!==origin) return res.writeHead(403).end();
    if(busy||failed) return res.writeHead(409).end();
    busy=true;
    try{
      let input='';
      for await(const part of req){
        input+=part;
        if(input.length>128) return res.writeHead(413).end();
      }
      const form=new URLSearchParams(input),action=form.get('action');
      if(form.get('nonce')!==nonce || !Object.hasOwn(choices(),action)) return res.writeHead(409).end();
      nonce=randomBytes(16).toString('hex');
      if(action==='again') await propose(); else await decide(action);
    }
    catch{failed=true; console.error('Verification failed. Restart with a fresh site.');}
    finally{busy=false;}
    return res.writeHead(303,{Location:path}).end();
  }
  if(req.method!=='GET') return res.writeHead(405).end();
  if(busy) return res.writeHead(409).end();
  const post=posts[0];
  res.writeHead(200,{'Content-Type':'text/html; charset=utf-8'}).end(`<!doctype html>
  <html lang="en"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ITC · Draft permissions</title>
  <style>
  body{margin:0 auto;padding:5vh 6vw;max-width:680px;background:#f4f6f1;color:#172e29;font:17px/1.5 system-ui}
  h1{font:normal clamp(36px,6vw,56px)/1.1 Georgia;margin:.4em 0}
  article{background:white;border:1px solid #d5ded6;border-radius:16px;padding:1.4em;margin:1.4em 0}
  small{color:#48635e}strong{color:#086345}button{background:#155744;color:white;border:0;border-radius:9px;padding:.85em 1.2em;font:inherit;cursor:pointer}
  code{overflow-wrap:anywhere}h2{font-size:1.2em}form{margin:1em 0}
  summary{display:flex;align-items:center;justify-content:space-between;min-height:44px;list-style:none;cursor:pointer}
  summary::-webkit-details-marker{display:none}
  summary::after{content:"";width:24px;height:24px;border-radius:50%;color:#155744;
    background:linear-gradient(currentColor 0 0) center/12px 2px no-repeat,linear-gradient(currentColor 0 0) center/2px 12px no-repeat #e1ece6}
  details[open]>summary::after{background-size:12px 2px,0 0}
  @media(forced-colors:active){summary::after{forced-color-adjust:none;background-color:ButtonFace;color:ButtonText;outline:1px solid}}
  </style><main><small>ITC ABILITIES MCP &nbsp; / &nbsp; PRIVATE PLAYGROUND</small>
  <h1>Drafts stay in human hands.</h1>
  <p>WordPress lets this Editor publish. The connection created two drafts. After assignment it can suggest changes to one draft only.</p>
  ${failed?'<p role="alert">Latest run failed. Restart the demo. Last verified result below.</p>':''}
  <article><strong>DRAFT · #${post.id}</strong> &nbsp; Editor #${post.author}
  <h2>${post.title}</h2>${state==='approved'?post.content.replace('wheel throwing','pottery'):post.content}
  <p>Review · <strong>${state}</strong></p><p><del>wheel throwing</del> → <ins>pottery</ins></p>
  <form method="post"><input type="hidden" name="nonce" value="${nonce}">
  ${Object.entries(choices()).map(([action,label])=>'<button name="action" value="'+action+'" '+(failed||busy?'disabled':'')+'>'+label+'</button>').join(' ')}</form>
  <p>Create draft &nbsp; <strong>HTTP ${post.create}</strong><br>
  Publish preview &nbsp; <strong>HTTP ${post.preview}</strong> · <code>${post.code}</code></p>
  <small>WordPress readback after denial &nbsp; ${post.status}</small></article>

  <details><summary>Verified posts (${posts.length})</summary>
  ${posts.map(p=>'<p>#'+p.id+' · '+p.title+' · '+p.status+'</p>').join('')}</details>
  <p><small>WordPress ${facts.wp} · PHP ${facts.php} · Adapter 0.7.4 · ITC development build<br>
  Temporary local session with preconfigured access. No AI or browser login. Closes after 20 minutes.</small></p></main></html>`);
});
server.listen(0,'127.0.0.1');
await new Promise(resolve=>server.once('listening',resolve));
const host='127.0.0.1:'+server.address().port,origin='http://'+host;
if(process.argv.includes('--verify-ui')){
  const url=origin+path;
  const post=(body,from=origin)=>fetch(url,{method:'POST',headers:{Origin:from},body,redirect:'manual'});
  const view=async()=>{
    const page=await fetch(url);
    assert.equal(page.status,200);
    const html=await page.text();
    assert.ok(!html.includes(token)&&!html.includes('role="alert"'));
    return html;
  };
  assert.equal((await fetch(origin+'/')).status,404);
  assert.equal((await post('', 'https://other.invalid')).status,403);
  for (const [action,expected] of [['approve','approved'],['undo','restored'],['again','pending'],['reject','rejected']]) {
    const value=(await view()).match(/name="nonce" value="([a-f0-9]+)"/)[1];
    const body=new URLSearchParams({nonce:value,action});
    assert.equal((await post(body)).status,303);
    assert.equal((await post(body)).status,409);
    assert.ok((await view()).includes('<strong>'+expected+'</strong>'));
  }
  console.log('Private demo actions and replay protection verified.');
  server.close();
  process.exit(0);
}
console.log('Ready',new Date().toISOString(),origin+path);
if(!process.argv.includes('--no-open')) execFile('/usr/bin/open',[origin+path]);
setTimeout(()=>process.exit(0),20*60*1000);
