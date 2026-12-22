<?php
/**
 * Plugin Name: Galimany Search for Agents
 * Description: Buscador público local para agentes IA: índice local, recuperación de fragmentos en Markdown y JSON, sinónimos ES/CA/EN y analítica privacy-first, sin API keys ni servicios externos.
 * Version: 1.2.0
 * Author: Francesc Galimany
 * Author URI: https://meridianset.com/
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: galimany-search-for-agents
 */
if (!defined('ABSPATH')) exit;
final class MS_Agent_Search {
    const OPT='msas_options'; const STATE='msas_state'; const CRON='msas_index_batch'; const DAILY='msas_daily_index';
    const NS='agent-search/v1'; const VERSION='1.2.0';
    static function boot(){
        add_action('init',[__CLASS__,'rewrite']);
        add_filter('query_vars',function($v){$v[]='msas_route';return $v;});
        add_action('parse_request',[__CLASS__,'dispatch'],0);
        add_action('rest_api_init',[__CLASS__,'rest']);
        add_action('wp_head',[__CLASS__,'head'],5);
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_msas_save',[__CLASS__,'save']);
        add_action('admin_post_msas_rebuild',[__CLASS__,'manual']);
        add_action('admin_post_msas_stop',[__CLASS__,'stop']);
        add_action(self::CRON,[__CLASS__,'batch']);
        add_action(self::DAILY,[__CLASS__,'daily']);
        add_action('save_post',[__CLASS__,'on_save'],100,2);
        add_action('before_delete_post',[__CLASS__,'remove']);
        add_action('added_post_meta',[__CLASS__,'on_meta'],100,4);
        add_action('updated_post_meta',[__CLASS__,'on_meta'],100,4);
        add_action('deleted_post_meta',[__CLASS__,'on_meta'],100,4);
    }
    static function table(){global $wpdb;return $wpdb->prefix.'msas_index';}
    static function options(){return wp_parse_args((array)get_option(self::OPT,[]),['enabled'=>1,'pretty'=>1,'limit'=>5,'rate'=>60,'exclude'=>'','references'=>'']);}
    static function active(){return !empty(self::options()['enabled']) && (bool)get_option('blog_public');}
    static function activate(){
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$t=self::table();$coll=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $t (
            post_id bigint(20) unsigned NOT NULL,
            title text NOT NULL,
            body longtext NOT NULL,
            norm_title text NOT NULL,
            norm_body longtext NOT NULL,
            updated datetime NOT NULL,
            PRIMARY KEY  (post_id)
        ) $coll;");
        self::rewrite();flush_rewrite_rules(false);
        if(!wp_next_scheduled(self::DAILY)) wp_schedule_event(time()+DAY_IN_SECONDS,'daily',self::DAILY);
        self::start();
    }
    static function deactivate(){wp_clear_scheduled_hook(self::CRON);wp_clear_scheduled_hook(self::DAILY);delete_option(self::STATE);delete_option('msas_lock');flush_rewrite_rules(false);}
    static function rewrite(){add_rewrite_rule('^\\.well-known/search/?$','index.php?msas_route=search','top');add_rewrite_rule('^\\.well-known/agent-search/?$','index.php?msas_route=docs','top');}
    static function endpoint($doc=false){$o=self::options();return $o['pretty']?home_url($doc?'/.well-known/agent-search':'/.well-known/search'):rest_url(self::NS.($doc?'/discovery':'/search'));}
    static function head(){if(!self::active()||(is_singular()&&!self::eligible(get_post())))return;$base=self::endpoint();$url=$base.(strpos($base,'?')===false?'?':'&').'q={query}';
        $meta=['agent:instructions'=>'Search public content on this site using keywords or natural-language questions. Results contain source excerpts in Markdown.','agent:endpoint'=>$url,'agent:method'=>'GET','agent:documentation'=>self::endpoint(true)];
        foreach($meta as $k=>$v)echo '<meta name="'.esc_attr($k).'" content="'.esc_attr($v).'" />'."\n";
    }
    static function excluded(){return array_filter(array_map('absint',preg_split('/[\s,;]+/',self::options()['exclude'])));}
    static function eligible($p){
        if(!($p instanceof WP_Post)||$p->post_status!=='publish'||$p->post_password!==''||!in_array($p->post_type,['page','post'],true)||in_array($p->ID,self::excluded(),true)||!get_option('blog_public'))return false;
        if((string)get_post_meta($p->ID,'_yoast_wpseo_meta-robots-noindex',true)==='1')return false;
        $r=(array)get_post_meta($p->ID,'rank_math_robots',true);if(in_array('noindex',$r,true)||in_array('none',$r,true))return false;
        if((string)get_post_meta($p->ID,'_seopress_robots_index',true)==='yes')return false;
        // Exclude children behind a private/password protected ancestor.
        foreach(get_post_ancestors($p) as $id){$a=get_post($id);if(!$a||$a->post_status!=='publish'||$a->post_password!=='')return false;}
        return (bool)apply_filters('msas_indexable_post',true,$p);
    }
    static function cut($s,$n){return function_exists('mb_substr')?mb_substr($s,0,$n,'UTF-8'):wp_check_invalid_utf8(substr($s,0,$n),true);}
    static function clean($html){
        if(!is_string($html)||$html==='')return '';
        $html=strip_shortcodes($html);$html=preg_replace('~<!--.*?-->~s',' ',$html);
        $html=preg_replace('~<(script|style|noscript|template|iframe|svg|form|textarea|select|video|audio|button|head)\b[^>]*>.*?</\1\s*>~is',' ',$html);
        if(class_exists('DOMDocument')&&strlen($html)<2000000){
            $dom=new DOMDocument();$prev=libxml_use_internal_errors(true);
            $ok=$dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
            if($ok){$xp=new DOMXPath($dom);$nodes=$xp->query('//*[@hidden or @aria-hidden="true" or contains(translate(@style,"ABCDEFGHIJKLMNOPQRSTUVWXYZ ","abcdefghijklmnopqrstuvwxyz"),"display:none") or contains(translate(@style,"ABCDEFGHIJKLMNOPQRSTUVWXYZ ","abcdefghijklmnopqrstuvwxyz"),"visibility:hidden") or self::input or self::form or self::script or self::style]');
                if($nodes)for($i=$nodes->length-1;$i>=0;$i--){$n=$nodes->item($i);if($n&&$n->parentNode)$n->parentNode->removeChild($n);}
                $b=$dom->getElementsByTagName('body')->item(0);if($b)$html=$dom->saveHTML($b);
            }libxml_clear_errors();libxml_use_internal_errors($prev);
        }
        $html=preg_replace('~</?(?:p|div|section|article|h[1-6]|li|br|tr|blockquote|main|header|footer)\b[^>]*>~i',"\n",$html);
        $s=html_entity_decode(wp_strip_all_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $s=preg_replace('/[^\S\n]+/u',' ',$s);$s=preg_replace('/\n\s*\n+/u',"\n",$s);return trim((string)$s);
    }
    static function elementor($nodes,&$out,$depth=0){
        if(!is_array($nodes)||$depth>30||count($out)>300)return;
        foreach($nodes as $node){if(!is_array($node))continue;$s=$node['settings']??[];if(!is_array($s))$s=[];
            if(!empty($s['hide_desktop'])&&!empty($s['hide_tablet'])&&!empty($s['hide_mobile']))continue;
            $type=$node['widgetType']??'';
            $keys=['heading'=>['title'],'text-editor'=>['editor'],'html'=>['html'],'button'=>['text'],'icon-box'=>['title_text','description_text'],'image-box'=>['title_text','description_text'],'call-to-action'=>['title','description','button'],'testimonial'=>['testimonial_content'],'alert'=>['alert_title','alert_description'],'accordion'=>['tabs'],'toggle'=>['tabs'],'tabs'=>['tabs'],'icon-list'=>['icon_list']];
            foreach($keys[$type]??[] as $key){$v=$s[$key]??null;if(is_string($v)){$t=self::clean($v);if($t!=='')$out[]=$t;}elseif(is_array($v)){foreach($v as $item){if(!is_array($item))continue;foreach(['tab_title','tab_content','text'] as $k)if(isset($item[$k])&&is_string($item[$k])){$t=self::clean($item[$k]);if($t!=='')$out[]=$t;}}}}
            if(isset($node['elements']))self::elementor($node['elements'],$out,$depth+1);
        }
    }
    static function norm($s){$s=remove_accents((string)$s);$s=function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$s)??'');}
    static function sample_query(){
        $posts=get_posts(['post_type'=>['page','post'],'post_status'=>'publish','has_password'=>false,'posts_per_page'=>5,'orderby'=>'modified','order'=>'DESC','no_found_rows'=>true]);
        foreach($posts as $p){
            if(!self::eligible($p))continue;
            $title=trim(preg_replace('/\s+/u',' ',self::clean($p->post_title)));
            if($title==='')continue;
            $words=preg_split('/\s+/u',$title,-1,PREG_SPLIT_NO_EMPTY);
            if($words)return self::cut(implode(' ',array_slice($words,0,3)),80);
        }
        return 'servicios';
    }
    static function index($id){global $wpdb;$p=get_post($id);if(!self::eligible($p)){self::remove($id);return;}
        $parts=[self::clean($p->post_excerpt),self::clean($p->post_content)];
        $raw=get_post_meta($id,'_elementor_data',true);if(is_string($raw)&&strlen($raw)<5000000){$nodes=json_decode($raw,true);self::elementor($nodes,$parts);}
        $parts=array_values(array_unique(array_filter($parts)));$title=self::clean($p->post_title);$body=self::cut(implode("\n",$parts),60000);
        if($title===''&&$body===''){self::remove($id);return;}
        $wpdb->replace(self::table(),['post_id'=>$id,'title'=>$title,'body'=>$body,'norm_title'=>self::norm($title),'norm_body'=>self::norm($body),'updated'=>current_time('mysql',true)],['%d','%s','%s','%s','%s','%s']);
    }
    static function remove($id){global $wpdb;$wpdb->delete(self::table(),['post_id'=>absint($id)],['%d']);}
    static function on_save($id,$p){if(wp_is_post_revision($id)||wp_is_post_autosave($id)||!in_array($p->post_type,['post','page'],true))return;self::index($id);}
    static function on_meta($mid,$id,$key,$value){if(in_array($key,['_elementor_data','rank_math_robots','_yoast_wpseo_meta-robots-noindex','_seopress_robots_index'],true))self::index($id);}
    static function schedule(){if(!wp_next_scheduled(self::CRON))wp_schedule_single_event(time()+10,self::CRON);}
    static function start(){update_option(self::STATE,['cursor'=>0,'running'=>1,'processed'=>0,'started'=>time()],false);self::schedule();}
    static function daily(){if(empty(get_option(self::STATE,[])['running']))self::start();}
    static function batch(){global $wpdb;$s=get_option(self::STATE,[]);if(empty($s['running']))return;
        $old=(int)get_option('msas_lock',0);if($old&&$old>time()-180){self::schedule();return;}if($old)delete_option('msas_lock');if(!add_option('msas_lock',time(),'','no')){self::schedule();return;}
        try{$ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type IN ('post','page') ORDER BY ID ASC LIMIT 40",(int)$s['cursor']));
            foreach($ids as $id){self::index((int)$id);$s['cursor']=(int)$id;$s['processed']++;}
            if(count($ids)<40){$s['running']=0;$s['finished']=time();$t=self::table();$wpdb->query("DELETE i FROM $t i LEFT JOIN {$wpdb->posts} p ON i.post_id=p.ID WHERE p.ID IS NULL");}
            if(!empty(get_option(self::STATE,[])['running']))update_option(self::STATE,$s,false);
        }finally{delete_option('msas_lock');}
        if(!empty(get_option(self::STATE,[])['running']))self::schedule();
    }
    static function terms($q){
        $stop=explode(' ','que cual cuales como donde cuando quien quienes cuanto cuantos cuantas una uno unos unas del las los les els amb per para por con sin sobre desde entre esta este esto estas estos es son se su sus mi mis tu tus de la el en un i y o a al the and or of to in on for with is are what which how where can do does me my you your company empresa empresas empreses negocio negocios negoci serveis servicio servicios service services offer ofrece ofreceis oferiu');
        $words=explode(' ',self::norm($q));$words=array_values(array_unique(array_filter($words,function($w)use($stop){return strlen($w)>=2&&!in_array($w,$stop,true);})));return array_slice($words,0,12);
    }
    static function groups(){
        $defaults=[
            'precio precios preu preus coste costos cost costs price prices pricing tarifa tarifas tarifa tarifes presupuesto pressupost quote quotes',
            'contacto contacte contact soporte suport support ayuda ajuda help telefono telefon phone email correo correu whatsapp',
            'servicio servicios servei serveis service services producto productos producte productes product products catalogo cataleg catalog solucion soluciones solucio solucions solution solutions',
            'reserva reservas reservar reserves booking bookings book cita citas cites appointment appointments horario horarios horari horaris schedule',
            'empresa empresas empreses nosotros nosaltres about equipo equip team historia historia company companies business businesses agencia agencia agency',
            'web webs website websites pagina pagines paginas wordpress aplicacion aplicaciones aplicacio aplicacions app apps application applications software',
            'guia guias guies guide guides documentacion documentacio docs documentation manual tutorial tutoriales faq preguntas preguntes questions',
            'inteligencia intelligencia artificial ia ai automatizacion automatitzacio automation agente agentes agent agents chatbot',
            'video videos audiovisual audiovisuals diseno disseny design anuncio anuncios anuncis anunci publicidad publicitat advertising',
            'posicionamiento posicionament seo geo visibilidad visibilitat visibility marketing'
        ];
        return (array)apply_filters('msas_synonym_groups',$defaults);
    }
    static function expand($words){$groups=array_map(function($g){return explode(' ',self::norm($g));},self::groups());$out=[];
        foreach($words as $w){$alts=[$w=>1.0];foreach($groups as $g)if(in_array($w,$g,true))foreach($g as $a)if(!isset($alts[$a]))$alts[$a]=0.60;$out[$w]=$alts;}return $out;
    }
    static function match_word($s,$w){return strpos(' '.$s.' ',' '.$w.' ')!==false;}
    static function score($text,$groups){$n=self::norm($text);$score=0;foreach($groups as $alts){$best=0;foreach($alts as $w=>$weight)if(self::match_word($n,$w))$best=max($best,$weight);$score+=$best;}return $score;}
    static function chunks($body){$words=preg_split('/\s+/u',trim($body),-1,PREG_SPLIT_NO_EMPTY);if(!$words)return []; $out=[];for($i=0,$n=count($words);$i<$n;$i+=120){$out[]=implode(' ',array_slice($words,$i,155));if($i+155>=$n)break;}return $out;}
    static function references(){ $out=[];foreach(preg_split('/\R/u',self::options()['references']) as $line){$p=explode('|',$line,3);if(count($p)!==3)continue;$url=esc_url_raw(trim($p[0]),['https']);$host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));$root=strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST));$root=preg_replace('/^www\./','',$root);if(!$root||($host!==$root&&substr($host,-strlen('.'.$root))!=='.'.$root))continue;$title=sanitize_text_field($p[1]);$body=sanitize_textarea_field($p[2]);if($url&&$title&&$body)$out[]=['title'=>$title,'url'=>$url,'body'=>$body,'type'=>'reference','updated'=>null];if(count($out)>=100)break;}return $out;}
    static function rate(){ $o=self::options();$limit=(int)$o['rate'];if($limit<=0)return true;$ip=$_SERVER['REMOTE_ADDR']??'unknown';$key='msas_rl_'.substr(hash_hmac('sha256',$ip.'|'.floor(time()/60),wp_salt('nonce')),0,32);$n=(int)get_transient($key);if($n>=$limit)return false;set_transient($key,$n+1,70);return true;}
    static function search($q,$limit=0){global $wpdb;$q=trim(sanitize_text_field($q));$q=self::cut($q,300);$words=self::terms($q);if(!$words)return [];$groups=self::expand($words);$o=self::options();$limit=$limit?min(10,max(1,$limit)):(int)$o['limit'];
        $clauses=[];$args=[];$all=[];foreach($groups as $alts)foreach($alts as $w=>$weight)$all[$w]=true;
        foreach(array_slice(array_keys($all),0,100) as $w){$like='%'.$wpdb->esc_like($w).'%';$clauses[]='(i.norm_title LIKE %s OR i.norm_body LIKE %s)';$args[]=$like;$args[]=$like;}
        if(!$clauses)return [];$t=self::table();$where=implode(' OR ',$clauses);
        // Bound work on small business sites. Rank the candidate pool by query hits before chunk scoring.
        $rank=[];$rankargs=[];foreach($words as $w){$like='%'.$wpdb->esc_like($w).'%';$rank[]='(3*(i.norm_title LIKE %s)+(i.norm_body LIKE %s))';$rankargs[]=$like;$rankargs[]=$like;}
        $sql="SELECT i.post_id,i.title,i.body,i.updated FROM $t i INNER JOIN {$wpdb->posts} p ON p.ID=i.post_id WHERE p.post_status='publish' AND p.post_password='' AND p.post_type IN ('post','page') AND ($where) ORDER BY ".implode('+',$rank)." DESC,i.post_id DESC LIMIT 160";
        $rows=$wpdb->get_results($wpdb->prepare($sql,array_merge($args,$rankargs)),ARRAY_A);$docs=[];
        foreach((array)$rows as $r){$p=get_post((int)$r['post_id']);if(!self::eligible($p))continue;$url=get_permalink($p);if(!$url)continue;$docs[]=['title'=>$r['title'],'body'=>$r['body'],'url'=>$url,'type'=>'wordpress','updated'=>get_post_modified_time('c',true,$p)];}
        $docs=array_merge($docs,self::references());$results=[];
        foreach($docs as $d){$title=self::score($d['title'],$groups);$best=-1;$snippet='';foreach(self::chunks($d['body']) as $chunk){$s=self::score($chunk,$groups);if($s>$best){$best=$s;$snippet=$chunk;}}$best=max(0,$best);if($title+$best<=0)continue;$score=($title*0.55+$best*0.45)/count($groups);$coverage=max($title,$best)/count($groups);if($coverage<0.10)continue;
            $results[]=['title'=>$d['title'],'url'=>$d['url'],'excerpt'=>self::cut($snippet,1600),'score'=>round(min(1,$score),3),'source_type'=>$d['type'],'modified'=>$d['updated']];}
        usort($results,function($a,$b){return $b['score']<=>$a['score'];});$seen=[];$unique=[];foreach($results as $r){if(isset($seen[$r['url']]))continue;$seen[$r['url']]=1;$unique[]=$r;if(count($unique)>=$limit)break;}return $unique;
    }
    static function discovery(){return ['name'=>'Galimany Search for Agents','site'=>get_bloginfo('name'),'version'=>self::VERSION,'endpoint'=>self::endpoint(),'rest_endpoint'=>rest_url(self::NS.'/search'),'methods'=>['GET','QUERY'],'query_parameter'=>'q','formats'=>['markdown','json'],'default_format'=>self::options()['pretty']?'markdown':'json','max_query_characters'=>300,'max_results'=>10,'retrieval'=>'local lexical ranking with multilingual synonym expansion; no generative answer','scope'=>'Public WordPress posts and pages plus administrator-provided public references.','example'=>add_query_arg('q',self::sample_query(),self::endpoint())];}
    static function md($s){return str_replace(['\\','`','[',']','<','>','*','_','#','|'],['\\\\','\\`','\\[','\\]','&lt;','&gt;','\\*','\\_','\\#','\\|'],str_replace(["\r","\n"],' ',(string)$s));}
    static function markdown($q,$results){$m="# Search results\n\nQuery: ".self::md($q)."\n\n";if(!$results)return $m."No matching public content found.\n";
        foreach($results as $r){$m.='## '.self::md($r['title'])."\n\nSource: ".esc_url_raw($r['url'])."\n\nRelevance: ".$r['score']."\n\n".self::md($r['excerpt'])."\n\n";}return $m;}
    static function rest(){register_rest_route(self::NS,'/search',['methods'=>'GET, QUERY','permission_callback'=>'__return_true','callback'=>[__CLASS__,'rest_search']]);register_rest_route(self::NS,'/discovery',['methods'=>'GET','permission_callback'=>'__return_true','callback'=>function(){if(!self::active())return new WP_Error('disabled','Search disabled',['status'=>404]);return rest_ensure_response(self::discovery());}]);add_filter('rest_pre_serve_request',[__CLASS__,'rest_markdown'],10,4);}
    static function rest_search($req){if(!self::active())return new WP_Error('disabled','Search disabled',['status'=>404]);if(!self::rate())return new WP_Error('rate_limit','Too many requests',['status'=>429]);$q=$req->get_param('q');if($req->get_method()==='QUERY'&&(!$q||!is_string($q)))$q=self::body_query($req->get_body(),$req->get_header('content-type'));if(!is_string($q)||trim($q)===''||strlen($q)>1200)return new WP_Error('invalid_query','Supply q (maximum 300 characters).',['status'=>400]);$q=self::cut(sanitize_text_field($q),300);$results=self::search($q,absint($req->get_param('limit')));if($req->get_method()!=='HEAD')MSAS_Analytics::record($q,count($results),'REST',in_array($req->get_param('msas_test'),['1',1],true));$r=new WP_REST_Response(['query'=>$q,'count'=>count($results),'results'=>$results],200);$r->header('Cache-Control','no-store');return $r;}
    static function rest_markdown($served,$result,$request,$server){if($served||$request->get_route()!=='/'.self::NS.'/search'||$result->get_status()!==200)return $served;$format=$request->get_param('format');if($format==='markdown'||($format!=='json'&&strpos((string)$request->get_header('accept'),'text/markdown')!==false)){header('Content-Type: text/markdown; charset=UTF-8',true);header('X-Content-Type-Options: nosniff');$d=$result->get_data();echo self::markdown($d['query'],$d['results']);return true;}return $served;}
    static function body_query($body,$type){if(strlen($body)>4096)return '';if(stripos((string)$type,'application/json')!==false){$data=json_decode($body,true);return is_array($data)&&is_string($data['q']??null)?$data['q']:'';}return $body;}
    static function send($data,$status=200,$md=false){status_header($status);nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Type: '.($md?'text/markdown':'application/json').'; charset=UTF-8');if($status===429)header('Retry-After: 60');if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $md?$data:wp_json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
    static function dispatch($wp){$route=$wp->query_vars['msas_route']??'';$path=trim((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/');$base=trim((string)wp_parse_url(home_url('/'),PHP_URL_PATH),'/');if($base&&strpos($path,$base.'/')===0)$path=substr($path,strlen($base)+1);
        if($path==='.well-known/search')$route='search';elseif($path==='.well-known/agent-search')$route='docs';if(!in_array($route,['search','docs'],true))return;
        if(!self::active())self::send(['error'=>'Search disabled'],404);$method=$_SERVER['REQUEST_METHOD']??'GET';if(!in_array($method,['GET','HEAD','QUERY'],true)){header('Allow: GET, HEAD, QUERY');self::send(['error'=>'Method not allowed'],405);}
        if($route==='docs'){self::send(self::discovery());}if(!self::rate())self::send(['error'=>'Too many requests'],429);
        $q=isset($_GET['q'])&&is_string($_GET['q'])?wp_unslash($_GET['q']):'';if($method==='QUERY'&&$q==='')$q=self::body_query((string)file_get_contents('php://input',false,null,0,4097),$_SERVER['CONTENT_TYPE']??'');
        if(trim($q)===''||strlen($q)>1200)self::send(['error'=>'Supply q (maximum 300 characters).','documentation'=>self::endpoint(true)],400);$q=self::cut(sanitize_text_field($q),300);$limit=isset($_GET['limit'])&&is_scalar($_GET['limit'])?absint($_GET['limit']):0;$r=self::search($q,$limit);if($method!=='HEAD')MSAS_Analytics::record($q,count($r),'well-known',isset($_GET['msas_test'])&&$_GET['msas_test']==='1');$format=isset($_GET['format'])&&is_string($_GET['format'])?sanitize_key($_GET['format']):'';$json=$format==='json'||($format!=='markdown'&&strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false&&strpos($_SERVER['HTTP_ACCEPT']??'','text/markdown')===false);
        if($json)self::send(['query'=>$q,'count'=>count($r),'results'=>$r]);self::send(self::markdown($q,$r),200,true);
    }
    static function menu(){add_options_page('Galimany Search for Agents','Search for Agents','manage_options','msas',[__CLASS__,'admin']);}
    static function guard($action){if(!current_user_can('manage_options'))wp_die('Acceso denegado','',['response'=>403]);check_admin_referer($action);}
    static function back(){wp_safe_redirect(admin_url('options-general.php?page=msas'));exit;}
    static function save(){self::guard('msas_save');$p=wp_unslash($_POST);$old=self::options();$o=['enabled'=>empty($p['enabled'])?0:1,'pretty'=>empty($p['pretty'])?0:1,'limit'=>min(10,max(1,absint($p['limit']??5))),'rate'=>min(600,max(10,absint($p['rate']??60))),'exclude'=>implode(',',array_filter(array_map('absint',preg_split('/[\s,;]+/',is_string($p['exclude']??null)?$p['exclude']:'')))),'references'=>self::cut(sanitize_textarea_field(is_string($p['references']??null)?$p['references']:''),50000)];update_option(self::OPT,$o,false);if($old['exclude']!==$o['exclude'])self::start();self::back();}
    static function manual(){self::guard('msas_rebuild');if(empty(get_option(self::STATE,[])['running']))self::start();self::batch();self::back();}
    static function stop(){self::guard('msas_stop');$s=get_option(self::STATE,[]);$s['running']=0;update_option(self::STATE,$s,false);wp_clear_scheduled_hook(self::CRON);self::back();}
    static function admin(){global $wpdb;if(!current_user_can('manage_options'))return;$o=self::options();$s=get_option(self::STATE,[]);$count=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::table());$sample=self::sample_query();$test=add_query_arg(['q'=>$sample,'msas_test'=>'1'],self::endpoint());$json=add_query_arg('format','json',$test);$rest=add_query_arg(['q'=>$sample,'msas_test'=>'1'],rest_url(self::NS.'/search'));
        ?>
        <div class="wrap msas-wrap"><h1>Galimany Search for Agents <small>1.2.0</small></h1><p>Recuperación de contenido público para agentes de IA, sin servicios externos, API keys ni costes de tokens.</p>
        <style>.msas-wrap{max-width:1000px}.msas-wrap .msas-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin:18px 0}.msas-wrap .msas-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:15px}.msas-wrap h2{margin-top:0}.msas-wrap code{overflow-wrap:anywhere}.msas-wrap textarea{width:100%;max-width:850px}.msas-wrap .msas-number{font-size:30px;font-weight:600;display:block;margin:10px 0}.msas-wrap small{font-size:13px;color:#646970}.msas-wrap .msas-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}</style>
        <div class="msas-grid"><div class="msas-card"><h2>Servicio</h2><span class="msas-number"><?php echo self::active()?'Activo':'Desactivado'; ?></span><small>Solo sitios públicos</small></div><div class="msas-card"><h2>Documentos en índice</h2><span class="msas-number"><?php echo esc_html($count); ?></span><small><?php echo esc_html(count(self::references())); ?> referencias adicionales</small></div><div class="msas-card"><h2>Indexación</h2><span class="msas-number"><?php echo empty($s['running'])?'En reposo':'En curso'; ?></span><small><?php echo esc_html((int)($s['processed']??0)); ?> registros revisados en el ciclo actual</small></div></div>
        <p><a class="button button-primary" href="<?php echo esc_url(admin_url('options-general.php?page=msas-analytics')); ?>">Ver estadísticas de agentes IA</a></p><div class="msas-card"><h2>Prueba de búsqueda y descubrimiento</h2><p><code><?php echo esc_html(self::endpoint()); ?></code></p><p><a class="button" href="<?php echo esc_url($test); ?>" target="_blank" rel="noopener">Probar búsqueda</a> <a class="button" href="<?php echo esc_url($json); ?>" target="_blank" rel="noopener">Ver JSON</a> <a class="button" href="<?php echo esc_url(self::endpoint(true)); ?>" target="_blank" rel="noopener">Descubrimiento</a> <a class="button" href="<?php echo esc_url($rest); ?>" target="_blank" rel="noopener">REST alternativo</a></p><form method="get" action="<?php echo esc_url(self::endpoint()); ?>" target="_blank"><label for="msas-q">Consulta personalizada</label> <input id="msas-q" name="q" type="search" maxlength="300" required class="regular-text" placeholder="Ej.: servicios, precios o contacto"><input type="hidden" name="format" value="markdown"><input type="hidden" name="msas_test" value="1"><?php if(!get_option('permalink_structure')&&!$o['pretty']): ?><input type="hidden" name="rest_route" value="/<?php echo esc_attr(self::NS); ?>/search"><?php endif; ?> <button class="button">Buscar</button></form><p>Si Plesk, Apache o Nginx reservan <code>/.well-known/</code>, desactiva la ruta corta y utiliza REST.</p></div>
        <div class="msas-card"><h2>Indexación automática</h2><p>Se actualiza al guardar entradas y páginas, y mediante un repaso diario por lotes de 40 registros. WP-Cron debe estar operativo. No se ejecutan shortcodes ni JavaScript.</p><div class="msas-actions"><form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post"><input type="hidden" name="action" value="msas_rebuild"><?php wp_nonce_field('msas_rebuild'); ?><button class="button button-primary"><?php echo empty($s['running'])?'Reindexar contenido':'Procesar siguiente lote'; ?></button></form><?php if(!empty($s['running'])): ?><form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post"><input type="hidden" name="action" value="msas_stop"><?php wp_nonce_field('msas_stop'); ?><button class="button">Detener repaso</button></form><?php endif; ?></div></div>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post"><input type="hidden" name="action" value="msas_save"><?php wp_nonce_field('msas_save'); ?>
        <div class="msas-card"><h2>Configuración</h2><p><label><input type="checkbox" name="enabled" value="1" <?php checked($o['enabled']); ?>> Activar búsqueda pública y metadatos de descubrimiento</label></p><p><label><input type="checkbox" name="pretty" value="1" <?php checked($o['pretty']); ?>> Anunciar la ruta corta <code>/.well-known/search</code> (si se desmarca, se anuncia REST)</label></p><p><label>Resultados por defecto <input type="number" name="limit" min="1" max="10" value="<?php echo esc_attr($o['limit']); ?>" class="small-text"></label></p><p><label>Consultas aproximadas por IP y minuto <input type="number" name="rate" min="10" max="600" value="<?php echo esc_attr($o['rate']); ?>" class="small-text"></label></p><p><label for="msas-exclude">Excluir IDs de páginas o entradas (separados por comas)</label></p><input id="msas-exclude" name="exclude" class="large-text" value="<?php echo esc_attr($o['exclude']); ?>"><p class="description">Se excluyen automáticamente borradores, páginas privadas, protegidas por contraseña y marcas noindex de Rank Math, Yoast y SEOPress. Para otros sistemas usa IDs o el filtro msas_indexable_post.</p></div>
        <div class="msas-card"><h2>Referencias de otros subdominios</h2><p>Añade fichas de contenido ya publicado en otros subdominios del mismo dominio. No se rastrean automáticamente. Mantén estas descripciones actualizadas; aparecen como referencias manuales.</p><label for="msas-refs">Una línea por ficha: URL HTTPS | Título | Descripción pública</label><textarea rows="9" id="msas-refs" name="references" placeholder="https://docs.tusitio.com/ejemplo/ | Título | Descripción pública"><?php echo esc_textarea($o['references']); ?></textarea><p class="description">No incluyas información privada o noindex. Máximo 100 referencias. No modifica llms.txt, robots.txt ni Schema.</p></div><?php submit_button('Guardar configuración'); ?></form>
        <div class="msas-card"><h2>Alcance y privacidad</h2><p>Resultados extractivos con URL de origen y relevancia heurística. No genera respuestas ni usa embeddings neuronales. El índice solo contiene texto extraído. Las estadísticas agregadas se guardan localmente; el texto de consultas es opcional y está desactivado por defecto. El límite por IP es aproximado y no sustituye un firewall. Revisa las exclusiones antes de anunciar el servicio.</p></div></div><?php
    }
}
require_once __DIR__.'/analytics.php';
MS_Agent_Search::boot();
MSAS_Analytics::boot();
register_activation_hook(__FILE__,['MS_Agent_Search','activate']);
register_deactivation_hook(__FILE__,['MS_Agent_Search','deactivate']);
