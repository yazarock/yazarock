<?php
if(!defined('ABSPATH'))exit;
/* Haftanın Keşfi paneli (tema 1.29.0): grup ve inceleme yazısı seç, ana sayfadaki kutuyu canlı önizle, tek tuşla yayına al. */

function yr_ks_yetki(){return current_user_can('edit_others_posts');}

add_action('admin_menu',function(){
	add_menu_page('Haftanın Keşfi','Haftanın Keşfi','edit_others_posts','yr-kesif','yr_ks_sayfa','dashicons-star-filled',4);
});
/* Gruplar listesinde kısayol */
add_filter('post_row_actions',function($a,$p){
	if($p->post_type==='grup'&&$p->post_status==='publish'&&yr_ks_yetki())$a['yr_kesif']='<a href="'.esc_url(admin_url('admin.php?page=yr-kesif&grup='.$p->ID)).'">Haftanın Keşfi yap</a>';
	return $a;
},10,2);

/* Grupla ilgili yazılar: röportajı bu gruba bağlı olanlar, etiketi ya da başlığı grup adını taşıyanlar */
function yr_ks_yazilar($gid){
	$ad=get_the_title($gid);$o=[];
	foreach(get_posts(['post_type'=>'post','post_status'=>'publish','numberposts'=>20,'meta_key'=>'_yr_roportaj_grup','meta_value'=>(string)$gid]) as $p)$o[$p->ID]=$p;
	$t=get_term_by('name',$ad,'post_tag');
	if($t)foreach(get_posts(['post_type'=>'post','post_status'=>'publish','numberposts'=>20,'tag_id'=>$t->term_id]) as $p)$o[$p->ID]=$p;
	if(mb_strlen($ad)>=3)foreach(get_posts(['post_type'=>'post','post_status'=>'publish','numberposts'=>20,'s'=>$ad,'search_columns'=>['post_title']]) as $p){if(mb_stripos(get_the_title($p),$ad)!==false)$o[$p->ID]=$p;}
	uasort($o,function($a,$b){return strcmp($b->post_date,$a->post_date);});
	return array_values($o);
}
/* Yeni seçilen grup için önerilen inceleme yazısı: önce "Keşif" kategorisindeki, yoksa yok */
function yr_ks_oneri($gid,$ilgili){
	$k=get_term_by('slug','kesif','category');
	foreach($ilgili as $p)if($k&&has_category($k->term_id,$p))return $p->ID;
	return 0;
}

/* Kaydet */
add_action('admin_post_yr_kesif_kaydet',function(){
	if(!yr_ks_yetki())wp_die('Yetkin yok.');
	check_admin_referer('yr_kesif_kaydet');
	$gid=absint($_POST['grup']??0);$yz=absint($_POST['yazi']??0);
	if(!$gid||get_post_type($gid)!=='grup'||get_post_status($gid)!=='publish')wp_die('Geçerli bir grup seç.');
	if($yz&&(get_post_type($yz)!=='post'||get_post_status($yz)!=='publish'))$yz=0;
	update_post_meta($gid,'_yr_kesif',time());
	if($yz)update_post_meta($gid,'_yr_kesif_yazi',$yz);else delete_post_meta($gid,'_yr_kesif_yazi');
	delete_transient('yr_yerli_havuz');
	/* LiteSpeed varsa ana sayfanın önbelleğini temizle; yoksa bir şey yapmaz */
	do_action('litespeed_purge_url',home_url('/'));do_action('litespeed_purge_post',get_option('page_on_front'));
	wp_safe_redirect(admin_url('admin.php?page=yr-kesif&grup='.$gid.'&yazi='.$yz.'&kaydedildi=1'));exit;
});

