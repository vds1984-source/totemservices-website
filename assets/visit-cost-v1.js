/* Aggregate counts only. No submission, storage, tracking or network requests. */
(() => {
  'use strict';
  const box = document.getElementById('visit-cost');
  if (!box) return;
  const fields = Array.from(box.querySelectorAll('input'));
  const result = box.querySelector('output');
  const inr = new Intl.NumberFormat('en-IN', {
    style: 'currency', currency: 'INR', maximumFractionDigits: 2, minimumFractionDigits: 0
  });
  function calculate() {
    const values = fields.map(field => field.valueAsNumber);
    if (fields.some(field => field.value === '' || !field.validity.valid) ||
        values.some(n => !Number.isFinite(n) || n < 0)) {
      result.textContent = 'Enter the spend and three counts. Use whole numbers for people and zero for a confirmed zero.';
      return;
    }
    const [cost, enquiries, bookings, visits] = values;
    if (visits > bookings || bookings > enquiries) {
      result.textContent = 'Use one group of people. Visits cannot exceed bookings, and bookings cannot exceed qualified enquiries.';
      return;
    }
    const per = count => count ? inr.format(cost / count) : 'unavailable';
    result.textContent = 'Per qualified enquiry ' + per(enquiries) + ' · Per booking ' +
      per(bookings) + ' · Per attended visit ' + per(visits) + '. ' +
      (bookings ? (100 * visits / bookings).toFixed(1) + '% of booked people attended.' :
        'No bookings recorded.');
  }
  fields.forEach(field => field.addEventListener('input', calculate));
  box.querySelector('button').addEventListener('click', () => {
    for (const field of fields) field.value = field.defaultValue;
    calculate();
    fields[0].focus();
  });
  calculate();
})();
