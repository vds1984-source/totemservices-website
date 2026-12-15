(() => {
  'use strict';
  const menu=document.querySelector('.menuBtn');
  const nav=document.querySelector('#site-nav');
  if(menu && nav) menu.addEventListener('click',()=>{
    menu.setAttribute('aria-expanded',String(nav.classList.toggle('open')));
  });

  const filter=document.getElementById('role-filter');
  if(filter){
    const roles=[...document.querySelectorAll('#roles .role')];
    const update=()=>{
      const words=filter.value.toLowerCase().trim().split(/\s+/);
      let count=0;
      roles.forEach(role=>{
        const text=(role.textContent+' '+role.dataset.department).toLowerCase();
        role.hidden=!words.every(word=>text.includes(word));
        if(!role.hidden) count++;
      });
      document.getElementById('count').textContent=String(count);
      document.getElementById('no-matches').hidden=count!==0;
    };
    filter.parentElement.hidden=false;
    filter.addEventListener('input',update);
    document.getElementById('clear-filter').addEventListener('click',()=>{
      filter.value='';update();filter.focus();
    });
    update();
  }

  const form=document.getElementById('job-form');
  if(!form) return;
  const submit=form.querySelector('[type="submit"]');
  const status=document.getElementById('job-status');
  const message=(text,ok=false)=>{
    status.textContent=text;
    status.dataset.ok=String(ok);
    status.hidden=false;
    status.focus();
  };
  if(!window.crypto?.randomUUID){
    message('Please open this page in an up-to-date browser over HTTPS to apply.');
    return;
  }
  const id=window.crypto.randomUUID();
  let locked=false;
  form.addEventListener('submit',async event=>{
    event.preventDefault();
    if(locked || !form.reportValidity()) return;
    const payload=new FormData(form);
    let total=0;
    for(const file of payload.values()){
      if(!(file instanceof File) || !file.name) continue;
      total+=file.size;
      if(!file.size || file.size>5242880 || total>7340032 || !/\.(pdf|docx?)$/i.test(file.name)){
        message('Choose a PDF, DOC or DOCX file up to 5 MB. All attachments together must be under 7 MB.');
        return;
      }
    }
    payload.set('submissionId',id);
    locked=true;
    submit.disabled=true;
    form.setAttribute('aria-busy','true');
    status.hidden=true;
    submit.textContent='Submitting…';
    const uncertain='We couldn’t confirm delivery. Before applying again, check with Totem at info@totemservices.org.';
    try {
      const response=await fetch(form.action,{
        method:'POST',body:payload,credentials:'omit',redirect:'error',
        headers:{'X-Totem-Careers':'apply','Accept':'application/json'}
      });
      const body=await response.json();
      if(response.ok && body.success===true){
        form.reset();
        form.hidden=true;
        message('Application received. Our hiring team will review your details and contact you if you’re shortlisted.',true);
      }else if(body.success===false && [400,403,410,413,415,422,503].includes(response.status)){
        locked=response.status===410;
        message(body.message||'Please check your answers and try again.');
      }else{
        message(uncertain);
      }
    }catch{
      message(uncertain);
    }finally{
      form.removeAttribute('aria-busy');
      submit.disabled=locked;
      submit.textContent=locked?'Submission closed':'Submit application';
    }
  });
  submit.disabled=false;
})();
