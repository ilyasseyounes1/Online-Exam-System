/**
 * EXAM-12: save answers as the student works.
 *
 * Each question (fieldset[data-question]) saves itself with PUT data-save-url
 * as soon as a choice changes. The server keeps one answer per question, so
 * the last save wins and a refresh shows the saved choices again.
 *
 *   change ─► wait 300 ms (a few quick clicks = one request)
 *          ─► PUT { choice_ids: [...] }
 *               200 → "Saved"
 *               409 → time is up on the server → reload (the server redirects)
 *               422 → show the server's message
 *               419 → session expired → ask to reload
 *               network error / 5xx / 429 → retry 1 s, 2 s, 4 s, 8 s, then wait to be online
 */

const DEBOUNCE_MS = 300;
const RETRY_DELAYS_MS = [1000, 2000, 4000, 8000];

const pending = new Set(); // questions with unsaved changes

function setupQuestion(fieldset, csrfToken, onPendingChange) {
    const url = fieldset.dataset.saveUrl;
    const status = fieldset.querySelector('[data-save-status]');

    let debounceId = null;
    let inFlight = false;
    let dirty = false; // changed again while a request was running
    let attempt = 0;

    const show = (text, kind = '') => {
        if (!status) return;
        status.textContent = text;
        status.dataset.state = kind;
    };

    const selectedIds = () =>
        [...fieldset.querySelectorAll('input:checked')].map((input) => Number(input.value));

    async function send() {
        if (inFlight) {
            dirty = true;
            return;
        }
        inFlight = true;
        dirty = false;
        show('Saving…', 'saving');

        let response;
        try {
            response = await fetch(url, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ choice_ids: selectedIds() }),
                credentials: 'same-origin',
                keepalive: true,
            });
        } catch {
            response = null; // offline or the server did not answer
        }
        inFlight = false;

        if (response?.ok) {
            attempt = 0;
            if (dirty) return send(); // the student changed it meanwhile: send the latest
            pending.delete(fieldset);
            onPendingChange();
            show('Saved', 'saved');
            return;
        }

        if (response?.status === 409) {
            pending.clear();
            onPendingChange();
            show('Time is up. This answer was not saved.', 'error');
            window.location.reload(); // the server sends the student back to My Exams
            return;
        }

        if (response?.status === 419) {
            show('Your session expired. Reload the page to keep saving.', 'error');
            return;
        }

        if (response?.status === 422) {
            const body = await response.json().catch(() => ({}));
            show(body.message || 'This answer could not be saved.', 'error');
            return;
        }

        // Network error, 5xx or 429: try again a few times, then when back online.
        if (attempt < RETRY_DELAYS_MS.length) {
            show('Not saved yet. Retrying…', 'error');
            setTimeout(send, RETRY_DELAYS_MS[attempt++]);
        } else {
            attempt = 0;
            show('Not saved. Check your connection; it will retry when you are back online.', 'error');
            window.addEventListener('online', send, { once: true });
        }
    }

    fieldset.addEventListener('change', () => {
        pending.add(fieldset);
        onPendingChange();
        show('Saving…', 'saving');
        clearTimeout(debounceId);
        debounceId = setTimeout(send, DEBOUNCE_MS);
    });
}

const form = document.querySelector('[data-exam-form]');

if (form) {
    const csrfToken = form.querySelector('input[name="_token"]')?.value ?? '';
    const submitButton = document.querySelector('[data-submit-exam]');
    const updateSubmitButton = () => {
        if (submitButton) submitButton.disabled = pending.size > 0;
    };

    form.querySelectorAll('[data-question]').forEach((fieldset) =>
        setupQuestion(fieldset, csrfToken, updateSubmitButton)
    );
    updateSubmitButton();

    // Warn before leaving the page while an answer is still unsaved.
    window.addEventListener('beforeunload', (event) => {
        if (pending.size > 0) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

}
