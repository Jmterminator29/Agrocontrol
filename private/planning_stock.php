<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
// Snapshot of received lots, net of active reservations. Same FEFO order as lot_rows().
function planning_stock_pool(): array {
 $pool=[];
 foreach(all('SELECT id FROM products') as $p)$pool[(int)$p['id']]=[['expiry'=>null,'remaining'=>0.0]];
 foreach(all("SELECT l.product_id,l.expiry,GREATEST(l.balance-COALESCE(s.qty,0),0) remaining FROM lots l JOIN receipts r ON r.id=l.receipt_id LEFT JOIN (SELECT lot_id,SUM(quantity) qty FROM reservations WHERE state='activa' GROUP BY lot_id) s ON s.lot_id=l.id WHERE l.balance>0 AND r.received_on<=? AND l.agro_condition='normal' AND (l.expiry IS NULL OR l.expiry>=?) ORDER BY l.product_id,l.expiry IS NULL,l.expiry,l.id",[today(),today()]) as $l){
  $pool[(int)$l['product_id']][]=['expiry'=>$l['expiry'],'remaining'=>(float)$l['remaining']];
 }
 return $pool;
}
function planning_remaining(array $pool,int $pid,string $on): float {
 $q=0.0;$date=max($on,today());
 foreach($pool[$pid]??[] as $lot)if($lot['expiry']===null||$lot['expiry']>=$date)$q+=$lot['remaining'];
 return round($q,6);
}
// Open requests: approved demand has priority over pending demand. Existing
// reservations are never taken from another request. Dates break ties.
function planning_open_requests(): array {
 return all("SELECT * FROM requests WHERE state IN ('aprobada','pendiente') ORDER BY CASE WHEN state='aprobada' THEN 0 ELSE 1 END,planned_on,id");
}
function planning_valid_reserved(array $r,array $l): float {
 if(!$l['product_id'])return 0.0;
 $s=one("SELECT COALESCE(SUM(s.quantity),0) qty FROM reservations s JOIN lots l ON l.id=s.lot_id JOIN receipts rec ON rec.id=l.receipt_id WHERE s.line_id=? AND s.state='activa' AND l.product_id=? AND l.balance>0 AND rec.received_on<=? AND l.agro_condition='normal' AND (l.expiry IS NULL OR l.expiry>=?)",[$l['id'],$l['product_id'],today(),max(today(),$r['planned_on'])]);
 return round((float)($s['qty']??0),6);
}
function planning_assess(array $r,array $ls,array &$pool): array {
 $out=[];$date=max(today(),$r['planned_on']);
 foreach($ls as $l){
  $q=(float)$l['quantity'];$pid=(int)($l['product_id']??0);
  $reserved=$r['state']==='aprobada'?planning_valid_reserved($r,$l):0.0;
  $covered=min($q,$reserved);
  if($pid&&isset($pool[$pid])){
   foreach($pool[$pid] as &$lot){
    if($lot['expiry']!==null&&$lot['expiry']<$date)continue;
    $take=round(min(max(0,$q-$covered),max(0,$lot['remaining'])),6);
    if($take<=0)continue;
    $covered=round($covered+$take,6);$lot['remaining']=round($lot['remaining']-$take,6);
    if($covered>=$q)break;
   }unset($lot);
  }
  $l['reserved']=$reserved;$l['covered']=round($covered,6);$l['missing']=max(0,round($q-$covered,6));$l['unselected']=!$pid;$out[]=$l;
 }
 return $out;
}
function planning_context(array $r,array $ls): array {
 $free=planning_stock_pool();$prior=$free;
 foreach(planning_open_requests() as $other){
  if((int)$other['id']===(int)$r['id'])break;
  if($r['state']==='aprobada'&&$other['state']!=='aprobada')break;
  if($r['state']!=='aprobada'&&$other['state']==='pendiente'&&([$other['planned_on'],(int)$other['id']]>[$r['planned_on'],(int)$r['id']]))break;
  planning_assess($other,lines((int)$other['id']),$prior);
 }
 $after=$prior;$analysis=planning_assess($r,$ls,$after);
 return ['free'=>$free,'prior'=>$prior,'after'=>$after,'analysis'=>$analysis];
}
// Must be called within tx(), after inventory_mutex is locked. Reserve real
// stock only; an unmet amount remains approved and visible in Purchases.
function planning_fill_approved(): void {
 // Expired reservations cannot be used or continue blocking other movements.
 run("UPDATE reservations s JOIN request_lines rl ON rl.id=s.line_id JOIN requests rq ON rq.id=rl.request_id JOIN lots l ON l.id=s.lot_id JOIN receipts rec ON rec.id=l.receipt_id SET s.state='liberada' WHERE s.state='activa' AND rq.state='aprobada' AND (l.agro_condition<>'normal' OR (l.expiry IS NOT NULL AND l.expiry<GREATEST(rq.planned_on,?)) OR rec.received_on>?)",[today(),today()]);
 foreach(all("SELECT * FROM requests WHERE state='aprobada' ORDER BY planned_on,id") as $r){
  $changed=false;
  foreach(lines((int)$r['id']) as $l){
   if(!$l['product_id'])continue;
   $remaining=round((float)$l['quantity']-planning_valid_reserved($r,$l),6);
   if($remaining<=0)continue;
   foreach(lot_rows((int)$l['product_id'],max(today(),$r['planned_on'])) as $lot){
    if($lot['received_on']>today())continue;
    $take=round(min($remaining,max(0,(float)$lot['balance']-(float)$lot['reserved'])),6);
    if($take<=0)continue;
    run('INSERT INTO reservations(line_id,lot_id,quantity) VALUES(?,?,?)',[$l['id'],$lot['id'],$take]);
    $changed=true;$remaining=round($remaining-$take,6);if($remaining<=0)break;
   }
  }
  if($changed)event((int)$r['id'],'Reserva actualizada','Asignación automática de existencias disponibles por lote (FEFO).');
 }
}
// A dispatch must cover every line in full, using actual eligible reservations.
// Also reject a corrupt/overbooked lot before any stock is written.
function planning_dispatch_reservations(array $r,array $ls): array {
 if(!$ls)fail('La solicitud no contiene insumos.');
 $rid=(int)$r['id'];$date=max(today(),$r['planned_on']);
 $rs=all("SELECT s.*,l.product_id,l.balance,l.expiry,l.agro_condition,rec.received_on FROM reservations s JOIN request_lines rl ON rl.id=s.line_id JOIN lots l ON l.id=s.lot_id JOIN receipts rec ON rec.id=l.receipt_id WHERE rl.request_id=? AND s.state='activa' ORDER BY s.id",[$rid]);
 $byLine=[];$lineMap=array_column($ls,null,'id');$lots=[];
 foreach($rs as $s){
  $l=$lineMap[$s['line_id']]??null;
  if(!$l||!$l['product_id']||(int)$s['product_id']!==(int)$l['product_id']||$s['received_on']>today()||$s['agro_condition']!=='normal'||($s['expiry']&&$s['expiry']<$date)||(float)$s['quantity']<=0)fail('Existe una reserva no válida. No se registró el despacho.');
  $byLine[$s['line_id']]=round(($byLine[$s['line_id']]??0)+(float)$s['quantity'],6);
  $lots[$s['lot_id']]=true;
 }
 foreach($ls as $l){
  if(!$l['product_id'])fail('Confirme el producto comercial antes de despachar.');
  positive_product((int)$l['product_id'],$l['unit'],$l['ingredient_id']?(int)$l['ingredient_id']:null);
  $gap=round((float)$l['quantity']-($byLine[$l['id']]??0),6);
  if($gap>0)fail('Despacho bloqueado: faltan '.fmt($gap).' '.$l['unit'].' de '.$l['product_name'].'. Registre el ingreso y vuelva a consultar.');
  if($gap<0)fail('Reserva superior a la cantidad solicitada. No se registró el despacho.');
 }
 foreach(array_keys($lots) as $lid){
  $lot=one("SELECT l.balance,COALESCE((SELECT SUM(s.quantity) FROM reservations s WHERE s.lot_id=l.id AND s.state='activa'),0) reserved FROM lots l WHERE l.id=? FOR UPDATE",[$lid]);
  if(!$lot||round((float)$lot['balance']-(float)$lot['reserved'],6)<0)fail('Saldo de lote insuficiente para cubrir todas las reservas. No se registró el despacho.');
 }
 return $rs;
}
// When adding, all saved lines have priority. When editing, preserve the order
// of the edited line and recalculate subsequent lines on save.
function planning_line_pool(array $r,array $ls,array $context,int $lid): array {
 if(!$lid)return $context['after'];
 $pool=$context['prior'];$before=array_values(array_filter($ls,fn($l)=>(int)$l['id']<$lid));
 planning_assess($r,$before,$pool);return $pool;
}
function planning_catalog(array $r,array $ls,array $context,int $lid): array {
 $linepool=planning_line_pool($r,$ls,$context,$lid);$ids=[];$others=[];
 foreach(all('SELECT product_id,ingredient_id FROM product_ingredients ORDER BY ingredient_id') as $i)$ids[(int)$i['product_id']][]=(int)$i['ingredient_id'];
 foreach($ls as $l)if((int)$l['id']!==$lid&&$l['product_id']){$p=(int)$l['product_id'];$others[$p]=round(($others[$p]??0)+(float)$l['quantity'],6);}
 $out=[];
 foreach(products() as $p){$pid=(int)$p['id'];$p['ingredients']=implode(',',$ids[$pid]??[]);$p['free']=planning_remaining($context['free'],$pid,$r['planned_on']);$p['assignable']=planning_remaining($context['prior'],$pid,$r['planned_on']);$p['line_available']=planning_remaining($linepool,$pid,$r['planned_on']);$p['other_required']=$others[$pid]??0;$out[]=$p;}
 return $out;
}
// Show confirmed products once; unconfirmed specifications remain separate.
function planning_shortages(array $analysis): array {
 $out=[];
 foreach($analysis as $l){if($l['missing']<=0)continue;$key=$l['product_id']?'p'.$l['product_id']:'l'.$l['id'];
  if(!isset($out[$key]))$out[$key]=['name'=>$l['product_id']?trim($l['product_name'].' '.$l['brand']):$l['ingredient_name'].' (por definir)','unit'=>$l['unit'],'missing'=>0.0,'unselected'=>!$l['product_id'],'notes'=>$l['notes']];
  $out[$key]['missing']=round($out[$key]['missing']+$l['missing'],6);
  if($l['notes']&&!in_array($l['notes'],explode(' | ',$out[$key]['notes']),true))$out[$key]['notes']=trim($out[$key]['notes'].' | '.$l['notes'],' |');
 }
 return array_values($out);
}
