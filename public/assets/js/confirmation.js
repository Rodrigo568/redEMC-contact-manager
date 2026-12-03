/** Runs once after five seconds of unpaused time. */
export function createConfirmationTimer(onElapsed) {
    let timeout = null;
    let remaining = null;
    let deadline;

    function cancel() {
        clearTimeout(timeout);
        timeout = null;
        remaining = null;
    }

    function pause() {
        if (timeout === null) return;
        clearTimeout(timeout);
        timeout = null;
        remaining = Math.max(0, deadline - Date.now());
    }

    function resume() {
        if (timeout !== null || remaining === null) return;
        deadline = Date.now() + remaining;
        timeout = setTimeout(() => {
            cancel();
            onElapsed();
        }, remaining);
    }

    function restart(paused) {
        cancel();
        remaining = 5000;
        if (!paused) resume();
    }

    return { restart, pause, resume, cancel };
}

export function setupConfirmation(container, announcement, returnFocus) {
    const message = container.querySelector('[data-confirmation-message]');
    const close = container.querySelector('[data-confirmation-close]');
    const timer = createConfirmationTimer(dismiss);
    let hovered = false;
    let announcementFrame;

    function isPaused() {
        return hovered || container.contains(document.activeElement);
    }

    function syncTimer() {
        if (isPaused()) timer.pause();
        else timer.resume();
    }

    function dismiss() {
        timer.cancel();
        cancelAnimationFrame(announcementFrame);
        if (container.contains(document.activeElement)) returnFocus.focus({ preventScroll: true });
        container.inert = true;
        container.dataset.open = 'false';
        announcement.textContent = '';
    }

    container.addEventListener('pointerenter', (event) => {
        if (event.pointerType === 'touch') return;
        hovered = true;
        syncTimer();
    });
    container.addEventListener('pointerleave', () => {
        hovered = false;
        syncTimer();
    });
    container.addEventListener('focusin', syncTimer);
    container.addEventListener('focusout', () => queueMicrotask(syncTimer));
    close.addEventListener('click', dismiss);

    return (text) => {
        message.textContent = text;
        container.inert = false;
        container.dataset.open = 'true';
        hovered = window.matchMedia('(hover: hover)').matches && container.matches(':hover');
        timer.restart(isPaused());
        cancelAnimationFrame(announcementFrame);
        announcement.textContent = '';
        announcementFrame = requestAnimationFrame(() => { announcement.textContent = text; });
    };
}
