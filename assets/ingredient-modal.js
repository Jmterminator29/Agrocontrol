'use strict';
(() => {
 const dialog=document.getElementById('ingredient-dialog');
 const form=document.getElementById('ingredient-form');
 if(!dialog||!form)return;
 const input=document.getElementById('ingredient-name');
 const save=document.getElementById('ingredient-save');
 const error=document.getElementById('ingredient-error');
 const dismissButtons=Array.from(dialog.querySelectorAll('[data-ingredient-dismiss]'));
 const scope=document.querySelector('[data-repeat="composition"]');
 if(!scope)return;
 let target=null,opener=null,busy=false;
 const clearError=()=>{error.hidden=true;error.textContent='';};
 const showError=msg=>{error.textContent=msg;error.hidden=false;};
 function setBusy(value){busy=value;[input,save,...dismissButtons].forEach(el=>el.disabled=value);save.textContent=value?'Guardando…':'Guardar';}
 // Delegation also handles composition rows cloned by the existing app.js.
 scope.addEventListener('click',ev=>{
  const button=ev.target.closest('[data-ingredient-open]');
  if(!button||busy||dialog.open||button.disabled)return;
  const select=button.closest('.category-control')?.querySelector('select[name="ingredient_id[]"]');
  if(!select||select.disabled)return;
  target=select;opener=button;form.reset();clearError();dialog.showModal();input.focus();
 });
 dismissButtons.forEach(button=>button.addEventListener('click',()=>{if(!busy)dialog.close();}));
 dialog.addEventListener('cancel',ev=>{if(busy)ev.preventDefault();});
 dialog.addEventListener('close',()=>{if(opener?.isConnected)opener.focus();});
 form.addEventListener('submit',async ev=>{
  ev.preventDefault();if(busy||!target)return;clearError();
  input.value=input.value.trim().replace(/\s+/g,' ');
  if(!input.value){showError('Ingrese el nombre técnico.');input.focus();return;}
  const data=new FormData(form);setBusy(true);
  try{
   const response=await fetch(form.action,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});
   if(!(response.headers.get('content-type')||'').includes('application/json'))throw Error('No se pudo guardar. Verifique su sesión y vuelva a intentarlo.');
   const result=await response.json();
   if(!response.ok||!result.ok||!result.id||typeof result.name!=='string')throw Error(result.message||'No se pudo guardar el principio activo.');
   const id=String(result.id);
   for(const select of scope.querySelectorAll('select[name="ingredient_id[]"]')){
    const previous=select.value;
    const existing=Array.from(select.options).find(o=>o.value===id);
    if(existing)existing.textContent=result.name;
    else select.add(new Option(result.name,id));
    Array.from(select.options).slice(1).sort((a,b)=>a.text.localeCompare(b.text,'es')).forEach(o=>select.add(o));
    select.value=select===target?id:previous;
   }
   target.dispatchEvent(new Event('change',{bubbles:true}));
   dialog.close();
   if(typeof toast==='function')toast(result.created?'Principio activo registrado.':'El principio activo ya existía y quedó seleccionado.');
  }catch(ex){showError(ex.message||'Error de conexión.');}
  finally{setBusy(false);if(dialog.open)input.focus();}
 });
})();
