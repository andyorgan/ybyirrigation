<?php
/**
 * Plugin Name: YBY Website Structure V1.4
 * Description: Local-only live structure canvas and orphan management.
 * Version: 1.4.0
 */
if(!defined('ABSPATH')||untrailingslashit(home_url())!=='http://yby-hunter.local')return;
$yws_runtime_dir=get_option('yws_runtime_dir_v14','');
if(!$yws_runtime_dir||!is_readable($yws_runtime_dir.'/canvas.html')||!is_readable($yws_runtime_dir.'/seed.json')){add_action('admin_notices',function(){if(current_user_can('manage_options'))echo '<div class="notice notice-warning"><p>Website Structure V1.4 runtime assets not configured.</p></div>';});return;}
define('YWS_DIR',$yws_runtime_dir);
function yws_path($u){if(!$u)return ''; $p=wp_parse_url((string)$u);if(!is_array($p)||isset($p['host'])&&strtolower($p['host'])!=='yby-hunter.local'||isset($p['scheme'])&&!in_array($p['scheme'],['http','https'],true))return '';return '/'.trim(rawurldecode($p['path']??'/'),'/');}
function yws_edit($p){return current_user_can('edit_post',$p->ID)?'/wp-admin/post.php?post='.$p->ID.'&action=edit':null;}
function yws_posts(){
 $types=array_values(array_unique(array_merge(array_keys(get_post_types(['public'=>true])),['yby_doc','yby_video'])));
 $types=array_values(array_filter($types,fn($t)=>$t!=='attachment'&&post_type_exists($t)));
 return array_values(array_filter(get_posts(['post_type'=>$types,'post_status'=>['publish','draft','pending','private','future'],'posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC','suppress_filters'=>false]),fn($p)=>$p->post_status==='publish'||current_user_can('edit_post',$p->ID)));
}
function yws_seed(){static $seed=null;if($seed===null){$seed=json_decode(file_get_contents(YWS_DIR.'/seed.json'),true,512,JSON_THROW_ON_ERROR);}return $seed;}
function yws_graph(){
 $nodes=[];$posts=[];$idmap=[];$types=[];$paths=[];$sourceIds=[];
 foreach(yws_posts() as $p){$posts[$p->ID]=$p;$src=get_post_meta($p->ID,'_ypim_source_id',true);if($src)$sourceIds[$src]=$p->ID;}
 foreach(yws_seed() as $n){
  if(isset($n['sourceId'])&&isset($sourceIds[$n['sourceId']]))continue;
  if($n['kind']==='type'){
   $t=get_term((int)($n['wpid']??0),'hunter_product_category');if(!$t||is_wp_error($t)){unset($n['wpid'],$n['edit'],$n['path']);$n['status']='group';}
   else{$n['edit']=current_user_can('edit_term',$t->term_id)?'/wp-admin/term.php?taxonomy=hunter_product_category&tag_ID='.$t->term_id:null;$n['term_id']=$t->term_id;$n['path']=wp_parse_url(get_term_link($t),PHP_URL_PATH);$types[$t->slug][]=$n['id'];}
  }elseif(isset($n['wpid'])){
   $p=$posts[$n['wpid']]??null;
   if(!$p){if(in_array($n['kind'],['family','sku']))continue;unset($n['wpid'],$n['edit'],$n['path']);$n['status']='group';}
   else{$idmap[$p->ID]=$n['id'];$n['edit']=yws_edit($p);$n['path']=$p->post_status==='publish'?wp_parse_url(get_permalink($p),PHP_URL_PATH):null;$n['status']=$p->post_status==='publish'?'live':'draft';$n['post_status']=$p->post_status;$n['slug']=$p->post_name;$n['post_type']=$p->post_type;}
  }
  if(isset($n['candidates']))$n['candidates']=array_values(array_filter($n['candidates'],fn($c)=>isset($posts[$c['wpid']])&&current_user_can('edit_post',$c['wpid'])));
  $nodes[$n['id']]=$n;
 }
 // Include new real taxonomy records after the frozen candidate snapshot.
 $actualTerms=get_terms(['taxonomy'=>'hunter_product_category','hide_empty'=>false]);if(!is_wp_error($actualTerms))foreach($actualTerms as $t){if(!empty($types[$t->slug]))continue;$nid='term-'.$t->term_id;$domain=get_term_meta($t->term_id,'_yws_type_domain',true);$parent=in_array($domain,['agriculture','landscape','protection'],true)?$domain:'unclassified';$path=get_term_meta($t->term_id,'_ybh7_path',true);
 $nodes[$nid]=['id'=>$nid,'parent'=>$parent,'label'=>$t->name,'kind'=>'type','status'=>'group','term_id'=>$t->term_id,'path'=>$path?:null,'edit'=>current_user_can('edit_term',$t->term_id)?'/wp-admin/term.php?taxonomy=hunter_product_category&tag_ID='.$t->term_id:null,'note'=>'Actual taxonomy record; no public route until approved.'];$types[$t->slug]=[$nid];}
 // Resolve actual core route pages and live records independently of the catalog candidates.
 foreach($posts as $id=>$p){if(isset($idmap[$id]))continue;$path=yws_path(get_permalink($p));
  foreach(['home'=>'/','products'=>'/products','knowledge'=>'/info','solutions'=>'/solutions','news'=>'/news','company'=>'/about-us','contact'=>'/contact-us','landscape'=>'/category/landscape','agriculture'=>'/category/agriculture','protection'=>'/category/protection'] as $nid=>$route){
   if($p->post_status==='publish'&&$path===$route&&!isset($nodes[$nid]['wpid'])){$idmap[$id]=$nid;$nodes[$nid]=array_merge($nodes[$nid],['wpid'=>$id,'edit'=>yws_edit($p),'path'=>$path,'status'=>'live','post_type'=>$p->post_type,'post_status'=>'publish','slug'=>$p->post_name]);break;}
  }
  if(!isset($idmap[$id]))$idmap[$id]='wp-'.$id;
 }
 $nodes['legacy']=['id'=>'legacy','parent'=>'unclassified','label'=>'旧镜像 / 待清理','en'=>'Legacy mirror records','kind'=>'section','status'=>'group','note'=>'数据库历史记录，不代表可访问的 YBY 页面。'];
 foreach($posts as $id=>$p){
  $nid=$idmap[$id];$path=yws_path(get_permalink($p));$src=get_post_meta($id,'_ybh7_source_type',true);$kind=match($p->post_type){'hunter_product'=>'family','yby_sku'=>'sku','yby_doc','yby_video'=>'resource',default=>'page'};
  $explicit=get_post_meta($id,'_yws_kind',true);if(in_array($explicit,['type','page','family','sku','resource'],true))$kind=$explicit;
  $parent='unclassified';$isLegacy=$src!==''&&$src!=='yby_saas'&&!get_post_meta($id,'_yws_parent',true);
  if(isset($nodes[$nid])){$parent=$nodes[$nid]['parent'];$kind=$nodes[$nid]['kind'];}
  elseif($p->post_type==='landing_page'||get_post_meta($id,'_yws_landing',true)||str_starts_with($path,'/lp/')){$group=get_post_meta($id,'_yws_landing_group',true);$parent=in_array($group,['landing-country','landing-product','landing-general'],true)?$group:'landing-general';}
  elseif($p->post_type==='yby_doc')$parent='docs';
  elseif($p->post_type==='yby_video')$parent='videos';
  elseif($isLegacy)$parent='legacy';
  elseif($p->post_type==='yby_sku'){$pid=(int)get_post_meta($id,'ypim_parent',true);$parent=$idmap[$pid]??'unclassified';}
  elseif($p->post_type==='hunter_product'){
   $ts=wp_get_object_terms($id,'hunter_product_category',['fields'=>'slugs']);$bs=wp_get_object_terms($id,'yby_business',['fields'=>'slugs']);if(is_wp_error($ts))$ts=[];if(is_wp_error($bs))$bs=[];
   $choices=[];foreach($ts as $t)foreach($types[$t]??[] as $tn)$choices[]=$tn;
   foreach($choices as $tn)if(in_array($nodes[$tn]['parent'],$bs,true)){$parent=$tn;break;}
   if($parent==='unclassified'&&count($choices)===1)$parent=$choices[0];
   if($parent==='unclassified'&&count($bs)===1&&isset($nodes[$bs[0]]))$parent=$bs[0];
  }elseif($path==='/category')$parent='products';
  elseif(str_starts_with($path,'/info/'))$parent='knowledge';
  elseif(str_starts_with($path,'/news/'))$parent='news';
  elseif(str_starts_with($path,'/solutions/'))$parent='solutions';
  elseif(str_starts_with($path,'/support/'))$parent='support';
  elseif($p->post_parent&&isset($idmap[$p->post_parent]))$parent=$idmap[$p->post_parent];
  $override=get_post_meta($id,'_yws_parent',true);if($override&&$nid!=='home')$parent=$override;
  $planned=get_post_meta($id,'_yws_planned_path',true);
  $node=['id'=>$nid,'parent'=>$parent,'label'=>html_entity_decode($p->post_title?:'(Untitled)',ENT_QUOTES|ENT_HTML5,'UTF-8'),'kind'=>$kind,'status'=>$p->post_status==='publish'?'live':'draft','wpid'=>$id,'edit'=>yws_edit($p),'path'=>$p->post_status==='publish'&& !in_array($p->post_type,['yby_doc','yby_video'],true)?wp_parse_url(get_permalink($p),PHP_URL_PATH):null,'plannedPath'=>$planned?:null,'slug'=>$p->post_name,'post_type'=>$p->post_type,'post_status'=>$p->post_status,'legacy'=>$isLegacy,'note'=>$isLegacy?'历史镜像记录；实际 HTTP 状态以孤岛扫描为准。':($p->post_status!=='publish'?'真实 WordPress 草稿，未发布。':'')];
  if(isset($nodes[$nid])){if(in_array($nodes[$nid]['kind'],['home','section','category','page'],true)){$node['en']=$node['label'];$node['label']=$nodes[$nid]['label'];}$node=array_merge($nodes[$nid],array_filter($node,fn($v)=>$v!==null&&$v!==''));$node['parent']=$parent;$node['edit']=yws_edit($p);$node['path']=$p->post_status==='publish'?($node['path']??null):null;}if($p->post_status==='draft'&&$node['edit']&&!in_array($p->post_type,['yby_doc','yby_video'],true))$node['preview']=wp_make_link_relative(get_preview_post_link($p));
  if(in_array($p->post_type,['hunter_product','yby_sku'],true)&&function_exists('ypim_resources')){
   $related=[];foreach(['docs','videos'] as $k){foreach((array)ypim_resources($id,$k) as $rid){$rp=get_post(is_object($rid)?$rid->ID:(int)$rid);if($rp&&isset($posts[$rp->ID]))$related[]=['label'=>$rp->post_title,'edit'=>yws_edit($rp),'path'=>null];}}
   if($related)$node['related']=$related;
  }
  $nodes[$nid]=$node;
 }
 // A missing parent or a cycle must never make the canvas recurse forever.
 foreach($nodes as $id=>&$n){if($id==='home'){$n['parent']=null;continue;}$parent=$n['parent']??'unclassified';$seen=[$id=>true];$q=$parent;
  while($q&&isset($nodes[$q])&&!isset($seen[$q])){$seen[$q]=true;$q=$nodes[$q]['parent']??null;}
  if(!isset($nodes[$parent])||$q!==null)$n['parent']='unclassified';
 }unset($n);
 $audit=yws_audit();$http=[];foreach($audit['results']??[] as $r)$http[$r['path']]=$r;
 foreach($nodes as &$n){if(empty($n['path'])||($n['post_status']??'')!=='publish')continue;$r=$http[yws_path($n['path'])]??null;if(!$r)continue;if($r['status']==='410'){$n['status']='retired';$n['note']='HTTP 410：历史记录已停用，不属于可访问的 SEO 页面。';}elseif($r['status']==='ok'&&($r['final']??'')!==$r['path']){$n['status']='route';$n['note']='已验证重定向至 '.$r['final'].'；不作为独立孤岛。';}}
 unset($n);return array_values($nodes);
}
function yws_map(){return array_column(yws_graph(),null,'id');}
function yws_guard(){if(!current_user_can('edit_posts'))wp_send_json_error(['message'=>'Permission denied'],403);check_ajax_referer('yws_v14','nonce');}
function yws_error($s,$code=400){wp_send_json_error(['message'=>$s],$code);}
function yws_payload(){return json_decode(wp_unslash($_POST['payload']??'{}'),true)?:[];}
function yws_path_for($parent,$kind,$slug,$map){
 if($kind==='family')return '/products/'.$slug.'/';if($kind==='sku')return '/sku/'.$slug.'/';if($kind==='type')return '/'.$slug.'/';
 $q=$parent;while($q&&isset($map[$q])){if($q==='landing')return '/lp/'.$slug.'/';$q=$map[$q]['parent']??null;}
 $p=$map[$parent]['plannedPath']??$map[$parent]['path']??'';if($p&&$p!=='/')return rtrim($p,'/').'/'.$slug.'/';if($parent==='support')return '/support/'.$slug.'/';return '/'.$slug.'/';
}
function yws_conflict($path,$slug,$type,$exclude=0){
 $r=function_exists('ybh7_route')?ybh7_route($path):false;if($r&&(($r['kind']??'')==='term'||(int)$r['id']!==$exclude))return true;
 foreach(get_posts(['post_type'=>array_values(array_diff(get_post_types(['show_ui'=>true]),['attachment'])),'post_status'=>['publish','draft','pending','private','future'],'posts_per_page'=>-1,'suppress_filters'=>true]) as $p){if($p->ID===$exclude)continue;if(yws_path(get_permalink($p))===yws_path($path)||yws_path(get_post_meta($p->ID,'_yws_planned_path',true))===yws_path($path)||($p->post_type===$type&&$p->post_name===$slug))return true;}
 return false;
}
function yws_create($d){
 $map=yws_map();$parent=(string)($d['parent']??'');$kind=(string)($d['kind']??'page');$slug=(string)($d['slug']??'');$title=sanitize_text_field($d['title']??'');
 if(!isset($map[$parent])||!$title||mb_strlen($title)>160||strlen($slug)>100||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug))return new WP_Error('invalid','标题、Slug 或父级无效。');
 if(!in_array($kind,['page','type','family','sku','doc','video'],true))return new WP_Error('kind','Unsupported type');
 $pn=$map[$parent];
 if(!empty($pn['wpid'])&&$pn['kind']!=='type'&&!current_user_can('edit_post',$pn['wpid']))return new WP_Error('permission','Parent permission denied');
 if($kind==='type'){
  if(!in_array($parent,['agriculture','landscape','protection'],true))return new WP_Error('parent','Product type requires a real business category');
  $tax=get_taxonomy('hunter_product_category');if(!$tax||!current_user_can($tax->cap->manage_terms))return new WP_Error('permission','Taxonomy permission denied');
  if(term_exists($slug,'hunter_product_category')||yws_conflict('/'.$slug.'/',$slug,'page'))return new WP_Error('collision','Term or route already exists');
  $t=wp_insert_term($title,'hunter_product_category',['slug'=>$slug]);if(is_wp_error($t))return $t;if(get_term($t['term_id'],'hunter_product_category')->slug!==$slug){wp_delete_term($t['term_id'],'hunter_product_category');return new WP_Error('collision','WordPress changed the requested term slug');}update_term_meta($t['term_id'],'_yws_type_domain',$parent);return ['id'=>'term-'.$t['term_id'],'term_id'=>$t['term_id'],'path'=>null,'edit'=>'/wp-admin/term.php?taxonomy=hunter_product_category&tag_ID='.$t['term_id']];
 }
 if($kind==='family'&&empty($pn['term_id']))return new WP_Error('parent','Product family requires a real product type');if($kind==='family'&&!current_user_can(get_taxonomy('hunter_product_category')->cap->assign_terms))return new WP_Error('permission','Product type assignment denied');if(in_array($kind,['family','sku'],true)&&!current_user_can(get_taxonomy('yby_business')->cap->assign_terms))return new WP_Error('permission','Business assignment denied');
 if($kind==='sku'){
  $code=sanitize_text_field($d['code']??'');if(!$code||!preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$code))return new WP_Error('code','Explicit verified SKU model code required');
  $dup=get_posts(['post_type'=>'yby_sku','post_status'=>['publish','draft','pending','private','future','trash'],'numberposts'=>1,'meta_key'=>'ypim_code','meta_value'=>$code]);if($dup)return new WP_Error('collision','SKU code already exists');
 }
 $type=match($kind){'family'=>'hunter_product','sku'=>'yby_sku','doc'=>'yby_doc','video'=>'yby_video',default=>'page'};
 if(in_array($kind,['family','sku'],true)&&!function_exists('update_field'))return new WP_Error('acf','ACF is not available.');
 $q=$parent;$landing=false;$article='';while($q&&isset($map[$q])){if($q==='landing')$landing=true;if($q==='knowledge')$article='industry-knowledge';if($q==='news')$article='news';$q=$map[$q]['parent']??null;}
 if($landing&&$kind==='page'&&post_type_exists('landing_page'))$type='landing_page';elseif($article&&$kind==='page')$type='post';
 $obj=get_post_type_object($type);if(!$obj||!current_user_can($obj->cap->create_posts))return new WP_Error('permission','没有创建此类型的权限。');
 $pn=$map[$parent];if(!empty($pn['wpid'])&&$pn['kind']!=='type'&&!current_user_can('edit_post',$pn['wpid']))return new WP_Error('permission','没有父级编辑权限。');
 if($kind==='sku'&&(($pn['post_type']??'')!=='hunter_product'||empty($pn['wpid'])))return new WP_Error('parent','SKU 必须关联真实产品系列；可先创建普通子页面或产品系列。');
 $path=in_array($kind,['doc','video'],true)?'':yws_path_for($parent,$kind,$slug,$map);
 global $wpdb;$lock='yws_create_v14';if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)',$lock))!==1)return new WP_Error('busy','系统正在创建页面，请重试。');
 try{
  if(($path&&yws_conflict($path,$slug,$type))||get_posts(['post_type'=>$type,'post_status'=>['publish','draft','pending','private','future','trash'],'name'=>$slug,'numberposts'=>1]))return new WP_Error('collision','Slug or URL already exists');
  if($kind==='sku'&&get_posts(['post_type'=>'yby_sku','post_status'=>['publish','draft','pending','private','future','trash'],'numberposts'=>1,'meta_key'=>'ypim_code','meta_value'=>$code]))return new WP_Error('collision','SKU code already exists');
  $id=wp_insert_post(['post_type'=>$type,'post_status'=>'draft','post_title'=>$title,'post_name'=>$slug,'post_content'=>'','post_author'=>get_current_user_id()],true);
  if(is_wp_error($id)||!$id)return is_wp_error($id)?$id:new WP_Error('insert','创建失败');
  if(get_post($id)->post_name!==$slug){wp_delete_post($id,true);return new WP_Error('collision','WordPress 修改了 Slug，请重试。');}
  update_post_meta($id,'_yws_parent',$parent);update_post_meta($id,'_yws_kind',in_array($kind,['doc','video'],true)?'resource':$kind);update_post_meta($id,'_yws_planned_path',$path);
  update_post_meta($id,'_ybh7_source_type','yby_saas');update_post_meta($id,'_ybh7_template',in_array($kind,['family','sku'])?'pgv':($type==='post'?'blog':'controllers'));if($type==='post'&&$article){$t=get_term_by('slug',$article,'category');if($t)wp_set_post_categories($id,[$t->term_id]);}
  if($type==='landing_page'){update_post_meta($id,'_yws_landing',1);update_post_meta($id,'_yws_landing_group',str_starts_with($parent,'landing-')?$parent:'landing-general');}
  if(in_array($kind,['family','sku'])&&function_exists('update_field')){
   update_field('field_ypim_enabled',1,$id);update_post_meta($id,'_yby_product_family_data',['managed'=>true]);
   if($kind==='sku'){update_field('field_ypim_parent',(int)$pn['wpid'],$id);update_field('field_ypim_code',$code,$id);if((int)get_post_meta($id,'ypim_parent',true)!==(int)$pn['wpid']||get_post_meta($id,'ypim_code',true)!==$code){wp_delete_post($id,true);return new WP_Error('readback','SKU relationship readback failed');}}
   $q=$parent;while($q&&isset($map[$q])){$n=$map[$q];if($kind==='family'&&!empty($n['term_id'])){$r=wp_set_object_terms($id,[(int)$n['term_id']],'hunter_product_category');if(is_wp_error($r)){wp_delete_post($id,true);return $r;}}if(in_array($q,['landscape','agriculture','protection'])){$r=wp_set_object_terms($id,[$q],'yby_business');if(is_wp_error($r)){wp_delete_post($id,true);return $r;}}$q=$n['parent']??null;}
  }
  return ['id'=>'wp-'.$id,'wpid'=>$id,'path'=>$path,'edit'=>yws_edit(get_post($id))];
 }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
}
add_action('wp_ajax_yws_graph',function(){yws_guard();$n=yws_graph();wp_send_json_success(['nodes'=>$n,'audit'=>yws_audit_payload($n)]);});
add_action('wp_ajax_yws_create',function(){yws_guard();$d=yws_payload();$map=yws_map();$selected=$map[$d['node']??'']??null;$action=$d['action']??'';if(!$selected||!in_array($action,['child','sibling'],true))yws_error('Invalid node/action');$expected=$action==='child'?$selected['id']:($selected['parent']??null);if(!$expected||$expected!==($d['parent']??''))yws_error('Invalid parent');if(!empty($selected['wpid'])&&empty($selected['term_id'])&&!current_user_can('edit_post',$selected['wpid']))yws_error('Object permission denied',403);$r=yws_create($d);if(is_wp_error($r))yws_error($r->get_error_message());wp_send_json_success($r);});
function yws_assign($id,$parent){
 $map=yws_map();$node=null;foreach($map as $n)if(($n['wpid']??0)===$id&&empty($n['term_id'])){$node=$n;break;}
 if(!$node||$node['id']==='home'||!current_user_can('edit_post',$id)||!isset($map[$parent]))return new WP_Error('permission','Invalid assignment or permission denied');
 $pn=$map[$parent];if(!empty($pn['wpid'])&&empty($pn['term_id'])&&!current_user_can('edit_post',$pn['wpid']))return new WP_Error('permission','Parent permission denied');
 if(yws_is_landing(get_post($id))&&!in_array($parent,['landing-country','landing-product','landing-general'],true))return new WP_Error('landing','Landing pages must remain in their independent branch');
 if(get_post_type($id)==='yby_sku'&&(int)get_post_meta($id,'ypim_parent',true)!==(int)($pn['wpid']??0))return new WP_Error('parent','Use existing PIM editor to change SKU family');
 $q=$parent;while($q&&isset($map[$q])){if($q===$node['id'])return new WP_Error('cycle','不能归入自身或下级。');$q=$map[$q]['parent']??null;}
 update_post_meta($id,'_yws_parent',$parent);if(yws_is_landing(get_post($id)))update_post_meta($id,'_yws_landing_group',$parent);return true;
}
add_action('wp_ajax_yws_assign',function(){yws_guard();$d=yws_payload();$r=yws_assign(absint($d['id']??0),(string)($d['parent']??''));if(is_wp_error($r))yws_error($r->get_error_message());wp_send_json_success(true);});
function yws_is_landing($p){if(!$p)return false;$path=yws_path(get_permalink($p));return $p->post_type==='landing_page'||get_post_meta($p->ID,'_yws_landing',true)||str_starts_with($path,'/lp/');}
function yws_add_link($source,$target,$anchor){
 $a=get_post($source);$b=get_post($target);$anchor=sanitize_text_field($anchor);
 if(!$a||!$b||$source===$target||$a->post_status!=='publish'||$b->post_status!=='publish'||!current_user_can('edit_post',$source)||!$anchor||mb_strlen($anchor)>160||yws_is_landing($a)||in_array($a->post_type,['yby_doc','yby_video'],true)||in_array($b->post_type,['yby_doc','yby_video'],true))return new WP_Error('invalid','Source, target, anchor or permission invalid; landing-page sources are protected.');
 if(function_exists('yby_v11_public_object')&&(!yby_v11_public_object($a)||!yby_v11_public_object($b)))return new WP_Error('retired','Retired page cannot be linked');
 $sp=wp_parse_url(get_permalink($a),PHP_URL_PATH);$tp=yws_path(get_permalink($b));$before=yws_fetch_real($sp);$targetCheck=yws_fetch_real(wp_parse_url(get_permalink($b),PHP_URL_PATH));
 if($before['status']!=='ok'||$before['final']!==yws_path($sp)||$targetCheck['status']!=='ok'||$targetCheck['final']!==$tp)return new WP_Error('http','Real source or target could not be verified');
 if(in_array($tp,$before['links'],true))return new WP_Error('duplicate','Source already links to target');
 $exists=metadata_exists('post',$source,'_yws_links');$old=get_post_meta($source,'_yws_links',true);$links=is_array($old)?$old:[];
 if(isset($links[$target]))return new WP_Error('duplicate','Source already has managed target');
 $links[$target]=['anchor'=>$anchor,'created'=>current_time('mysql',true),'user'=>get_current_user_id()];update_post_meta($source,'_yws_links',$links);
 $after=yws_fetch_real($sp);if($after['status']!=='ok'||!isset($after['managed'][$tp])||$after['managed'][$tp]!==$anchor){if($exists)update_post_meta($source,'_yws_links',$old);else delete_post_meta($source,'_yws_links');return new WP_Error('render','Rendered link was not verified; changes reverted');}
 $links[$target]['server_verified_at']=current_time('mysql',true);update_post_meta($source,'_yws_links',$links);yws_update_scan_records([$after,$targetCheck]);return true;
}
add_action('wp_ajax_yws_link',function(){yws_guard();$d=yws_payload();$r=yws_add_link(absint($d['source']??0),absint($d['target']??0),$d['anchor']??'');if(is_wp_error($r))yws_error($r->get_error_message());wp_send_json_success(['verified'=>true]);});
function yws_remove_link($s,$t){
 if(!current_user_can('edit_post',$s)||yws_is_landing(get_post($s)))return new WP_Error('permission','Source permission denied');
 $old=get_post_meta($s,'_yws_links',true);if(!is_array($old)||!isset($old[$t]))return new WP_Error('missing','Link not found');
 $sp=wp_parse_url(get_permalink($s),PHP_URL_PATH);$tp=yws_path(get_permalink($t));$l=$old;unset($l[$t]);if($l)update_post_meta($s,'_yws_links',$l);else delete_post_meta($s,'_yws_links');
 $after=yws_fetch_real($sp);if($after['status']!=='ok'||isset($after['managed'][$tp])){update_post_meta($s,'_yws_links',$old);return new WP_Error('render','Link removal not verified; restored');}
 yws_update_scan_records([$after]);return true;
}
add_action('wp_ajax_yws_unlink',function(){yws_guard();$d=yws_payload();$r=yws_remove_link(absint($d['source']??0),absint($d['target']??0));if(is_wp_error($r))yws_error($r->get_error_message());wp_send_json_success(['verified'=>true]);});
function yws_link_block($id){
 $links=get_post_meta($id,'_yws_links',true);if(!is_array($links)||!$links)return '';$h='';
 foreach($links as $tid=>$l){$p=get_post((int)$tid);if(!$p||$p->post_status!=='publish')continue;$u=get_permalink($p);if(!yws_path($u))continue;$h.='<li><a href="'.esc_url($u).'">'.esc_html($l['anchor']).'</a></li>';}
 return $h?'<section data-yws-links="1" style="max-width:1160px;margin:24px auto;padding:16px 20px;border-top:1px solid #dfe8e1"><h2 style="font-size:20px">Related Resources</h2><ul>'.$h.'</ul></section>':'';
}
add_action('template_redirect',function(){if(is_admin()||wp_doing_ajax()||($_SERVER['REQUEST_METHOD']??'')!=='GET'||is_preview())return;$p=get_queried_object();if(!($p instanceof WP_Post)||$p->post_status!=='publish')return;$block=yws_link_block($p->ID);if(!$block)return;
 ob_start(function($html)use($block){if(str_contains($html,'data-yws-links="1"'))return $html;if(preg_match('~</main\s*>~i',$html))return preg_replace_callback('~</main\s*>~i',fn($m)=>$block.$m[0],$html,1);if(preg_match('~</article\s*>~i',$html))return preg_replace_callback('~</article\s*>~i',fn($m)=>$block.$m[0],$html,1);return $html;});
},-150);
add_filter('wp_insert_post_data',function($data,$postarr){
 $id=(int)($postarr['ID']??0);if(!$id||$data['post_status']!=='publish'||get_post_status($id)==='publish'||!get_post_meta($id,'_yws_kind',true))return $data;
 $path=get_post_meta($id,'_yws_planned_path',true);$oldSlug=get_post_field('post_name',$id);if($path&&$oldSlug!==$data['post_name']){$path=preg_replace('~[^/]+/$~',$data['post_name'].'/',$path);if(!yws_conflict($path,$data['post_name'],$data['post_type'],$id))update_post_meta($id,'_yws_planned_path',$path);}if($path&&yws_conflict($path,$data['post_name'],$data['post_type'],$id)){$data['post_status']='draft';update_post_meta($id,'_yws_route_review',1);}
 return $data;
},99,2);
add_action('save_post',function($id,$p){if($p->post_status!=='draft'||!get_post_meta($id,'_yws_kind',true)||!$p->post_name)return;$path=get_post_meta($id,'_yws_planned_path',true);if(!$path)return;$new=preg_replace('~[^/]+/$~',$p->post_name.'/',$path);if($new!==$path&&!yws_conflict($new,$p->post_name,$p->post_type,$id))update_post_meta($id,'_yws_planned_path',$new);},99,2);
add_action('transition_post_status',function($new,$old,$p){if($new!=='publish'||$old==='publish'||!get_post_meta($p->ID,'_yws_kind',true)||in_array($p->post_type,['yby_doc','yby_video'],true))return;$path=get_post_meta($p->ID,'_yws_planned_path',true);if(!$path||!function_exists('ybh7_route_key')||yws_conflict($path,$p->post_name,$p->post_type,$p->ID)){update_post_meta($p->ID,'_yws_route_review',1);return;}
 update_post_meta($p->ID,'_ybh7_path',$path);/* Existing Local route authority accepts approved YBY content via this flag. Only explicit publication of a new canvas draft sets it. */update_post_meta($p->ID,'_yby_saas_imported','1');update_option(ybh7_route_key($path),['id'=>$p->ID,'kind'=>$p->post_type,'path'=>$path],false);
},20,3);
function yws_audit(){ $a=get_option('yws_audit_v14',false);if(is_array($a))return $a;$f=YWS_DIR.'/audit-baseline.json';return is_file($f)?json_decode(file_get_contents($f),true):[]; }
function yws_audit_payload($nodes){
 $a=yws_audit();$status=[];foreach($a['results']??[] as $r)$status[$r['path']]=$r;$map=array_column($nodes,null,'id');$rows=[];$sources=[];$published=0;$scanPaths=[];$termSeen=[];
 foreach($nodes as $n){
  if(empty($n['wpid'])&&$n['status']==='route'&&!empty($n['path'])){
   $path=yws_path($n['path']);$scanPaths[$path]=$n['path'];$r=$status[$path]??null;$ok=$r&&$r['status']==='ok'&&($r['final']??'')===$path;$in=$ok?count($a['inbound'][$path]??[]):null;
   $rows[]=['id'=>$n['id'],'wpid'=>null,'label'=>$n['label'],'path'=>$n['path'],'edit'=>null,'status'=>$ok?($in===0?'inbound':'linked'):'pending','assigned'=>true,'inbound'=>$in,'content'=>$ok?count($a['content_inbound'][$path]??[]):null,'http'=>$r['status']??'not_scanned','links'=>[]];continue;
  }
  if($n['kind']==='type'&&!empty($n['term_id'])&&!empty($n['path'])&&!isset($termSeen[$n['term_id']])){
   $termSeen[$n['term_id']]=true;$path=yws_path($n['path']);$scanPaths[$path]=$n['path'];$r=$status[$path]??null;$ok=$r&&$r['status']==='ok'&&($r['final']??'')===$path;$in=$ok?count($a['inbound'][$path]??[]):null;
   $rows[]=['id'=>$n['id'],'wpid'=>null,'term_id'=>$n['term_id'],'label'=>$n['label'],'path'=>$n['path'],'edit'=>$n['edit'],'status'=>$ok?($in===0?'inbound':'linked'):($r&&$r['status']==='410'?'retired':'pending'),'assigned'=>true,'inbound'=>$in,'content'=>$ok?count($a['content_inbound'][$path]??[]):null,'http'=>$r['status']??'not_scanned','links'=>[]];continue;
  }
  if(empty($n['wpid'])||!empty($n['term_id'])||($n['post_status']??'')!=='publish'||empty($n['path']))continue;$path=yws_path($n['path']);$r=$status[$path]??null;$p=get_post($n['wpid']);if(!$p||in_array($p->post_type,['yby_doc','yby_video'],true))continue;$published++;$scanPaths[$path]=$n['path'];
  $q=$n['parent'];$unclassified=false;while($q&&isset($map[$q])){if(in_array($q,['unclassified','legacy'],true))$unclassified=true;$q=$map[$q]['parent']??null;}
  $verified=$r&&$r['status']==='ok'&&($r['final']??'')===$path;$in=$verified?count($a['inbound'][$path]??[]):null;$content=$verified?count($a['content_inbound'][$path]??[]):null;
  $st=$path==='/'?'linked':(!$verified?($r&&$r['status']==='410'?'retired':($r&&$r['status']==='ok'?'redirect':'pending')):($unclassified?'structure':($in===0?'inbound':'linked')));
  $rows[]=['id'=>$n['id'],'wpid'=>$n['wpid'],'label'=>$n['label'],'path'=>$n['path'],'edit'=>$n['edit'],'status'=>$st,'assigned'=>!$unclassified,'inbound'=>$in,'content'=>$content,'http'=>$r['status']??'not_scanned','links'=>[]];
  if($n['edit']&&$verified)$sources[]=$n['wpid'];
 }
 $byId=[];foreach($rows as $i=>$r)if($r['wpid'])$byId[$r['wpid']]=$i;
 foreach($rows as $r){if(!$r['wpid'])continue;$ls=get_post_meta($r['wpid'],'_yws_links',true);if(!is_array($ls))continue;foreach($ls as $tid=>$l)if(isset($byId[$tid]))$rows[$byId[$tid]]['links'][]=['sourceId'=>$r['id'],'sourceWpid'=>$r['wpid'],'sourceLabel'=>$r['label'],'anchor'=>$l['anchor'],'verified'=>in_array(yws_path($r['path']),$a['inbound'][yws_path($rows[$byId[$tid]]['path'])]??[],true)];}
 $g=yws_scan_graph($a,$scanPaths);$sources=[];foreach($rows as &$row){$p=yws_path($row['path']);$row['flags']=[];$row['incoming_sources']=array_keys($g['in'][$p]??[]);$row['reachable']=isset($g['seen'][$p])?true:($g['complete']&&isset($g['valid'][$p])?false:null);$row['robots']=$g['r'][$p]['robots']??null;
 if(isset($g['valid'][$p])){$row['inbound']=($g['complete']||$row['incoming_sources'])?count($row['incoming_sources']):null;$row['content']=($g['complete']||!empty($g['content'][$p]))?count($g['content'][$p]??[]):null;
  if(!$row['assigned'])$row['flags'][]='structure';if($g['complete']&&$p!=='/'&&$row['inbound']===0)$row['flags'][]='inbound';if($g['complete']&&$row['reachable']===false)$row['flags'][]='unreachable';if(!$g['complete']&&($row['inbound']===null||$row['reachable']===null))$row['flags'][]='pending';if(!$row['flags'])$row['flags'][]='linked';
  if(!empty($row['wpid'])&&!empty($row['edit'])&&!yws_is_landing(get_post($row['wpid'])))$sources[]=$row['wpid'];
 }elseif(isset($g['aliases'][$p])){$row['inbound']=null;$row['content']=null;$row['flags']=['redirect'];}elseif(isset($g['excluded'][$p])){$row['inbound']=null;$row['content']=null;$row['flags']=[$g['excluded'][$p]==='410'?'retired':'excluded'];}else{$row['inbound']=null;$row['content']=null;$row['flags']=['pending'];}
 $row['status']=$row['flags'][0];$row['http']=$g['r'][$p]['status']??'not_scanned';foreach($row['links'] as &$l){$sp=yws_path(get_permalink($l['sourceWpid']));$l['verified']=isset($g['in'][$p][$sp]);}unset($l);
 }unset($row);
 return ['rows'=>$rows,'published'=>$published,'scan_time'=>$a['scan_time']??null,'complete'=>$g['complete'],'sources'=>array_values(array_unique($sources)),'scanPaths'=>$scanPaths,'scanStats'=>['canonical'=>count($g['valid']),'retired'=>count(array_filter($g['excluded'],fn($v)=>$v==='410')),'aliases'=>count($g['aliases']),'failed'=>count($g['failed']),'unscanned'=>count(array_diff_key($scanPaths,$g['r'])),'zero'=>$g['zero'],'unreachable'=>$g['unreachable']]];
}
add_action('admin_menu',function(){add_menu_page('Website Structure','Website Structure','edit_posts','yby-website-structure',function(){echo '<div class="wrap" style="margin:8px 12px 0 0"><iframe title="Website Structure" allowfullscreen src="'.esc_url(admin_url('admin-post.php?action=yws_canvas')).'" style="display:block;width:100%;height:calc(100vh - 65px);border:0;background:#f4f7f5"></iframe></div>';},'dashicons-networking',24);add_submenu_page('yby-website-structure','Orphan Pages','Orphan Pages','edit_posts','yby-website-orphans',function(){echo '<div class="wrap" style="margin:8px 12px 0 0"><iframe title="Orphan Pages" allowfullscreen src="'.esc_url(admin_url('admin-post.php?action=yws_canvas&orphans=1')).'" style="display:block;width:100%;height:calc(100vh - 65px);border:0"></iframe></div>';});});
add_action('admin_post_yws_canvas',function(){if(!current_user_can('edit_posts'))wp_die('Permission denied',403);nocache_headers();header('Content-Type: text/html; charset=UTF-8');$nodes=yws_graph();$flags=JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES;
 $config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('yws_v14'),'audit'=>yws_audit_payload($nodes),'orphans'=>!empty($_GET['orphans']),'canScan'=>current_user_can('manage_options')];$html=file_get_contents(YWS_DIR.'/canvas.html');$html=str_replace(['__YBY_LIVE_DATA__','__YBY_CONFIG__'],[wp_json_encode($nodes,$flags),wp_json_encode($config,$flags)],$html);echo $html;exit;});

