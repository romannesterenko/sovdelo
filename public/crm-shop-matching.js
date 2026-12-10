(()=>{
 const root=document.querySelector('#purchase-lines'), data=document.querySelector('#catalog-match-data');
 if(!root||!data||!document.querySelector('#catalog-suggest'))return;
 const {catalog,history,articles=[]}=JSON.parse(data.textContent), form=root.closest('form');
 const supplier=form.querySelector('[name=supplier_id]'), summary=document.querySelector('#catalog-match-summary');
 const norm=v=>String(v??'').trim().toLocaleLowerCase('ru').replace(/\s+/g,' ');
 const field=(r,k)=>r.querySelector(`[data-field=${k}]`).value;
 function candidate(row){
  const sku=field(row,'supplier_sku').trim(), name=norm(field(row,'name')), unit=norm(field(row,'unit'));
  const byId=new Map(catalog.map(c=>[String(c.id),c]));
  const compatible=c=>!unit||norm(c.unit)===unit;
  const mapped=sku&&supplier.value?articles.find(h=>String(h.supplier_id)===supplier.value&&String(h.supplier_sku).trim()===sku):null;
  if(mapped){const c=byId.get(String(mapped.catalog_id));if(!c||mapped.archived_at)return {label:'Связанный товар в архиве или недоступен'};if(!compatible(c))return {label:'Различаются единицы учёта: '+c.name};return {id:String(c.id),label:'Сохранённый артикул поставщика: '+c.name};}
  const historical=sku&&supplier.value? [...new Set(history.filter(h=>String(h.supplier_id)===supplier.value&&String(h.supplier_sku).trim()===sku).map(h=>String(h.catalog_id)))].map(id=>byId.get(id)).filter(Boolean):[];
  const exact=sku?catalog.filter(c=>String(c.sku??'').trim()===sku):[];
  const names=name?catalog.filter(c=>norm(c.name)===name):[];
  const group=historical.length?historical:exact.length?exact:names;
  if(!group.length)return {label:'Нет точного совпадения'};
  if(group.length!==1)return {label:'Несколько совпадений — выберите вручную'};
  const c=group[0];
  if(!compatible(c))return {label:'Различаются единицы учёта: '+c.name};
  if(historical.length&&exact.length&&exact.some(x=>String(x.id)!==String(c.id)))return {label:'Конфликт артикула — проверьте вручную'};
  if(name&&norm(c.name)!==name)return {label:'Проверьте название: '+c.name};
  return {id:String(c.id),label:(historical.length?'История поставщика':exact.length?'Артикул каталога':'Точное название')+': '+c.name};
 }
 function scan(apply){let found=0,applied=0,unmatched=0;
  for(const row of root.children){const select=row.querySelector('select'), hint=row.querySelector('.catalog-match-hint');if(select.value){hint.textContent='';continue;}
   const result=candidate(row);hint.textContent=result.label;
   if(result.id&&[...select.options].some(o=>o.value===result.id)){found++;if(apply){select.value=result.id;select.dispatchEvent(new Event('change',{bubbles:true}));applied++;}}else unmatched++;
  }
  summary.textContent=apply?`Сопоставлено: ${applied}. Требуют проверки: ${unmatched}.`:`Однозначных: ${found}. Требуют проверки: ${unmatched}.`;
 }
 document.querySelector('#catalog-suggest').addEventListener('click',()=>scan(false));
 document.querySelector('#catalog-apply').addEventListener('click',()=>scan(true));
 supplier.addEventListener('change',()=>{for(const h of root.querySelectorAll('.catalog-match-hint'))h.textContent='';summary.textContent='Поставщик изменён. Проверьте ранее выбранные соответствия.';});
})();
