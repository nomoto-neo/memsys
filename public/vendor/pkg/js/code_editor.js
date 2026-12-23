const { Sortable } = window;

const form = document.getElementById('code-form');
const rows = document.getElementById('code-rows');
const template = document.getElementById('code-row-template');
const addButton = document.getElementById('code-add');
const typeForm = document.getElementById('code-type-form');
const typeSelect = document.getElementById('code-type');
const modalElement = document.getElementById('code-switch-modal');

const snapshot = () => JSON.stringify(
    Array.from(rows.querySelectorAll('tr')).map((tr) => [
        tr.querySelector('[data-field="code"]').value,
        tr.querySelector('[data-field="label"]').value,
    ]),
);

const initial = snapshot();
const isDirty = () => form.dataset.unsaved === '1' || snapshot() !== initial;

Sortable.create(rows, {
    handle: '.drag-handle',
    animation: 150,
});

const nextCode = () => {
    const codes = Array.from(rows.querySelectorAll('[data-field="code"]'))
        .map((input) => input.value.trim())
        .filter((value) => value !== '');

    if (codes.some((value) => !/^[0-9]+$/.test(value))) {
        return '';
    }

    if (codes.length === 0) {
        return '1';
    }

    const max = codes.reduce((a, value) => (BigInt(value) > a ? BigInt(value) : a), 0n);
    const next = (max + 1n).toString();
    const zeroPadded = codes.some((value) => value.length > 1 && value.startsWith('0'));
    const width = Math.max(...codes.map((value) => value.length));

    return zeroPadded ? next.padStart(width, '0') : next;
};

addButton?.addEventListener('click', () => {
    const row = template.content.firstElementChild.cloneNode(true);
    row.querySelector('[data-field="code"]').value = nextCode();
    rows.appendChild(row);
    row.querySelector('[data-field="label"]').focus();
});

rows.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-row]');
    if (button) {
        button.closest('tr').remove();
    }
});

form.addEventListener('submit', () => {
    rows.querySelectorAll('tr').forEach((tr, index) => {
        tr.querySelector('[data-field="code"]').name = `codes[${index}][code]`;
        tr.querySelector('[data-field="label"]').name = `codes[${index}][label]`;
    });
});

const modal = window.bootstrap ? new window.bootstrap.Modal(modalElement) : null;
let switching = false;

typeSelect.addEventListener('change', () => {
    if (!isDirty()) {
        typeForm.submit();
        return;
    }

    if (!modal) {
        if (window.confirm('保存していない変更があります。切り替えますか？')) {
            typeForm.submit();
        } else {
            typeSelect.value = typeSelect.dataset.current;
        }
        return;
    }

    switching = false;
    modal.show();
});

modalElement.querySelectorAll('[data-switch-answer]').forEach((button) => {
    button.addEventListener('click', () => {
        switching = button.dataset.switchAnswer === 'yes';
        modal.hide();
    });
});

modalElement.addEventListener('hidden.bs.modal', () => {
    if (switching) {
        typeForm.submit();
    } else {
        typeSelect.value = typeSelect.dataset.current;
    }
});
