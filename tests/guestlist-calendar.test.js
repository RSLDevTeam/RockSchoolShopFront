const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');

const script = fs.readFileSync(require.resolve('../js/guestlist-calendar.js'), 'utf8');
const shell = `<div data-calendar-source="provider:12" data-signature="test" data-endpoint="/wp-admin/admin-ajax.php">
  <div data-calendar-content></div><p data-calendar-loading></p>
  <div data-calendar-error hidden><button>Retry</button></div>
  <a data-calendar-jump hidden></a>
</div>`;
function fragment(count) {
  return `<section data-guestlist-calendar data-default-tab="classes">
    <select data-calendar-day><option value=""></option><option value="mon">Monday</option></select>
    <select data-calendar-discipline><option value=""></option></select>
    <button data-calendar-tab="classes"></button><button data-calendar-tab="lessons"></button>
    <div data-calendar-panel="classes"></div>
    <div data-calendar-panel="lessons">
      ${'<article data-calendar-card data-day="mon"></article>'.repeat(count)}
      <div data-calendar-actions><button data-calendar-more></button></div>
    </div></section>`;
}

test('a cached page refreshes cards, keeps filter and pagination, and recovers after failure', async (t) => {
  const { window } = new JSDOM(shell, { runScripts: 'outside-only', pretendToBeVisual: true });
  t.after(() => window.close());
  const doc = window.document;
  const get = (selector) => doc.querySelector(selector);
  const visible = () => doc.querySelectorAll('[data-calendar-card]:not([hidden])').length;
  let clock = 0;
  let next;
  let requests = 0;
  window.Date.now = () => clock;
  window.setTimeout = (fn, ms) => { if (ms === 300000) next = fn; };
  const settle = () => new Promise(resolve => setImmediate(resolve));
  const expire = async () => {
    clock += 300000;
    next();
    await settle();
  };
  const responses = [
    { version: 'one', html: fragment(12) },
    { version: 'one' },
    { version: 'two', html: fragment(11) },
    null,
    { version: 'three', html: fragment(0) },
  ];
  window.fetch = async (url, options) => {
    assert.equal(url, '/wp-admin/admin-ajax.php');
    assert.equal(options.method, 'POST');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.body.get('source'), 'provider:12');
    const data = responses[requests++];
    return { ok: Boolean(data), json: async () => ({ success: true, data: { ...data, refreshIn: 300 } }) };
  };
  window.eval(script);
  await settle();
  get('[data-calendar-tab="lessons"]').click();
  get('[data-calendar-day]').value = 'mon';
  get('[data-calendar-day]').dispatchEvent(new window.Event('change'));
  assert.equal(visible(), 6);
  get('[data-calendar-more]').click();
  assert.equal(visible(), 12);
  const first = get('[data-calendar-card]');
  await expire();
  assert.equal(get('[data-calendar-card]'), first);
  await expire();
  assert.equal(visible(), 11);
  assert.equal(get('[data-calendar-day]').value, 'mon');
  assert.equal(get('[data-calendar-panel="lessons"]').hidden, false);
  await expire();
  assert.equal(get('[data-calendar-error]').hidden, false);
  assert.equal(visible(), 0);
  get('[data-calendar-error] button').click();
  await settle();
  assert.equal(requests, 5);
  assert.equal(get('[data-calendar-error]').hidden, true);
  assert.equal(get('[data-calendar-jump]').hidden, true);
  assert.ok(get('[data-guestlist-calendar]'));
});
