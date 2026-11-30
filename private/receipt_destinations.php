<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
// Destination on receipt is an intended use, not a separate inventory or consumption.
function migrate_receipt_destinations():void {
 if(one("SELECT version FROM agro_migrations WHERE version='2.7-receipt-destination'"))return;
 $d=db();
 if(!one("SHOW COLUMNS FROM movements LIKE 'receipt_destination'"))$d->exec("ALTER TABLE movements ADD COLUMN receipt_destination ENUM('general','fundo') NULL");
 if(!one("SHOW COLUMNS FROM movements LIKE 'destination_set_by'"))$d->exec('ALTER TABLE movements ADD COLUMN destination_set_by INT UNSIGNED NULL');
 if(!one("SHOW COLUMNS FROM movements LIKE 'destination_set_at'"))$d->exec('ALTER TABLE movements ADD COLUMN destination_set_at DATETIME NULL');
 run("INSERT IGNORE INTO agro_migrations(version) VALUES('2.7-receipt-destination')");
}
function receipt_destination_catalog():array {
 $farms=farm_rows();$crops=crop_rows();$links=[];
 foreach(all('SELECT a.farm_id,a.variety_id FROM farm_crop_varieties a JOIN farms f ON f.id=a.farm_id WHERE f.active=1') as $a)$links[(int)$a['variety_id']][]=(int)$a['farm_id'];
 return [$farms,$crops,$links,nursery_areas()];
}
function receipt_destination_fields(array $catalog,bool $repeat=false):void {
 [$farms,$crops,$links,$areas]=$catalog;$suffix=$repeat?'[]':'';
 echo '<div class="receipt-destination-fields" data-receipt-destination style="grid-column:1/-1"><div class="form-grid cols3"><label>Destino previsto<select name="destination_kind'.$suffix.'" data-dest-kind required><option value="">Seleccione el destino</option><option value="general">Almacén central / uso general</option><option value="fundo">Fundo específico</option><option value="vivero">Vivero específico</option></select></label>';
 echo '<label data-dest-detail>Fundo<select name="destination_farm'.$suffix.'" data-dest-farm><option value="">Seleccione un fundo</option>';
 foreach($farms as $f)echo opt($f['id'],$f['name']);
 echo '</select></label><label data-dest-detail>Cultivo / variedad<select name="destination_variety'.$suffix.'" data-dest-variety><option value="">Seleccione un cultivo / variedad</option>';
 foreach($crops as $v){$id=(int)$v['id'];if(empty($links[$id]))continue;echo '<option value="'.$id.'" data-farms="'.e(implode(',',$links[$id])).'">'.e(crop_label($v)).'</option>';}
 echo '</select></label><label data-dest-nursery-wrap hidden>Vivero / área<select name="destination_nursery_area'.$suffix.'" data-dest-nursery><option value="">Seleccione un área</option>';foreach($areas as $a)echo opt($a['id'],$a['nursery_name'].' / '.$a['name']);echo '</select></label></div></div>';
}
function receipt_destination_validate($kind,$farmRaw,$varietyRaw,$areaRaw=''):array {
 if(!is_string($kind)||!in_array($kind,['general','fundo','vivero'],true))fail('Indique el destino de cada lote: almacén central, fundo o vivero específico.');
 $fid=intv($farmRaw===''?0:$farmRaw,0);$vid=intv($varietyRaw===''?0:$varietyRaw,0);
 $area=intv($areaRaw===''?0:$areaRaw,0);
 if($kind==='vivero'){if($fid||$vid||!$area)fail('Seleccione únicamente el área del vivero.');$a=nursery_location($area);return ['kind'=>'vivero','farm'=>['id'=>$a['farm_id'],'name'=>'Vivero: '.$a['nursery_name']],'crop'=>['crop'=>$a['name']],'area'=>$area];}
 if($area)fail('El área solo corresponde a un destino de vivero.');
 if($kind==='general'){
  if($fid||$vid)fail('El destino de uso general no debe tener fundo ni variedad.');
  return ['kind'=>$kind,'farm'=>null,'crop'=>null];
 }
 if(!$fid||!$vid)fail('Seleccione el fundo y el cultivo / variedad de cada lote con destino específico.');
 return ['kind'=>$kind,'farm'=>farm_for_use($fid),'crop'=>crop_for_use($vid,$fid)];
}
function receipt_destination_record(int $movementId,array $dest):void {
 global $me;$f=$dest['farm'];$v=$dest['crop'];
 $n=run("UPDATE movements SET receipt_destination=?,farm_id=?,farm_name=?,variety_id=?,crop_name=?,variety_name=?,crop_cycle=?,nursery_area_id=?,destination_set_by=?,destination_set_at=NOW() WHERE id=? AND kind IN ('entrada','retorno') AND request_id IS NULL AND receipt_destination IS NULL AND farm_id IS NULL AND variety_id IS NULL AND farm_name IS NULL AND crop_name IS NULL",[$dest['kind'],$f['id']??null,$f['name']??null,$v['id']??null,$v['crop']??null,$v['variety']??null,$v['cycle']??null,$dest['area']??null,$me['id'],$movementId]);
 if($n!==1)fail('El ingreso ya tiene un destino registrado o no admite esta clasificación.');
}
function receipt_destination_legacy(array $m):bool {
 return !empty($m['movement_id'])&&$m['receipt_destination']===null&&$m['farm_id']===null&&$m['variety_id']===null&&$m['farm_name']===null&&$m['crop_name']===null;
}
function movement_destination_labels(array $m):array {
 if(in_array($m['kind'],['entrada','retorno'],true)){
  if(($m['receipt_destination']??null)==='vivero')return [$m['farm_name']?:'Vivero',$m['crop_name']?:'Área'];
  if(($m['receipt_destination']??null)==='general')return ['Almacén central','Uso general'];
  if(empty($m['farm_name'])&&empty($m['crop_name']))return ['Pendiente de clasificar','Pendiente de clasificar'];
 }
 return [$m['farm_name']?:'Sin asignar',crop_snapshot($m)];
}
