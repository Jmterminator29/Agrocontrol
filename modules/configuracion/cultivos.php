<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
require_role(['admin']);
$edit=$id?one('SELECT * FROM crop_varieties WHERE id=?',[$id]):null;if($id&&!$edit)fail('Cultivo o variedad no encontrado.');
$v=$edit??['crop'=>'','variety'=>'','cycle'=>'','active'=>1];
$farms=farm_rows(false);$assignments=[];foreach(all('SELECT farm_id,variety_id FROM farm_crop_varieties') as $a)$assignments[(int)$a['variety_id']][]=(int)$a['farm_id'];
$selected=$edit?($assignments[$id]??[]):[];
$activeFarms=array_values(array_filter($farms,fn($f)=>(bool)$f['active']));if(!$edit&&count($activeFarms)===1)$selected=[(int)$activeFarms[0]['id']];
$crops=crop_rows(false);$names=array_unique(array_column($crops,'crop'));
heading('Cultivos y variedades','Catálogo de frutos, variedades y ciclos de campaña por fundo.', $edit?linkbtn('config_cultivos','Nuevo registro',[],'button secondary'):'');
?><section class="panel"><h2><?=$edit?'Editar cultivo / variedad':'Registrar cultivo / variedad'?></h2><form method="post"><?php hidden('config_crop_save',['id'=>$id])?><div class="form-grid cols3">
<?php field('crop','Cultivo / fruto',$v['crop'],'text',true,'maxlength="100" list="crop-names" placeholder="Ej. Mandarina"');?><datalist id="crop-names"><?php foreach($names as $name):?><option value="<?=e($name)?>"></option><?php endforeach;?></datalist>
<?php field('variety','Variedad (opcional)',$v['variety'],'text',false,'maxlength="100" placeholder="Ej. Primosole"');field('cycle','Ciclo / clasificación (opcional)',$v['cycle'],'text',false,'maxlength="40" list="crop-cycles" placeholder="Ej. Temprana, tardía"');?><datalist id="crop-cycles"><option value="Temprana"></option><option value="Media"></option><option value="Tardía"></option></datalist>
<label class="check"><input type="checkbox" name="active" value="1" <?=$v['active']?'checked':''?>> Registro activo</label></div>
<h3>Fundos donde se cultiva</h3><p class="muted">Seleccione uno o varios fundos. Una variedad sin fundo asignado no estará disponible en las solicitudes.</p>
<?php if(!$farms):?><p><?=linkbtn('config_fundos','Registrar fundo',[],'button small secondary')?></p><?php else:?><div class="form-grid cols3"><?php foreach($farms as $f):?><label class="check"><input type="checkbox" name="farm_ids[]" value="<?=e($f['id'])?>" <?=in_array((int)$f['id'],$selected,true)?'checked':''?>> <?=e($f['name'].(!$f['active']?' (inactivo)':''))?></label><?php endforeach;?></div><?php endif;?>
<div class="form-actions"><button class="button">Guardar registro</button><?=$edit?linkbtn('config_cultivos','Cancelar',[],'button secondary'):''?></div></form></section>
<section class="panel"><h2>Cultivos y variedades registrados</h2><p class="muted">Los cambios del catálogo no modifican las recetas ni los movimientos históricos.</p><?php table_begin(['Cultivo / fruto','Variedad','Ciclo','Fundos asignados','Estado','']);$farmNames=array_column($farms,'name','id');foreach($crops as $c):$labels=[];foreach($assignments[(int)$c['id']]??[] as $fid)$labels[]=$farmNames[$fid]??'';?><tr><td><strong><?=e($c['crop'])?></strong></td><td><?=e($c['variety']?:'General')?></td><td><?=e($c['cycle']?:'—')?></td><td><?=e($labels?implode(', ',$labels):'Sin asignar')?></td><td><?=e($c['active']?'Activo':'Inactivo')?></td><td><?=linkbtn('config_cultivos','Editar',['id'=>$c['id']],'button small secondary')?></td></tr><?php endforeach;if(!$crops)emptyrow(6,'Todavía no hay cultivos o variedades registrados.');table_end()?></section>
