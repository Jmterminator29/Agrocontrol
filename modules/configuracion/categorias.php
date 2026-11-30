<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
require_role(['admin']);heading('Categorías','Administra el catálogo de categorías de insumos.');$cats=read_product_categories();
?><section class="panel"><form method="post" class="inline-form"><?php hidden('config_category_save');field('name','Nueva categoría','','text',true,'maxlength="70" placeholder="Ej. Nematicida"')?><button class="button">Agregar</button></form><?php table_begin(['Categoría','Productos vinculados']);foreach($cats as $c):$count=one('SELECT COUNT(*) n FROM products WHERE category=?',[$c['name']]);?><tr><td><?=e($c['name'])?></td><td><?=e($count['n'])?></td></tr><?php endforeach;if(!$cats)emptyrow(2);table_end()?></section>
