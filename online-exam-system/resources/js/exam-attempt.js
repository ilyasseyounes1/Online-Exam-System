/**
 * EXAM-30: exam countdown.
 *
 * The server sends the seconds left (data-seconds-remaining), computed from the
 * deadline saved in EXAM-9. The countdown uses the browser's monotonic clock
 * (performance.now), so a wrong clock on the student's PC does not change it.
 * A refresh asks the server again, so the countdown never restarts from the top.
 *
 * This is only the display: the server refuses the attempt after the deadline
 * whatever the browser does.
 */

const WARNING_SECONDS = 5 * 60;
const DANGER_SECONDS = 60;
const REDIRECT_DELAY_MS = 3000;

export function formatRemaining(totalSeconds) {
    const seconds = Math.max(0, Math.floor(totalSeconds));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    const pad = (n) => String(n).padStart(2, '0');

    return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
}

export function timerState(seconds) {
    if (seconds <= DANGER_SECONDS) return 'danger';
    if (seconds <= WARNING_SECONDS) return 'warning';
    return 'normal';
}

function startExamTimer(timer) {
    const display = timer.querySelector('[data-timer-display]');
    const announce = timer.querySelector('[data-timer-announce]');
    const form = document.querySelector('[data-exam-form]');
    const expiredPanel = document.querySelector('[data-timer-expired]');
    const csrfToken = form?.querySelector('input[name="_token"]')?.value ?? '';
    const expireUrl = timer.dataset.expireUrl;
    const expiredUrl = timer.dataset.expiredUrl;

    const initialSeconds = Number(timer.dataset.secondsRemaining) || 0;
    const endsAt = performance.now() + initialSeconds * 1000;

    let lastState = null;
    let finished = false;
    let intervalId = null;

    function setState(state) {
        if (state === lastState) return;
        timer.classList.remove('is-normal', 'is-warning', 'is-danger');
        timer.classList.add(`is-${state}`);

        // Announce only when the state changes, not every second.
        if (lastState !== null && announce) {
            if (state === 'warning') announce.textContent = '5 minutes left.';
            if (state === 'danger') announce.textContent = '1 minute left.';
        }
        lastState = state;
    }

    function finish() {
        if (finished) return;
        finished = true;
        clearInterval(intervalId);

        display.textContent = formatRemaining(0);
        setState('danger');
        if (announce) announce.textContent = 'Time is up.';

        // Lock the answers: nothing can be changed after the deadline.
        if (form) {
            form.querySelectorAll('input, select, textarea, button').forEach((el) => {
                el.disabled = true;
            });
            form.setAttribute('aria-disabled', 'true');
        }
        if (expiredPanel) expiredPanel.hidden = false;
        const submitButton = document.querySelector('[data-submit-exam]');
        if (submitButton) submitButton.disabled = true;

        const redirect = () => {
            if (expiredUrl) {
                setTimeout(() => window.location.assign(expiredUrl), REDIRECT_DELAY_MS);
            }
        };

        if (!expireUrl) {
            redirect();
            return;
        }

        fetch(expireUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        }).then((response) => {
            if (!response.ok) {
                throw new Error(`Attempt finalization failed with status ${response.status}.`);
            }
        }).catch(() => {
            if (announce) {
                announce.textContent = 'Automatic submission could not be confirmed. Your attempt will be finalized by the server.';
            }
        }).finally(redirect);
    }

    function tick() {
        const left = Math.ceil((endsAt - performance.now()) / 1000);

        if (left <= 0) {
            finish();
            return;
        }

        display.textContent = formatRemaining(left);
        setState(timerState(left));
    }

    tick();
    intervalId = setInterval(tick, 1000);

    // Browsers slow timers in background tabs: re-check as soon as the tab is back.
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !finished) tick();
    });
}

document.querySelectorAll('[data-exam-timer]').forEach(startExamTimer);
