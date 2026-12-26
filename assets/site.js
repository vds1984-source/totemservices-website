document.addEventListener('DOMContentLoaded',()=>{

  // Isolate the Business Profile website and appointment journeys. Keep no contact data.
  const campaignKeys=['source','medium','campaign','term','content'];
  const profileKeys=['source','medium','campaign','content'];
  const campaignStorageKey='totem_campaign_v1';
  const campaignLifetime=30*60*1000;
  const campaignQuery=new URLSearchParams(window.location.search);
  const auditForm=document.getElementById('audit-form');
  const tags=[...campaignQuery.keys()].filter(k=>/^utm_/i.test(k));
  const paid=[...campaignQuery.keys()].some(k=>/^(?:gclid|dclid|wbraid|gbraid|fbclid|msclkid|ttclid|gad_source|gad_campaignid)$/i.test(k));
  const profileCampaign='gbp_kurukshetra';
  const slot=fields=>{
    if(!fields || Object.keys(fields).length!==4 ||
       !profileKeys.every(k=>Object.prototype.hasOwnProperty.call(fields,k)))return '';
    if(fields.source!=='google'||fields.medium!=='organic'||fields.campaign!==profileCampaign)return '';
    return ['website','appointment'].includes(fields.content) ? fields.content : '';
  };
  const clean=s=>typeof s==='string' ? Array.from(s.replace(/[\u0000-\u001f\u007f]/g,'').trim()).slice(0,200).join('') : '';
  let fields={},captured=Date.now();
  const fresh=()=>{const age=Date.now()-captured;return age>=0&&age<campaignLifetime;};
  const currentProfile=()=>fresh()?slot(fields):'';
  // The only value exposed to other event handlers is a fixed label or an empty string.
  window.totemProfileEntry=currentProfile;
  const clear=()=>{try{window.sessionStorage.removeItem(campaignStorageKey);}catch{/* Optional. */}};
  const restore=()=>{
    fields={};
    try{
      const saved=JSON.parse(window.sessionStorage.getItem(campaignStorageKey)||'null');
      if(!saved)return;
      captured=saved.captured_at;
      if(!Number.isFinite(captured)||!fresh()||!saved.fields||typeof saved.fields!=='object'||
         Array.isArray(saved.fields))return clear();
      const reserved=clean(saved.fields.campaign).toLowerCase()===profileCampaign;
      if(reserved&&!slot(saved.fields))return clear();
      for(const k of campaignKeys){
        const v=clean(saved.fields[k]);
        if(v)fields[k]=v;
      }
    }catch{/* Missing session storage must not block enquiries. */}
  };
  if(tags.length||paid){
    // A new source always closes the previous touch, even if this URL is malformed.
    clear();
    const reserved=[...campaignQuery].some(([k,v])=>
      k.toLowerCase()==='utm_campaign' && clean(v).toLowerCase()===profileCampaign);
    for(const k of campaignKeys){
      const v=clean(campaignQuery.get('utm_'+k));
      if(v)fields[k]=v;
    }
    if(reserved&&(paid||tags.length!==4||!slot(fields)||
      !profileKeys.every(k=>campaignQuery.getAll('utm_'+k).length===1 &&
        campaignQuery.get('utm_'+k)===fields[k])))fields={};
    // Hospital campaigns keep their own direct form policy.
    if(Object.keys(fields).length&&(!auditForm||slot(fields))){
      try{window.sessionStorage.setItem(campaignStorageKey,JSON.stringify({captured_at:captured,fields}));}
      catch{/* Current-page attribution still works. */}
    }
  }else restore();
  // A restored tab must not reclaim an old source after a different campaign.
  window.addEventListener('pageshow',event=>{if(event.persisted)restore();});
  if(auditForm){
    auditForm.addEventListener('formdata',event=>{
      if(currentProfile())for(const k of profileKeys)event.formData.set('UTM_'+k,fields[k]);
    });
  }
  const trackContactEvent=(eventName,parameters,entry=currentProfile())=>{
    try{
      if(typeof gtag==='function')gtag('event',eventName,entry?{...parameters,profile_entry:entry}:parameters);
    }catch{/* Tracking must not interrupt contact actions. */}
  };

  // A phone or WhatsApp click is an intent signal, not a delivered enquiry.
  // Delegation also covers the WhatsApp fallback inserted after a failed form.
  document.addEventListener('click',event=>{
    const link=event.target?.closest?.('a[href]');
    if(!link) return;

    let destination;
    try{ destination=new URL(link.href,window.location.href); }
    catch(urlError){ return; }

    let eventName='';
    if(destination.protocol==='tel:' && destination.pathname.replace(/\D/g,'')==='918278416000'){
      eventName='click_phone';
    }else if(destination.protocol==='https:' && destination.hostname==='wa.me' &&
             destination.pathname==='/918278416000'){
      eventName='click_whatsapp';
    }
    if(!eventName) return;

    let placement='content';
    if(link.closest('.form-status')) placement='form_fallback';
    else if(link.closest('.mobilebar')) placement='mobile_bar';
    else if(link.closest('.utility')) placement='utility';
    else if(link.closest('.footer,footer')) placement='footer';
    else if(link.classList.contains('wa')) placement='floating_button';
    else if(link.closest('.header')) placement='header';

    // Do not send link URLs/text: the fallback URL can contain enquiry details.
    trackContactEvent(eventName,{
      event_category:'Website Contact',
      contact_placement:placement
    });
  });

  const menuButton=document.querySelector('.menuBtn');
  const nav=document.querySelector('.nav');

  if(menuButton&&nav){
    menuButton.setAttribute('aria-expanded','false');
    menuButton.addEventListener('click',()=>{
      const open=nav.classList.toggle('open');
      menuButton.setAttribute('aria-expanded',String(open));
    });
  }

  // Make the company portal available site-wide without duplicating header markup on every page.
  if(nav && !nav.querySelector('[data-totem-portal]')){
    const portal=document.createElement('a');

    portal.href='https://crm.totemservices.org/login';
    portal.className='portalLink';
    portal.target='_blank';
    portal.rel='noopener noreferrer';
    portal.dataset.totemPortal='1';
    portal.textContent='Portal';

    const book=nav.querySelector('a.btn[href="/book-consultation/"]');

    if(book){
      nav.insertBefore(portal,book);
    }else{
      nav.appendChild(portal);
    }
  }

  // Website enquiry forms
  document.querySelectorAll('.leadform').forEach(form=>{

    const submit=form.querySelector('button[type="submit"]');
    const originalLabel=submit ? submit.textContent : '';
    const started=form.querySelector('[name="started_at"]');
    let submitting=false;

    // Submission references are kept only in this form's memory/hidden field.
    // Unchanged failed requests retain their reference; edited payloads get a new one.
    let submissionInput=form.querySelector('[name="SubmissionId"]');
    if(!submissionInput){
      submissionInput=document.createElement('input');
      submissionInput.type='hidden';
      submissionInput.name='SubmissionId';
      form.appendChild(submissionInput);
    }
    const receiptFields=['Name','Business','Phone','Email','City','Industry','Service','Budget','Challenge','FormType',
      ...campaignKeys.map(key=>'UTM_'+key)];
    let attemptedPayload=null, attemptProfile=null;
    const newSubmissionId=()=>{
      try{
        if(typeof window.crypto?.randomUUID==='function') return window.crypto.randomUUID();
        if(typeof window.crypto?.getRandomValues==='function'){
          const bytes=window.crypto.getRandomValues(new Uint8Array(16));
          bytes[6]=(bytes[6]&15)|64;
          bytes[8]=(bytes[8]&63)|128;
          const hex=Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('');
          return [hex.slice(0,8),hex.slice(8,12),hex.slice(12,16),hex.slice(16,20),hex.slice(20)].join('-');
        }
      }catch(randomError){ /* Default SMTP forms still work without an outbox. */ }
      return '';
    };
    const resetSubmission=()=>{
      attemptedPayload=null;
      attemptProfile=null;
      submissionInput.value=newSubmissionId();
    };
    resetSubmission();

    // Initialise every form, including the visitor's first submission.
    if(started) started.value=Math.floor(Date.now()/1000);

    // Keep campaign labels available when a visitor reaches a form from another page.
    const applyCampaignFields=()=>{
      for(const key of campaignKeys){
        const value=fresh() ? fields[key] : '';
        if(!value){
          form.querySelector('[name="UTM_'+key+'"]')?.remove();
          continue;
        }
        let input=form.querySelector(`[name="UTM_${key}"]`);
        if(!input){
          input=document.createElement('input');
          input.type='hidden';
          input.name='UTM_'+key;
          form.appendChild(input);
        }
        input.value=value;
      }
    };
    applyCampaignFields();
    window.addEventListener('pageshow',event=>{if(event.persisted)applyCampaignFields();});

    form.addEventListener('submit',async e=>{

      e.preventDefault();

      if(submitting) return;

      if(!form.checkValidity()){
        form.reportValidity();
        return;
      }

      let status=form.querySelector('.form-status');

      if(!status && submit){
        status=document.createElement('div');
        status.className='form-status wide';
        status.setAttribute('role','status');
        status.setAttribute('aria-live','polite');
        submit.insertAdjacentElement('afterend',status);
      }

      applyCampaignFields();
      const fd=new FormData(form);
      // A retry of the same request keeps the original receipt and attribution
      // across expiry. Never attach that source to an edited or a new enquiry.
      const details=JSON.stringify(receiptFields.filter(k=>!k.startsWith('UTM_')).map(k=>String(fd.get(k)??'')));
      if(attemptProfile && attemptProfile.details===details && attemptProfile.time===captured &&
         !fresh() && slot(fields)===attemptProfile.entry){
        for(const key of profileKeys)fd.set('UTM_'+key,fields[key]);
      }
      const submittedEntry=slot(Object.fromEntries(profileKeys.map(k=>[k,fd.get('UTM_'+k)])));
      attemptProfile=submittedEntry?{details,time:captured,entry:submittedEntry}:null;
      const payload=JSON.stringify(receiptFields.map(key=>String(fd.get(key) ?? '').replace(/\r\n?/g,'\n').trim()));
      if(attemptedPayload!==null && attemptedPayload!==payload) submissionInput.value=newSubmissionId();
      attemptedPayload=payload;
      fd.set('SubmissionId',submissionInput.value);
      const honeypotFilled=Boolean(fd.get('website'));
      const requestedFormType=form.querySelector('[name="FormType"]')?.value;
      const formType=['contact','consultation','proposal'].includes(requestedFormType) ? requestedFormType : 'contact';

      // Outbound-link analytics may record URLs automatically. Keep enquiry
      // details out of this link; the visitor can share them inside WhatsApp.
      const waUrl='https://wa.me/918278416000?text='+
        encodeURIComponent('Hello Totem, I would like help with my website enquiry.');

      const setStatus=(type,message,whatsApp=false)=>{

        if(!status) return;

        if(!type){
          status.className='form-status wide';
          status.textContent='';
          return;
        }

        status.className=`form-status wide show ${type}`;
        status.textContent=message;
        if(whatsApp){
          const link=document.createElement('a');
          link.href=waUrl;
          link.target='_blank';
          link.rel='noopener noreferrer';
          link.textContent='Continue on WhatsApp →';
          status.appendChild(document.createTextNode(' '));
          status.appendChild(link);
        }
      };

      submitting=true;
      form.setAttribute('aria-busy','true');

      if(submit){
        submit.disabled=true;
        submit.textContent='Sending…';
      }

      setStatus('', '');

      try{

        const action=form.getAttribute('action') || '/api/contact.php';

        const response=await fetch(action,{
          method:'POST',
          headers:{
            'Accept':'application/json'
          },
          body:fd
        });

        const data=await response.json().catch(()=>({}));

        if(response.status===409 || response.status===422 || response.status===429){
          setStatus('error',typeof data.message==='string' ? data.message : 'Please check your details and try again.');
          return;
        }

        if(!response.ok || data.ok!==true){
          throw new Error('Unable to confirm delivery');
        }

        setStatus(
          'success',
          'Thank you. Your enquiry has been sent to the Totem team. We will contact you shortly.'
        );

        form.reset();
        resetSubmission();

        if(started){
          started.value=Math.floor(Date.now()/1000);
        }

        // Tracking failures must never turn a delivered enquiry into a failure message.
        if(!honeypotFilled){
          trackContactEvent('generate_lead',{
              event_category:'Website Enquiry',
              form_type:formType
          },submittedEntry);

          try{
            if(typeof fbq==='function') fbq('track','Lead');
          }catch(trackingError){ /* Enquiry already delivered. */ }
        }

      }catch(err){

        setStatus(
          'error',
          'We could not confirm delivery right now. You can contact us on WhatsApp.',
          true
        );

      }finally{

        submitting=false;
        form.setAttribute('aria-busy','false');

        if(submit){
          submit.disabled=false;
          submit.textContent=originalLabel;
        }
      }

    });

  });


  // Work / portfolio filters
  const workFilter=document.querySelector(
    '.filter[aria-label="Portfolio filters"]'
  );

  const workItems=document.querySelectorAll(
    '.reelcard[data-category]'
  );

  const workEmpty=document.querySelector('.work-empty');

  if(workFilter && workItems.length){

    const pills=workFilter.querySelectorAll('[data-filter]');

    const applyWorkFilter=(filter)=>{

      let visibleCount=0;

      workItems.forEach(item=>{

        const categories=(item.dataset.category || '')
          .toLowerCase()
          .split(/\s+/)
          .filter(Boolean);

        const show=
          filter==='all' ||
          categories.includes(filter);

        item.hidden=!show;

        if(show){

          visibleCount++;

        }else{

          const video=item.querySelector('video');

          if(video){
            video.pause();
          }

        }

      });

      pills.forEach(pill=>{

        const active=pill.dataset.filter===filter;

        pill.classList.toggle('active',active);

        pill.setAttribute(
          'aria-pressed',
          active ? 'true' : 'false'
        );

      });

      if(workEmpty){
        workEmpty.hidden=visibleCount!==0;
      }

    };

    pills.forEach(pill=>{

      pill.addEventListener('click',()=>{

        applyWorkFilter(pill.dataset.filter);

      });

    });

    applyWorkFilter('all');

  }

});

