<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
$tasks=wf_request_tasks();$cards=[];foreach(module_registry() as $key=>$module)if(page_allowed($key))$cards[$key]=[$module['title'],$module['description'],$module['icon']];
?>
<section class="hub-intro"><h1>Panel principal</h1><p>Selecciona un módulo para continuar.</p></section>
<?php if($tasks['approve']&&can_write('aprobaciones')||$tasks['dispatch']&&can_write('despachos')||$tasks['supply']&&can_view('compras')||$tasks['execute']&&can_write('solicitudes')):?><div class="wf-tasks"><?php if(can_write('aprobaciones')&&$tasks['approve'])echo linkbtn('aprobaciones',$tasks['approve'].' por aprobar',[],'button secondary');if(can_write('despachos')&&$tasks['dispatch'])echo linkbtn('despachos',$tasks['dispatch'].' listas para despacho',[],'button secondary');if(can_view('compras')&&$tasks['supply'])echo linkbtn('compras',$tasks['supply'].' con faltantes',[],'button secondary');if(can_write('solicitudes')&&$tasks['execute'])echo linkbtn('ejecuciones',$tasks['execute'].' por confirmar',[],'button secondary');?></div><?php endif;?>
<?php aw_due_reminder(); ?>
<?php if($cards):module_cards($cards,true);else:?><section class="panel"><h2>No tienes módulos asignados</h2><p class="muted">Solicita al administrador los accesos que necesites.</p></section><?php endif;?>
