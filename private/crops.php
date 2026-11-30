<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
// A destination is a crop, optionally a named variety and harvest cycle. Farms
// have independent assignments, while inventory remains shared centrally.
function migrate_crops(): void {
 if(one("SELECT version FROM agro_migrations WHERE version='2.4-crops'"))return;
 $d=db();
 $d->exec("CREATE TABLE IF NOT EXISTS crop_varieties (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, crop VARCHAR(100) NOT NULL,
 variety VARCHAR(100) NOT NULL DEFAULT '', cycle VARCHAR(40) NOT NULL DEFAULT '',
 active TINYINT NOT NULL DEFAULT 1, UNIQUE KEY uq_crop_variety(crop,variety,cycle)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 $d->exec("CREATE TABLE IF NOT EXISTS farm_crop_varieties (
 farm_id INT UNSIGNED NOT NULL, variety_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(farm_id,variety_id), FOREIGN KEY(farm_id) REFERENCES farms(id),
 FOREIGN KEY(variety_id) REFERENCES crop_varieties(id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 foreach(['requests','movements'] as $table){
  if(!one("SHOW COLUMNS FROM $table LIKE 'variety_id'"))$d->exec("ALTER TABLE $table ADD COLUMN variety_id INT UNSIGNED NULL, ADD INDEX idx_{$table}_variety(variety_id), ADD FOREIGN KEY(variety_id) REFERENCES crop_varieties(id)");
  if(!one("SHOW COLUMNS FROM $table LIKE 'variety_name'"))$d->exec("ALTER TABLE $table ADD COLUMN variety_name VARCHAR(100) NULL");
  if(!one("SHOW COLUMNS FROM $table LIKE 'crop_cycle'"))$d->exec("ALTER TABLE $table ADD COLUMN crop_cycle VARCHAR(40) NULL");
 }
 if(!one("SHOW COLUMNS FROM movements LIKE 'crop_name'"))$d->exec('ALTER TABLE movements ADD COLUMN crop_name VARCHAR(100) NULL');
 tx(function(){
  // Old free text is not interpreted as a botanical variety. Preserve it.
  run("UPDATE movements m JOIN requests r ON r.id=m.request_id SET m.crop_name=NULLIF(r.crop,''),m.variety_id=r.variety_id,m.variety_name=r.variety_name,m.crop_cycle=r.crop_cycle WHERE m.crop_name IS NULL");
  run("INSERT IGNORE INTO agro_migrations(version) VALUES('2.4-crops')");
 });
}
function crop_rows(bool $activeOnly=true):array {
 return all('SELECT * FROM crop_varieties'.($activeOnly?' WHERE active=1':'').' ORDER BY crop,variety,cycle,id');
}
function crop_label(array $v):string {
 return $v['crop'].($v['variety']!==''?' — '.$v['variety']:'').($v['cycle']!==''?' ('.$v['cycle'].')':'');
}
function crop_snapshot(array $r):string {
 $name=(string)($r['crop_name']??$r['crop']??'');$var=(string)($r['variety_name']??'');$cycle=(string)($r['crop_cycle']??'');
 if($name==='')return 'Sin asignar';
 if(str_starts_with((string)($r['farm']??$r['farm_name']??''),'Vivero: '))return $name.($var!==''?' — '.$var:'');
 return crop_label(['crop'=>$name,'variety'=>$var,'cycle'=>$cycle]).(empty($r['variety_id'])?' (sin clasificar)':'');
}
function crop_for_use(int $id,int $farmId):array {
 if(!$id||!$farmId)fail('Seleccione el cultivo o variedad del fundo.');
 $v=one('SELECT v.* FROM crop_varieties v JOIN farm_crop_varieties a ON a.variety_id=v.id JOIN farms f ON f.id=a.farm_id WHERE v.id=? AND a.farm_id=? AND v.active=1 AND f.active=1 FOR UPDATE',[$id,$farmId]);
 if(!$v)fail('El cultivo o variedad no está activo o no está asignado al fundo seleccionado. Revise Configuración → Cultivos y variedades.');
 return $v;
}
function crop_select($selected=0,bool $required=true,?array $old=null):void {
 $selected=(int)$selected;$rows=crop_rows();$links=[];
 foreach(all('SELECT a.farm_id,a.variety_id FROM farm_crop_varieties a JOIN farms f ON f.id=a.farm_id WHERE f.active=1') as $a)$links[(int)$a['variety_id']][]=(int)$a['farm_id'];
 echo '<label>Cultivo / variedad<select name="variety_id" data-crop-destination'.($required?' required':'').'><option value="">Seleccione un cultivo / variedad</option>';
 foreach($rows as $v){$id=(int)$v['id'];if(empty($links[$id]))continue;echo '<option value="'.$id.'" data-farms="'.e(implode(',',$links[$id])).'"'.($selected===$id?' selected':'').'>'.e(crop_label($v)).'</option>';}
 echo '</select><small class="muted" data-crop-hint>Seleccione primero el fundo. Solo se muestran sus cultivos y variedades registrados.</small>';
 if($old&&!empty($old['crop']))echo '<small class="muted">Destino registrado: '.e(crop_snapshot($old)).'.</small>';
 echo '</label>';
}
function crop_empty_notice():void {
 if(one('SELECT v.id FROM crop_varieties v JOIN farm_crop_varieties a ON a.variety_id=v.id JOIN farms f ON f.id=a.farm_id WHERE v.active=1 AND f.active=1 LIMIT 1'))return;
 echo '<div class="alert error">No hay cultivos o variedades activos asignados a fundos. Solicite su registro en Configuración → Cultivos y variedades. '.linkbtn('config_cultivos','Registrar cultivo',[],'button small secondary').'</div>';
}
function crop_filter_value():string {
 $v=$_GET['variedad']??'';if(!is_string($v))fail('Filtro de cultivo inválido.');if($v===''||$v==='sin_clasificar')return $v;
 $id=intv($v);if(!one('SELECT id FROM crop_varieties WHERE id=?',[$id]))fail('Cultivo o variedad no encontrado.');return (string)$id;
}
function crop_filter_select(string $selected):void {
 echo '<label>Cultivo / variedad<select name="variedad">'.opt('','Todos los cultivos',$selected).opt('sin_clasificar','Sin clasificación',$selected);
 foreach(crop_rows(false) as $v)echo opt($v['id'],crop_label($v).(!$v['active']?' (inactivo)':''),$selected);
 echo '</select></label>';
}
function crop_filter_sql(string $filter,string $prefix,array &$params):string {
 if($filter==='')return '';
 if($filter==='sin_clasificar')return $prefix.'variety_id IS NULL';
 $params[]=(int)$filter;return $prefix.'variety_id=?';
}
