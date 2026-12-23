const { plugins } = window.SUNEDITOR;

const PLUGINS = [
    plugins.blockStyle,
    plugins.fontColor,
    plugins.backgroundColor,
    plugins.align,
    plugins.list_bulleted,
    plugins.list_numbered,
    plugins.link,
    plugins.image,
    plugins.table,
    plugins.blockquote,
    plugins.hr,
];

const TOOLBAR = [
    ['undo', 'redo'],
    ['blockStyle'],
    ['bold', 'underline', 'italic', 'strike'],
    ['fontColor', 'backgroundColor'],
    ['removeFormat'],
    ['align', 'list_bulleted', 'list_numbered', 'outdent', 'indent'],
    ['link', 'image', 'table', 'blockquote', 'hr'],
    ['fullScreen', 'showBlocks', 'codeView'],
];

const ACCEPT_IMAGE_TYPES = 'image/jpeg,image/png,image/webp';

function createImageUploader(uploadUrl, field) {
    return async function onImageUploadBefore({ $, info }) {
        if (info.url) {
            return true;
        }

        $.ui.showLoading();

        try {
            for (const file of Array.from(info.files)) {
                const { ok, data } = await window.postUploadFile(uploadUrl, field, file);

                if (! ok) {
                    $.ui.alertOpen(data.message || 'アップロードに失敗しました。', 'error');

                    return false;
                }

                $.plugins.image.uploadService.urlUpload({
                    ...info,
                    url: data.url,
                    alt: info.alt || data.origin_name,
                    files: { name: data.origin_name, size: file.size },
                });
            }
        } catch {
            $.ui.alertOpen('アップロードに失敗しました。', 'error');

            return false;
        } finally {
            $.ui.hideLoading();
        }

    };
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('textarea.wysiwyg').forEach((textarea) => {
        const editor = window.SUNEDITOR.create(textarea, {
            plugins: PLUGINS,
            buttonList: TOOLBAR,
            lang: window.SUNEDITOR_LANG.ja,
            minHeight: '250px',
            image: {
                acceptedFormats: ACCEPT_IMAGE_TYPES,
            },
            events: {
                onImageUploadBefore: createImageUploader(textarea.dataset.uploadUrl, textarea.name),
            },
        });

        textarea.closest('form').addEventListener('submit', () => {
            textarea.value = editor.$.html.get();
        });
    });
});
