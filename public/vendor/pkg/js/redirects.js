const rows = [...document.querySelectorAll('[data-redirect-row]')];
const addRow = document.querySelector('[data-redirect-add]');

function showEditing(row, editing) {
    row.querySelectorAll('[data-view]').forEach((el) => el.classList.toggle('d-none', editing));
    row.querySelectorAll('[data-edit]').forEach((el) => el.classList.toggle('d-none', !editing));
    row.dataset.editing = editing ? '1' : '0';
}

function lockOtherButtons(editingRow) {
    const locked = editingRow !== null;
    document.querySelectorAll('[data-redirect-button]').forEach((button) => {
        button.disabled = locked && !editingRow.contains(button);
    });
    addRow?.querySelectorAll('input, select, button').forEach((el) => {
        el.disabled = locked;
    });
}

function restoreOriginal(row) {
    row.querySelectorAll('[data-original]').forEach((input) => {
        if (input.type === 'checkbox') {
            input.checked = input.dataset.original === '1';
        } else {
            input.value = input.dataset.original;
        }
    });
    row.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    row.querySelectorAll('.invalid-feedback[data-item]').forEach((feedback) => {
        feedback.textContent = '';
    });
}

rows.forEach((row) => {
    row.querySelector('[data-redirect-edit]')?.addEventListener('click', () => {
        showEditing(row, true);
        lockOtherButtons(row);
        row.querySelector('[data-edit] input[type="text"]')?.focus();
    });

    row.querySelector('[data-redirect-cancel]')?.addEventListener('click', () => {
        restoreOriginal(row);
        showEditing(row, false);
        lockOtherButtons(null);
    });
});

const editingRow = rows.find((row) => row.dataset.editing === '1');
if (editingRow) {
    showEditing(editingRow, true);
    lockOtherButtons(editingRow);
}
