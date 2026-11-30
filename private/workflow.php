<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
function migrate_workflow():void {
 // Repair a possibly incomplete 3.0 installation. All statements are additive.
 if(one("SELECT version FROM agro_migrations WHERE version='3.0.1-workflow'"))return;
 $ddl=[
  "CREATE TABLE IF NOT EXISTS agro_sectors (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,farm_id INT UNSIGNED NOT NULL,variety_id INT UNSIGNED NOT NULL,name VARCHAR(120) NOT NULL,hectares DECIMAL(16,6) NOT NULL,active TINYINT NOT NULL DEFAULT 1, UNIQUE KEY uq_sector(farm_id,variety_id,name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_request_meta (request_id INT UNSIGNED PRIMARY KEY,sector_id INT UNSIGNED NULL,template_name VARCHAR(120) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_orders (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,supplier VARCHAR(160) NOT NULL,tax_id VARCHAR(20) NOT NULL DEFAULT '',expected_on DATE NOT NULL,stage VARCHAR(20) NOT NULL DEFAULT 'solicitado',notes VARCHAR(500) NOT NULL DEFAULT '',user_id INT UNSIGNED NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_order_lines (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,order_id INT UNSIGNED NOT NULL,product_id INT UNSIGNED NOT NULL,quantity DECIMAL(16,6) NOT NULL,received DECIMAL(16,6) NOT NULL DEFAULT 0,quoted_cost DECIMAL(16,6) NULL,UNIQUE KEY uq_order_product(order_id,product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_order_receipts (receipt_id INT UNSIGNED PRIMARY KEY,order_id INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_lot_costs (lot_id INT UNSIGNED PRIMARY KEY,cost_per_unit DECIMAL(16,6) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_execution (request_id INT UNSIGNED PRIMARY KEY,actual_on DATE NOT NULL,hectares DECIMAL(16,6) NOT NULL,personnel INT UNSIGNED NOT NULL,hours DECIMAL(16,6) NOT NULL,labor_cost DECIMAL(16,6) NULL,machine_cost DECIMAL(16,6) NULL,other_cost DECIMAL(16,6) NULL,notes VARCHAR(1000) NOT NULL,user_id INT UNSIGNED NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_execution_lots (reservation_id INT UNSIGNED PRIMARY KEY,request_id INT UNSIGNED NOT NULL,lot_id INT UNSIGNED NOT NULL,used_qty DECIMAL(16,6) NOT NULL,return_qty DECIMAL(16,6) NOT NULL,confirmed_at DATETIME NULL,confirmed_by INT UNSIGNED NULL,disposition VARCHAR(20) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_counts (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,lot_id INT UNSIGNED NOT NULL,balance_before DECIMAL(16,6) NOT NULL,counted DECIMAL(16,6) NOT NULL,closed_packs INT UNSIGNED NOT NULL,open_packs INT UNSIGNED NOT NULL,open_qty DECIMAL(16,6) NOT NULL,reason VARCHAR(300) NOT NULL,last_movement INT UNSIGNED NOT NULL DEFAULT 0,user_id INT UNSIGNED NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_audit (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,entity VARCHAR(40) NOT NULL,entity_id INT UNSIGNED NOT NULL,detail VARCHAR(1000) NOT NULL,user_id INT UNSIGNED NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_notifications (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,event_key VARCHAR(180) CHARACTER SET ascii NOT NULL,recipient VARCHAR(70) NOT NULL,message VARCHAR(1800) NOT NULL,state VARCHAR(20) NOT NULL DEFAULT 'pendiente',result VARCHAR(300) NOT NULL DEFAULT '',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_notice(event_key,recipient)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS agro_notice_settings (id INT PRIMARY KEY,enabled TINYINT NOT NULL DEFAULT 0,token VARCHAR(500) NOT NULL DEFAULT '',base_url VARCHAR(250) NOT NULL DEFAULT '',admin_phone VARCHAR(70) NOT NULL DEFAULT '',engineer_phone VARCHAR(70) NOT NULL DEFAULT '',warehouse_phone VARCHAR(70) NOT NULL DEFAULT '',buyer_phone VARCHAR(70) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
 ];
 foreach($ddl as $sql){
  if(preg_match('/CREATE TABLE IF NOT EXISTS ([a-z_]+)/',$sql,$m))$table=$m[1];else $table='tabla operativa';
  $GLOBALS['agroStage']='Migración operativa: '.$table;
  db()->exec($sql);
 }
 // Record success only once every table is created, even after interrupted uploads.
 $GLOBALS['agroStage']='Confirmación de migración operativa';
 run("INSERT IGNORE INTO agro_migrations(version) VALUES('3.0-workflow'),('3.0.1-workflow')");
}
function audit_workflow(string $kind,int $id,string $detail):void {global $me;run('INSERT INTO agro_audit(entity,entity_id,detail,user_id) VALUES(?,?,?,?)',[$kind,$id,implode('',array_slice(preg_split('//u',$detail,-1,PREG_SPLIT_NO_EMPTY)?:[],0,1000)),$me['id']]);}
function wf_sectors():array{return all('SELECT s.*,f.name farm,v.crop,v.variety,v.cycle FROM agro_sectors s JOIN farms f ON f.id=s.farm_id JOIN crop_varieties v ON v.id=s.variety_id ORDER BY f.name,v.crop,v.variety,s.name');}
function wf_sector(int $sid,int $farm,int $variety,float $ha):?array {
 if(!$sid){if(one('SELECT id FROM agro_sectors WHERE farm_id=? AND variety_id=? AND active=1 LIMIT 1',[$farm,$variety]))fail('Seleccione un sector registrado.');return null;}
 $s=one('SELECT * FROM agro_sectors WHERE id=? AND farm_id=? AND variety_id=? AND active=1',[$sid,$farm,$variety]);if(!$s)fail('El sector no corresponde al fundo y variedad seleccionados.');if($ha>(float)$s['hectares'])fail('El área a tratar supera la superficie del sector.');return $s;
}
function wf_sector_fields(array $r):void {
 $selected=!empty($r['id'])?(int)(one('SELECT sector_id FROM agro_request_meta WHERE request_id=?',[$r['id']])['sector_id']??0):0;
 echo '<label>Sector registrado<select name="sector_id" data-wf-sector>'.opt(0,'Sin sector registrado / indicar manualmente',$selected);
 foreach(wf_sectors() as $s)if($s['active'])echo '<option value="'.e($s['id']).'" data-farm="'.e($s['farm_id']).'" data-variety="'.e($s['variety_id']).'" data-ha="'.e(fmt($s['hectares'])).'" data-name="'.e($s['name']).'"'.($selected===(int)$s['id']?' selected':'').'>'.e($s['name'].' · '.fmt($s['hectares']).' ha').'</option>';
 echo '</select><small data-wf-area class="muted"></small></label>';
 field('sector','Sector / referencia',$r['sector']??'','text',false);
}
function wf_save_sector(int $id,?array $s):void{run('INSERT INTO agro_request_meta(request_id,sector_id) VALUES(?,?) ON DUPLICATE KEY UPDATE sector_id=VALUES(sector_id)',[$id,$s['id']??null]);}
function wf_exec(int $rid):?array{return one('SELECT * FROM agro_execution WHERE request_id=?',[$rid]);}
function wf_state(array $r):string {
 if($r['state']==='despachada')return wf_exec((int)$r['id'])?'Ejecutada':'Despachada';
 if($r['state']==='aprobada'){$ls=lines((int)$r['id']);$c=planning_context($r,$ls);return $ls&&!array_filter($c['analysis'],fn($l)=>$l['missing']>0||$l['unselected'])?'Lista para despacho':'Pendiente de abastecimiento';}
 return match($r['state']){'pendiente'=>'Pendiente de aprobación','borrador'=>'Borrador','cancelada'=>'Cancelada',default=>$r['state']};
}
function wf_state_html(array $r):string {return '<span class="status '.e($r['state']).'">'.e(wf_state($r)).'</span>';}
function wf_dispatched_lots(int $rid):array{return all("SELECT s.id reservation_id,s.lot_id,s.quantity,p.name,p.brand,p.unit,l.batch,l.expiry FROM reservations s JOIN request_lines rl ON rl.id=s.line_id JOIN lots l ON l.id=s.lot_id JOIN products p ON p.id=l.product_id WHERE rl.request_id=? AND s.state='despachada' ORDER BY p.name,l.id,s.id",[$rid]);}
function wf_can_execute(array $r):bool{global $me;return !nursery_ref((int)$r['id'])&&can_write('solicitudes')&&(allow(['admin'])||(int)$r['user_id']===(int)$me['id']);}
function wf_order(int $id):array{$o=one('SELECT * FROM agro_orders WHERE id=?',[$id]);if(!$o)fail('Orden no encontrada.');return $o;}
function wf_order_lines(int $id):array{return all('SELECT a.*,p.name,p.brand,p.unit FROM agro_order_lines a JOIN products p ON p.id=a.product_id WHERE a.order_id=? ORDER BY p.name',[$id]);}
function wf_order_code(int $id):string{return 'OC-'.str_pad((string)$id,5,'0',STR_PAD_LEFT);}
function wf_on_order():array{$out=[];foreach(all("SELECT l.product_id,SUM(l.quantity-l.received) qty FROM agro_order_lines l JOIN agro_orders o ON o.id=l.order_id WHERE o.stage IN ('solicitado','cotizado','comprado','parcial') GROUP BY l.product_id") as $r)$out[(int)$r['product_id']]=(float)$r['qty'];return $out;}
function wf_missing():array{$pool=planning_stock_pool();$out=[];foreach(planning_open_requests() as $r)foreach(planning_assess($r,lines((int)$r['id']),$pool) as $l)if($l['product_id']&&$l['missing']>0){$pid=(int)$l['product_id'];$out[$pid]=round(($out[$pid]??0)+$l['missing'],6);}return $out;}
function wf_receipt_order_validate(int $oid,array $byProduct):void {
 if(!$oid)return;$o=wf_order($oid);if(!in_array($o['stage'],['comprado','parcial'],true))fail('La orden debe estar comprada y pendiente de recepción.');$ls=array_column(wf_order_lines($oid),null,'product_id');foreach($byProduct as $pid=>$q){if(!isset($ls[$pid])||round((float)$ls[$pid]['quantity']-(float)$ls[$pid]['received']-$q,6)<0)fail('La recepción supera la cantidad pendiente de la orden.');}
}
function wf_receipt_order_apply(int $oid,int $rid,array $byProduct):void {
 if(!$oid)return;run('INSERT INTO agro_order_receipts(receipt_id,order_id) VALUES(?,?)',[$rid,$oid]);foreach($byProduct as $pid=>$q)run('UPDATE agro_order_lines SET received=received+? WHERE order_id=? AND product_id=?',[$q,$oid,$pid]);$pending=one('SELECT id FROM agro_order_lines WHERE order_id=? AND received<quantity LIMIT 1',[$oid]);run('UPDATE agro_orders SET stage=? WHERE id=?',[$pending?'parcial':'recibido',$oid]);audit_workflow('orden',$oid,'Recepción vinculada #'.$rid);
}
function wf_cost(?string $v):?float{return $v===null||trim($v)===''?null:num($v,true);}
function wf_request_tasks():array{
 $out=['approve'=>0,'dispatch'=>0,'supply'=>0,'execute'=>0];if(!can_view('solicitudes')&&!can_view('compras'))return $out;
 foreach(all("SELECT * FROM requests WHERE state IN ('pendiente','aprobada','despachada')") as $r){if($r['state']==='pendiente'){$out['approve']++;if(array_filter(planning_context($r,lines((int)$r['id']))['analysis'],fn($l)=>$l['missing']>0))$out['supply']++;}elseif($r['state']==='aprobada'){if(wf_state($r)==='Lista para despacho')$out['dispatch']++;else $out['supply']++;}elseif(wf_can_execute($r)&&!wf_exec((int)$r['id']))$out['execute']++;}return $out;
}
