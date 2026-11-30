<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
// Module registry: route keys remain compatible with previous bookmarked URLs.
function module_registry(): array {return [
 'almacen'=>['title'=>'Almacén','description'=>'Productos, existencias, ingresos y salidas.','icon'=>'stock','items'=>[
  'catalogo'=>['Productos','Catálogo comercial, principios activos y presentaciones.','catalogo'],
  'stock'=>['Inventario','Saldos, reservas, lotes y vencimientos.','stock'],
  'entradas'=>['Ingresos y facturas','Recepciones, proveedores y comprobantes.','entradas'],
  'despachos'=>['Despachos','Solicitudes autorizadas y entrega física.','entradas'],
  'devoluciones'=>['Devoluciones','Recepción de sobrantes por lote.','movimientos'],
  'importar_almacen'=>['Importar inventario Excel','Carga validada de saldos iniciales y vencidos.','entradas'],
  'auditorias_almacen'=>['Auditorías programadas','Quincenal, mensual y extraordinaria; conteos y cierres.','reportes'],
  'conteo'=>['Inventario físico','Conteo de envases cerrados y abiertos.','stock'],
  'movimientos'=>['Movimientos','Entradas, salidas, devoluciones e historial.','movimientos'],
 ]],
 'planificacion'=>['title'=>'Planificación agrícola','description'=>'Solicitudes, aplicaciones y programación de personal.','icon'=>'solicitudes','items'=>[
  'aprobaciones'=>['Por aprobar','Solicitudes pendientes de autorización.','solicitudes'],
  'calendario'=>['Calendario','Aplicaciones programadas por fecha.','solicitudes'],
  'ejecuciones'=>['Ejecución','Tratamientos entregados y confirmaciones.','solicitudes'],
  'solicitudes'=>['Solicitudes agrícolas','Programación por fundo, cultivo, fecha, hectáreas y personal.','solicitudes'],
 ]],
 'abastecimiento'=>['title'=>'Compras','description'=>'Insumos faltantes y requerimientos de abastecimiento.','icon'=>'compras','items'=>[
  'ordenes'=>['Órdenes de compra','Seguimiento de compras y recepciones.','compras'],
  'compras'=>['Requerimientos de compra','Consolidado de faltantes, exportación y envío.','compras'],
 ]],
 'vivero'=>['title'=>'Vivero','description'=>'Producción de plantas, injertos y requerimientos.','icon'=>'vivero','items'=>[
 'vivero_lotes'=>['Producción y stock','Lotes, etapas, prendimiento y entregas.','vivero'],
 'vivero_reqs'=>['Requerimientos','Materiales, herramientas e insumos para el vivero.','compras'],
 ]],
 'contabilidad'=>['title'=>'Contabilidad','description'=>'Espacio para la futura gestión contable.','icon'=>'contabilidad','items'=>[]],
 'reportes'=>['title'=>'Reportes','description'=>'Consulta y exportación de información operativa.','icon'=>'reportes','items'=>[
  'reporte_valorizacion'=>['Valorización del almacén','Existencias, costos, vencidos y evolución de cierres.','reportes'],
  'costos'=>['Costos de producción','Consumo valorizado por fundo y variedad, sin asientos contables.','reportes'],
  'reporte_stock'=>['Existencias y vencimientos','Consulta de stock por producto y lote.','stock'],
  'reporte_movimientos'=>['Historial de almacén','Consulta de movimientos, referencias y fundos.','movimientos'],
  'reporte_solicitudes'=>['Aplicaciones programadas','Solicitudes por fecha y estado.','solicitudes'],
  'reporte_compras'=>['Faltantes consolidados','Proyección de requerimientos por período.','compras'],
 ]],
 'configuracion'=>['title'=>'Configuración','description'=>'Usuarios, permisos y catálogos del sistema.','icon'=>'configuracion','items'=>[
  'usuarios'=>['Usuarios y permisos','Cuentas de acceso, perfiles y permisos individuales.','usuarios'],
  'config_categorias'=>['Categorías','Registro de categorías de insumos.','catalogo'],
  'config_principios'=>['Principios activos','Registro de nombres técnicos y productos vinculados.','flask'],
  'config_presentaciones'=>['Presentaciones','Consulta de envases, capacidades y unidades base.','catalogo'],
  'config_fundos'=>['Fundos','Registro de fundos y lugares de aplicación.','fundo'],
  'config_cultivos'=>['Cultivos y variedades','Frutos, variedades y ciclos asignados a cada fundo.','fundo'],
  'config_viveros'=>['Viveros y áreas','Ubicaciones, áreas de trabajo y superficies.','vivero'],
  'config_sectores'=>['Sectores y hectáreas','Superficies por fundo y variedad.','fundo'],
  'config_auditoria'=>['Auditoría','Historial de cambios y conciliaciones.','reportes'],
  'config_avisos'=>['Notificaciones','WhatsApp y registro de envíos.','configuracion'],
  'config_empresa'=>['Datos de la empresa','Identificación y datos generales.','empresa'],
 ]],
 ];}
function route_parent(string $page):string {return ['auditoria_almacen'=>'auditorias_almacen','vivero_req'=>'vivero_reqs','vivero_lote'=>'vivero_lotes','orden'=>'ordenes','producto'=>'catalogo','entrada'=>'entradas','solicitud'=>'solicitudes'][$page]??$page;}
function module_for_page(string $page):?string { $parent=route_parent($page);foreach(module_registry() as $key=>$m)if($key===$parent||isset($m['items'][$parent]))return $key;return null; }
function visible_module_items(string $key):array {return array_filter(module_registry()[$key]['items']??[],fn($p)=>page_allowed($p),ARRAY_FILTER_USE_KEY);}
function module_cards(array $cards,bool $portal=false):void { ?>
 <div class="hub-grid <?=$portal?'hub-grid-main':''?>">
 <?php foreach($cards as $key=>$card):
  if(!page_allowed($key))continue;
  [$title,$description,$icon]=$card;
  $future=$key==='contabilidad'; ?>
  <a class="hub-card" href="<?=e(url($key))?>">
   <div class="hub-card-top"><span class="hub-icon"><?=navicon($icon)?></span><?php if($future):?><span class="hub-future">Próximamente</span><?php endif;?></div>
   <div><h2><?=e($title)?></h2><p><?=e($description)?></p></div>
   <span class="hub-card-link"><?=$future?'Ver módulo':($portal?'Ingresar':'Abrir')?> <span aria-hidden="true">&rsaquo;</span></span>
  </a>
 <?php endforeach;?>
 </div>
 <?php }
function module_home(string $key):void { $m=module_registry()[$key];heading($m['title'],$m['description']);module_cards(visible_module_items($key)); }
