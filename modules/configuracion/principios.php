<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
require_role(['admin']);heading('Principios activos','Catálogo de nombres técnicos.');$ings=read_ingredients();
?><section class="panel"><form method="post" class="inline-form"><?php hidden('config_ingredient_save');field('name','Nuevo principio activo','','text',true,'maxlength="150" placeholder="Nombre técnico"')?><button class="button">Agregar</button></form><?php table_begin(['Principio activo','Productos vinculados']);foreach($ings as $i):$count=one('SELECT COUNT(*) n FROM product_ingredients WHERE ingredient_id=?',[$i['id']]);?><tr><td><?=e($i['name'])?></td><td><?=e($count['n'])?></td></tr><?php endforeach;if(!$ings)emptyrow(2);table_end()?></section>
