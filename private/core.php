<?php
declare(strict_types=1);
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
date_default_timezone_set('America/Lima');
ini_set('session.use_strict_mode','1');
session_name('AGROCONTROLSESSID');
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
session_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function csrf(): string { if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function token(): string { return '<input type="hidden" name="csrf" value="'.e(csrf()).'">'; }
function checkcsrf(): void { if(!hash_equals(csrf(),(string)($_POST['csrf']??''))) throw new RuntimeException('La sesión del formulario expiró. Vuelva a intentarlo.'); }
function db(): PDO { static $db; if(!$db){ $c=require __DIR__.'/config.php'; $db=new PDO('mysql:host='.$c['host'].';dbname='.$c['database'].';charset=utf8mb4',$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); $db->exec("SET time_zone = '-05:00'"); } return $db; }
function all(string $sql,array $p=[]): array { $s=db()->prepare($sql);$s->execute($p);return $s->fetchAll(); }
function one(string $sql,array $p=[]): ?array { $s=db()->prepare($sql);$s->execute($p);$r=$s->fetch();return $r===false?null:$r; }
function run(string $sql,array $p=[]): int { $s=db()->prepare($sql);$s->execute($p);return $s->rowCount(); }
function lastid(): int {return (int)db()->lastInsertId();}
function current_user(): ?array { if(empty($_SESSION['uid']))return null; return one('SELECT id,name,username,role FROM users WHERE id=? AND active=1',[(int)$_SESSION['uid']]); }
function allow(array $roles): bool {global $me;return in_array($me['role']??'', $roles,true);}
function require_role(array $roles): void { if(!allow($roles)) throw new RuntimeException('No tiene permisos para esta operación.'); }
function go(string $p='inicio',array $q=[]): void {header('Location: index.php?'.http_build_query(['p'=>$p]+$q));exit;}
function flash(string $m,string $type='ok'): void {$_SESSION['flash']=[$m,$type];}
function fail(string $m): void {throw new RuntimeException($m);}
function txt($v,int $max=150,bool $required=true): string { if(!is_scalar($v)&&$v!==null)fail('Dato no válido.');$v=trim((string)$v);if(($required&&$v==='')||strlen($v)>$max*4||preg_match_all('/./us',$v)>$max)fail('Revise los campos de texto (máximo '.$max.' caracteres).');return $v; }
function num($v,bool $zero=false): float { if(!is_scalar($v)||!preg_match('/^\d+(?:\.\d{1,6})?$/',trim((string)$v)))fail('Cantidad inválida. Use hasta seis decimales.');$x=(float)$v;if(!is_finite($x)||$x<0||(!$zero&&$x<=0)||$x>9999999999.999999)fail('Cantidad fuera de rango.');return round($x,6);}
function intv($v,int $min=1,int $max=2147483647): int {if(!is_scalar($v)||filter_var($v,FILTER_VALIDATE_INT)===false||(int)$v<$min||(int)$v>$max)fail('Número entero inválido.');return (int)$v;}
function day($v,bool $optional=false): ?string {$v=trim((string)$v);if($optional&&$v==='')return null;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v||$v<'1900-01-01'||$v>'2100-12-31')fail('Fecha inválida.');return $v;}
function unit($v): string {if(!in_array($v,['kg','L','unidad','m2','m3','m','par','rollo'],true))fail('Unidad inválida.');return $v;}
function fmt($v): string {return rtrim(rtrim(number_format((float)$v,6,'.',''),'0'),'.');}
function today(): string {return date('Y-m-d');}
function tx(callable $fn) { $d=db();$d->beginTransaction();try{one('SELECT id FROM inventory_mutex WHERE id=1 FOR UPDATE');$r=$fn();$d->commit();return $r;}catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;} }
function event(int $id,string $ev,string $detail=''): void {global $me;run('INSERT INTO request_events(request_id,user_id,event,detail) VALUES(?,?,?,?)',[$id,$me['id'],$ev,$detail]);}
function products(): array {return all("SELECT p.*, COALESCE((SELECT GROUP_CONCAT(CONCAT(i.name,' · ',pi.concentration) ORDER BY i.name SEPARATOR ' / ') FROM product_ingredients pi JOIN ingredients i ON i.id=pi.ingredient_id WHERE pi.product_id=p.id),NULLIF(p.agro_declared_composition,'')) composition FROM products p WHERE p.active=1 ORDER BY p.name,p.brand");}
function prod(int $id): array {$p=one('SELECT * FROM products WHERE id=? AND active=1',[$id]);if(!$p)fail('Producto no disponible.');return $p;}
function request_row(int $id): array {$r=one('SELECT r.*,u.name author FROM requests r JOIN users u ON u.id=r.user_id WHERE r.id=?',[$id]);if(!$r)fail('Solicitud no encontrada.');return $r;}
function can_edit(array $r): bool {global $me;return !nursery_ref((int)$r['id'])&&in_array($r['state'],['borrador','pendiente'],true)&&(allow(['admin'])||(can_write('solicitudes')&&(int)$r['user_id']===(int)$me['id']));}
function lines(int $id): array {return all('SELECT l.*,p.name product_name,p.brand,p.formulation,i.name ingredient_name FROM request_lines l LEFT JOIN products p ON p.id=l.product_id LEFT JOIN ingredients i ON i.id=l.ingredient_id WHERE l.request_id=? ORDER BY l.id',[$id]);}
function lot_rows(int $pid,string $on): array {return all("SELECT l.*,r.received_on,COALESCE((SELECT SUM(s.quantity) FROM reservations s WHERE s.lot_id=l.id AND s.state='activa'),0) reserved FROM lots l JOIN receipts r ON r.id=l.receipt_id WHERE l.product_id=? AND l.balance>0 AND l.agro_condition='normal' AND r.received_on<=? AND (l.expiry IS NULL OR l.expiry>=?) ORDER BY l.expiry IS NULL,l.expiry,l.id",[$pid,$on,$on]);}
function available(int $pid,string $on): float { $sum=0;foreach(lot_rows($pid,max($on,today())) as $l)$sum+=max(0,(float)$l['balance']-(float)$l['reserved']);return round($sum,6); }
function candidates(int $iid,string $u,string $on): array { $a=all('SELECT p.*,pi.concentration FROM product_ingredients pi JOIN products p ON p.id=pi.product_id WHERE pi.ingredient_id=? AND p.unit=? AND p.active=1 ORDER BY p.name,p.brand',[$iid,$u]);foreach($a as &$p){$p['available']=available((int)$p['id'],$on);}unset($p);return $a;}
// Allocate availability once per product across lines, without promising unapproved stock.
function assess(array $r,array $ls,?array &$pool=null): array { $local=[];$out=[];foreach($ls as $l){$q=(float)$l['quantity'];$pid=(int)($l['product_id']??0);$a=0.0;$reserved=0.0;if(in_array($r['state'],['aprobada','despachada'],true)){$s=one("SELECT COALESCE(SUM(quantity),0) qty FROM reservations WHERE line_id=? AND state=?",[$l['id'],$r['state']==='aprobada'?'activa':'despachada']);$reserved=(float)$s['qty'];$a=$reserved;}elseif($pid){if($pool===null){if(!isset($local[$pid]))$local[$pid]=available($pid,$r['planned_on']);$a=min($q,max(0,$local[$pid]));$local[$pid]=round($local[$pid]-$a,6);}else{if(!isset($pool[$pid]))$pool[$pid]=[];if(!$pool[$pid]){foreach(lot_rows($pid,today()) as $lot)$pool[$pid][]=['expiry'=>$lot['expiry'],'remaining'=>max(0,(float)$lot['balance']-(float)$lot['reserved'])];if(!$pool[$pid])$pool[$pid][]=['expiry'=>null,'remaining'=>0];}foreach($pool[$pid] as &$lot){if($lot['expiry']!==null&&$lot['expiry']<max($r['planned_on'],today()))continue;$take=min(max(0,$q-$a),$lot['remaining']);$a+=$take;$lot['remaining']=round($lot['remaining']-$take,6);if($a+0.0000001>=$q)break;}unset($lot);}}$l['covered']=round($a,6);$l['missing']=max(0,round($q-$a,6));$l['unselected']=!$pid;$out[]=$l;}return $out;}
function movement(array $l,string $kind,float $q,float $after,string $date,string $ref,string $notes='',?int $request=null,?int $farmId=null,?string $farmName=null,?int $varietyId=null,?string $cropName=null,?string $varietyName=null,?string $cropCycle=null): void {global $me;run('INSERT INTO movements(lot_id,kind,quantity,balance_after,occurred_on,reference,notes,request_id,user_id,farm_id,farm_name,variety_id,crop_name,variety_name,crop_cycle) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$l['id'],$kind,$q,$after,$date,$ref,$notes,$request,$me['id'],$farmId,$farmName,$varietyId,$cropName,$varietyName,$cropCycle]);}
function action_form(string $a,string $label,array $fields=[],string $cls='button secondary',string $confirm=''): string {$h='<form method="post" class="inline"'.($confirm?' data-confirm="'.e($confirm).'"':'').'>'.token().'<input type="hidden" name="action" value="'.e($a).'">';foreach($fields as $k=>$v)$h.='<input type="hidden" name="'.e($k).'" value="'.e($v).'">';return $h.'<button class="'.e($cls).'">'.e($label).'</button></form>';}
function status(string $s): string {return '<span class="status '.e($s).'">'.e(ucfirst($s)).'</span>';}
function reqcode($id): string {if(nursery_ref((int)$id))return nursery_req_code((int)$id);return 'SOL-'.str_pad((string)$id,5,'0',STR_PAD_LEFT);}
