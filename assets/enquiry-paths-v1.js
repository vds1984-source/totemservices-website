/* Only fixed topic codes and editorial identifiers enter analytics.
   Neither the form payload nor the query string is forwarded here. */
(() => {
  'use strict';
  const hints = new Map([
  [
    "local",
    "Which service and town matter most? We’ll look at what a nearby customer sees before calling."
  ],
  [
    "search",
    "Bring a search phrase and one service page or Google Business Profile. We’ll check whether a customer can find the right location and contact details."
  ],
  [
    "area",
    "Tell us the towns you serve and where unwanted enquiries come from. We’ll compare the campaign area with your actual coverage."
  ],
  [
    "followup",
    "Bring a website or profile. We’ll trace one path from a tap to the person responsible for calling back."
  ],
  [
    "shoot",
    "Tell us what you need to show, where we can film and where the finished work will appear."
  ],
  [
    "admissions",
    "Tell us the campus, intake and area you serve. We’ll discuss a route from a parent’s question to a campus visit."
  ],
  [
    "clinic",
    "Tell us the department and service area. We’ll review the public contact route with your front desk in mind. Please leave out patient details."
  ],
  [
    "agency",
    "Bring your agency website, the type of project and your target date. Please keep client names and access details private."
  ],
  [
    "campaign",
    "Bring an example of content you can use. We’ll discuss how to connect it to an ad, a page and a follow-up plan."
  ]
]);
  const send = (event, fields) => {
    try {
      if (typeof window.gtag === 'function') window.gtag('event', event, fields);
    } catch (_) { /* Navigation and forms never depend on analytics. */ }
  };
  const field = document.getElementById('enquiry-service');
  const brief = document.getElementById('tt-brief');
  if (field && brief) {
    const code = new URLSearchParams(window.location.search).get('focus');
    const options = Array.from(field.options);
    const initial = hints.has(code) && options.find(o => o.dataset.focus === code);
    if (initial && !field.value) {
      initial.defaultSelected = true;
      field.value = initial.value;
    }
    const update = () => {
      const option = field.selectedOptions[0];
      brief.textContent = hints.get(option?.dataset.focus) || '';
    };
    update();
    field.addEventListener('change', update);
    field.form?.addEventListener('reset', () => window.setTimeout(update, 0));
    window.addEventListener('pageshow', update);
  }
  const optional = document.querySelector('.tt-form details');
  optional?.addEventListener('invalid', () => { optional.open = true; }, true);
  document.addEventListener('click', e => {
    const action = e.target.closest?.('a[data-tt-action]')?.dataset.ttAction;
    if (action && /^[a-z_]{3,32}$/.test(action)) send('totem_route_click', {route_id:action});
  });
  document.querySelectorAll('video[data-tt-reel]').forEach(video => {
    video.addEventListener('playing', () => send('totem_reel_play', {reel_id: video.dataset.ttReel}), {once:true});
  });
})();
