(() => {

    function findBlock(el) {
        return el.closest('.ajax_upload_block');
    }

    function showImageBlock(block) {
        const imageBlock = block.querySelector('.ajax_image_block');
        const noImageBlock = block.querySelector('.ajax_noimage_block');

        imageBlock.classList.remove('d-none');
        imageBlock.style.display = '';
        noImageBlock.classList.add('d-none');
        noImageBlock.style.display = 'none';
    }

    function showNoImageBlock(block) {
        const imageBlock = block.querySelector('.ajax_image_block');
        const noImageBlock = block.querySelector('.ajax_noimage_block');

        imageBlock.classList.add('d-none');
        imageBlock.style.display = 'none';
        noImageBlock.classList.remove('d-none');
        noImageBlock.style.display = '';
    }

    function sendFile(block, file) {
        return window.postUploadFile(block.dataset.uploadUrl, block.dataset.field, file)
            .then(({ ok, data }) => {
                if (! ok) {
                    alert(data.message || 'アップロードに失敗しました。');
                    return null;
                }

                return data;
            })
            .catch(() => {
                alert('アップロードに失敗しました。');
                return null;
            });
    }

    function fillBlock(block, data) {
        const isImage = block.dataset.isImage === '1';

        block.querySelector('.ajax_tmp').value = data.tmp_name;
        block.querySelector('.ajax_origin').value = data.origin_name;
        block.querySelector('.ajax_del').value = '1';

        const imageBlock = block.querySelector('.ajax_image_block');

        if (isImage) {
            const img = imageBlock.querySelector('img');
            if (img) {
                img.src = data.url;
            }
        } else {
            const link = imageBlock.querySelector('.ajax_file_link');
            if (link) {
                link.href = data.url;
                link.download = data.origin_name;
                link.textContent = data.origin_name;
            }
        }

        showImageBlock(block);
    }

    function multipleGroupOf(block) {
        const input = block.querySelector('.ajax_file_input');

        return input && input.multiple ? block.closest('.repeatable_group') : null;
    }

    function maxRows(group) {
        return Number(group.dataset.max) || Infinity;
    }

    function rowsOf(group) {
        return group.querySelectorAll(':scope > .repeatable_rows > .repeatable_row');
    }

    function blocksOf(group, field) {
        return Array.from(rowsOf(group))
            .map((row) => row.querySelector(`.ajax_upload_block[data-field="${field}"]`))
            .filter((block) => block !== null);
    }

    function isEmptyBlock(block) {
        const hasValue = block.querySelector('.ajax_value').value !== '';
        const hasTmp = block.querySelector('.ajax_tmp').value !== '';
        const deleted = block.querySelector('.ajax_del').value === '1';

        return ! hasTmp && (! hasValue || deleted);
    }

    function findEmptyBlock(group, preferred) {
        if (preferred.isConnected && isEmptyBlock(preferred)) {
            return preferred;
        }

        return blocksOf(group, preferred.dataset.field).find(isEmptyBlock) ?? null;
    }

    function addRowBlock(group, field) {
        const request = { row: null };
        group.dispatchEvent(new CustomEvent('repeatable:add-row', { bubbles: true, detail: request }));

        return request.row?.querySelector(`.ajax_upload_block[data-field="${field}"]`) ?? null;
    }

    function handleFiles(block, files) {
        if (! files || files.length === 0) {
            return;
        }

        const group = multipleGroupOf(block);
        if (! group || files.length === 1) {
            sendFile(block, files[0]).then((data) => {
                if (data !== null) {
                    fillBlock(block, data);
                }
            });
            return;
        }

        const field = block.dataset.field;
        let skipped = 0;
        Array.from(files).reduce(
            (previous, file) => previous.then(() => {
                if (findEmptyBlock(group, block) === null && rowsOf(group).length >= maxRows(group)) {
                    skipped++;
                    return;
                }

                return sendFile(block, file).then((data) => {
                    if (data === null) {
                        return;
                    }

                    const target = findEmptyBlock(group, block) ?? addRowBlock(group, field);
                    if (target === null) {
                        skipped++;
                        return;
                    }

                    fillBlock(target, data);
                });
            }),
            Promise.resolve(),
        ).then(() => {
            if (skipped > 0) {
                alert(`ファイルは${maxRows(group)}件までです。${skipped}件は追加しませんでした。`);
            }
        });
    }

    document.addEventListener('click', (event) => {
        const noImageBlock = event.target.closest('.ajax_noimage_block');
        if (noImageBlock) {
            const block = findBlock(noImageBlock);
            block.querySelector('.ajax_file_input').click();
            return;
        }

        const cancelLink = event.target.closest('.ajax_cancel');
        if (cancelLink) {
            event.preventDefault();
            const block = findBlock(cancelLink);

            const filesOnlyGroup = block.closest('.repeatable_group[data-files-only]:not([data-fixed])');
            if (filesOnlyGroup && rowsOf(filesOnlyGroup).length >= 2) {
                block.dispatchEvent(new CustomEvent('repeatable:remove-row', { bubbles: true }));
                return;
            }

            block.querySelector('.ajax_origin').value = '';
            block.querySelector('.ajax_tmp').value = '';
            block.querySelector('.ajax_del').value = '1';

            const imageBlock = block.querySelector('.ajax_image_block');
            const img = imageBlock.querySelector('img');
            if (img) {
                img.src = '';
            }

            showNoImageBlock(block);
        }
    });

    document.addEventListener('change', (event) => {
        if (! event.target.classList.contains('ajax_file_input')) {
            return;
        }

        const block = findBlock(event.target);
        handleFiles(block, event.target.files);
    });

    document.addEventListener('dragover', (event) => {
        if (event.target.closest('.ajax_noimage_block')) {
            event.preventDefault();
        }
    });

    document.addEventListener('drop', (event) => {
        const noImageBlock = event.target.closest('.ajax_noimage_block');
        if (! noImageBlock) {
            return;
        }

        event.preventDefault();
        const block = findBlock(noImageBlock);
        handleFiles(block, event.dataTransfer.files);
    });
})();
