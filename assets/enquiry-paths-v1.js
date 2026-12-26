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
      const entry = window.totemProfileEntry?.();
      if (entry === 'website' || entry === 'appointment') fields.profile_entry = entry;
      if (typeof window.gtag === 'function') window.gtag('event', event, fields);
    } catch (_) { /* Navigation and forms never depend on analytics. */ }
  };
  const field = document.getElementById('enquiry-service');
  const brief = document.getElementById('tt-brief');
  if (field && brief) {
    const params = new URLSearchParams(window.location.search);
    const code = params.get('focus');
    // A matching guide and focus pair offers a more specific, editable service.
    // Preserve existing Service, campaign attribution and receipt formats.
    const reviews = new Map([
      ['ads-visits', ['followup', 'Google Ads review and cost per attended visit',
        'Bring your Google Ads conversion breakdown and counts of bookings and visits. We’ll check which actions you can trace to a visit.']],
      ['clinic-reels', ['clinic', 'Clinic reels and reception follow-up',
        'Share a public reel and the question your reception desk hears most often. Please leave out patient names and records.']],
      ['campus-visits', ['admissions', 'School enquiries and campus visits',
        'Tell us the intake and one question parents ask before a visit. Please leave out family and student details.']]
    ]);
    const guide = params.get('guide');
    const review = reviews.get(guide);
    let topic = code;
    if (review && review[0] === code && field.form?.elements.namedItem('FormType')?.value === 'consultation') {
      const extra = new Option(review[1], review[1]);
      extra.dataset.focus = guide;
      field.add(extra, 1);
      hints.set(guide, review[2]);
      topic = guide;
    }
    const options = Array.from(field.options);
    const initial = hints.has(topic) && options.find(o => o.dataset.focus === topic);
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