function yws_fetch_real($raw){
 $key=yws_path($raw);$out=['path'=>$key,'status'=>'error','final'=>'','links'=>[],'content'=>[],'managed'=>[],'evidence'=>[],'time'=>current_time('mysql',true)];
 if(!$key||!is_string($raw)||strpos($raw,'/')!==0||str_starts_with($raw,'//')||str_contains($raw,chr(92)))return $out;
 $url=home_url($raw);$seen=[];for($i=0;$i<5;$i++){
  if(isset($seen[$url])){$out['status']='redirect_loop';return $out;}$seen[$url]=true;
  $r=wp_remote_get($url,['timeout'=>8,'redirection'=>0,'limit_response_size'=>4000000,'headers'=>['User-Agent'=>'YBY Local Structure Audit/1.4','Cache-Control'=>'no-cache']]);if(is_wp_error($r)){$out['error']=$r->get_error_message();return $out;}
  $http=wp_remote_retrieve_response_code($r);$out['http']=$http;
  if($http>=300&&$http<400){$loc=wp_remote_retrieve_header($r,'location');if(!$loc){$out['status']=(string)$http;return $out;}$next=WP_Http::make_absolute_url($loc,$url);if(!yws_path($next)||wp_parse_url($next,PHP_URL_HOST)!=='yby-hunter.local'||wp_parse_url($next,PHP_URL_SCHEME)!=='http'||wp_parse_url($next,PHP_URL_PORT)){ $out['status']='external_redirect';return $out;}$url=$next;continue;}
  if($http!==200){$out['status']=(string)$http;return $out;}
  $body=wp_remote_retrieve_body($r);if(strlen($body)>=3999900||!str_contains(strtolower((string)wp_remote_retrieve_header($r,'content-type')),'html')){$out['status']='not_html';return $out;}
  $doc=new DOMDocument();$prior=libxml_use_internal_errors(true);$ok=$doc->loadHTML('<?xml encoding="UTF-8">'.$body,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);libxml_clear_errors();libxml_use_internal_errors($prior);if(!$ok)return $out;
  $out['status']='ok';$out['final']=yws_path($url);$out['robots']=(string)wp_remote_retrieve_header($r,'x-robots-tag');$xp=new DOMXPath($doc);
  foreach($xp->query('//meta[translate(@name,"ROBOTS","robots")="robots"]') as $m)$out['robots'].=' '.$m->getAttribute('content');
  foreach($xp->query('//link[translate(@rel,"CANONICAL","canonical")="canonical"]') as $l){$cu=WP_Http::make_absolute_url($l->getAttribute('href'),$url);$out['canonical']=yws_path($cu)?:'external';break;}
  $links=[];$content=[];foreach($xp->query('//a[@href]') as $a){$href=trim($a->getAttribute('href'));if(!$href||$href[0]==='#')continue;$absolute=WP_Http::make_absolute_url($href,$url);$p=yws_path($absolute);if(!$p||$p===$out['final'])continue;$query=wp_parse_url($absolute,PHP_URL_QUERY);if($query){parse_str($query,$params);$valid=true;foreach(array_keys($params) as $param)if(!str_starts_with($param,'utm_')&&!in_array($param,['gclid','fbclid','msclkid'],true)){$valid=false;break;}if(!$valid)continue;}
  $nav=false;$managed=false;$skip=false;$resource=false;for($e=$a->parentNode;$e instanceof DOMElement;$e=$e->parentNode){$tag=strtolower($e->tagName);if(in_array($tag,['script','style','template','noscript'],true)||$e->getAttribute('id')==='wpadminbar'){$skip=true;break;}if(in_array($tag,['header','footer','nav','aside'],true))$nav=true;if($e->getAttribute('data-yws-links')==='1')$managed=true;if(preg_match('/resource|related|document|product-family/i',$e->getAttribute('class')))$resource=true;}
  if($skip)continue;$links[$p]=true;if(!$nav)$content[$p]=true;if($managed)$out['managed'][$p]=trim($a->textContent);$out['evidence'][$p]=['href'=>$href,'kind'=>$nav?'navigation':($resource?'resource':'body'),'nofollow'=>stripos($a->getAttribute('rel'),'nofollow')!==false];}
  $out['links']=array_keys($links);$out['content']=array_keys($content);return $out;
 }$out['status']='redirect_limit';return $out;
}
function yws_scan_graph($audit,$paths){
 $r=[];foreach($audit['results']??[] as $x)if(isset($paths[$x['path']??'']))$r[$x['path']]=$x;
 $valid=[];$aliases=[];$excluded=[];$failed=[];foreach($paths as $p=>$raw){$x=$r[$p]??null;$st=$x['status']??'not_scanned';if($st==='ok'&&!empty($x['final'])){
  $final=$x['final'];$canonical=$x['canonical']??$final;if($canonical==='external'){$excluded[$p]='external_canonical';continue;}if($final===$p&&$canonical===$p){$valid[$p]=true;continue;}$aliases[$p]=$canonical!==$final?$canonical:$final;
 }elseif(in_array($st,['410','404','external_redirect'],true))$excluded[$p]=$st;else $failed[$p]=$st;}
 foreach($aliases as $p=>$q)if(!isset($valid[$q])){$failed[$p]='unverified_redirect_or_canonical';unset($aliases[$p]);}
 $in=[];$content=[];$g=[];foreach($valid as $p=>$yes){$x=$r[$p];foreach($x['links']??[] as $target){$q=$aliases[$target]??$target;if($p===$q||!isset($valid[$q]))continue;$g[$p][$q]=true;$in[$q][$p]=true;}foreach($x['content']??[] as $target){$q=$aliases[$target]??$target;if($p!==$q&&isset($valid[$q]))$content[$q][$p]=true;}}
 $seen=[];if(isset($valid['/'])){$seen=['/'=>true];$queue=['/'];for($i=0;$i<count($queue);$i++)foreach(array_keys($g[$queue[$i]]??[]) as $q)if(!isset($seen[$q])){$seen[$q]=true;$queue[]=$q;}}
 $complete=!$failed&&count($r)===count($paths);$zero=$complete?count(array_diff_key($valid,$in,['/'=>true])):null;$unreachable=$complete?count(array_diff_key($valid,$seen)):null;
 return compact('r','valid','aliases','excluded','failed','in','content','seen','complete','zero','unreachable');
}
function yws_update_scan_records($records){
 $a=yws_audit();$r=[];foreach($a['results']??[] as $x)$r[$x['path']]=$x;foreach($records as $x)if(!empty($x['path']))$r[$x['path']]=$x;
 $a['results']=array_values($r);$a['scan_time']=current_time('mysql',true);$a['complete']=false;update_option('yws_audit_v14',$a,false);
}
function yws_invalidate_path($path){
 if(!$path)return;$a=yws_audit();$old=$a['results']??[];$a['results']=array_values(array_filter($old,fn($r)=>$r['path']!==$path));if(count($old)!==count($a['results'])){$a['complete']=false;update_option('yws_audit_v14',$a,false);}
}
add_action('save_post',function($id,$p){if($p->post_status==='publish'&&!in_array($p->post_type,['revision','attachment','yby_doc','yby_video'],true))yws_invalidate_path(yws_path(get_permalink($p)));},120,2);
add_action('transition_post_status',function($new,$old,$p){if($new!==$old&&in_array('publish',[$new,$old],true))yws_invalidate_path(yws_path(get_permalink($p)));},120,3);
add_action('before_delete_post',function($id,$p){if($p->post_status==='publish')yws_invalidate_path(yws_path(get_permalink($p)));},20,2);
add_action('wp_ajax_yws_audit_scan',function(){
 yws_guard();if(!current_user_can('manage_options'))yws_error('Administrator required for full-site scan',403);$d=yws_payload();$mode=$d['mode']??'continue';if(!in_array($mode,['reset','continue','retry'],true))yws_error('Invalid scan mode');
 global $wpdb;$lock='yws_scan_v14';if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)yws_error('Another scan is running',409);
 try{$nodes=yws_graph();$p=yws_audit_payload($nodes);$paths=$p['scanPaths'];$a=$mode==='reset'?['results'=>[],'scan_time'=>current_time('mysql',true)]:yws_audit();$rows=[];foreach($a['results']??[] as $x)if(isset($paths[$x['path']]))$rows[$x['path']]=$x;
 if($mode==='retry')foreach($rows as $k=>$x)if(!in_array($x['status'],['ok','404','410','external_redirect'],true))unset($rows[$k]);
 $todo=array_diff_key($paths,$rows);foreach(array_slice($todo,0,3,true) as $key=>$raw){$v=yws_fetch_real($raw);$v['path']=$key;$rows[$key]=$v;}
 $a['results']=array_values($rows);$a['scan_time']=current_time('mysql',true);$stats=yws_scan_graph($a,$paths);$a['complete']=$stats['complete'];update_option('yws_audit_v14',$a,false);
 $result=['done'=>count($rows),'total'=>count($paths),'remaining'=>count(array_diff_key($paths,$rows)),'failed'=>count($stats['failed']),'complete'=>$stats['complete']];
 }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}wp_send_json_success($result);
});
