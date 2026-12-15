/* Keep the healthcare journey on the existing consultation receipt and analytics path. */
(() => {
  'use strict';
  const form = document.getElementById('lead-form');
  const nav = document.querySelector('.nav');
  const menu = document.querySelector('.menuBtn');
  nav?.addEventListener('click', e => {
    if (e.target.closest('a[href="#lead-form"]')) {
      nav.classList.remove('open');
      menu?.setAttribute('aria-expanded', 'false');
    }
  });
  const status = form?.querySelector('.form-status');
  const next = form?.querySelector('.hr-next');
  if (!status || !next) return;

  // site.js owns validation, receipt handling and the single confirmed lead event.
  // Offer a scheduling conversation only after a successful response.
  const sync = () => {
    next.hidden = !status.classList.contains('success');
    if (!next.hidden && status.textContent !== confirmation) status.textContent = confirmation;
  };
  const confirmation = 'We received your review request. Totem will contact you to agree a time. You can also ask for times on WhatsApp now.';
  new MutationObserver(sync).observe(status, {attributes:true, attributeFilter:['class']});
  form.addEventListener('input', () => {
    if (!next.hidden) {
      status.className = 'form-status wide';
      status.textContent = '';
      next.hidden = true;
    }
  });
})();
