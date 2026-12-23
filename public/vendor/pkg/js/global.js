const REQUIRED_MESSAGE = 'この項目は必須です。';

const sameItemInputs = (scope, item) => {
    const name = CSS.escape(item);

    return scope.querySelectorAll(`[name="${name}"], [name="${name}[]"]`);
};

document.querySelectorAll('.required-mark').forEach((mark) => {
    const forId = mark.closest('label')?.getAttribute('for');
    if (forId) {
        document.getElementById(forId)?.setAttribute('required', 'required');
    }
});

document.querySelectorAll('.invalid-feedback[data-item]').forEach((feedback) => {
    if (feedback.textContent.trim() === '') {
        return;
    }
    sameItemInputs(feedback.closest('form') ?? document, feedback.dataset.item).forEach((el) => {
        el.classList.add('is-invalid');
    });
});

const invalidModal = [...document.querySelectorAll('.modal .invalid-feedback[data-item]')]
    .find((feedback) => feedback.textContent.trim() !== '')
    ?.closest('.modal');

if (invalidModal && window.bootstrap) {
    window.bootstrap.Modal.getOrCreateInstance(invalidModal).show();
}

let firstHandled = false;
document.addEventListener('invalid', (event) => {
    const input = event.target;
    const isFirst = !firstHandled;
    if (isFirst) {
        firstHandled = true;
        setTimeout(() => {
            firstHandled = false;
        });
    }

    if (!input.name) {
        return;
    }

    const scope = input.form ?? document;
    const item = input.name.replace(/\[\]$/, '');
    const feedback = scope.querySelector(`.invalid-feedback[data-item="${CSS.escape(item)}"]`);

    sameItemInputs(scope, item).forEach((el) => {
        el.classList.add('is-invalid');
    });

    if (!feedback) {
        if (!isFirst) {
            event.preventDefault();
        }

        return;
    }

    feedback.textContent = input.validity.valueMissing ? REQUIRED_MESSAGE : input.validationMessage;

    event.preventDefault();
    if (isFirst) {
        input.focus();
    }
}, true);

document.addEventListener('input', (event) => {
    const input = event.target;
    if (!input.name || !input.classList.contains('is-invalid')) {
        return;
    }

    const scope = input.form ?? document;
    const item = input.name.replace(/\[\]$/, '');

    sameItemInputs(scope, item).forEach((el) => {
        el.classList.remove('is-invalid');
    });

    const feedback = scope.querySelector(`.invalid-feedback[data-item="${CSS.escape(item)}"]`);
    if (feedback) {
        feedback.textContent = '';
    }
});

const AJAX_FAILED_MESSAGE = '送信できませんでした。画面を読み込み直してから、もう一度お試しください。';

const busyOverlay = document.createElement('div');
busyOverlay.className = 'position-fixed top-0 start-0 w-100 h-100 d-flex justify-content-center align-items-center bg-dark bg-opacity-50';
busyOverlay.style.zIndex = '2000';
busyOverlay.innerHTML = '<div class="spinner-border text-light" role="status"><span class="visually-hidden">処理中です</span></div>';

const ajaxMessageBox = (form) => {
    let box = form.querySelector('.ajax_submit_message');
    if (!box) {
        box = document.createElement('div');
        box.className = 'alert alert-danger ajax_submit_message';
        box.hidden = true;
        (form.querySelector('.modal-body') ?? form).prepend(box);
    }

    return box;
};

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.classList.contains('ajax_submit')) {
        return;
    }

    event.preventDefault();

    const messageBox = ajaxMessageBox(form);
    messageBox.hidden = true;
    form.querySelectorAll('.invalid-feedback[data-item]').forEach((feedback) => {
        feedback.textContent = '';
    });
    form.querySelectorAll('.is-invalid').forEach((el) => {
        el.classList.remove('is-invalid');
    });

    document.body.append(busyOverlay);
    let moving = false;

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-Ajax-Form': '1',
                Accept: 'application/json',
            },
            body: new FormData(form),
        });
        const data = await response.json();

        if (response.ok && data.redirect) {
            moving = true;
            window.location.assign(data.redirect);

            return;
        }

        if (response.status === 422 && data.errors) {
            const others = [];

            Object.entries(data.errors).forEach(([item, value]) => {
                const message = Array.isArray(value) ? value[0] : value;
                const feedback = form.querySelector(`.invalid-feedback[data-item="${CSS.escape(item)}"]`);

                if (!feedback) {
                    others.push(message);

                    return;
                }

                feedback.textContent = message;
                sameItemInputs(form, item).forEach((el) => {
                    el.classList.add('is-invalid');
                });
            });

            if (others.length > 0) {
                messageBox.textContent = others.join(' ');
                messageBox.hidden = false;
            }

            return;
        }

        messageBox.textContent = AJAX_FAILED_MESSAGE;
        messageBox.hidden = false;
    } catch {
        messageBox.textContent = AJAX_FAILED_MESSAGE;
        messageBox.hidden = false;
    } finally {
        if (!moving) {
            busyOverlay.remove();
        }
    }
});

const BUSY_DELAY = 300;

let submitting = false;

const stopWaiting = () => {
    submitting = false;
    busyOverlay.remove();
};

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || form.classList.contains('ajax_submit')) {
        return;
    }

    if (form.hasAttribute('target') || event.submitter?.hasAttribute('formtarget')) {
        return;
    }

    if (submitting) {
        event.preventDefault();

        return;
    }

    setTimeout(() => {
        if (event.defaultPrevented) {
            return;
        }

        submitting = true;

        setTimeout(() => {
            if (submitting) {
                document.body.append(busyOverlay);
            }
        }, BUSY_DELAY);
    });
});

window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        stopWaiting();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && submitting) {
        stopWaiting();
    }
});

window.postUploadFile = (uploadUrl, field, file, signal = undefined) => {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('field', field);

    const meta = document.querySelector('meta[name="csrf-token"]');

    return fetch(uploadUrl, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': meta ? meta.getAttribute('content') : '',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: formData,
        signal,
    }).then((response) => response.json().then((data) => ({ ok: response.ok, data })));
};
