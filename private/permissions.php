<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
function roles(): array {return ['admin'=>'Administrador','almacen'=>'Almacenero','ingeniero'=>'Ingeniero agrónomo','compras'=>'Compras','contabilidad'=>'Contabilidad','supervisor'=>'Supervisor','consulta'=>'Consulta / personalizado','vivero'=>'Encargado de vivero'];}
function scopes(): array {return [
 'importacion'=>['Importación de saldos','Cargar saldos iniciales desde Excel (requiere catálogo e ingresos)',2],
 'valorizacion'=>['Valorización del almacén','Consultar costos y pérdidas por lote',1],
 'auditorias'=>['Auditorías de almacén','Consultar y registrar conteos programados; cierre por administrador o supervisor',2],
 'catalogo'=>['Catálogo de insumos','Productos, categorías, principios activos y presentaciones',2],
 'stock'=>['Inventario','Consulta de saldos y vencimientos',1],
 'entradas'=>['Ingresos y facturas','Consulta y registro de ingresos',2],
 'movimientos'=>['Movimientos','Historial y registro de salidas independientes',2],
 'solicitudes'=>['Solicitudes agrícolas','Consulta y creación / edición de solicitudes propias',2],
 'compras'=>['Compras','Consulta de faltantes y gestión de órdenes',2],
 'aprobaciones'=>['Aprobar solicitudes','Autorizar con o sin stock, liberar y cancelar solicitudes',2],
 'despachos'=>['Despachar solicitudes','Confirmar la entrega física de los insumos',2],
 'vivero'=>['Vivero','Gestión de lotes de plantas, actividades y requerimientos de materiales',2],
 'contabilidad'=>['Contabilidad','Acceso al espacio reservado para contabilidad (en preparación)',1],
];}
function defaults(string $role): array {
 $p=array_fill_keys(array_keys(scopes()),0);
 $r=match($role){
 'admin'=>array_map(fn($v)=>$v[2],scopes()),
 'almacen'=>['valorizacion'=>1,'auditorias'=>2,'catalogo'=>2,'stock'=>1,'entradas'=>2,'movimientos'=>2,'solicitudes'=>1,'compras'=>1,'aprobaciones'=>2,'despachos'=>2],
 'ingeniero'=>['catalogo'=>1,'stock'=>1,'solicitudes'=>2,'compras'=>1],
 'compras'=>['catalogo'=>1,'stock'=>1,'entradas'=>1,'solicitudes'=>1,'compras'=>2],
 'contabilidad'=>['contabilidad'=>1,'valorizacion'=>1],
 'vivero'=>['vivero'=>2],
 'supervisor'=>['valorizacion'=>1,'auditorias'=>2,'catalogo'=>1,'stock'=>1,'entradas'=>1,'movimientos'=>1,'solicitudes'=>1,'compras'=>1,'aprobaciones'=>2],
 default=>[],};return array_replace($p,$r);
}
function migrate(): void {
 $d=db();$d->exec('CREATE TABLE IF NOT EXISTS agro_migrations (version VARCHAR(32) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
 if(!one("SELECT version FROM agro_migrations WHERE version='2.0-permissions'")){
  $d->exec('CREATE TABLE IF NOT EXISTS user_permissions (user_id INT UNSIGNED NOT NULL, module VARCHAR(32) NOT NULL, level TINYINT UNSIGNED NOT NULL, PRIMARY KEY(user_id,module), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  $col=one("SHOW COLUMNS FROM users LIKE 'role'");
  if(!$col||!str_contains($col['Type']??'',"'supervisor'"))$d->exec("ALTER TABLE users MODIFY role ENUM('admin','almacen','ingeniero','compras','supervisor','consulta','contabilidad') NOT NULL");
  run("INSERT IGNORE INTO agro_migrations(version) VALUES('2.0-permissions')");
 }
 if(!one("SELECT version FROM agro_migrations WHERE version='2.2-modules'")){
  $col=one("SHOW COLUMNS FROM users LIKE 'role'");
  if(!$col||!str_contains($col['Type']??'',"'contabilidad'"))$d->exec("ALTER TABLE users MODIFY role ENUM('admin','almacen','ingeniero','compras','supervisor','consulta','contabilidad') NOT NULL");
  $d->exec("CREATE TABLE IF NOT EXISTS company_settings (id TINYINT UNSIGNED PRIMARY KEY, name VARCHAR(160) NOT NULL, tax_id VARCHAR(20) NOT NULL DEFAULT '', address VARCHAR(250) NOT NULL DEFAULT '', email VARCHAR(150) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  run("INSERT IGNORE INTO agro_migrations(version) VALUES('2.2-modules')");
 }
}
function stored_permissions(int $id): array { $result=[];foreach(all('SELECT module,level FROM user_permissions WHERE user_id=?',[$id]) as $r){if(isset(scopes()[$r['module']]))$result[$r['module']]=(int)$r['level'];}return $result; }
function effective_permissions(array $u): array {if($u['role']==='admin')return defaults('admin');return array_replace(defaults($u['role']),stored_permissions((int)$u['id']));}
function level(string $key): int {global $access;return (int)($access[$key]??0);}
function can_view(string $key): bool {return level($key)>0;}
function can_write(string $key): bool {return level($key)>=2&&(!in_array($key,['aprobaciones','despachos'],true)||can_view('solicitudes'));}
function require_write(string $key): void {if(!can_write($key))fail('No tiene permiso para realizar esta operación.');}
function page_allowed(string $page,int $id=0): bool {
 return match($page){
  'inicio','cuenta'=>true,
  'vivero','vivero_lotes','vivero_reqs'=>can_view('vivero'),
  'vivero_lote'=>can_view('vivero')&&($id>0||can_write('vivero')),
  'vivero_req'=>$id>0?nursery_read_request($id):can_write('vivero'),
  'config_viveros','config_auditoria','config_sectores','config_avisos','configuracion','usuarios','config_categorias','config_principios','config_presentaciones','config_fundos','config_cultivos','config_empresa'=>allow(['admin']),
  'importar_almacen'=>aw_import_allowed(),
  'auditorias_almacen','auditoria_almacen'=>can_view('auditorias'),
  'reporte_valorizacion'=>can_view('valorizacion'),
  'almacen'=>can_view('auditorias')||aw_import_allowed()||can_view('catalogo')||can_view('stock')||can_view('entradas')||can_view('movimientos')||can_write('despachos'),
  'planificacion'=>can_view('solicitudes'),
  'abastecimiento'=>can_view('compras')||can_write('entradas'),
  'reportes'=>can_view('valorizacion')||can_view('stock')||can_view('movimientos')||can_view('solicitudes')||can_view('compras'),
  'aprobaciones'=>can_write('aprobaciones'),
  'despachos'=>can_write('despachos'),
  'devoluciones','conteo'=>can_view('movimientos'),
  'ejecuciones','calendario'=>can_view('solicitudes'),
  'ordenes'=>can_view('compras')||can_write('entradas'),
  'orden'=>(can_view('compras')||can_write('entradas'))&&($id>0||can_write('compras')),
  'costos'=>allow(['admin']),
  'reporte_stock'=>can_view('stock'),
  'reporte_movimientos'=>can_view('movimientos'),
  'reporte_solicitudes'=>can_view('solicitudes'),
  'reporte_compras'=>can_view('compras'),
  'producto'=>can_view('catalogo')&&($id>0||can_write('catalogo')),
  'entrada'=>can_view('entradas')&&($id>0||can_write('entradas')),
  'solicitud'=>($id>0&&nursery_ref($id))?nursery_read_request($id):(can_view('solicitudes')&&($id>0||can_write('solicitudes'))),
  'catalogo','stock','entradas','movimientos','solicitudes','compras','contabilidad'=>can_view($page),
  default=>false};
}
