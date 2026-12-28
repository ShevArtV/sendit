// Событие si:orderfields:fill: отмена оставляет форму нетронутой, без отмены форма заполняется.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

const dir = new URL('../back/assets/components/sendit/js/web/modules/', import.meta.url);
const base = 'data:text/javascript,' + encodeURIComponent('export class Base {}');
const source = readFileSync(process.env.ORDERFIELDS_JS || new URL('orderfields.js', dir), 'utf8').replace("'./base.js'", `'${base}'`);
const {OrderFields} = await import('data:text/javascript,' + encodeURIComponent(source));

const run = (listener, form = true) => {
  const changes = [];
  const city = {type: 'text', value: 'Омск', dispatchEvent: () => changes.push('city')};
  const formEl = {querySelectorAll: selector => (selector === '[name="city"]' ? [city] : [])};
  const events = [];
  globalThis.CSS = {escape: String};
  globalThis.document = new EventTarget();
  document.querySelector = () => (form ? formEl : null);
  document.addEventListener('si:orderfields:fill', e => { events.push(e); listener?.(e); });
  const module = new OrderFields();
  module.config = {rootSelector: '#msOrder', successEvent: 'si:send:success'};
  module.initialize();
  document.dispatchEvent(new CustomEvent('si:send:success', {detail: {result: {data: {orderFields: {city: 'Тверь'}}}}}));
  return {city: city.value, changes, events, formEl};
};

const plain = run();
assert.equal(plain.city, 'Тверь');
assert.deepEqual(plain.changes, ['city']);
assert.equal(plain.events.length, 1);
assert.deepEqual(plain.events[0].detail.fields, {city: 'Тверь'});
assert.equal(plain.events[0].detail.form, plain.formEl);
assert.equal(plain.events[0].cancelable, true);

const cancelled = run(e => e.preventDefault());
assert.equal(cancelled.city, 'Омск');
assert.deepEqual(cancelled.changes, []);

const edited = run(e => { e.detail.fields.city = 'Клин'; });
assert.equal(edited.city, 'Клин');

assert.equal(run(null, false).events.length, 0);
console.log('orderfields.mjs OK');