/* Önizleme: ana sayfadaki kutunun aynısı, site stiliyle (yalnızca yetkili kullanıcılar) */
add_action('template_redirect',function(){
	if(!isset($_GET['yr_kesif_onizle']))return;
	if(!yr_ks_yetki()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_n']??'')),'yr_kesif_on'))wp_die('Önizleme için giriş yap.','',['response'=>403]);
	$gid=absint($_GET['yr_kesif_onizle']);$yz=absint($_GET['yazi']??0);
	if($yz&&(get_post_type($yz)!=='post'||get_post_status($yz)!=='publish'))$yz=0;
	status_header(200);nocache_headers();header('X-Robots-Tag: noindex');do_action('litespeed_control_set_nocache');
	?><!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base target="_blank">
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;700&family=Barlow:wght@400;500;600&display=swap">
	<link rel="stylesheet" href="<?php echo esc_url(get_stylesheet_uri().'?ver='.YR_VER);?>">
	<style>html,body{background:var(--bg)}body{margin:0;padding:14px 0}</style></head><body><main class="wrap">
	<?php if($gid&&get_post_type($gid)==='grup'&&get_post_status($gid)==='publish'){echo '<div class="box kbox">';yr_grup_kart($gid,true,'',$yz);echo '</div>';}else echo '<p style="color:var(--mute)">Önizleme için bir grup seç.</p>';?>
	</main></body></html><?php exit;
});

function yr_ks_sayfa(){
	if(!yr_ks_yetki())return;
	$simdi=yr_kesif_grup();$sid=$simdi?$simdi->ID:0;
	$gid=absint($_GET['grup']??0);if(!$gid||get_post_type($gid)!=='grup')$gid=$sid;
	$ilgili=$gid?yr_ks_yazilar($gid):[];
	if(isset($_GET['yazi']))$yz=absint($_GET['yazi']);
	elseif($gid&&$gid===$sid)$yz=(int)get_post_meta($gid,'_yr_kesif_yazi',true);
	else $yz=$gid?yr_ks_oneri($gid,$ilgili):0;
	$tr=get_posts(['post_type'=>'grup','post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC','meta_key'=>'_yr_bolge','meta_value'=>'tr']);
	$tum=get_posts(['post_type'=>'grup','post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC']);
	$trid=wp_list_pluck($tr,'ID');$dunya=array_filter($tum,function($g)use($trid){return !in_array($g->ID,$trid,true);});
	$son=get_posts(['post_type'=>'post','post_status'=>'publish','numberposts'=>60]);
	$ilgid=wp_list_pluck($ilgili,'ID');
	$on=add_query_arg(['yr_kesif_onizle'=>$gid,'yazi'=>$yz,'_n'=>wp_create_nonce('yr_kesif_on')],home_url('/'));
	$gecmis=get_posts(['post_type'=>'grup','post_status'=>'publish','numberposts'=>8,'meta_key'=>'_yr_kesif','orderby'=>'meta_value_num','order'=>'DESC']);
	$u=admin_url('admin.php?page=yr-kesif');
	$opt=function($g)use($gid){return '<option value="'.(int)$g->ID.'"'.selected($g->ID,$gid,false).'>'.esc_html($g->post_title).(has_post_thumbnail($g)?'':' (fotoğrafsız)').'</option>';};
	?>
	<div class="wrap yr-ks"><h1>Haftanın Keşfi</h1>
	<?php if(!empty($_GET['kaydedildi'])&&$gid):?><div class="notice notice-success"><p><strong><?php echo esc_html(get_the_title($gid));?></strong> artık ana sayfada Haftanın Keşfi. <a href="<?php echo esc_url(home_url('/'));?>" target="_blank">Ana sayfayı aç</a> · <a href="<?php echo esc_url(admin_url('admin.php?page=yr-instagram&sekme=yazi&yazi='.($yz?:$gid)));?>">Instagram görselini hazırla →</a></p></div><?php endif;?>
	<p class="yr-ks-simdi">Şu an ana sayfada: <?php echo $simdi?'<strong>'.esc_html($simdi->post_title).'</strong>'.(($t=(int)get_post_meta($sid,'_yr_kesif',true))?' <span class="description">('.esc_html(date_i18n('j F Y',$t+(int)(get_option('gmt_offset')*HOUR_IN_SECONDS))).' tarihinden beri)</span>':''):'<em>seçili grup yok</em>';?></p>

	<form method="get" class="yr-ks-form"><input type="hidden" name="page" value="yr-kesif">
		<label><span>1 · Grup</span><select name="grup" onchange="if(this.form.yazi)this.form.yazi.disabled=true;this.form.submit()">
			<?php if(!$gid)echo '<option value="">— Grup seç —</option>';
			if($tr){echo '<optgroup label="Türkiye grupları (A–Z)">';foreach($tr as $g)echo $opt($g);echo '</optgroup>';}
			if($dunya){echo '<optgroup label="Dünya">';foreach($dunya as $g)echo $opt($g);echo '</optgroup>';}?>
		</select></label>
		<?php if($gid):?><label><span>2 · Öne çıkan yazı (isteğe bağlı)</span><select name="yazi" onchange="this.form.submit()">
			<option value="0"<?php selected($yz,0);?>>Yok — grubun kendi tanıtımı görünsün</option>
			<?php if($ilgili){echo '<optgroup label="Bu grupla ilgili yazılar">';foreach($ilgili as $p)echo '<option value="'.(int)$p->ID.'"'.selected($p->ID,$yz,false).'>'.esc_html(get_the_date('j M',$p).' · '.wp_trim_words(get_the_title($p),12)).'</option>';echo '</optgroup>';}
			echo '<optgroup label="Son yazılar">';foreach($son as $p){if(in_array($p->ID,$ilgid,true))continue;echo '<option value="'.(int)$p->ID.'"'.selected($p->ID,$yz,false).'>'.esc_html(get_the_date('j M',$p).' · '.wp_trim_words(get_the_title($p),12)).'</option>';}echo '</optgroup>';?>
		</select></label><?php endif;?>
	</form>

	<?php if($gid):?>
	<div class="yr-ks-in">
		<div class="yr-ks-on"><div class="yr-ks-bas"><h2>Ana sayfada böyle görünecek</h2><span class="yr-ks-boy"><button type="button" class="button" data-w="100%" aria-pressed="true">Bilgisayar</button><button type="button" class="button" data-w="390px" aria-pressed="false">Telefon</button></span></div>
		<iframe id="yr-ks-cerceve" src="<?php echo esc_url($on);?>" title="Haftanın Keşfi önizlemesi" loading="lazy"></iframe></div>
		<div class="yr-ks-yan">
			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><?php wp_nonce_field('yr_kesif_kaydet');?>
				<input type="hidden" name="action" value="yr_kesif_kaydet"><input type="hidden" name="grup" value="<?php echo (int)$gid;?>"><input type="hidden" name="yazi" value="<?php echo (int)$yz;?>">
				<p><button class="button button-primary button-hero"<?php echo ($gid===$sid&&$yz===(int)get_post_meta($sid,'_yr_kesif_yazi',true))?' disabled':'';?>><?php echo $gid===$sid?'Değişikliği kaydet':'Ana sayfaya koy';?></button></p>
				<?php if($gid===$sid&&$yz===(int)get_post_meta($sid,'_yr_kesif_yazi',true))echo '<p class="description">Bu grup zaten ana sayfada.</p>';?>
			</form>
			<?php if(!has_post_thumbnail($gid)&&!($yz&&has_post_thumbnail($yz)))echo '<p class="yr-ks-uyari">Bu grubun fotoğrafı yok; kutuda logo görünür. <a href="'.esc_url(get_edit_post_link($gid)).'">Gruba fotoğraf ekle</a></p>';?>
			<?php if(!yr_meta('link',$gid))echo '<p class="yr-ks-uyari">Grubun dinleme bağlantısı yok; "Dinle" düğmesi çıkmaz. <a href="'.esc_url(get_edit_post_link($gid)).'">Bağlantı ekle</a></p>';?>
			<h3>Sonra</h3><ol class="description"><li><a href="<?php echo esc_url(admin_url('admin.php?page=yr-instagram&sekme=yazi&yazi='.($yz?:$gid)));?>">Instagram görselini hazırla</a> ve paylaş.</li><li>Grubu gönderide ortak çalışan olarak davet et.</li></ol>
			<p><a href="<?php echo esc_url(get_edit_post_link($gid));?>">Grubu düzenle</a><?php if($yz)echo ' · <a href="'.esc_url(get_edit_post_link($yz)).'">Yazıyı düzenle</a>';?></p>
		</div>
	</div>
	<?php endif;?>

	<?php if($gecmis):?><h2>Önceki keşifler</h2><table class="widefat striped yr-ks-gecmis"><thead><tr><th>Seçildiği gün</th><th>Grup</th><th></th></tr></thead><tbody>
	<?php foreach($gecmis as $g){$t=(int)get_post_meta($g->ID,'_yr_kesif',true);echo '<tr><td>'.esc_html($t?date_i18n('j F Y',$t+(int)(get_option('gmt_offset')*HOUR_IN_SECONDS)):'').'</td><td>'.esc_html($g->post_title).($g->ID===$sid?' <strong>(şu an)</strong>':'').'</td><td><a href="'.esc_url($u.'&grup='.$g->ID).'">Önizle</a></td></tr>';}?>
	</tbody></table><?php endif;?>

	<style>.yr-ks-simdi{font-size:14px}.yr-ks-form{display:flex;gap:18px;flex-wrap:wrap;margin:14px 0 20px}.yr-ks-form label{display:flex;flex-direction:column;gap:4px;font-weight:600}.yr-ks-form label{max-width:100%}.yr-ks-form select{min-width:260px;max-width:min(440px,100%)}
	.yr-ks-in{display:flex;gap:24px;flex-wrap:wrap;align-items:flex-start;margin-bottom:28px}.yr-ks-on{flex:1 1 640px;min-width:0}.yr-ks-bas{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}.yr-ks-bas h2{margin:0}
	.yr-ks-boy .button[aria-pressed=true]{background:#2271b1;color:#fff;border-color:#2271b1}
	#yr-ks-cerceve{display:block;width:100%;height:480px;margin-top:10px;border:1px solid #c3c4c7;background:#0d0809;transition:width .2s}
	.yr-ks-yan{flex:0 1 280px}.yr-ks-uyari{background:#fcf9e8;border-left:4px solid #dba617;padding:8px 10px}.yr-ks-gecmis{max-width:720px}
	@media (prefers-reduced-motion:reduce){#yr-ks-cerceve{transition:none}}</style>
	<script>(function(){var f=document.getElementById('yr-ks-cerceve');if(!f)return;
	function boy(){try{var d=f.contentDocument;if(d&&d.body)f.style.height=Math.max(240,d.documentElement.scrollHeight)+'px';}catch(e){}}
	f.addEventListener('load',function(){boy();setTimeout(boy,600);});
	document.querySelectorAll('.yr-ks-boy .button').forEach(function(b){b.addEventListener('click',function(){f.style.width=b.getAttribute('data-w');setTimeout(boy,250);document.querySelectorAll('.yr-ks-boy .button').forEach(function(x){x.setAttribute('aria-pressed',x===b?'true':'false')});});});})();</script>
	</div>
	<?php
}
