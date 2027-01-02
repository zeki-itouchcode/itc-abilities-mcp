import {run,install} from './site.mjs';
import {basename} from 'node:path';
import assert from 'node:assert/strict';
const archive=process.argv[2], file=basename(archive);
const slug=file.split('.')[0];
const names={'advanced-custom-fields':'acf','wordpress-seo':'yoast','seo-by-rank-math':'rank_math','elementor':'elementor','woocommerce':'woocommerce'};
const key=names[slug];
assert.ok(key);
let stage='environment';
try{
  assert.ok(await install('mcp-adapter.0.7.4.zip','mcp-adapter'));
  assert.ok(await install('candidate.zip','itc-abilities-mcp'));
  stage='provider installation';
  assert.ok(await install(archive,slug));
  stage='provider inspection';
  const data=await run(String.raw`
    wp_set_current_user(1);
    $id=wp_insert_post(['post_type'=>'page','post_title'=>'Review','post_status'=>'draft',
      'post_content'=>'<!-- wp:woocommerce/cart /--><img src="/a.png"><!-- wp:paragraph --><p>Workshop</p><!-- /wp:paragraph -->']);
    $post=get_post($id);
    $initial=I\ProviderChecks::inspect($post)['checks']['${key}']??null;
    update_post_meta($id,'_yoast_wpseo_metadesc','Private example');
    update_post_meta($id,'rank_math_description','Private example');
    update_post_meta($id,'_elementor_edit_mode','builder');
    if(function_exists('acf_add_local_field_group')){
      acf_add_local_field_group(['key'=>'group_workshop','title'=>'Workshop','fields'=>[],
        'location'=>[[['param'=>'post_type','operator'=>'==','value'=>'page']]]]);
    }
    $after=I\ProviderChecks::inspect($post)['checks']['${key}']??null;
    echo json_encode([$initial,$after,I\ProviderChecks::protected_page($post)]);
  `);
  stage='verify result';
  const [before,after,protectedPage]=data;
  assert.ok(protectedPage);
  assert.ok(before&&after);
  if(key==='woocommerce'){
    assert.ok(before.cart&&!before.checkout);
  } else if(key==='acf'){
    assert.ok(after.matching_groups>before.matching_groups);
  } else {
    const field=key==='elementor'?'builder_managed':'has_custom_description';
    assert.deepEqual([before,after],[{[field]:false},{[field]:true}]);
  }
  console.log(JSON.stringify({file,check:key,passed:true}));
  process.exit(0);
}catch(e){
  console.log(JSON.stringify({file,unavailable:stage,reason:e.name}));
  process.exit(1);
}
