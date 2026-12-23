/*
 * パスキーのログイン・登録・削除の確認。ログイン画面（auth/login・admin/auth/login）と
 * パスキーの一覧画面（_passkeys.blade.php）から@push('head-extra')で読み込む。
 * 端末とのやりとり（WebAuthn）は、画面がこのファイルより前にCDNから読み込む
 * @simplewebauthn/browser（window.SimpleWebAuthnBrowser）に任せる。ここでは、サーバーとの
 * 送受信と、画面の要素とのつなぎ込みと、エラーの文言を扱う。
 *
 * サーバーとの通信（POST）のCSRFトークンは、<meta name="csrf-token">から読む。
 * 読み込む画面には、この<meta>を一緒に置く。
 *
 * 1. クラス名passkey_login（ログイン画面）
 *    ボタンを押すと、data-options-urlからオプションを受け取り、端末でパスキーを
 *    選んでもらい、結果をdata-submit-urlへ送る。成功したら、サーバーが返した
 *    移動先へ移る。data-rememberには「ログイン状態を保持する」のチェックボックスの
 *    idを書く（押した時点のチェックの状態を送る）。
 *    パスキーに対応していないブラウザでは、ボタンごと出さない（hiddenのまま）。
 * 2. クラス名passkey_register（パスキーの一覧画面、本人確認の後）
 *    ボタンを押すと、端末でパスキーを作ってもらい、結果をサーバーへ送る。
 *    成功したら画面を読み込み直す（完了のメッセージはサーバーがセッションに入れている）。
 *    パスキーの名前はサーバーが決めるので、ここからは送らない。
 * 3. クラス名passkey_unsupported / クラス名passkey_supported（パスキーの一覧画面）
 *    パスキーに対応していないブラウザでは、案内を出して登録の操作を隠す。
 * 4. form[data-confirm]（パスキーの削除）
 *    送信の前に、data-confirmの文言で確認する。
 */
const {
    browserSupportsWebAuthn,
    startAuthentication,
    startRegistration,
} = window.SimpleWebAuthnBrowser;

// 画面に出すエラーの文言。
const messageFor = (error) => {
    // 端末とのやりとりで起きたもの。名前はブラウザ（WebAuthn）が付ける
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

    // サーバーが返した文言（日本語）はそのまま出す。それ以外（ログインの有効期限切れ・
    // 画面の有効期限切れなどで返る英語の文言や、通信の失敗）は、共通の案内にする。
    const text = error?.message ?? '';
    if (/[\u3040-\u30ff\u4e00-\u9fff]/.test(text)) {
        return text;
    }

    return 'パスキーの処理に失敗しました。画面を再読み込みして、もう一度お試しください。';
};

// サーバーの返事をJSONで読む。失敗の返事は、サーバーが返した文言（message）のエラーにする。
const readJson = async (response) => {
    if (!response.ok) {
        let message = `Request failed with status ${response.status}`;
        try {
            const data = await response.json();
            if (typeof data?.message === 'string') {
                message = data.message;
            }
        } catch {
            // JSONでない返事は、ステータスだけの文言にする
        }
        throw new Error(message);
    }

    return response.json();
};

// サーバーから、端末に渡すオプションを受け取る。
const fetchOptions = async (url) => {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    return (await readJson(response)).options;
};

// 端末が作った結果を、サーバーへ送る。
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

// ボタンを押してから結果が出るまで、ボタンを押せないようにして、文言を消す。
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

// 1. ログイン画面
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

// 2. パスキーの登録
document.querySelectorAll('.passkey_register').forEach((box) => {
    box.querySelector('button').addEventListener('click', () => run(box, async () => {
        const options = await fetchOptions(box.dataset.optionsUrl);
        const credential = await startRegistration({ optionsJSON: options });
        await submit(box.dataset.submitUrl, { name: '', credential });

        window.location.reload();
    }));
});

// 3. 対応していないブラウザの案内
if (!supported) {
    document.querySelectorAll('.passkey_unsupported').forEach((el) => {
        el.hidden = false;
    });
    document.querySelectorAll('.passkey_supported').forEach((el) => {
        el.hidden = true;
    });
}

// 4. 削除の確認
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});
