import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const source = fs.readFileSync(new URL('../../public/crm-shop-cost-match.js', import.meta.url), 'utf8');
test('catalog picker ignores stale results, requires explicit choice and clears on editing', async () => {
  function element() {
    return {
      value: '', children: [], events: {}, dataset: {}, hidden: true, disabled: false,
      classList: { toggle() {} },
      addEventListener(name, fn) { this.events[name] = fn; },
      append(...nodes) { this.children.push(...nodes); },
      replaceChildren() { this.children = []; },
      focus() {}
    };
  }
  const query = element(), selected = element(), status = element(), results = element(), submit = element(), form = element(), picker = element();
  picker.dataset.url = '/candidates';
  picker.closest = () => form;
  picker.querySelector = s => ({'[data-cost-query]':query, 'input[name="catalog_id"]':selected, '[data-cost-status]':status, '[data-cost-results]':results}[s]);
  form.querySelector = () => submit;
  let next, pending = [];
  vm.runInNewContext(source, {
    document: { querySelectorAll: () => [picker], createElement: element },
    Intl, URLSearchParams, AbortController,
    setTimeout: fn => { next = fn; }, clearTimeout: () => { next = null; },
    fetch: url => new Promise(resolve => pending.push({url, resolve}))
  });
  assert.equal(submit.disabled, true);
  query.value = 'old'; query.events.input(); const first = next();
  query.value = 'GP'; query.events.input(); const second = next();
  assert.equal(pending[1].url, '/candidates?q=GP');
  const item = {id: 42, name: 'GP Super', unit: 'шт.', balance: 96, after: 94, available: true};
  pending[1].resolve({ok:true,json:async()=>({items:[item,{...item,id:43,available:false}],more:false})});
  await second;
  assert.equal(results.children.length,2);
  assert.equal(results.children[1].disabled,true);
  pending[0].resolve({ok:true,json:async()=>({items:[],more:false})});
  await first;
  assert.equal(results.children.length,2);
  assert.equal(submit.disabled,true);
  results.children[0].events.click();
  assert.equal(selected.value,42);
  assert.equal(submit.disabled,false);
  assert.match(status.textContent,/96 → 94/);
  query.value='GP AAA'; query.events.input();
  assert.equal(selected.value,'');
  assert.equal(submit.disabled,true);
  let prevented=false;
  form.events.submit({preventDefault(){prevented=true;}});
  assert.equal(prevented,true);
});
