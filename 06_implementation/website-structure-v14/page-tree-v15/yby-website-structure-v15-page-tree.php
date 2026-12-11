<?php
/** Plugin Name: YBY Website Structure — Page Tree V1.5
 * Description: Local-only tree table adapter. Reuses V1.4 graph, creation and permissions.
 * Version: 1.5.0
 */
if (!defined('ABSPATH') || get_option('home')!=='http://yby-hunter.local' || !defined('YWS_DIR') || !function_exists('yws_graph')) return;
function yws_tree_nodes(){
 $nodes=yws_graph();foreach($nodes as &$n){if(!empty($n['wpid'])&&($n['post_type']??'')==='yby_sku')$n['modelCode']=(string)get_post_meta($n['wpid'],'ypim_code',true);}unset($n);return $nodes;
}
add_action('admin_menu',function(){add_submenu_page('yby-website-structure','Page Tree','Page Tree','edit_posts','yby-website-page-tree',function(){
 if(!current_user_can('edit_posts'))wp_die('Permission denied','',['response'=>403]);
 echo '<div class="wrap" style="margin:8px 12px 0 0"><iframe title="Page Tree" allowfullscreen src="'.esc_url(admin_url('admin-post.php?action=yws_page_tree')).'" style="display:block;width:100%;height:calc(100vh - 65px);border:0;background:#f4f7f5"></iframe></div>';
 },1);},30);
add_action('admin_post_yws_page_tree',function(){
 if(!current_user_can('edit_posts'))wp_die('Permission denied','',['response'=>403]);
 $file=YWS_DIR.'/page-tree.html';if(!is_readable($file))wp_die('Page Tree asset missing','',['response'=>503]);
 nocache_headers();header('Content-Type: text/html; charset=UTF-8');
 $flags=JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES;
 $config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('yws_v14'),'base'=>home_url('/'),'visual'=>admin_url('admin.php?page=yby-website-structure')];
 echo str_replace(['__YBY_LIVE_DATA__','__YBY_CONFIG__'],[wp_json_encode(yws_tree_nodes(),$flags),wp_json_encode($config,$flags)],file_get_contents($file));exit;
});
add_action('wp_ajax_yws_tree_graph',function(){yws_guard();wp_send_json_success(['nodes'=>yws_tree_nodes()]);});
