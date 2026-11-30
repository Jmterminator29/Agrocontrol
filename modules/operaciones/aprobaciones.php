<?php if(!defined('AGROCONTROL_VIEW'))exit;
heading('Por aprobar','Revise las solicitudes y autorice las solicitudes de campo y vivero aunque falten insumos.');?><section class="panel"><?php req_list(all("SELECT * FROM requests WHERE state='pendiente' ORDER BY planned_on,id"));?></section>
