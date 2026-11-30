<?php
if(!defined('AGROCONTROL_VIEW'))exit;
// Bounded OOXML reader. No extraction, macros, network, external entities or external packages.
function aw_xlsx(string $file): array {
 $z=file_get_contents($file);if($z===false||strlen($z)>5*1024*1024||substr($z,0,4)!=="PK\x03\x04")fail('Seleccione un archivo XLSX de hasta 5 MB.');
 $e=strrpos($z,"PK\x05\x06");if($e===false||$e+22>strlen($z))fail('Archivo XLSX incompleto.');
 $end=unpack('vdisk/vcentralDisk/vdiskCount/vcount/Vsize/Voffset/vcomment',substr($z,$e+4,18));
 if($end['disk']||$end['centralDisk']||$end['count']>1000||$end['diskCount']!==$end['count']||$end['offset']+$end['size']>$e)fail('Formato ZIP no admitido.');
 $entries=[];$pos=$end['offset'];
 for($i=0;$i<$end['count'];$i++){
  if(substr($z,$pos,4)!=="PK\x01\x02"||$pos+46>$e)fail('Directorio XLSX inválido.');
  $h=unpack('vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vname/vextra/vcomment/vdisk/vinternal/Vexternal/Voffset',substr($z,$pos+8,38));
  $name=substr($z,$pos+46,$h['name']);$pos+=46+$h['name']+$h['extra']+$h['comment'];if($pos>$e||isset($entries[$name]))fail('Directorio XLSX inválido.');$entries[$name]=$h;
 }
 $read=function(string $name,bool $optional=false)use($z,$entries):string{
  if(!isset($entries[$name])){if($optional)return '';fail('Falta una parte del libro Excel.');}$h=$entries[$name];$o=$h['offset'];
  if($h['size']>8*1024*1024||$h['flags']&1||!in_array($h['method'],[0,8],true)||substr($z,$o,4)!=="PK\x03\x04"||$o+30>strlen($z))fail('Contenido Excel no admitido.');
  $l=unpack('vname/vextra',substr($z,$o+26,4));$start=$o+30+$l['name']+$l['extra'];if($start+$h['compressed']>strlen($z))fail('Archivo XLSX dañado.');
  $b=substr($z,$start,$h['compressed']);$s=$h['method']===8?@gzinflate($b,8*1024*1024):$b;
  if($s===false||strlen($s)!==$h['size']||sprintf('%u',crc32($s))!==sprintf('%u',$h['crc']))fail('Archivo XLSX dañado.');
  if(preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i',$s))fail('XML no admitido.');return $s;
 };
 $attrs=function(string $s):array{$a=[];preg_match_all('/([A-Za-z_:][\w:.-]*)\s*=\s*([\'\"])(.*?)\2/s',$s,$m,PREG_SET_ORDER);foreach($m as $x)$a[$x[1]]=html_entity_decode($x[3],ENT_QUOTES|ENT_XML1,'UTF-8');return $a;};
 $strings=function(string $s):string{preg_match_all('/<t(?:\s[^>]*)?>(.*?)<\/t>/s',$s,$m);return html_entity_decode(implode('',$m[1]),ENT_QUOTES|ENT_XML1,'UTF-8');};
 $w=$read('xl/workbook.xml');$rel=$read('xl/_rels/workbook.xml.rels');$shared=[];$ss=$read('xl/sharedStrings.xml',true);if($ss){preg_match_all('/<si(?:\s[^>]*)?>(.*?)<\/si>/s',$ss,$m);foreach($m[1] as $s)$shared[]=$strings($s);}
 $target=[];preg_match_all('/<Relationship\s+([^>]+)\/?\s*>/s',$rel,$m);foreach($m[1] as $s){$a=$attrs($s);if(isset($a['Id'],$a['Target'])&&str_ends_with($a['Type']??'','/worksheet')&&($a['TargetMode']??'')!=='External')$target[$a['Id']]=ltrim($a['Target'],'/');}
 $sheets=[];preg_match_all('/<sheet\s+([^>]+)\/?\s*>/s',$w,$m);foreach($m[1] as $s){$a=$attrs($s);if(!isset($a['name'],$target[$a['r:id']??'']))continue;$name=$a['name'];if(!in_array($name,['Inventario inicial','Productos vencidos'],true))continue;
  $path=$target[$a['r:id']];if(!str_starts_with($path,'xl/'))$path='xl/'.$path;if(!preg_match('~^xl/worksheets/[A-Za-z0-9_.-]+\.xml$~D',$path))fail('Hoja Excel inválida.');$xml=$read($path);$rows=[];
  preg_match_all('/<c\b([^>]*?)(?:\/>|>(.*?)<\/c>)/s',$xml,$cells,PREG_SET_ORDER);
  foreach($cells as $c){$a=$attrs($c[1]);if(!preg_match('/^([A-Z]{1,3})(\d+)$/D',$a['r']??'',$r))continue;$col=$r[1];$rn=(int)$r[2];if($rn<3||strlen($col)>1||$col>'Q')continue;$body=$c[2]??'';$v='';$t=$a['t']??'n';
   if(preg_match('/<f(?:\s|>|\/)/',$body))fail('Fila '.$rn.', columna '.$col.': convierta las fórmulas en valores antes de importar.');
   if($t==='inlineStr')$v=$strings($body);elseif(preg_match('/<v(?:\s[^>]*)?>(.*?)<\/v>/s',$body,$vm)){$v=html_entity_decode($vm[1],ENT_QUOTES|ENT_XML1,'UTF-8');if($t==='s'){if(!ctype_digit($v)||!isset($shared[(int)$v]))fail('Texto de Excel inválido.');$v=$shared[(int)$v];}elseif($t==='e')fail('Excel contiene un error en fila '.$rn.', columna '.$col.'.');}
   if($v!==''){if($rn>1003)fail('Máximo 1000 filas por archivo.');$rows[$rn][$col]=trim($v);}
  }ksort($rows);$sheets[$name]=$rows;
 }
 if(count($sheets)!==1)fail('Use uno de los dos archivos enviados al personal (no el panel consolidado). Debe contener una sola hoja de carga reconocida.');
 return ['sheet'=>array_key_first($sheets),'rows'=>reset($sheets),'date1904'=>(bool)preg_match('/<workbookPr\b[^>]*date1904=[\'\"](?:1|true)[\'\"]/i',$w)];
}
function aw_key(string $s):string{$s=trim(preg_replace('/\s+/u',' ',$s)??$s);return strtolower(strtr($s,['Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','Ñ'=>'ñ','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u']));}
function aw_excel_date(string $s,bool $mac):?string{
 if($s==='')return null;if(preg_match('/^\d+(?:\.0+)?$/D',$s)){$n=(int)$s;if($n<0||$n>80000)fail('Fecha Excel fuera de rango.');$base=new DateTimeImmutable($mac?'1904-01-01':($n<60?'1899-12-31':'1899-12-30'));return day($base->modify('+'.$n.' days')->format('Y-m-d'));}
 if(preg_match('~^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$~D',$s,$m))$s=sprintf('%04d-%02d-%02d',$m[3],$m[2],$m[1]);return day($s);
}
function aw_unit(string $s):array{ $k=aw_key($s);return match($k){'kg','kilogramo','kilogramos'=>['kg',1.0,'kg'],'g','gramos'=>['kg',0.001,'g'],'l','litro','litros','lt'=>['L',1.0,'L'],'ml','mililitros'=>['L',0.001,'ml'],'pastilla','pastillas'=>['unidad',1.0,'pastilla'],'unidad','unidades','und','ud'=>['unidad',1.0,'unidad'],'m2','m3','m','par','rollo'=>[$k,1.0,$k],default=>throw new RuntimeException('Unidad no reconocida: '.$s)};}
function aw_numeric(string $s,bool $zero=false):float{if(preg_match('/^\d+(?:[.,]\d{1,6})?$/D',$s))$s=str_replace(',','.',$s);elseif(is_numeric($s)&&is_finite((float)$s))$s=number_format((float)$s,6,'.','');return num($s,$zero);}
function aw_import_rows(string $file,string $fallbackDate,string $fallbackWarehouse):array{
 $book=aw_xlsx($file);$expired=$book['sheet']==='Productos vencidos';$rows=$book['rows'];$headers=['A'=>'Categoría','B'=>'Nombre comercial','C'=>'Composición / ingrediente activo','D'=>'Unidad base','E'=>$expired?'Stock vencido inicial':'Stock inicial','F'=>'Contenido por envase','G'=>'Unidad de presentación','H'=>'Tipo de envase','I'=>'N.º de lote','J'=>'Vencimiento','K'=>'Costo por unidad base (S/)','L'=>'Proveedor','M'=>'Factura / documento','N'=>'Almacén / destino','O'=>'Fecha de corte','P'=>$expired?'Stock mínimo (no aplica)':'Stock mínimo (unidad base)'];if($expired)$headers['Q']='Condición de stock';foreach($headers as $k=>$v)if(aw_key($rows[3][$k]??'')!==aw_key($v))fail('Plantilla incorrecta: revise la columna '.$k.' de la fila 3.');
 $out=[];$errors=[];$seen=[];$dates=[];foreach($rows as $rn=>$row){if($rn<4)continue;try{$get=fn($k)=>$row[$k]??'';$name=txt($get('B'),160);$category=txt($get('A'),70);$composition=txt($get('C'),500,false);[$u,$scale,$sourceUnit]=aw_unit($get('D'));if($scale!==1.0)fail('La unidad base debe ser kg, L o una unidad del sistema.');$qty=aw_numeric($get('E'),true);$cut=aw_excel_date($get('O'),$book['date1904'])??day($fallbackDate,true);if(!$cut||$cut>today())fail('Falta una fecha de corte válida (no futura).');$dates[$cut]=1;$warehouse=txt($get('N')?:$fallbackWarehouse,160);$expiry=aw_excel_date($get('J'),$book['date1904']);if($expired&&$expiry&&$expiry>=$cut)fail('La fecha de vencimiento no es anterior al corte. Revise la condición.');if(!$expired&&$expiry&&$expiry<$cut)fail('El lote está vencido al corte; páselo a Productos vencidos.');if($expired&&aw_key($get('Q'))!=='vencido')fail('La condición debe ser VENCIDO.');
  $factor=1.0;$label='Unidad base (presentación no informada)';$env=txt($get('H'),55,false);$presentationKnown=false;if($get('F')!==''||$get('G')!==''){if($get('F')===''||$get('G')==='')fail('Complete contenido y unidad de presentación juntos.');[$pu,$ps,$display]=aw_unit($get('G'));if($pu!==$u)fail('La presentación no coincide con la unidad base.');$factor=round(aw_numeric($get('F'))*$ps,6);if($factor<=0)fail('Contenido fuera de rango.');$label=txt(trim($env.' '.fmt(aw_numeric($get('F'))).' '.$display),100);$presentationKnown=true;}elseif($env!=='')$label=txt('Unidad base ('.$env.'; contenido pendiente)',100);
  $batch=txt($get('I'),100,false);$cost=$get('K')===''?null:aw_numeric($get('K'),true);$supplier=txt($get('L'),160,false);$invoice=txt($get('M'),80,false);$min=$expired||$get('P')===''?null:aw_numeric($get('P'),true);$condition=$expired?'vencido':($expiry?'normal':'pendiente');$key=hash('sha256',json_encode([$expired?'vencido':'inicial',aw_key($name),$u,aw_key($batch),aw_key($warehouse)],JSON_UNESCAPED_UNICODE));if(isset($seen[$key]))fail('Lote/producto/destino repetido en el mismo archivo (fila '.$seen[$key].').');$seen[$key]=$rn;
  $out[]=['row'=>$rn,'name'=>$name,'category'=>$category,'composition'=>$composition,'unit'=>$u,'source_unit'=>$sourceUnit,'qty'=>$qty,'cut'=>$cut,'warehouse'=>$warehouse,'expiry'=>$expiry,'condition'=>$condition,'batch'=>$batch,'factor'=>$factor,'label'=>$label,'presentation_known'=>$presentationKnown,'cost'=>$cost,'supplier'=>$supplier,'invoice'=>$invoice,'min'=>$min,'key'=>$key,'source'=>$row];
 }catch(Throwable $x){$errors[]='Fila '.$rn.': '.$x->getMessage();}}
 if(count($dates)>1)$errors[]='Todas las filas deben corresponder a la misma fecha de corte. Separe los inventarios de fechas distintas.';if(!$out&&!$errors)$errors[]='No hay filas de productos.';return ['kind'=>$expired?'vencido':'inicial','rows'=>$out,'errors'=>$errors];
}
