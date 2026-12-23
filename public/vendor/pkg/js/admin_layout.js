const SIDEBAR_KEY = 'nb.admin.sidebar';

const HTML_SETTINGS = {
    'data-nb-theme-select': ['theme', 'nb.admin.theme'],
    'data-nb-font-size-select': ['fontSize', 'nb.admin.fontSize'],
};

function save(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
    }
}

const admin = document.querySelector('.nb-admin');
const toggle = admin?.querySelector('[data-nb-sidebar-toggle]');

if (toggle) {
    toggle.setAttribute('aria-pressed', String(admin.dataset.nbSidebar === 'rail'));
    toggle.addEventListener('click', () => {
        const mode = admin.dataset.nbSidebar === 'rail' ? 'fixed' : 'rail';
        admin.dataset.nbSidebar = mode;
        toggle.setAttribute('aria-pressed', String(mode === 'rail'));
        save(SIDEBAR_KEY, mode);
    });
}

for (const [attribute, [name, key]] of Object.entries(HTML_SETTINGS)) {
    const select = document.querySelector(`[${attribute}]`);
    if (!select) {
        continue;
    }

    select.value = document.documentElement.dataset[name];
    select.addEventListener('change', () => {
        document.documentElement.dataset[name] = select.value;
        save(key, select.value);
    });
}
