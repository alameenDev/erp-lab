import test from 'node:test';
import assert from 'node:assert/strict';
import { cbcRangeFlag, cbcDisplayPosition, cbcVisualHtml } from '../src/utils/cbcVisualReport.js';

test('CBC arrows use the saved interval and preserve inclusive boundaries', () => {
  for (const range of ['4 to 10', '4 - 10', '4–10', '4—10']) {
    assert.equal(cbcRangeFlag('14.25', range).symbol, '↑');
    assert.equal(cbcRangeFlag('3.00', range).symbol, '↓');
    for (const value of ['4', '6.20', '10']) assert.equal(cbcRangeFlag(value, range).state, 'normal');
  }
  assert.equal(cbcRangeFlag('0', '1-3').state, 'low');
  assert.equal(cbcRangeFlag('-3', '-2 - -1').state, 'low');
  assert.equal(cbcRangeFlag('2e3', '1e3-1.5e3').state, 'high');
  assert.equal(cbcRangeFlag('5', '<5').state, 'high');
  assert.equal(cbcRangeFlag('5', '≤5').state, 'normal');
  assert.equal(cbcRangeFlag('5', '>5').state, 'low');
  assert.equal(cbcRangeFlag('5', '>=5').state, 'normal');
});
test('ambiguous/missing/non-numeric ranges and qualified results are not classified', () => {
  for (const [value, range] of [['', '1-5'], [null, '1-5'], ['>10', '1-5'], ['5 H', '1-5'], ['5', ''], ['5', 'adult: 1-5'], ['5', '10-4'], ['5', 'male 4-10 female 3-9'], ['1e999', '1-5'], ['5', '0-1e999']]) {
    assert.equal(cbcRangeFlag(value, range).state, 'unknown');
    assert.equal(cbcRangeFlag(value, range).position, undefined);
  }
  assert.equal(cbcRangeFlag('5', '<10').position, undefined);
  assert.equal(cbcRangeFlag('5', '5-5').position, null);
  assert.equal(cbcRangeFlag('-100', '4-10').position, 0);
  assert.equal(cbcRangeFlag('100', '4-10').position, 100);
});
test('three-part and five-part device codes sort by cell family without conflating aliases', () => {
  assert.deepEqual(cbcDisplayPosition('LYMR'), cbcDisplayPosition('LYM%'));
  assert.deepEqual(cbcDisplayPosition('RDWA'), cbcDisplayPosition('RDW-SD'));
  assert.equal(cbcDisplayPosition('NE#').group, 0);
  assert.equal(cbcDisplayPosition('HGB').group, 1);
  assert.equal(cbcDisplayPosition('P-LCC').group, 2);
  assert.equal(cbcDisplayPosition('Unknown').group, 3);
  assert.ok(cbcDisplayPosition('LYMR').rank < cbcDisplayPosition('LYMA').rank);
});
test('ordinary custom templates are unchanged', () => {
  const html = '<h3>CBC</h3><table>custom content</table>';
  assert.equal(cbcVisualHtml(html, { name: 'CBC', content: {} }), html);
});
