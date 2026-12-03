import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createConfirmationTimer } from '../../public/assets/js/confirmation.js';

test('dismisses once after five seconds', ({ mock }) => {
    mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    const elapsed = mock.fn();
    const timer = createConfirmationTimer(elapsed);

    timer.restart(false);
    mock.timers.tick(4999);
    assert.equal(elapsed.mock.callCount(), 0);
    mock.timers.tick(1);
    mock.timers.tick(5000);
    assert.equal(elapsed.mock.callCount(), 1);
});

test('pauses with the remaining time and resumes once', ({ mock }) => {
    mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    const elapsed = mock.fn();
    const timer = createConfirmationTimer(elapsed);

    timer.restart(false);
    mock.timers.tick(2000);
    timer.pause();
    timer.pause();
    mock.timers.tick(7000);
    assert.equal(elapsed.mock.callCount(), 0);
    timer.resume();
    mock.timers.tick(2999);
    timer.resume();
    assert.equal(elapsed.mock.callCount(), 0);
    mock.timers.tick(1);
    assert.equal(elapsed.mock.callCount(), 1);
});

test('a new confirmation resets the timer even when paused', ({ mock }) => {
    mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    const elapsed = mock.fn();
    const timer = createConfirmationTimer(elapsed);

    timer.restart(false);
    mock.timers.tick(4000);
    timer.restart(true);
    mock.timers.tick(7000);
    assert.equal(elapsed.mock.callCount(), 0);
    timer.resume();
    mock.timers.tick(4999);
    assert.equal(elapsed.mock.callCount(), 0);
    mock.timers.tick(1);
    assert.equal(elapsed.mock.callCount(), 1);
});

test('manual dismissal cancels any pending timeout', ({ mock }) => {
    mock.timers.enable({ apis: ['Date', 'setTimeout'] });
    const elapsed = mock.fn();
    const timer = createConfirmationTimer(elapsed);

    timer.restart(false);
    mock.timers.tick(1000);
    timer.cancel();
    timer.resume();
    mock.timers.tick(7000);
    assert.equal(elapsed.mock.callCount(), 0);
});
