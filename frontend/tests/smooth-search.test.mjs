import test from 'node:test';
import assert from 'node:assert/strict';
import { shouldHideLoader } from '../src/utils/requestFeedback.js';
import { beginLatestRequest, cancelLatestRequest } from '../src/utils/latestRequest.js';

test('query-based searches, filters and pages never use a blocking loader', () => {
  for (const request of [
    {url:'/invoices', params:{patient_name:'أحمد', page:1}},
    {url:'/tests', params:{search:'CBC',include_groups:1}},
    {url:'/super-admin/labs', params:{search:''}},
    {url:'/invoices?patient_name=123'},
    {url:'/referrals/search',params:new URLSearchParams({name:'طبيب'})},
    {url:'/patients/search-name', method:'post'},
  ]) assert.equal(shouldHideLoader(request), true);
});
test('writes, initial reads and explicit blocking actions retain their feedback', () => {
  for (const request of [
    {url:'/invoices'}, {url:'/patients'},
    {url:'/invoices/create',method:'post',params:{source:'form'}},
    {url:'/patients/update',method:'post'},
    {url:'/invoices/update',method:'put'},
    {url:'/invoices/delete',method:'delete'},
    {url:'/invoices',params:{patient_name:'a'},loader:'blocking'},
  ]) assert.equal(shouldHideLoader(request), false);
  assert.equal(shouldHideLoader({url:'/example',loader:'silent'}),true);
});
test('latest search cancels old work, including a pending debounce', async () => {
  const owner={}; const old=beginLatestRequest(owner,'search'); const waiting=old.delay(1000);
  const current=beginLatestRequest(owner,'search');
  assert.equal(await waiting,false); assert.equal(old.signal.aborted,true);
  old.finish(); assert.equal(current.current(),true);
  assert.equal(await current.delay(1),true);
  current.finish(); assert.equal(current.current(),false);
});
test('independent components/channels do not cancel each other; clearing invalidates results', () => {
  const first={},second={};const a=beginLatestRequest(first,'list'),b=beginLatestRequest(second,'list'),c=beginLatestRequest(first,'lookup');
  cancelLatestRequest(first,'list');assert.equal(a.current(),false);assert.equal(b.current(),true);assert.equal(c.current(),true);
  b.finish();c.finish();
});

test('store action wrappers share the same cancellation channel', () => {
  const state={};const firstWrapper={$state:state},secondWrapper={$state:state};
  const old=beginLatestRequest(firstWrapper,'list');
  cancelLatestRequest(secondWrapper,'list');
  assert.equal(old.signal.aborted,true);
  const current=beginLatestRequest(secondWrapper,'list');
  old.finish();assert.equal(current.current(),true);current.finish();
});
