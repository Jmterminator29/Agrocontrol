<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
// All mutations use POST, CSRF protection and role checks. Stock writes serialize on inventory_mutex.
function post_list(string $key): array { $v=$_POST[$key]??[];if(!is_array($v)||count($v)>100)fail('Revise la cantidad de filas.');return $v; }
function get_line(int $id,int $rid): array {$l=one('SELECT * FROM request_lines WHERE id=? AND request_id=?',[$id,$rid]);if(!$l)fail('Insumo no encontrado.');return $l;}
function positive_product(int $pid,string $u,?int $iid): array {$p=prod($pid);if($p['unit']!==$u)fail('La unidad seleccionada no coincide con la del producto.');if($iid&&!one('SELECT product_id FROM product_ingredients WHERE product_id=? AND ingredient_id=?',[$pid,$iid]))fail('El producto no contiene el principio activo seleccionado.');return $p;}
// Category catalog: initialize on first use, keeping all previously registered products.
function ensure_product_categories(): void {
 static $ready=false;if($ready)return;
 db()->exec("CREATE TABLE IF NOT EXISTS product_categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(70) NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 run("INSERT IGNORE INTO product_categories(name) VALUES ('Fungicida'),('Insecticida'),('Acaricida'),('Herbicida'),('Fertilizante'),('Bioestimulante'),('Coadyuvante'),('Otros insumos')");
 run("INSERT IGNORE INTO product_categories(name) SELECT DISTINCT TRIM(category) FROM products WHERE TRIM(category)<>''");
 $ready=true;
}
function read_product_categories(): array {ensure_product_categories();return all('SELECT name FROM product_categories ORDER BY name');}
function registered_category($value): string {
 $name=txt($value,70);ensure_product_categories();$row=one('SELECT name FROM product_categories WHERE name=?',[$name]);
 if(!$row)fail('Seleccione una categoría registrada en la lista.');return $row['name'];
}
function add_product_category($value): array {
 require_write('catalogo');$name=txt($value,70);$name=preg_replace('/\s+/u',' ',$name);if(!$name)fail('Ingrese el nombre de la categoría.');
 ensure_product_categories();$created=run('INSERT IGNORE INTO product_categories(name) VALUES(?)',[$name])>0;
 $row=one('SELECT name FROM product_categories WHERE name=?',[$name]);if(!$row)fail('No se pudo registrar la categoría.');
 return ['name'=>$row['name'],'created'=>$created];
}
