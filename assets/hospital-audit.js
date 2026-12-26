(() => {
  'use strict';
  const form = document.getElementById('audit-form');
  if (!form) return;
  const button = form.querySelector('button[type="submit"]');
  const status = document.getElementById('status');
  const receipt = document.getElementById('receipt');
  const mobile = form.elements.Phone;
  const original = button.textContent;
  const params = new URLSearchParams(location.search);
  let submitting = false;
  let requested = false;
  const profile = () => typeof window.totemProfileEntry === 'function' ? window.totemProfileEntry() : '';
  const track = (action, entry = profile()) => {
    try {
      const fields = { form_type:'business_audit' };
      if (entry === 'website' || entry === 'appointment') fields.profile_entry = entry;
      if (typeof window.gtag === 'function') window.gtag('event', action, fields);
    } catch { /* Contact remains available if analytics is blocked. */ }
  };
  form.elements.started_at.value = String(Math.floor(Date.now()/1000));
  form.addEventListener('input', () => { status.textContent = ''; });
  form.addEventListener('focusin', () => track('audit_start'), { once:true });
  const cleanMobile = () => {
    const raw = mobile.value.trim().replace(/[ -]/g,'');
    const match = /^(?:(?:\+?91)|0)?([6-9][0-9]{9})$/.exec(raw);
    const valid = match && !/^([0-9])\1{9}$/.test(match[1]) && !['9876543210','9876543211','8278416000'].includes(match[1]);
    mobile.setCustomValidity(valid ? '' : 'Enter your 10-digit Indian WhatsApp mobile number.');
    return valid ? '+91'+match[1] : '';
  };
  mobile.addEventListener('input', () => mobile.setCustomValidity(''));
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (submitting || requested) return;
    const number = cleanMobile();
    if (!form.reportValidity() || !number) return;
    const data = new FormData(form);
    const entry = data.get('UTM_campaign') === 'gbp_kurukshetra' ? data.get('UTM_content') : '';
    // Only the shared handler may write a Business Profile touch.
    const reserved = [...params].some(([k,v]) =>
      k.toLowerCase() === 'utm_campaign' && v.trim().toLowerCase() === 'gbp_kurukshetra');
    data.set('Phone', number);
    for (const key of ['source','medium','campaign','content','term']) {
      if (reserved || entry) break;
      const val = params.get('utm_'+key);
      if (val && /^[\w.-]{1,100}$/.test(val)) data.set('UTM_'+key,val);
    }
    submitting = true;
    button.disabled = true;
    button.textContent = 'Preparing your reference…';
    form.setAttribute('aria-busy','true');
    status.textContent = '';
    try {
      const response = await fetch(form.action, {method:'POST',headers:{Accept:'application/json'},body:data});
      const result = await response.json();
      if (!response.ok || result.ok !== true || !/^HA-[A-F0-9]{12}$/.test(result.reference || '')) {
        status.textContent = response.ok ? 'Please call Totem on +91 82784 16000 to check your request.' :
          (result.message || 'Please check your details or call Totem on +91 82784 16000.');
        status.focus();
        return;
      }
      requested = true;
      document.getElementById('reference').textContent = result.reference;
      const send = document.getElementById('send');
      // No reference or phone in analytics, browser storage, page URLs or click events.
      const message = 'Please confirm my Totem hospital audit request '+result.reference;
      const link = 'https://wa.me/918278416000?text=' + encodeURIComponent(message);
      send.addEventListener('click', () => window.open(link, '_blank', 'noopener,noreferrer'));
      send.addEventListener('click', () => track('audit_chat_open'), {once:true});
      form.reset();
      document.getElementById('entry').hidden = true;
      receipt.hidden = false;
      receipt.focus();
      track('audit_pending',entry);
    } catch {
      status.textContent = 'We could not confirm delivery. Please call +91 82784 16000 before trying again.';
      status.focus();
    } finally {
      submitting = false;
      button.disabled = requested;
      button.textContent = original;
      form.removeAttribute('aria-busy');
    }
  });
})();
