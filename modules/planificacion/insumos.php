<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
$lid=max(0,(int)($_GET['linea']??0));
$line=$lid?get_line($lid,$id):['id'=>0,'ingredient_id'=>0,'product_id'=>0,'unit'=>'kg','quantity'=>'','dose'=>null,'notes'=>''];
$candidate=max(0,(int)($_GET['candidato']??0));
if($candidate&&$lid&&$line['ingredient_id']){positive_product($candidate,$line['unit'],(int)$line['ingredient_id']);$line['product_id']=$candidate;}
$ings=read_ingredients();$catalog=planning_catalog($r,$ls,$context,$lid);
?>
<div class="subform treatment-builder no-print" id="insumos">
 <div class="section-head"><div><h3><?=$lid?'Editar insumo':'Agregar insumo al tratamiento'?></h3><p>Stock de almacén para el <?=e(datefmt($r['planned_on']))?>. Incluye productos sin existencias.</p></div><small>Consulta: <?=e(date('d/m/Y H:i'))?></small></div>
 <form method="post" data-line-form><?php hidden('line_save',['id'=>$id,'line_id'=>$lid])?>
  <div class="form-grid cols3 treatment-filters">
   <label>Principio activo (opcional)<select name="ingredient_id" data-ingredient><?=opt(0,'Todos los principios activos',$line['ingredient_id'])?><?php foreach($ings as $i)echo opt($i['id'],$i['name'],$line['ingredient_id']);?></select></label>
   <label>Buscar producto<input type="search" data-stock-search placeholder="Nombre, marca o principio activo" autocomplete="off"></label>
   <label>Disponibilidad<select data-stock-filter><option value="all">Todos los productos</option><option value="available">Con stock asignable</option><option value="zero">Sin stock asignable</option></select></label>
  </div>
  <div class="table-block treatment-catalog"><div class="table-scroll"><table><thead><tr><th>Producto / composición</th><th>Stock libre</th><th>Asignable a este insumo</th><th></th></tr></thead><tbody>
  <?php foreach($catalog as $p):?><tr data-stock-row data-pid="<?=e($p['id'])?>" data-ingredients="<?=e($p['ingredients'])?>" data-available="<?=e(fmt($p['line_available']))?>"><td><strong><?=e(item_name($p))?></strong><small><?=e(trim(($p['composition']??'').' '.($p['formulation']??'')))?></small></td><td><?=e(fmt($p['free']).' '.$p['unit'])?></td><td class="<?=$p['line_available']>0?'positive':'danger'?>"><?=e(fmt($p['line_available']).' '.$p['unit'])?></td><td><button type="button" class="button small secondary" data-pick-product="<?=e($p['id'])?>">Seleccionar</button></td></tr><?php endforeach;?>
  <tr data-stock-empty <?=count($catalog)?'hidden':''?>><td colspan="4" class="empty">No hay productos que coincidan.</td></tr></tbody></table></div>
  <div class="treatment-pager"><small data-stock-count><?=count($catalog)?> productos</small><div class="actions"><button class="button small secondary" type="button" data-stock-prev>Anterior</button><small data-stock-page>1 / 1</small><button class="button small secondary" type="button" data-stock-next>Siguiente</button></div></div></div>
  <p class="muted treatment-note">Stock libre: lotes vigentes para la fecha, menos reservas aprobadas. Asignable: descuenta además los faltantes de solicitudes aprobadas y las pendientes con prioridad por fecha y los insumos anteriores de este tratamiento. La proyección no reserva stock.</p>
  <div class="form-grid cols3">
   <label class="wide">Producto comercial seleccionado<select name="product_id" data-product><?=opt(0,'Sin marca seleccionada / por definir',$line['product_id'])?><?php foreach($catalog as $p):?><option value="<?=e($p['id'])?>" data-unit="<?=e($p['unit'])?>" data-ingredients="<?=e($p['ingredients'])?>" data-free="<?=e(fmt($p['free']))?>" data-available="<?=e(fmt($p['line_available']))?>" data-assignable="<?=e(fmt($p['assignable']))?>" data-other-required="<?=e(fmt($p['other_required']))?>" <?=(string)$p['id']===(string)$line['product_id']?'selected':''?>><?=e(item_name($p).' | Asignable: '.fmt($p['line_available']).' '.$p['unit'])?></option><?php endforeach;?></select></label>
   <label>Unidad base<select name="unit" data-unit><?=unit_opts($line['unit'])?></select></label>
   <label>Forma de requerimiento<select name="mode" data-mode><?=opt('total','Cantidad total',$line['dose']!==null?'dosis':'total')?><?=opt('dosis','Dosis por hectárea',$line['dose']!==null?'dosis':'total')?></select></label>
   <?php field('amount','Cantidad / dosis',$line['dose']!==null?fmt($line['dose']):($line['quantity']!==''?fmt($line['quantity']):''),'number',true,'step="0.000001" min="0.000001" data-amount');?>
   <div class="wide treatment-live" aria-live="polite"><div><span>Requerido (<?=e(fmt($r['hectares']))?> ha)</span><output data-line-total data-hectares="<?=e($r['hectares'])?>">—</output></div><div><span>Disponible para el insumo</span><output data-line-available>—</output></div><div><span>Faltante para comprar</span><output data-line-missing>—</output></div></div>
   <p class="wide muted" data-line-summary hidden></p>
   <label class="wide">Especificación técnica / observaciones<textarea name="notes" maxlength="300" rows="2" placeholder="Concentración, formulación, restricciones o producto por definir"><?=e($line['notes'])?></textarea></label>
   <label class="check wide" data-confirm-product><input type="checkbox" name="confirm_product"> Confirmo como responsable técnico que revisé el producto seleccionado, concentración, formulación, etiqueta, registro, uso autorizado y cantidad/dosis; no constituye una equivalencia automática.</label>
  </div>
  <div class="form-actions"><button class="button"><?=$lid?'Guardar insumo':'+ Agregar al tratamiento'?></button><?=$lid?linkbtn('solicitud','Cancelar edición',['id'=>$id],'button secondary'):''?></div>
 </form>
</div>
