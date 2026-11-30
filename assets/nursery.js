'use strict';
(() => {
 const form=document.querySelector('[data-n-request]');
 const $=(s,el=document)=>el.querySelector(s), $$=(s,el=document)=>Array.from(el.querySelectorAll(s));
 const fmt=n=>String(Math.round(n*1e6)/1e6);
 if(form){
  const lines=$('[data-n-lines]',form),stock=JSON.parse(lines.dataset.stock),demands=JSON.parse(lines.dataset.demands),area=$('[data-n-area]',form),batch=$('[data-n-batch]',form),date=$('[name=planned_on]',form),search=$('[data-n-search]',form);
  const syncBatch=()=>{for(const o of batch.options){o.hidden=o.disabled=o.value!=='0'&&o.dataset.area!==area.value;}if(batch.selectedOptions[0]?.disabled)batch.value='0';};
  const preview=()=>{const pool=JSON.parse(JSON.stringify(stock));const take=(pid,q,on)=>{let supplied=0;for(const l of pool[pid]||[]){if(l.expiry&&l.expiry<on)continue;let amount=Math.min(Math.max(0,q-supplied),l.remaining);l.remaining=Math.max(0,Math.round((l.remaining-amount)*1e6)/1e6);supplied+=amount;if(supplied>=q)break;}return supplied;};
   const on=date.value||date.min;for(const d of demands){if(d.state==='aprobada'||d.date<=on)take(d.pid,d.need,d.date);}
   let missing=new Set();for(const row of $$('.nursery-line',lines)){const p=$('[data-n-product]',row),pid=p.value,opt=p.selectedOptions[0],q=Number($('[name="nursery_qty[]"]',row).value)||0,free=$('[data-n-free]',row),gap=$('[data-n-gap]',row);if(!pid){free.textContent=gap.textContent='—';gap.classList.remove('danger');continue;}const available=(pool[pid]||[]).filter(l=>!l.expiry||l.expiry>=on).reduce((s,l)=>s+l.remaining,0);const supplied=take(pid,Math.max(0,q),on),lack=Math.max(0,Math.round((q-supplied)*1e6)/1e6);free.textContent=fmt(available)+' '+opt.dataset.unit;gap.textContent=fmt(lack)+' '+opt.dataset.unit;gap.classList.toggle('danger',lack>0);if(lack>0)missing.add(pid);}
   $('[data-n-summary]',form).textContent=missing.size?`${missing.size} producto(s) con faltantes. Se actualizarán al guardar.`:'Sin faltantes para las cantidades indicadas.';
  };
  const filter=()=>{const term=search.value.trim().toLocaleLowerCase();for(const p of $$('[data-n-product]',lines))for(const o of p.options)o.hidden=!!o.value&&o.value!==p.value&&!o.text.toLocaleLowerCase().includes(term);};
  area.addEventListener('change',syncBatch);syncBatch();search.addEventListener('input',filter);
  form.addEventListener('input',preview);form.addEventListener('change',preview);
  $('[data-n-add]',form).addEventListener('click',()=>{if(lines.children.length>=100)return;const row=lines.firstElementChild.cloneNode(true);$('[data-n-product]',row).value='';$('[name="nursery_qty[]"]',row).value='';lines.appendChild(row);filter();preview();});
  lines.addEventListener('click',e=>{const b=e.target.closest('[data-n-remove]');if(!b)return;const row=b.closest('.nursery-line');if(lines.children.length>1)row.remove();else{$('[data-n-product]',row).value='';$('[name="nursery_qty[]"]',row).value='';}filter();preview();});preview();
 }
 const event=$('[data-n-event]');if(event){const type=$('[data-n-event-type]',event),from=$('[data-n-from]',event),wrap=$('[data-n-from-wrap]',event),qty=$('[data-n-qty]',event),ref=$('[data-n-ref]',event),notes=$('[data-n-notes]',event),balances=JSON.parse(event.dataset.balances);function sync(){const t=type.value,b=t==='baja',stage=b?from.value:type.selectedOptions[0]?.dataset.from,n=balances[stage]||0;wrap.hidden=!b;qty.max=String(n);ref.required=t==='injerto'||t==='despacho';notes.required=b||t==='fallo';$('[data-n-available]',event).textContent=t?`Disponible en la etapa: ${n}`:'Seleccione una actividad.';}type.addEventListener('change',sync);from.addEventListener('change',sync);sync();}
 const prop=$('[data-n-prop]'),initial=$('[data-n-initial]');if(prop&&initial){const sync=()=>{for(const o of initial.options){o.disabled=o.hidden=prop.value==='directa'&&['injertada','prendida'].includes(o.value);}if(initial.selectedOptions[0]?.disabled)initial.value='patron';};prop.addEventListener('change',sync);sync();}
})();
