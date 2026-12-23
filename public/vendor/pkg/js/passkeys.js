const {
    browserSupportsWebAuthn,
    startAuthentication,
    startRegistration,
} = window.SimpleWebAuthnBrowser;

const messageFor = (error) => {
    if (error?.code === 'ERROR_INVALID_DOMAIN') {
        return 'このアドレスでは、パスキーを使えません。';
    }
    if (error?.name === 'NotAllowedError') {
        return 'パスキーの操作がキャンセルされたか、時間切れになりました。';
    }
    if (error?.name === 'NotSupportedError') {
        return 'このブラウザはパスキーに対応していません。';
    }
    if (error?.name === 'InvalidStateError') {
        return 'この端末のパスキーは、既に登録されています。';
    }

    const text = error?.message ?? '';
    if (/[\u3040-\u30ff\u4e00-\u9fff]/.test(text)) {
        return text;
    }

    return 'パスキーの処理に失敗しました。画面を再読み込みして、もう一度お試しください。';
};

const readJson = async (response) => {
    if (!response.ok) {
        let message = `Request failed with status ${response.status}`;
        try {
            const data = await response.json();
            if (typeof data?.message === 'string') {
                message = data.message;
            }
        } catch {
        }
        throw new Error(message);
    }

    return response.json();
};

const fetchOptions = async (url) => {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    return (await readJson(response)).options;
};

const submit = async (url, body) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });

    return readJson(response);
};

const run = async (box, task) => {
    const button = box.querySelector('button');
    const message = box.querySelector('.passkey_message');

    button.disabled = true;
    if (message) {
        message.textContent = '';
    }

    try {
        await task();
    } catch (error) {
        if (message) {
            message.textContent = messageFor(error);
        }
        button.disabled = false;
    }
};

const supported = browserSupportsWebAuthn();

document.querySelectorAll('.passkey_login').forEach((box) => {
    if (!supported) {
        return;
    }
    box.hidden = false;

    const remember = document.getElementById(box.dataset.remember ?? '');

    box.querySelector('button').addEventListener('click', () => run(box, async () => {
        const options = await fetchOptions(box.dataset.optionsUrl);
        const credential = await startAuthentication({ optionsJSON: options });
        const response = await submit(box.dataset.submitUrl, {
            credential,
            remember: remember?.checked ?? false,
        });

        window.location.href = response.redirect ?? '/';
    }));
});

document.querySelectorAll('.passkey_register').forEach((box) => {
    box.querySelector('button').addEventListener('click', () => run(box, async () => {
        const options = await fetchOptions(box.dataset.optionsUrl);
        const credential = await startRegistration({ optionsJSON: options });
        await submit(box.dataset.submitUrl, { name: '', credential });

        window.location.reload();
    }));
});

if (!supported) {
    document.querySelectorAll('.passkey_unsupported').forEach((el) => {
        el.hidden = false;
    });
    document.querySelectorAll('.passkey_supported').forEach((el) => {
        el.hidden = true;
    });
}

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});
