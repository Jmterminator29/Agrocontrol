'use strict';
const $=(q,root=document)=>root.querySelector(q), $$=(q,root=document)=>Array.from(root.querySelectorAll(q));
const format=n=>Number.isFinite(n)?n.toLocaleString('es-PE',{maximumFractionDigits:6,useGrouping:false}):'—';
const normalize=s=>s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
function toast(msg){const n=document.createElement('div');n.className='toast';n.textContent=msg;document.body.append(n);setTimeout(()=>n.remove(),2700);}
for(const box of $$('[data-table]')){const rows=$$('tbody tr',box).filter(r=>!$('.empty',r));const search=$('[data-search]',box),prev=$('[data-prev]',box),next=$('[data-next]',box),pageLabel=$('[data-page]',box),count=$('[data-count]',box);let page=1;const size=10;const empty=document.createElement('tr');const cell=document.createElement('td');cell.colSpan=$$('thead th',box).length;cell.className='empty';cell.textContent='No hay coincidencias.';empty.append(cell);empty.hidden=true;$('tbody',box).append(empty);function render(){const needle=normalize(search.value.trim());const filtered=rows.filter(r=>normalize(r.textContent).includes(needle));const pages=Math.max(1,Math.ceil(filtered.length/size));page=Math.max(1,Math.min(page,pages));rows.forEach(r=>r.hidden=true);filtered.slice((page-1)*size,page*size).forEach(r=>r.hidden=false);empty.hidden=filtered.length>0||rows.length===0;count.textContent=`${filtered.length} registro${filtered.length!==1?'s':''}`;pageLabel.textContent=`${page} / ${pages}`;prev.disabled=page<=1;next.disabled=page>=pages;$('.pager',box).hidden=rows.length<=size;}search.addEventListener('input',()=>{page=1;render()});prev.addEventListener('click',()=>{page--;render()});next.addEventListener('click',()=>{page++;render()});render();}
function receiptTotal(row){const s=$('[data-pres]',row);if(!s)return;const opt=s.selectedOptions[0],n=Number($('[data-packs]',row).value),factor=Number(opt?.dataset.factor);$('[data-total]',row).textContent=opt?.value&&n>0&&factor>0?`${format(n*factor)} ${opt.dataset.unit}`:'—';$('[data-expiry]',row).required=opt?.dataset.expiry==='1';}
for(const r of $$('.receipt-row'))receiptTotal(r);
function clearRow(row){for(const el of $$('input,select,textarea',row)){if(el.type==='checkbox')el.checked=false;else if(el.tagName==='SELECT')el.selectedIndex=0;else el.value='';}receiptTotal(row);for(const d of $$('[data-receipt-destination]',row))refreshReceiptDestination(d);}
// Treatment stock selection and live shortage preview (server recalculates on save).
for(const form of $$('[data-line-form]')){
 const ing=$('[data-ingredient]',form),prod=$('[data-product]',form),unit=$('select[data-unit]',form),mode=$('[data-mode]',form),amount=$('[data-amount]',form),out=$('[data-line-total]',form),confirm=$('[data-confirm-product]',form),check=$('input',confirm);
 const search=$('[data-stock-search]',form),filter=$('[data-stock-filter]',form),rows=$$('[data-stock-row]',form),prev=$('[data-stock-prev]',form),next=$('[data-stock-next]',form),avail=$('[data-line-available]',form),missing=$('[data-line-missing]',form),summary=$('[data-line-summary]',form);let page=1;
 const rounded=n=>Math.round(n*1e6)/1e6;
 function renderCatalog(){
  if(!search)return;const key=normalize(search.value.trim()),iid=ing.value;
  const filtered=rows.filter(row=>(iid==='0'||row.dataset.ingredients.split(',').includes(iid))&&normalize(row.cells[0].textContent).includes(key)&&(filter.value==='all'||(filter.value==='available'?Number(row.dataset.available)>0:Number(row.dataset.available)<=0)));
  const pages=Math.max(1,Math.ceil(filtered.length/10));page=Math.min(Math.max(page,1),pages);
  rows.forEach(row=>{row.hidden=true;const selected=row.dataset.pid===prod.value;row.classList.toggle('is-picked',selected);const btn=$('[data-pick-product]',row);btn.textContent=selected?'Seleccionado':'Seleccionar';btn.setAttribute('aria-pressed',String(selected));});
  filtered.slice((page-1)*10,page*10).forEach(row=>row.hidden=false);$('[data-stock-empty]',form).hidden=filtered.length!==0;$('[data-stock-count]',form).textContent=`${filtered.length} producto${filtered.length===1?'':'s'}`;$('[data-stock-page]',form).textContent=`${page} / ${pages}`;prev.disabled=page<=1;next.disabled=page>=pages;
 }
 function sync(){const iid=ing.value;for(const o of prod.options){o.hidden=o.value!=='0'&&iid!=='0'&&!o.dataset.ingredients.split(',').includes(iid);o.disabled=o.hidden;}
  if(prod.selectedOptions[0]?.disabled){prod.value='0';check.checked=false;}const selected=prod.value!=='0',opt=prod.selectedOptions[0];if(selected)unit.value=opt.dataset.unit;
  const need=iid!=='0'&&selected;confirm.hidden=!need;check.required=need;
  const a=Number(amount.value),ha=Number(out.dataset.hectares),q=rounded(mode.value==='dosis'?a*ha:a),valid=amount.value!==''&&Number.isFinite(q)&&q>0&&q<=9999999999.999999;
  out.textContent=valid?`${format(q)} ${unit.value}`:'—';if(!avail)return;
  const free=selected?Number(opt.dataset.available):0;avail.textContent=selected?`${format(free)} ${unit.value}`:'—';avail.classList.toggle('positive',selected&&free>0);avail.classList.toggle('danger',selected&&free===0);
  const gap=valid&&selected?Math.max(0,rounded(q-free)):0;
  missing.textContent=valid?(selected?`${format(gap)} ${unit.value}`:(iid!=='0'?'Por definir':'—')):'—';missing.classList.toggle('danger',gap>0);missing.classList.toggle('positive',valid&&selected&&gap===0);
  const others=selected?Number(opt.dataset.otherRequired):0;summary.hidden=!(valid&&selected&&others>0);if(!summary.hidden)summary.textContent=`Este producto ya tiene otras líneas por ${format(others)} ${unit.value}. Faltante total proyectado del producto: ${format(Math.max(0,rounded(others+q-Number(opt.dataset.assignable))))} ${unit.value}.`;
  renderCatalog();
 }
 for(const el of [ing,prod,unit,mode,amount]){el.addEventListener('change',()=>{check.checked=false;if(el===ing)page=1;sync()});el.addEventListener('input',sync);}
 if(search){search.addEventListener('input',()=>{page=1;renderCatalog()});filter.addEventListener('change',()=>{page=1;renderCatalog()});prev.addEventListener('click',()=>{page--;renderCatalog()});next.addEventListener('click',()=>{page++;renderCatalog()});for(const btn of $$('[data-pick-product]',form))btn.addEventListener('click',()=>{prod.value=btn.dataset.pickProduct;check.checked=false;sync();amount.focus();});}
 sync();
}
document.addEventListener('input',ev=>{const row=ev.target.closest('.receipt-row');if(row)receiptTotal(row);});document.addEventListener('change',ev=>{const row=ev.target.closest('.receipt-row');if(row)receiptTotal(row);});
document.addEventListener('click',async ev=>{const btn=ev.target.closest('button');if(!btn)return;if(btn.dataset.add){const box=$(`[data-repeat="${btn.dataset.add}"]`);if(!box||box.children.length>=100)return;const r=box.firstElementChild.cloneNode(true);clearRow(r);box.append(r);$('select,input',r)?.focus();}if(btn.hasAttribute('data-remove')){const row=btn.closest('.repeat-row');if(row.parentElement.children.length>1)row.remove();else clearRow(row);}if(btn.hasAttribute('data-menu'))$('#sidebar').classList.toggle('open');if(btn.hasAttribute('data-print'))window.print();if(btn.dataset.copy){const el=document.getElementById(btn.dataset.copy);if(!el)return;try{if(navigator.clipboard&&window.isSecureContext)await navigator.clipboard.writeText(el.value);else{el.select();if(!document.execCommand('copy'))throw Error('copy');}toast('Lista copiada.');}catch(e){toast('No se pudo copiar. Use Compartir o imprimir.');}}if(btn.dataset.export){const table=$('table',document.getElementById(btn.dataset.export));if(!table)return;const escape=s=>{s=s.trim().replace(/\r?\n/g,' ');if(/^[=+\-@\t\r]/.test(s)&&!/^[-+]?\d+(?:\.\d+)?$/.test(s))s="'"+s;return '"'+s.replace(/"/g,'""')+'"';};const rows=$$('tr',table).filter(r=>!$('.empty',r));const csv='\uFEFF'+rows.map(r=>Array.from(r.cells).map(c=>escape(c.innerText||c.textContent)).join(';')).join('\r\n');const blob=new Blob([csv],{type:'text/csv;charset=utf-8'});const a=document.createElement('a');const u=URL.createObjectURL(blob);a.href=u;a.download=`agrocontrol-${btn.dataset.export}.csv`;a.click();setTimeout(()=>URL.revokeObjectURL(u),1000);}});
document.addEventListener('submit',ev=>{const text=ev.target.dataset.confirm;if(text&&!window.confirm(text))ev.preventDefault();});

// Add a category without reloading the product form or losing its unsaved fields.
{
 const opener=$('#category-open'), dialog=$('#category-dialog'), form=$('#category-form'), select=$('#product-category');
 if(opener&&dialog&&form&&select){
  const input=$('#category-name'), error=$('#category-error'), save=$('#category-save'), cancel=$('#category-cancel'), close=$('#category-close');
  let busy=false;
  function clearError(){error.hidden=true;error.textContent='';}
  function dismiss(){if(!busy)dialog.close();}
  opener.addEventListener('click',()=>{form.reset();clearError();dialog.showModal();input.focus();});
  cancel.addEventListener('click',dismiss);close.addEventListener('click',dismiss);
  dialog.addEventListener('cancel',ev=>{if(busy)ev.preventDefault();});
  dialog.addEventListener('close',()=>opener.focus());
  form.addEventListener('submit',async ev=>{
   ev.preventDefault();if(busy)return;clearError();
   input.value=input.value.trim().replace(/\s+/g,' ');
   if(!input.value){input.focus();error.textContent='Ingrese el nombre de la categoría.';error.hidden=false;return;}
   const data=new FormData(form);busy=true;save.disabled=cancel.disabled=close.disabled=input.disabled=true;save.textContent='Guardando…';
   try{
    const response=await fetch(form.action,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});
    if(!(response.headers.get('content-type')||'').includes('application/json'))throw new Error('No se pudo guardar. Verifique su sesión y vuelva a intentarlo.');
    const result=await response.json();if(!response.ok||!result.ok)throw new Error(result.message||'No se pudo guardar la categoría.');
    let option=Array.from(select.options).find(o=>o.value===result.name);
    if(!option){option=new Option(result.name,result.name);select.add(option);const items=Array.from(select.options).slice(1).sort((a,b)=>a.text.localeCompare(b.text,'es'));items.forEach(o=>select.add(o));}
    select.value=result.name;select.dispatchEvent(new Event('change',{bubbles:true}));
    dialog.close();toast(result.created?'Categoría registrada.':'La categoría ya existía y quedó seleccionada.');
   }catch(ex){error.textContent=ex.message||'Error de conexión.';error.hidden=false;}
   finally{busy=false;save.disabled=cancel.disabled=close.disabled=input.disabled=false;save.textContent='Guardar categoría';}
  });
 }
}

// Login: show/hide the password without changing the value.
for(const button of $$('[data-password-toggle]'))button.addEventListener('click',()=>{const input=$('input',button.parentElement);const visible=input.type==='password';input.type=visible?'text':'password';button.setAttribute('aria-pressed',String(visible));button.setAttribute('aria-label',visible?'Ocultar contraseña':'Mostrar contraseña');});
// Access profiles: the administrator can override each module independently.
{
 const form=$('#user-form');
 if(form){const role=$('#user-role'), custom=$('#custom-permissions'), fields=$$('[data-permission]',form), note=$('#permission-note');let profiles=JSON.parse(form.dataset.profiles);function sync(reset){const admin=role.value==='admin';custom.disabled=admin;if(admin)custom.checked=false;if(reset||!custom.checked)for(const f of fields)f.value=String(profiles[role.value][f.dataset.permission]??0);for(const f of fields)f.disabled=admin||!custom.checked;note.textContent=admin?'Los administradores tienen acceso completo.':custom.checked?'Selecciona el nivel de acceso para cada módulo. Aprobar o despachar requiere acceso a solicitudes.':'Se aplican los permisos predeterminados del perfil seleccionado.';}role.addEventListener('change',()=>sync(true));custom.addEventListener('change',()=>sync(false));sync(false);}
}
const menu=$('[data-menu]');if(menu)menu.addEventListener('click',()=>{requestAnimationFrame(()=>menu.setAttribute('aria-expanded',String($('#sidebar').classList.contains('open'))));});

if(menu){const side=$('#sidebar');function closeMenu(){side.classList.remove('open');menu.setAttribute('aria-expanded','false');}document.addEventListener('keydown',ev=>{if(ev.key==='Escape')closeMenu();});document.addEventListener('click',ev=>{if(side.classList.contains('open')&&!side.contains(ev.target)&&!menu.contains(ev.target))closeMenu();});}

// Limit a crop/variety selector to the selected farm, including after changes.
function setupCropDestinations(root=document){
 root.querySelectorAll('select[data-crop-destination]').forEach(select=>{
  const farm=select.form?.querySelector('select[name="farm_id"]');
  if(!farm)return;
  const hint=select.parentElement.querySelector('[data-crop-hint]');
  const type=select.form?.querySelector('select[name="exit_type"]');
  const refresh=()=>{
   const value=farm.value, selected=select.value;
   if(type){farm.required=select.required=type.value==='consumo';}
   let count=0, keep=!selected;
   for(const option of select.options){
    if(!option.value)continue;
    const allowed=!!value&&(option.dataset.farms||'').split(',').includes(value);
    option.hidden=!allowed;option.disabled=!allowed;
    if(allowed){count++;if(option.value===selected)keep=true;}
   }
   if(!keep)select.value='';
   if(hint)hint.textContent=!value?'Seleccione primero el fundo.':count?'Seleccione el cultivo o variedad de destino.':'No hay cultivos o variedades asignados a este fundo.';
  };
  farm.addEventListener('change',refresh);if(type)type.addEventListener('change',refresh);refresh();
 });
}
setupCropDestinations();

// Each receipt lot has an independent destination, including cloned rows.
function refreshReceiptDestination(box){
 const kind=$('[data-dest-kind]',box),farm=$('[data-dest-farm]',box),crop=$('[data-dest-variety]',box);
 const specific=kind.value==='fundo',nursery=kind.value==='vivero',area=$('[data-dest-nursery]',box),areaWrap=$('[data-dest-nursery-wrap]',box);
 if(area&&areaWrap){areaWrap.hidden=!nursery;area.required=nursery;if(!nursery)area.value='';}
 for(const label of $$('[data-dest-detail]',box))label.hidden=!specific;
 farm.required=crop.required=specific;
 if(!specific){farm.value='';crop.value='';}
 for(const o of crop.options){if(!o.value)continue;const valid=specific&&!!farm.value&&(o.dataset.farms||'').split(',').includes(farm.value);o.hidden=o.disabled=!valid;}
 if(crop.selectedOptions[0]?.disabled)crop.value='';
}
for(const box of $$('[data-receipt-destination]'))refreshReceiptDestination(box);
document.addEventListener('change',ev=>{const box=ev.target.closest('[data-receipt-destination]');if(box)refreshReceiptDestination(box);});
