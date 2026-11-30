<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
// Shared creation path for quick entry and the configuration catalog.
function save_catalog_ingredient($value): array {
 require_write('catalogo');
 $name=trim(preg_replace('/\s+/u',' ',txt($value,150))??'');
 if($name==='')fail('Ingrese el nombre técnico del principio activo.');
 return tx(function()use($name){
  $sql='SELECT id,name FROM ingredients WHERE LOWER(name)=LOWER(?) ORDER BY id LIMIT 1';
  $row=one($sql,[$name]);
  if($row)return ['id'=>(int)$row['id'],'name'=>$row['name'],'created'=>false];
  run('INSERT INTO ingredients(name) VALUES(?)',[$name]);
  return ['id'=>lastid(),'name'=>$name,'created'=>true];
 });
}
function action_catalogo(string $a): array {global $me;switch($a){
 case 'ingredient_save':
  if(($_POST['inline_ingredient']??'')==='1'){
   header('Content-Type: application/json; charset=utf-8');
   try{checkcsrf();$r=save_catalog_ingredient($_POST['name']??'');echo json_encode(['ok'=>true]+$r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
   catch(PDOException $x){error_log($x->getMessage());http_response_code(500);echo json_encode(['ok'=>false,'message'=>'No se pudo guardar el principio activo.'],JSON_UNESCAPED_UNICODE);}
   catch(RuntimeException $x){http_response_code(422);echo json_encode(['ok'=>false,'message'=>$x->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
   catch(Throwable $x){error_log($x->getMessage());http_response_code(500);echo json_encode(['ok'=>false,'message'=>'No se pudo guardar el principio activo.'],JSON_UNESCAPED_UNICODE);}
   exit;
  }
  $r=save_catalog_ingredient($_POST['name']??'');return ['catalogo',[],$r['created']?'Principio activo registrado.':'El principio activo ya existe.'];
 case 'product_save':
  require_write('catalogo');$id=intv($_POST['id']??0,0);$name=txt($_POST['name']??'',160);$brand=txt($_POST['brand']??'',120,false);$cat=registered_category($_POST['category']??'');$u=unit($_POST['unit']??'');$form=txt($_POST['formulation']??'',100,false);$reg=txt($_POST['registration']??'',90,false);$min=num($_POST['min_stock']??'0',true);$expiry=isset($_POST['expiry_required'])?1:0;$labels=post_list('new_presentation');$factors=post_list('new_factor');if(array_keys($labels)!==array_keys($factors))fail('Revise las presentaciones.');$newPres=[];foreach($labels as $k=>$label){$label=txt($label,100,false);if($label===''&&trim((string)$factors[$k])==='')continue;if($label==='')fail('Indique el nombre de la presentación.');$newPres[]=[$label,num($factors[$k])];}
  $iids=post_list('ingredient_id');$concs=post_list('concentration');$comp=[];foreach($iids as $k=>$iid){if((string)$iid==='')continue;$iid=intv($iid);if(isset($comp[$iid]))fail('No repita el mismo principio activo.');if(!one('SELECT id FROM ingredients WHERE id=?',[$iid]))fail('Principio activo no encontrado.');$comp[$iid]=txt($concs[$k]??'',100);}
  $id=tx(function()use($id,$name,$brand,$cat,$u,$form,$reg,$min,$expiry,$comp,$newPres){
   if($id){$old=prod($id);$used=one('SELECT id FROM lots WHERE product_id=? LIMIT 1',[$id])||one('SELECT id FROM request_lines WHERE product_id=? LIMIT 1',[$id]);$hasPresentation=one('SELECT id FROM presentations WHERE product_id=? LIMIT 1',[$id]);$orig=[];foreach(all('SELECT ingredient_id,concentration FROM product_ingredients WHERE product_id=?',[$id]) as $i)$orig[(int)$i['ingredient_id']]=$i['concentration'];$new=$comp;ksort($orig);ksort($new);
   if(($used||$hasPresentation)&&$old['unit']!==$u)fail('No cambie la unidad base de un producto con presentaciones o historial.');if($used&&($old['formulation']!==$form||$orig!==$new))fail('El producto ya tiene lotes o solicitudes. Registre otro producto si cambia su formulación o composición.');
   run('UPDATE products SET name=?,brand=?,category=?,unit=?,formulation=?,registration=?,min_stock=?,expiry_required=? WHERE id=?',[$name,$brand,$cat,$u,$form,$reg,$min,$expiry,$id]);}
   else{run('INSERT INTO products(name,brand,category,unit,formulation,registration,min_stock,expiry_required) VALUES(?,?,?,?,?,?,?,?)',[$name,$brand,$cat,$u,$form,$reg,$min,$expiry]);$id=lastid();}
   run('DELETE FROM product_ingredients WHERE product_id=?',[$id]);foreach($comp as $iid=>$c)run('INSERT INTO product_ingredients(product_id,ingredient_id,concentration) VALUES(?,?,?)',[$id,$iid,$c]);foreach($newPres as [$label,$factor])run('INSERT INTO presentations(product_id,label,factor) VALUES(?,?,?)',[$id,$label,$factor]);audit_workflow('producto',$id,'Ficha comercial guardada');return $id;
  });return ['producto',['id'=>$id],'Producto guardado. Verifique sus presentaciones comerciales.'];
 case 'presentation_add':
  require_write('catalogo');$id=intv($_POST['id']??0);prod($id);$label=txt($_POST['label']??'',100);$factor=num($_POST['factor']??'');run('INSERT INTO presentations(product_id,label,factor) VALUES(?,?,?)',[$id,$label,$factor]);return ['producto',['id'=>$id],'Presentación registrada.'];

 default: fail('Operación no válida.');
}}
