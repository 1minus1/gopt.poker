// Issue #7: the Matrix client keeps the event day (America/New_York) open.
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(require('path').join(__dirname, '../matrix.js'), 'utf8');
const context = vm.createContext({});
vm.runInContext(source.slice(0, source.indexOf('const els =')), context);
for (const name of ['normalizeDateValue', 'getEasternDateKey', 'isOpenMatrixDate', 'getDeltaLockedDateId', 'matrixDateIds', 'isMatrixEditable', 'isMatrixDateEditable']) {
  const match = source.match(new RegExp(`(?:async )?function ${name}\\([^]*?\\n}\\n`));
  assert(match, name);
  vm.runInContext(match[0], context);
}
const dayMs = 24 * 60 * 60 * 1000;
const key = offset => vm.runInContext(`getEasternDateKey(new Date(${Date.now() + offset * dayMs}))`, context);
const [yesterday, today, tomorrow] = [key(-1), key(0), key(1)];
const check = expr => vm.runInContext(expr, context);
assert.strictEqual(check(`isOpenMatrixDate('${today}')`), true, 'Today should be open');
assert.strictEqual(check(`isOpenMatrixDate('${tomorrow}')`), true, 'Tomorrow should be open');
assert.strictEqual(check(`!!isOpenMatrixDate('${yesterday}')`), false, 'Yesterday should be closed');
context.sameDay = { dates: [{ id: today }], responses: {} };
assert.strictEqual(check('isMatrixEditable(sameDay)'), true, 'A same-day matrix should be editable');
assert.strictEqual(check(`isMatrixDateEditable(sameDay, '${today}')`), true, 'Same-day cells should be editable');
context.lockedToday = { deltaLockedDateId: today, dates: [{ id: today }, { id: tomorrow }], responses: {} };
assert.strictEqual(check('isMatrixEditable(lockedToday)'), true, 'A matrix delta-locked to today should stay open');
context.past = { dates: [{ id: yesterday }], responses: {} };
assert.strictEqual(check('isMatrixEditable(past)'), false, 'A past-only matrix should be closed');
console.log('Matrix event-day client checks passed');
