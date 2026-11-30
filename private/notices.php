<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
function wf_notice_settings():array{return one('SELECT * FROM agro_notice_settings WHERE id=1')??[];}
function wf_notice_enqueue(string $key,string $role,string $text,int $rid=0):void {
 $s=wf_notice_settings();if(empty($s['enabled'])||empty($s[$role.'_phone']))return;
 $message='AgroControl | '.$text;if($rid&&$s['base_url'])$message.="\n".rtrim($s['base_url'],'/').'/index.php?p=solicitud&id='.$rid;
 run('INSERT IGNORE INTO agro_notifications(event_key,recipient,message) VALUES(?,?,?)',[$key,$s[$role.'_phone'],$message]);
}
function wf_notice_scan(string $action='',int $rid=0):void {
 $s=wf_notice_settings();if(empty($s['enabled']))return;
 if($action==='nursery_submit'||($action==='nursery_request_save'&&isset($_POST['submit_now'])))$action='request_submit';
 if($action==='request_save'&&isset($_POST['submit_now']))$action='request_submit';
 if($rid&&in_array($action,['request_submit','request_approve','request_dispatch','request_execute'],true)){$r=request_row($rid);$ev=one('SELECT MAX(id) id FROM request_events WHERE request_id=?',[$rid])['id']??0;$base=reqcode($rid).' · '.$r['farm'].' · '.$r['title'];$key=$action.':'.$rid.':'.$ev;
 if($action==='request_submit'){wf_notice_enqueue($key,'admin','Nueva solicitud: '.$base,$rid);if(array_filter(planning_context($r,lines($rid))['analysis'],fn($l)=>$l['missing']>0))wf_notice_enqueue($key.':compras','buyer','Revisar faltantes: '.$base,$rid);}
 if($action==='request_approve'&&!nursery_ref($rid))wf_notice_enqueue($key,'engineer','Solicitud aprobada: '.$base,$rid);
 if($action==='request_dispatch'&&!nursery_ref($rid))wf_notice_enqueue($key,'engineer','Material despachado: '.$base,$rid);
 if($action==='request_execute'&&one('SELECT reservation_id FROM agro_execution_lots WHERE request_id=? AND return_qty>0 AND confirmed_at IS NULL LIMIT 1',[$rid]))wf_notice_enqueue($key,'warehouse','Devolución por recibir: '.$base,$rid);
 }
 foreach(all("SELECT * FROM requests WHERE state IN ('aprobada','despachada')") as $r){$id=(int)$r['id'];if($r['state']==='aprobada'&&wf_state($r)==='Lista para despacho')wf_notice_enqueue('ready:'.$id.':'.$r['approved_at'],'warehouse','Lista para despacho: '.reqcode($id).' · '.$r['farm'],$id);if($r['state']==='aprobada'&&wf_state($r)==='Pendiente de abastecimiento')wf_notice_enqueue('supply:'.$id.':'.$r['approved_at'],'buyer','Abastecimiento pendiente: '.reqcode($id).' · '.$r['farm'],$id);if($r['state']==='despachada'&&!nursery_ref($id)&&!wf_exec($id)&&$r['planned_on']<=today())wf_notice_enqueue('execute:'.$id.':'.today(),'engineer','Confirme ejecución: '.reqcode($id),$id);}
 $soon=one("SELECT COUNT(*) n FROM lots WHERE balance>0 AND agro_condition='normal' AND expiry BETWEEN ? AND ?",[today(),date('Y-m-d',strtotime('+30 days'))]);if((int)$soon['n'])wf_notice_enqueue('expiry:'.today(),'warehouse',$soon['n'].' lotes vencen en los próximos 30 días. Consulte Inventario.');
}
function wf_notice_send(int $limit=2):void {
 $s=wf_notice_settings();if(empty($s['enabled'])||empty($s['token'])||!function_exists('curl_init'))return;
 foreach(all("SELECT * FROM agro_notifications WHERE state='pendiente' ORDER BY id LIMIT ".max(1,min(10,$limit))) as $n){if(!run("UPDATE agro_notifications SET state='enviando' WHERE id=? AND state='pendiente'",[$n['id']]))continue;$ch=curl_init('https://api.whatsapp.json.pe/send/text');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$s['token'],'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['number'=>$n['recipient'],'text'=>$n['message']],JSON_UNESCAPED_UNICODE)]);$raw=curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$data=is_string($raw)?json_decode($raw,true):null;$ok=$http>=200&&$http<300&&is_array($data)&&!empty($data['success']);run('UPDATE agro_notifications SET state=?,result=? WHERE id=?',[$ok?'aceptado':'revisar','HTTP '.$http.($ok?' · Aceptado por API; entrega no confirmada':' · Verifique sesión/token y conexión antes de reintentar'),$n['id']]);}
}
