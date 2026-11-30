<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
function migrate_farms(): void {
 if(one("SELECT version FROM agro_migrations WHERE version='2.3-farms'"))return;
 $d=db();
 $d->exec("CREATE TABLE IF NOT EXISTS farms (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE,
 location VARCHAR(160) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 if(!one("SHOW COLUMNS FROM requests LIKE 'farm_id'"))$d->exec('ALTER TABLE requests ADD COLUMN farm_id INT UNSIGNED NULL, ADD INDEX idx_request_farm(farm_id), ADD FOREIGN KEY(farm_id) REFERENCES farms(id)');
 if(!one("SHOW COLUMNS FROM movements LIKE 'farm_id'"))$d->exec('ALTER TABLE movements ADD COLUMN farm_id INT UNSIGNED NULL, ADD INDEX idx_movement_farm(farm_id), ADD FOREIGN KEY(farm_id) REFERENCES farms(id)');
 if(!one("SHOW COLUMNS FROM movements LIKE 'farm_name'"))$d->exec('ALTER TABLE movements ADD COLUMN farm_name VARCHAR(120) NULL');
 // Keep original names as historical snapshots, import existing request names once.
 tx(function(){
  run("INSERT IGNORE INTO farms(name) SELECT DISTINCT TRIM(farm) FROM requests WHERE TRIM(farm)<>''");
  run("UPDATE requests r JOIN farms f ON f.name=CONVERT(TRIM(r.farm) USING utf8mb4) COLLATE utf8mb4_unicode_ci SET r.farm_id=f.id WHERE r.farm_id IS NULL");
  run("UPDATE movements m JOIN requests r ON r.id=m.request_id SET m.farm_id=r.farm_id,m.farm_name=NULLIF(r.farm,'') WHERE m.farm_id IS NULL AND m.request_id IS NOT NULL");
  run("INSERT IGNORE INTO agro_migrations(version) VALUES('2.3-farms')");
 });
}
function farm_rows(bool $activeOnly=true): array {
 return all('SELECT * FROM farms'.($activeOnly?' WHERE active=1':'').' ORDER BY name,id');
}
function farm_for_use(int $id, ?int $existing=null): array {
 $f=$id?one('SELECT * FROM farms WHERE id=? FOR UPDATE',[$id]):null;
 if(!$f||(!(int)$f['active']&&$existing!==$id))fail('Seleccione un fundo activo registrado en Configuración.');
 return $f;
}
function farm_select($selected=0,bool $required=true,bool $autoSingle=true,string $label='Fundo'): void {
 $farms=farm_rows();$selected=(int)$selected;
 if(!$selected&&$autoSingle&&count($farms)===1)$selected=(int)$farms[0]['id'];
 if($selected&&!in_array($selected,array_map('intval',array_column($farms,'id')),true)){
  $old=one('SELECT * FROM farms WHERE id=?',[$selected]);if($old)$farms[]=$old;
 }
 echo '<label>'.e($label).'<select name="farm_id"'.($required?' required':'').'><option value="">Seleccione un fundo</option>';
 foreach($farms as $f)echo opt($f['id'],$f['name'].(!(int)$f['active']?' (inactivo)':''),$selected);
 echo '</select></label>';
}
function farm_filter_value(bool $allowUnassigned=false): string {
 $v=$_GET['fundo']??'';if(!is_string($v))fail('Filtro de fundo inválido.');
 if($v===''||($allowUnassigned&&$v==='sin_fundo'))return $v;
 $id=intv($v);if(!one('SELECT id FROM farms WHERE id=?',[$id]))fail('Fundo no encontrado.');return (string)$id;
}
function farm_filter_select(string $selected,bool $allowUnassigned=false): void {
 echo '<label>Fundo<select name="fundo">'.opt('','Todos los fundos',$selected);
 if($allowUnassigned)echo opt('sin_fundo','Sin fundo asignado',$selected);
 foreach(farm_rows(false) as $f)echo opt($f['id'],$f['name'].(!(int)$f['active']?' (inactivo)':''),$selected);
 echo '</select></label>';
}
function farm_empty_notice(): void {
 if(farm_rows())return;
 echo '<div class="alert error">No hay fundos activos. Solicite al administrador registrarlos en Configuración → Fundos. '.linkbtn('config_fundos','Registrar fundo',[],'button small secondary').'</div>';
}
