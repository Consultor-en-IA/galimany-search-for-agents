<?php
if (!defined('ABSPATH')) exit;
final class MSAS_Analytics {
    const OPT='msas_analytics_options'; const DB='msas_analytics_schema';
    static function boot(){
        add_action('init',[__CLASS__,'install'],1);
        add_action('msas_daily_index',[__CLASS__,'purge']);
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_msas_analytics_save',[__CLASS__,'save']);
        add_action('admin_post_msas_analytics_clear',[__CLASS__,'clear']);
    }
    static function tables(){global $wpdb;return [$wpdb->prefix.'msas_stats_daily',$wpdb->prefix.'msas_stats_queries'];}
    static function opts(){return wp_parse_args((array)get_option(self::OPT,[]),['enabled'=>1,'queries'=>0]);}
    static function install(){
        if(get_option(self::DB)==='1')return;
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';[$daily,$queries]=self::tables();$coll=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $daily (
            day date NOT NULL,
            agent varchar(32) NOT NULL,
            topic varchar(32) NOT NULL,
            endpoint varchar(10) NOT NULL,
            test tinyint unsigned NOT NULL DEFAULT 0,
            hits bigint unsigned NOT NULL DEFAULT 0,
            empty_hits bigint unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (day,agent,topic,endpoint,test)
        ) $coll;");
        dbDelta("CREATE TABLE $queries (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            created datetime NOT NULL,
            agent varchar(32) NOT NULL,
            topic varchar(32) NOT NULL,
            endpoint varchar(10) NOT NULL,
            query_text varchar(300) NOT NULL,
            result_count tinyint unsigned NOT NULL,
            PRIMARY KEY  (id),
            KEY created (created)
        ) $coll;");
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($daily)))===$daily && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($queries)))===$queries)update_option(self::DB,'1',false);
    }
    static function agent($ua){
        $ua=strtolower(substr((string)$ua,0,1024));
        $map=['chatgpt-user'=>'ChatGPT-User','oai-searchbot'=>'OAI-SearchBot','gptbot'=>'GPTBot','claude-user'=>'Claude-User','claude-searchbot'=>'Claude-SearchBot','claudebot'=>'ClaudeBot','perplexity-user'=>'Perplexity-User','perplexitybot'=>'PerplexityBot','google-extended'=>'Google-Extended','googleother'=>'GoogleOther','gemini'=>'Gemini (declarado)','googlebot'=>'Googlebot','bingbot'=>'Bingbot','duckassistbot'=>'DuckAssistBot','applebot'=>'Applebot','bytespider'=>'Bytespider','meta-externalagent'=>'Meta-ExternalAgent','mistralai-user'=>'MistralAI-User','cohere-ai'=>'Cohere-ai'];
        foreach($map as $needle=>$name)if(strpos($ua,$needle)!==false)return $name;
        if(preg_match('/bot|crawler|spider|agent|scraper/i',$ua))return 'Otro agente/bot';
        if(preg_match('/mozilla|chrome|safari|firefox|edg\//i',$ua))return 'Navegador';
        return 'Sin identificar';
    }
    static function ai($agent){return in_array($agent,['ChatGPT-User','OAI-SearchBot','GPTBot','Claude-User','Claude-SearchBot','ClaudeBot','Perplexity-User','PerplexityBot','Google-Extended','Gemini (declarado)','DuckAssistBot','Meta-ExternalAgent','MistralAI-User','Cohere-ai'],true);}
    static function topic($q){
        $q=' '.MS_Agent_Search::norm($q).' ';
        $topics=[
            'Precios y presupuestos'=>'precio|precios|preu|preus|coste|costos|cost|costs|price|prices|pricing|tarifa|tarifas|tarifes|presupuesto|pressupost|quote|quotes',
            'Reservas y citas'=>'reserva|reservas|reservar|reserves|booking|bookings|book|cita|citas|cites|appointment|appointments|horario|horarios|horari|horaris|schedule',
            'Contacto y soporte'=>'contacto|contacte|contact|soporte|suport|support|ayuda|ajuda|help|telefono|telefon|phone|email|correo|correu|whatsapp',
            'Servicios y productos'=>'servicio|servicios|servei|serveis|service|services|producto|productos|producte|productes|product|products|catalogo|cataleg|catalog|solucion|soluciones|solucio|solucions|solution|solutions',
            'Empresa y equipo'=>'empresa|empresas|empreses|nosotros|nosaltres|about|equipo|equip|team|historia|company|companies|business|agencia|agency',
            'Guías y documentación'=>'guia|guias|guies|guide|guides|documentacion|documentacio|docs|documentation|manual|tutorial|tutoriales|faq|preguntas|preguntes|questions'
        ];
        $topics=(array)apply_filters('msas_analytics_topics',$topics);
        foreach($topics as $label=>$pattern)if(is_string($pattern)&&$pattern!==''&&preg_match('/ (?:'.$pattern.') /u',$q))return (string)$label;
        return 'Otros';
    }
    static function clean_query($q){
        // Heuristic redaction only: never claim that free text is anonymised.
        $q=preg_replace('/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.[\p{L}]{2,}/u','[email oculto]',$q);
        $q=preg_replace('~https?://\S+~iu','[URL oculta]',$q);
        $q=preg_replace('/(?<!\w)\+?\d(?:[\s().-]*\d){6,}(?!\w)/u','[número oculto]',$q);
        $q=preg_replace('/\b\d{8}[A-Z]\b|\b[XYZ]\d{7}[A-Z]\b/iu','[identificador oculto]',$q);
        return MS_Agent_Search::cut(sanitize_text_field((string)$q),300);
    }
    static function record($q,$count,$endpoint,$test=false){
        $o=self::opts();if(empty($o['enabled'])||get_option(self::DB)!=='1')return;
        global $wpdb;[$daily,$queries]=self::tables();$agent=self::agent($_SERVER['HTTP_USER_AGENT']??'');$topic=self::topic($q);$day=wp_date('Y-m-d');$test=$test?1:0;
        $wpdb->query($wpdb->prepare("INSERT INTO $daily (day,agent,topic,endpoint,test,hits,empty_hits) VALUES (%s,%s,%s,%s,%d,1,%d) ON DUPLICATE KEY UPDATE hits=hits+1, empty_hits=empty_hits+VALUES(empty_hits)",$day,$agent,$topic,$endpoint,$test,$count===0?1:0));
        if(!$test&&!empty($o['queries'])){
            // Bound storage even during bursts; concurrency can cause a small overrun.
            if((int)$wpdb->get_var("SELECT COUNT(*) FROM $queries")>=5000)return;
            $clean=self::clean_query($q);if($clean==='')return;
            $wpdb->insert($queries,['created'=>gmdate('Y-m-d H:i:s'),'agent'=>$agent,'topic'=>$topic,'endpoint'=>$endpoint,'query_text'=>$clean,'result_count'=>min(10,max(0,(int)$count))],['%s','%s','%s','%s','%s','%d']);
        }
    }
    static function purge(){if(get_option(self::DB)!=='1')return;global $wpdb;[$daily,$queries]=self::tables();$wpdb->query($wpdb->prepare("DELETE FROM $daily WHERE day < %s",wp_date('Y-m-d',time()-400*DAY_IN_SECONDS)));$wpdb->query($wpdb->prepare("DELETE FROM $queries WHERE created < %s",gmdate('Y-m-d H:i:s',time()-30*DAY_IN_SECONDS)));}
    static function menu(){add_options_page('Estadísticas de agentes IA','Estadísticas agentes IA','manage_options','msas-analytics',[__CLASS__,'admin']);}
    static function back(){wp_safe_redirect(admin_url('options-general.php?page=msas-analytics'));exit;}
    static function save(){MS_Agent_Search::guard('msas_analytics_save');$o=['enabled'=>empty($_POST['enabled'])?0:1,'queries'=>empty($_POST['queries'])?0:1];if(!$o['enabled'])$o['queries']=0;update_option(self::OPT,$o,false);if(!$o['queries']&&get_option(self::DB)==='1'){global $wpdb;[, $queries]=self::tables();$wpdb->query("DELETE FROM $queries");}self::back();}
    static function clear(){MS_Agent_Search::guard('msas_analytics_clear');if(get_option(self::DB)==='1'){global $wpdb;[$daily,$queries]=self::tables();$wpdb->query("DELETE FROM $daily");$wpdb->query("DELETE FROM $queries");}self::back();}
    static function ranking($rows,$label,$col='Clasificación'){ ?>
        <section class="msa-panel"><h2><?php echo esc_html($label); ?></h2><?php if(!$rows): ?><p>Sin consultas registradas en este período.</p><?php else: $max=max(1,(int)$rows[0]['hits']); ?><table class="widefat striped"><thead><tr><th><?php echo esc_html($col); ?></th><th>Consultas</th><th>Sin resultados</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?php echo esc_html($r['label']); ?><div class="msa-track"><div style="width:<?php echo esc_attr(round(100*(int)$r['hits']/$max,2)); ?>%"></div></div></td><td><?php echo esc_html(number_format_i18n($r['hits'])); ?></td><td><?php echo esc_html(number_format_i18n($r['empty_hits'])); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section><?php }
    static function admin(){
        if(!current_user_can('manage_options'))return;self::install();if(get_option(self::DB)!=='1'){echo '<div class="wrap"><h1>Estadísticas agentes IA</h1><p>No se pudieron crear las tablas de estadísticas. Revisa los permisos de la base de datos.</p></div>';return;}
        self::purge();global $wpdb;[$daily,$queries]=self::tables();$o=self::opts();$days=isset($_GET['period'])&&is_scalar($_GET['period'])?absint($_GET['period']):30;if(!in_array($days,[7,30,90],true))$days=30;
        $now=new DateTimeImmutable('now',wp_timezone());$start=$now->modify('-'.($days-1).' days')->format('Y-m-d');$today=$now->format('Y-m-d');$args=[$start,$today];
        $agents=(array)$wpdb->get_results($wpdb->prepare("SELECT agent AS label,SUM(hits) AS hits,SUM(empty_hits) AS empty_hits FROM $daily WHERE day BETWEEN %s AND %s AND test=0 GROUP BY agent ORDER BY hits DESC",$args),ARRAY_A);
        $topics=(array)$wpdb->get_results($wpdb->prepare("SELECT topic AS label,SUM(hits) AS hits,SUM(empty_hits) AS empty_hits FROM $daily WHERE day BETWEEN %s AND %s AND test=0 GROUP BY topic ORDER BY hits DESC",$args),ARRAY_A);
        $routes=(array)$wpdb->get_results($wpdb->prepare("SELECT endpoint AS label,SUM(hits) AS hits,SUM(empty_hits) AS empty_hits FROM $daily WHERE day BETWEEN %s AND %s AND test=0 GROUP BY endpoint ORDER BY hits DESC",$args),ARRAY_A);
        $tests=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(hits),0) FROM $daily WHERE day BETWEEN %s AND %s AND test=1",$args));
        $total=0;$ai=0;$empty=0;foreach($agents as $a){$total+=(int)$a['hits'];$empty+=(int)$a['empty_hits'];if(self::ai($a['label']))$ai+=(int)$a['hits'];}
        $months=[];$first=$now->modify('first day of this month')->modify('-11 months');for($i=0;$i<12;$i++)$months[$first->modify('+'.$i.' months')->format('Y-m')]=0;
        $mr=(array)$wpdb->get_results($wpdb->prepare("SELECT LEFT(day,7) AS month,SUM(hits) AS hits FROM $daily WHERE day BETWEEN %s AND %s AND test=0 GROUP BY LEFT(day,7)",$first->format('Y-m-d'),$today),ARRAY_A);foreach($mr as $r)if(isset($months[$r['month']]))$months[$r['month']]=(int)$r['hits'];$peak=max(1,max($months));
        $recent=!empty($o['queries'])?(array)$wpdb->get_results($wpdb->prepare("SELECT created,agent,topic,endpoint,query_text,result_count FROM $queries WHERE created >= %s ORDER BY id DESC LIMIT 100",gmdate('Y-m-d H:i:s',time()-min(30,$days)*DAY_IN_SECONDS)),ARRAY_A):[];
        ?>
        <div class="wrap msa-wrap"><h1>Estadísticas de agentes IA <small>1.2.0</small></h1><p>Actividad del buscador para agentes IA. No mide menciones en respuestas de IA ni tráfico general de la web.</p>
        <style>.msa-wrap{max-width:1250px}.msa-panel{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px;margin:16px 0;min-width:0}.msa-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}.msa-grid .msa-panel{margin:0}.msa-num{display:block;font-size:32px;font-weight:650;line-height:1.5;color:#172d45}.msa-panel h2{margin-top:0}.msa-track{height:6px;background:#e8edf2;border-radius:5px;margin-top:8px;max-width:300px}.msa-track div{height:100%;background:#2271b1;border-radius:5px}.msa-months{display:grid;grid-template-columns:repeat(12,minmax(34px,1fr));gap:6px;min-width:520px;align-items:end}.msa-month{display:flex;flex-direction:column;align-items:center;gap:6px}.msa-column{height:125px;width:65%;background:#edf1f5;display:flex;align-items:end;border-radius:5px;overflow:hidden}.msa-column span{background:#2271b1;width:100%;display:block}.msa-scroll{overflow:auto}.msa-wrap td{overflow-wrap:anywhere}.msa-wrap small{color:#646970;font-size:13px}</style>
        <p><a class="button" href="<?php echo esc_url(admin_url('options-general.php?page=msas')); ?>">Configuración del buscador</a></p>
        <form method="get"><input type="hidden" name="page" value="msas-analytics"><label for="msa-period">Período: </label><select name="period" id="msa-period"><?php foreach([7,30,90] as $n): ?><option value="<?php echo esc_attr($n); ?>" <?php selected($days,$n); ?>>Últimos <?php echo esc_html($n); ?> días</option><?php endforeach; ?></select> <button class="button">Aplicar</button></form>
        <?php if(empty($o['enabled'])): ?><div class="notice notice-warning inline"><p>La recogida de estadísticas está desactivada.</p></div><?php endif; ?>
        <div class="msa-grid"><?php foreach(['Consultas (sin pruebas)'=>$total,'IA declarada por User-Agent'=>$ai,'Sin resultados'=>$empty,'Pruebas marcadas'=>$tests] as $label=>$number): ?><section class="msa-panel"><strong><?php echo esc_html($label); ?></strong><span class="msa-num"><?php echo esc_html(number_format_i18n($number)); ?></span></section><?php endforeach; ?></div>
        <section class="msa-panel"><h2>Evolución mensual · 12 meses</h2><p>Consultas recibidas, sin las marcadas como prueba. El mes actual puede estar incompleto.</p><div class="msa-scroll"><div class="msa-months"><?php foreach($months as $month=>$hits): ?><div class="msa-month"><strong><?php echo esc_html(number_format_i18n($hits)); ?></strong><div class="msa-column" aria-hidden="true"><span style="height:<?php echo esc_attr(round(100*$hits/$peak,2)); ?>%"></span></div><small><?php echo esc_html(substr($month,5).'/'.substr($month,2,2)); ?></small></div><?php endforeach; ?></div></div></section>
        <?php self::ranking($agents,'Agentes y otros clientes declarados');self::ranking($topics,'Categorías más consultadas','Categoría');self::ranking($routes,'Endpoints utilizados'); ?>
        <section class="msa-panel"><h2>Últimas preguntas (máximo 100)</h2><?php if(empty($o['queries'])): ?><p>El registro de texto está desactivado. Actívalo abajo si necesitas estudiar las preguntas individuales.</p><?php elseif(!$recent): ?><p>No hay preguntas guardadas en el período.</p><?php else: ?><div class="msa-scroll"><table class="widefat striped"><thead><tr><th>Fecha local</th><th>Cliente declarado</th><th>Pregunta</th><th>Categoría</th><th>Resultados</th><th>Ruta</th></tr></thead><tbody><?php foreach($recent as $r): ?><tr><td><?php echo esc_html(get_date_from_gmt($r['created'],'d/m/Y H:i')); ?></td><td><?php echo esc_html($r['agent']); ?></td><td><?php echo esc_html($r['query_text']); ?></td><td><?php echo esc_html($r['topic']); ?></td><td><?php echo esc_html($r['result_count']); ?></td><td><?php echo esc_html($r['endpoint']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <section class="msa-panel"><h2>Privacidad y configuración</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="msas_analytics_save"><?php wp_nonce_field('msas_analytics_save'); ?><p><label><input type="checkbox" name="enabled" value="1" <?php checked($o['enabled']); ?>> Registrar estadísticas agregadas</label></p><p><label><input type="checkbox" name="queries" value="1" <?php checked($o['queries']); ?>> Guardar texto de preguntas (opcional, máximo aproximado 5.000 registros, 30 días)</label></p><p>El texto libre puede contener datos personales aunque se oculten algunos patrones de correo, URL, teléfono e identificadores. Actívalo solo si procede y actualiza tu información de privacidad. Al desactivarlo se borran las preguntas guardadas. Se conservan agregados hasta 400 días; no se guarda IP ni User-Agent completo en estas tablas. Los registros del servidor y el limitador de frecuencia son independientes.</p><?php submit_button('Guardar estadísticas','primary','submit',false); ?></form><hr><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('¿Borrar todas las estadísticas y preguntas?');"><input type="hidden" name="action" value="msas_analytics_clear"><?php wp_nonce_field('msas_analytics_clear'); ?><button class="button">Borrar todo el historial</button></form></section>
        <section class="msa-panel"><h2>Cómo interpretar los datos</h2><p>Identificación por User-Agent declarado, no verificado: puede falsificarse, y algunos agentes usan navegadores o no se identifican. No se contabilizan visitas normales, rastreos ajenos al buscador, peticiones bloqueadas, HEAD ni descubrimiento. Las pruebas del panel llevan un marcador y no entran en los rankings. La categoría se asigna por palabras de la consulta (una categoría principal). El registro comienza al instalar esta versión; los ceros anteriores no prueban ausencia de actividad.</p><p>Una consulta no equivale a una recomendación, una visita ni un cliente potencial confirmado. Las cachés externas pueden impedir que una petición llegue a WordPress.</p></section></div><?php
    }
}
