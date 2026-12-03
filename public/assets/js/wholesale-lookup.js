document.addEventListener('DOMContentLoaded',()=>{
 const button=document.querySelector('[data-company-lookup]'); if(!button)return;
 const form=button.closest('form'), feedback=form.querySelector('[data-company-feedback]');
 const endpoint=document.querySelector('[data-company-endpoint]').dataset.companyEndpoint;
 const input=form.elements.cnpj;
 let previous='';
 input.addEventListener('input',()=>{ if(previous&&input.value!==previous){for(const field of form.querySelectorAll('[name^="hint_"]'))field.value=''; previous='';} });
 button.addEventListener('click',async()=>{
  button.disabled=true; feedback.textContent='Consultando empresa…';
  const requested=input.value; const payload=new FormData();
  for(const field of form.querySelectorAll('input[type="hidden"]'))if(!field.name.startsWith('hint_'))payload.append(field.name,field.value);
  payload.set('cnpj',requested);
  try{
   const response=await fetch(endpoint,{method:'POST',body:payload,credentials:'same-origin',headers:{Accept:'application/json'}});
   const data=await response.json(); if(!response.ok)throw new Error(data.error||'Consulta indisponível.');
   if(input.value!==requested){feedback.textContent='O CNPJ mudou. Consulte novamente.';return;}
   for(const key of ['legal_name','trade_name','opened_at','business_phone','business_email'])if(data[key]&&form.elements[key])form.elements[key].value=data[key];
   for(const key of ['postal_code','street','number','complement','district','city','state'])form.elements['hint_'+key].value=data[key]||'';
   previous=requested; feedback.textContent='Confira os dados encontrados. Situação cadastral informada: '+(data.registry_status||'não informada')+'.';
  }catch(error){feedback.textContent=error.message+' Preencha manualmente se necessário.';}finally{button.disabled=false;}
 });
});
