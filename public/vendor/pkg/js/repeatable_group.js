(() => {

    function rowsOf(group) {
        return group.querySelectorAll(':scope > .repeatable_rows > .repeatable_row');
    }

    function maxRows(group) {
        return Number(group.dataset.max) || Infinity;
    }

    function updateButtons(group) {
        const addButton = group.querySelector(':scope > .repeatable_add');
        if (addButton) {
            addButton.disabled = rowsOf(group).length >= maxRows(group);
        }
    }

    function blankRow(group) {
        return group.querySelector(':scope > .repeatable_template').content.firstElementChild.cloneNode(true);
    }

    function addRow(group) {
        if (group.dataset.fixed || rowsOf(group).length >= maxRows(group)) {
            return null;
        }

        const row = blankRow(group);
        group.querySelector(':scope > .repeatable_rows').appendChild(row);
        updateButtons(group);

        return row;
    }

    function removeRow(group, row) {
        if (group.dataset.fixed) {
            return;
        }

        if (rowsOf(group).length >= 2) {
            row.remove();
        } else {
            row.replaceWith(blankRow(group));
        }

        updateButtons(group);
    }

    document.addEventListener('click', (event) => {
        const addButton = event.target.closest('.repeatable_add');
        if (addButton) {
            addRow(addButton.closest('.repeatable_group'));

            return;
        }

        const removeButton = event.target.closest('.repeatable_remove');
        if (removeButton) {
            removeRow(removeButton.closest('.repeatable_group'), removeButton.closest('.repeatable_row'));
        }
    });

    document.addEventListener('mouseover', (event) => {
        const removeButton = event.target.closest('.repeatable_remove');
        if (removeButton) {
            removeButton.style.color = '#212529';
        }
    });

    document.addEventListener('mouseout', (event) => {
        const removeButton = event.target.closest('.repeatable_remove');
        if (removeButton) {
            removeButton.style.color = '#6c757d';
        }
    });

    document.addEventListener('repeatable:add-row', (event) => {
        const group = event.target.closest('.repeatable_group');
        if (group) {
            event.detail.row = addRow(group);
        }
    });

    document.addEventListener('repeatable:remove-row', (event) => {
        const group = event.target.closest('.repeatable_group');
        const row = event.target.closest('.repeatable_row');
        if (group && row) {
            removeRow(group, row);
        }
    });

    document.querySelectorAll('.repeatable_group').forEach(updateButtons);
})();
