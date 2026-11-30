<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
function action_configuracion(string $a):array {
 require_role(['admin']);
 switch($a){
 case 'config_category_save':$r=add_product_category($_POST['name']??'');return ['config_categorias',[],$r['created']?'Categoría registrada.':'La categoría ya existe.'];
 case 'config_ingredient_save':$r=save_catalog_ingredient($_POST['name']??'');return ['config_principios',[],$r['created']?'Principio activo registrado.':'El principio activo ya existe.'];
 case 'config_presentation_save':action_catalogo('presentation_add');return ['config_presentaciones',[],'Presentación registrada.'];
 case 'config_farm_save':
  $id=intv($_POST['id']??0,0);$name=txt($_POST['name']??'',120);$location=txt($_POST['location']??'',160,false);$active=isset($_POST['active'])?1:0;
  tx(function()use($id,$name,$location,$active){
   if($id&&!one('SELECT id FROM farms WHERE id=? FOR UPDATE',[$id]))fail('Fundo no encontrado.');
   if(one('SELECT id FROM farms WHERE name=? AND id<>?',[$name,$id]))fail('Ya existe un fundo con ese nombre.');
   if($id)run('UPDATE farms SET name=?,location=?,active=? WHERE id=?',[$name,$location,$active,$id]);
   else run('INSERT INTO farms(name,location,active) VALUES(?,?,?)',[$name,$location,$active]);
  });return ['config_fundos',[],'Fundo guardado.'];
 case 'config_crop_save':
  $id=intv($_POST['id']??0,0);$crop=txt($_POST['crop']??'',100);$variety=txt($_POST['variety']??'',100,false);$cycle=txt($_POST['cycle']??'',40,false);$active=isset($_POST['active'])?1:0;
  $farmIds=array_values(array_unique(array_map(fn($v)=>intv($v),post_list('farm_ids'))));
  tx(function()use($id,$crop,$variety,$cycle,$active,$farmIds){
   if($id&&!one('SELECT id FROM crop_varieties WHERE id=? FOR UPDATE',[$id]))fail('Cultivo o variedad no encontrado.');
   if(one('SELECT id FROM crop_varieties WHERE crop=? AND variety=? AND cycle=? AND id<>?',[$crop,$variety,$cycle,$id]))fail('Ya existe ese cultivo, variedad y clasificación. Edite sus fundos asignados.');
   foreach($farmIds as $fid)if(!one('SELECT id FROM farms WHERE id=?',[$fid]))fail('Fundo no encontrado.');
   if($id)run('UPDATE crop_varieties SET crop=?,variety=?,cycle=?,active=? WHERE id=?',[$crop,$variety,$cycle,$active,$id]);
   else{run('INSERT INTO crop_varieties(crop,variety,cycle,active) VALUES(?,?,?,?)',[$crop,$variety,$cycle,$active]);$id=lastid();}
   run('DELETE FROM farm_crop_varieties WHERE variety_id=?',[$id]);
   foreach($farmIds as $fid)run('INSERT INTO farm_crop_varieties(farm_id,variety_id) VALUES(?,?)',[$fid,$id]);
  });return ['config_cultivos',[],'Cultivo o variedad guardado.'];
 case 'config_company_save':
  $name=txt($_POST['name']??'',160);$tax=txt($_POST['tax_id']??'',20,false);$address=txt($_POST['address']??'',250,false);$email=txt($_POST['email']??'',150,false);$phone=txt($_POST['phone']??'',40,false);
  if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))fail('Correo electrónico inválido.');
  run('INSERT INTO company_settings(id,name,tax_id,address,email,phone) VALUES(1,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),tax_id=VALUES(tax_id),address=VALUES(address),email=VALUES(email),phone=VALUES(phone)',[$name,$tax,$address,$email,$phone]);return ['config_empresa',[],'Datos de la empresa guardados.'];
 default:fail('Operación no válida.');
 }
}

function action_administracion(string $a): array {
 global $me;require_role(['admin']);if($a!=='user_save')fail('Operación no válida.');
 $id=intv($_POST['id']??0,0);$name=txt($_POST['name']??'',120);$login=txt($_POST['username']??'',60);$role=(string)($_POST['role']??'');$active=isset($_POST['active'])?1:0;$password=(string)($_POST['password']??'');
 if(!preg_match('/^[A-Za-z0-9_.-]{3,60}$/',$login)||!isset(roles()[$role]))fail('Usuario o rol inválido.');
 if((!$id||$password!=='')&&(strlen($password)<10||strlen($password)>72))fail('La contraseña debe tener entre 10 y 72 bytes.');
 if($id===(int)$me['id']&&(!$active||$role!=='admin'))fail('No puede desactivar ni cambiar el rol de su propia cuenta.');
 $custom=isset($_POST['custom_permissions'])&&$role!=='admin';$p=defaults($role);
 if($custom){$posted=$_POST['permissions']??[];if(!is_array($posted))fail('Permisos inválidos.');foreach(scopes() as $k=>$scope){$v=$posted[$k]??'0';if(!is_scalar($v)||!in_array((string)$v,$scope[2]===1?['0','1']:(in_array($k,['aprobaciones','despachos'],true)?['0','2']:['0','1','2']),true))fail('Permiso inválido: '.$scope[0]);$p[$k]=(int)$v;}
 if(($p['aprobaciones']||$p['despachos'])&&!$p['solicitudes'])fail('Para aprobar o despachar debe permitir la consulta de solicitudes.');}
 tx(function()use($id,$name,$login,$role,$active,$password,$custom,$p){
  if($id){if(!one('SELECT id FROM users WHERE id=? FOR UPDATE',[$id]))fail('Usuario no encontrado.');run('UPDATE users SET name=?,username=?,role=?,active=? WHERE id=?',[$name,$login,$role,$active,$id]);if($password!=='')run('UPDATE users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$id]);}
  else{run('INSERT INTO users(name,username,role,active,password_hash) VALUES(?,?,?,?,?)',[$name,$login,$role,$active,password_hash($password,PASSWORD_DEFAULT)]);$id=lastid();}
  run('DELETE FROM user_permissions WHERE user_id=?',[$id]);if($custom)foreach($p as $k=>$v)run('INSERT INTO user_permissions(user_id,module,level) VALUES(?,?,?)',[$id,$k,$v]);
 });return ['usuarios',[],'Usuario y permisos guardados.'];
}
