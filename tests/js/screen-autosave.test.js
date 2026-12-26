const { create } = require('../../scripts/screen-autosave.js');

function harness(opts = {}) {
  let clock = 0;
  let timers = [];
  let value = 'a';
  const saves = [];
  const states = [];
  const api = create({
    snapshot: () => value,
    idleMs: 3000,
    maxWaitMs: 30000,
    now: () => clock,
    setTimeout: (fn, ms) => { const t = { fn, at: clock + ms }; timers.push(t); return t; },
    clearTimeout: (t) => { timers = timers.filter((x) => x !== t); },
    onState: (s) => states.push(s),
    save: (state, reason, done) => saves.push({ state, reason, done }),
    ...opts,
  });
  return {
    api, saves, states,
    set(v) { value = v; api.changed(); },
    advance(ms) {
      clock += ms;
      for (;;) {
        const due = timers.filter((t) => t.at <= clock).sort((x, y) => x.at - y.at)[0];
        if (!due) break;
        timers = timers.filter((t) => t !== due);
        due.fn();
      }
    },
  };
}

describe('screen autosave', () => {
  test('saves a few seconds after typing stops', () => {
    const h = harness();
    h.set('ab');
    h.advance(2000);
    h.set('abc');
    h.advance(2999);
    expect(h.saves).toHaveLength(0);
    h.advance(1);
    expect(h.saves).toHaveLength(1);
    expect(h.saves[0]).toMatchObject({ state: 'abc', reason: 'auto' });
    h.saves[0].done(true);
    expect(h.api.isDirty()).toBe(false);
    expect(h.states[h.states.length - 1]).toBe('saved');
  });

  test('saves at least every maxWait while typing continues', () => {
    const h = harness();
    for (let i = 0; i < 20; i++) { h.set('x' + i); h.advance(2000); }
    expect(h.saves.length).toBeGreaterThanOrEqual(1);
    expect(h.saves[0].reason).toBe('auto');
  });

  test('typing back to the saved text cancels the save', () => {
    const h = harness();
    h.set('ab');
    h.set('a');
    h.advance(5000);
    expect(h.saves).toHaveLength(0);
  });

  test('changes made during a save are saved after it', () => {
    const h = harness();
    h.set('ab');
    h.advance(3000);
    h.set('abc');
    expect(h.saves).toHaveLength(1);
    h.saves[0].done(true);
    h.advance(3000);
    expect(h.saves).toHaveLength(2);
    expect(h.saves[1].state).toBe('abc');
  });

  test('flush saves at once, even with no changes, and reports back', () => {
    const h = harness();
    const done = jest.fn();
    h.api.flush(done);
    expect(h.saves).toHaveLength(1);
    expect(h.saves[0].reason).toBe('manual');
    h.saves[0].done(true);
    expect(done).toHaveBeenCalledWith(true);
  });

  test('flushIfDirty skips the save when nothing changed', () => {
    const h = harness();
    const done = jest.fn();
    h.api.flushIfDirty(done);
    expect(h.saves).toHaveLength(0);
    expect(done).toHaveBeenCalledWith(true);
  });

  test('a network failure retries later; a check failure waits for the next change', () => {
    const h = harness();
    h.set('ab');
    h.advance(3000);
    h.saves[0].done(false, true);
    expect(h.states[h.states.length - 1]).toBe('error');
    h.advance(30000);
    expect(h.saves).toHaveLength(2);
    h.saves[1].done(false, false);
    h.advance(60000);
    expect(h.saves).toHaveLength(2);
    h.set('abc');
    h.advance(3000);
    expect(h.saves).toHaveLength(3);
  });

  test('stop cancels a pending save', () => {
    const h = harness();
    h.set('ab');
    h.api.stop();
    h.advance(60000);
    expect(h.saves).toHaveLength(0);
  });

  test('waits for a picture still uploading, then saves what is there by then', async () => {
    let arrived;
    let waiting = new Promise((resolve) => { arrived = resolve; });
    const h = harness({ hold: () => waiting });
    const closed = jest.fn();
    h.set('words + blob');
    h.api.flushIfDirty(closed);
    expect(h.saves).toHaveLength(0);
    h.set('words + address');
    waiting = null;
    arrived();
    await Promise.resolve();
    expect(h.saves.map((s) => s.state)).toEqual(['words + address']);
    expect(closed).not.toHaveBeenCalled();
    h.saves[0].done(true);
    expect(closed).toHaveBeenCalledWith(true);
  });
});
