<?php
// Safe startup diagnostics. Never display connection details, SQL or credentials.
ini_set('display_errors','0');
ini_set('log_errors','1');
$agroStage='Inicio de PHP';
$agroBuffer=ob_get_level();
ob_start();
function agro_boot_error($stage, ?Throwable $error=null, $detail=''): void {
 global $agroBuffer;
 $code='ARRANQUE';
 if($error){
  $code=get_class($error);
  if($detail==='')$detail=basename($error->getFile()).':'.$error->getLine();
  for($x=$error;$x;$x=$x->getPrevious()){
   if($x instanceof PDOException){
    $code='SQLSTATE '.preg_replace('/[^A-Za-z0-9]/','',(string)$x->getCode());if(isset($x->errorInfo[1]))$code.=' / '.(int)$x->errorInfo[1];
    // Show the application call site, never the SQL statement or database credentials.
    foreach($x->getTrace() as $frame){$file=$frame['file']??'';if(!$file)continue;$relative=str_replace('\\','/',substr($file,strlen(__DIR__)+1));if(str_starts_with($file,__DIR__.DIRECTORY_SEPARATOR)&&$relative!=='private/core.php'&&$relative!=='index.php'){$detail=$relative.':'.(int)($frame['line']??0);break;}}
    break;
   }
  }
  error_log('AgroControl 3.1 ['.$stage.'] '.$error->getMessage().' ('.basename($error->getFile()).':'.$error->getLine().')');
 }
 while(ob_get_level()>$agroBuffer)ob_end_clean();
 if(!headers_sent()){http_response_code(503);header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');}
 $esc=static function($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
 echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>AgroControl | Revisi&oacute;n</title><style>body{font:16px system-ui,sans-serif;background:#f3f6f1;color:#183a29;margin:0;padding:36px 16px}main{max-width:600px;margin:8vh auto;background:white;border:1px solid #dce4da;padding:28px;border-radius:12px}h1{font-size:24px}p{line-height:1.55}code{overflow-wrap:anywhere}a{color:#245c3b}</style><main><h1>AgroControl requiere revisi&oacute;n</h1><p>No se pudo cargar esta secci&oacute;n. No reinstale el sistema ni elimine la base de datos.</p><p><strong>Etapa:</strong> '.$esc($stage).'<br><strong>C&oacute;digo:</strong> '.$esc($code).($detail!==''?'<br><strong>Referencia:</strong> '.$esc($detail):'').'</p><p>Comparta una captura de este mensaje con soporte. No contiene contrase&ntilde;as.</p><a href="index.php">Volver a intentar</a></main></html>';
 exit;
}
function agro_require_file(string $path): void {
 global $agroStage;
 $agroStage='Carga de '.$path;
 if(!is_file(__DIR__.'/'.$path)||!is_readable(__DIR__.'/'.$path))agro_boot_error($agroStage,null,'Archivo ausente o no legible');
}
register_shutdown_function(static function(){
 $last=error_get_last();
 if($last&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true)){
  global $agroStage;
  agro_boot_error($agroStage,null,basename($last['file']).':'.$last['line'].' / PHP '.$last['type']);
 }
});
try {
// Single public front controller; all module routes and mutations are whitelisted.
define('AGROCONTROL_VIEW',true);
agro_require_file('private/core.php');require __DIR__.'/private/core.php';
if(!is_file(__DIR__.'/private/config.php')){agro_boot_error('Configuración',null,'Falta private/config.php. Restaure su archivo de configuración existente.');}
agro_require_file('private/permissions.php');require __DIR__.'/private/permissions.php';
agro_require_file('private/helpers.php');require __DIR__.'/private/helpers.php';
agro_require_file('private/farms.php');require __DIR__.'/private/farms.php';
agro_require_file('private/crops.php');require __DIR__.'/private/crops.php';
agro_require_file('private/receipt_destinations.php');require __DIR__.'/private/receipt_destinations.php';
agro_require_file('private/navigation.php');require __DIR__.'/private/navigation.php';
agro_require_file('private/operations.php');require __DIR__.'/private/operations.php';
agro_require_file('private/planning_stock.php');require __DIR__.'/private/planning_stock.php';
agro_require_file('private/workflow.php');require __DIR__.'/private/workflow.php';
agro_require_file('private/notices.php');require __DIR__.'/private/notices.php';
agro_require_file('private/nursery.php');require __DIR__.'/private/nursery.php';
agro_require_file('private/warehouse_xlsx.php');require __DIR__.'/private/warehouse_xlsx.php';
agro_require_file('private/warehouse.php');require __DIR__.'/private/warehouse.php';
agro_require_file('modules/almacen/warehouse_actions.php');require __DIR__.'/modules/almacen/warehouse_actions.php';
foreach(['catalogo','almacen','planificacion','cuenta','configuracion','operaciones','vivero'] as $module){$file='modules/'.$module.'/actions.php';agro_require_file($file);require __DIR__.'/'.$file;}
$me=null;$login_error='';$access=[];
$agroStage='Sesión y conexión MySQL';$me=current_user();
if(!$me){
 if($_SERVER['REQUEST_METHOD']==='POST'){
  try{checkcsrf();if(($_SESSION['login_until']??0)>time())fail('Demasiados intentos. Espere un minuto.');$u=one('SELECT * FROM users WHERE username=? AND active=1',[trim((string)($_POST['username']??''))]);if(!$u||!password_verify((string)($_POST['password']??''),$u['password_hash'])){$_SESSION['login_tries']=($_SESSION['login_tries']??0)+1;if($_SESSION['login_tries']>=5){$_SESSION['login_until']=time()+60;$_SESSION['login_tries']=0;}fail('Usuario o contraseña incorrectos.');}session_regenerate_id(true);$_SESSION=['uid'=>$u['id']];go();}catch(Throwable $x){$login_error=$x instanceof PDOException?'No se pudo iniciar sesión.':$x->getMessage();}
 }
 agro_require_file('private/layout/login.php');require __DIR__.'/private/layout/login.php';exit;
}
$agroStage='Migración de permisos';migrate();$agroStage='Migración de fundos';migrate_farms();$agroStage='Migración de cultivos';migrate_crops();$agroStage='Migración de destinos de ingresos';migrate_receipt_destinations();$agroStage='Migración operativa 3.0.3';migrate_workflow();$agroStage='Migración de vivero 3.1';migrate_nursery();$agroStage='Migración de almacén 3.2';migrate_warehouse();$agroStage='Permisos del usuario';$access=effective_permissions($me);
$routes=['importar_almacen'=>'almacen/importar','auditorias_almacen'=>'almacen/auditorias','auditoria_almacen'=>'almacen/auditoria_detalle','reporte_valorizacion'=>'reportes/valorizacion','vivero'=>'vivero/inicio','vivero_lotes'=>'vivero/lotes','vivero_lote'=>'vivero/lote','vivero_reqs'=>'vivero/requerimientos','vivero_req'=>'vivero/requerimiento','config_viveros'=>'vivero/configuracion','config_auditoria'=>'operaciones/auditoria','config_sectores'=>'operaciones/sectores','config_avisos'=>'operaciones/avisos','aprobaciones'=>'operaciones/aprobaciones','despachos'=>'operaciones/despachos','devoluciones'=>'operaciones/devoluciones','conteo'=>'operaciones/conteo','calendario'=>'operaciones/calendario','ordenes'=>'operaciones/ordenes','orden'=>'operaciones/orden','costos'=>'operaciones/costos','ejecuciones'=>'operaciones/ejecuciones','inicio'=>'portal/inicio','almacen'=>'almacen/inicio','planificacion'=>'planificacion/inicio','abastecimiento'=>'compras/inicio','contabilidad'=>'contabilidad/inicio','reportes'=>'reportes/inicio','configuracion'=>'configuracion/inicio','reporte_stock'=>'reportes/stock','reporte_movimientos'=>'reportes/movimientos','reporte_solicitudes'=>'reportes/solicitudes','reporte_compras'=>'reportes/compras','config_categorias'=>'configuracion/categorias','config_principios'=>'configuracion/principios','config_presentaciones'=>'configuracion/presentaciones','config_fundos'=>'configuracion/fundos','config_cultivos'=>'configuracion/cultivos','config_empresa'=>'configuracion/empresa','catalogo'=>'catalogo/catalogo','producto'=>'catalogo/producto','stock'=>'almacen/stock','entradas'=>'almacen/entradas','entrada'=>'almacen/entrada','movimientos'=>'almacen/movimientos','solicitudes'=>'planificacion/solicitudes','solicitud'=>'planificacion/solicitud','compras'=>'compras/compras','usuarios'=>'configuracion/usuarios','cuenta'=>'cuenta/cuenta'];
$page=(string)($_GET['p']??'inicio');if(!isset($routes[$page]))$page='inicio';$id=max(0,(int)($_GET['id']??0));
if($page==='solicitud'&&$id&&nursery_ref($id))$page='vivero_req';
$action=(string)($_POST['action']??'');
if($page==='importar_almacen'&&isset($_GET['plantilla'])&&aw_import_allowed()){
 $templates=['inicial'=>'AGROCONTROL_Inventario_inicial.xlsx','vencido'=>'AGROCONTROL_Productos_vencidos.xlsx'];$file=$templates[$_GET['plantilla']]??null;if(!$file||!is_file(__DIR__.'/private/warehouse_templates/'.$file)){http_response_code(404);exit;}header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="'.$file.'"');header('Content-Length: '.filesize(__DIR__.'/private/warehouse_templates/'.$file));readfile(__DIR__.'/private/warehouse_templates/'.$file);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&$action==='category_add'){
 header('Content-Type: application/json; charset=utf-8');try{checkcsrf();echo json_encode(['ok'=>true]+add_product_category($_POST['name']??''),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
 catch(PDOException $x){error_log($x->getMessage());http_response_code(500);echo json_encode(['ok'=>false,'message'=>'No se pudo guardar la categoría.'],JSON_UNESCAPED_UNICODE);}catch(Throwable $x){http_response_code(422);echo json_encode(['ok'=>false,'message'=>$x->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{checkcsrf();if($action==='logout'){$_SESSION=[];session_destroy();header('Location: index.php');exit;}
 $handler=match($action){'aw_preview','aw_commit','aw_discard','aw_release','aw_audit_start','aw_audit_count','aw_audit_count_bulk','aw_audit_sync','aw_audit_close'=>'action_warehouse','ingredient_save','product_save','presentation_add'=>'action_catalogo','receipt_save','receipt_destination_assign','manual_exit'=>'action_almacen','request_save','line_save','line_remove','request_submit','request_approve','request_dispatch','request_reopen','request_cancel'=>'action_planificacion','user_save'=>'action_administracion','config_category_save','config_ingredient_save','config_presentation_save','config_company_save','config_farm_save','config_crop_save'=>'action_configuracion','sector_save','template_save','request_execute','return_confirm','order_save','order_quote','order_stage','lot_count','lot_cost_save','notice_settings','notice_process','notice_retry'=>'action_workflow','nursery_save','nursery_area_save','nursery_batch_save','nursery_event','nursery_request_save','nursery_submit'=>'action_nursery','password_change'=>'action_cuenta',default=>null};if(!$handler)fail('Operación no válida.');
 $result=$handler($action);if($result[0]==='solicitud'&&!empty($result[1]['id'])&&nursery_ref((int)$result[1]['id']))$result[0]='vivero_req';if(!in_array($action,['notice_settings','notice_process','notice_retry','aw_preview','aw_discard','aw_audit_start','aw_audit_count','aw_audit_count_bulk','aw_audit_sync','aw_audit_close'],true)){try{wf_notice_scan($action,(int)(in_array($result[0],['solicitud','vivero_req'],true)?($result[1]['id']??0):0));wf_notice_send(1);}catch(Throwable $noticeError){error_log('AgroControl aviso: '.$noticeError->getMessage());}}flash($result[2]);go($result[0],$result[1]);}
 catch(PDOException $x){error_log($x->getMessage());flash($x->getCode()==='23000'?'El registro está duplicado o tiene datos vinculados.':'No se pudo guardar. Revise la base de datos.','error');}
 catch(Throwable $x){flash($x->getMessage(),'error');}
}
if($_SERVER['REQUEST_METHOD']==='GET'&&($_GET['export']??'')==='csv'&&in_array($page,['auditoria_almacen','reporte_valorizacion'],true)&&page_allowed($page,$id)){try{aw_export($page,$id);}catch(RuntimeException $x){flash($x->getMessage(),'error');go($page,$id?['id'=>$id]:[]);}}
$agroStage='Navegación';if(!page_allowed($page,$id)){http_response_code(403);$forbidden=true;}else $forbidden=false;
$roles=roles();$engineering=can_write('solicitudes');$manage=can_write(match($page){'catalogo','producto'=>'catalogo','entradas','entrada'=>'entradas','movimientos'=>'movimientos',default=>'entradas'});
$parent=route_parent($page);$currentModule=$forbidden?null:module_for_page($page);$moduleInfo=$currentModule?module_registry()[$currentModule]:null;
$nav=$currentModule?visible_module_items($currentModule):[];
$pageTitle=$forbidden?'Acceso restringido':($page==='inicio'?'Panel principal':($page==='cuenta'?'Mi cuenta':($moduleInfo['items'][$parent][0]??$moduleInfo['title']??'AgroControl')));
agro_require_file('private/layout/header.php');require __DIR__.'/private/layout/header.php';
try{if($forbidden){heading('Acceso restringido','Tu usuario no tiene permiso para acceder a este módulo.',linkbtn('inicio','Volver al panel'));}else {$file='modules/'.$routes[$page].'.php';agro_require_file($file);require __DIR__.'/'.$file;}}
catch(PDOException $x){agro_boot_error($agroStage,$x);}catch(Error $x){agro_boot_error($agroStage,$x);}catch(Throwable $x){echo '<div class="alert error">'.e($x->getMessage()).'</div>';}
agro_require_file('private/layout/footer.php');require __DIR__.'/private/layout/footer.php';

} catch(Throwable $x) {agro_boot_error($agroStage,$x);}
