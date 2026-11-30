<?php
if(!defined('AGROCONTROL_VIEW')){http_response_code(404);exit;}
function action_cuenta(string $a): array {global $me;switch($a){
 case 'password_change':
  $old=(string)($_POST['old']??'');$new=(string)($_POST['password']??'');$u=one('SELECT password_hash FROM users WHERE id=?',[$me['id']]);if(!$u||!password_verify($old,$u['password_hash']))fail('La contraseña actual no coincide.');if(strlen($new)<10||strlen($new)>72)fail('Use entre 10 y 72 bytes.');run('UPDATE users SET password_hash=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$me['id']]);session_regenerate_id(true);return ['cuenta',[],'Contraseña actualizada.'];

 default: fail('Operación no válida.');
}}
