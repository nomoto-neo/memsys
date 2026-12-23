const ACCEPT_IMAGE_TYPES = 'image/jpeg,image/png,image/webp';

document.addEventListener('DOMContentLoaded', () => {
    const textareas = document.querySelectorAll('textarea.wysiwyg');

    if (textareas.length === 0) {
        return;
    }

    const $ = window.jQuery;

    if (! $ || ! $.fn || ! $.fn.summernote) {
        console.error('wysiwyg_summernote.js: jQueryまたはsummernoteが読み込まれていません。');
        return;
    }

    textareas.forEach((textarea) => {
        const uploadUrl = textarea.dataset.uploadUrl;
        const field = textarea.name;
        const $note = $(textarea);

        $note.summernote({
            lang: 'ja-JP',
            minHeight: 250,
            acceptImageFileTypes: ACCEPT_IMAGE_TYPES,
            callbacks: {
                onImageUpload(files) {
                    Array.from(files).forEach((file) => {
                        window.postUploadFile(uploadUrl, field, file)
                            .then(({ ok, data }) => {
                                if (! ok) {
                                    alert(data.message || 'アップロードに失敗しました。');
                                    return;
                                }

                                $note.summernote('insertImage', data.url, ($image) => {
                                    $image.attr('alt', data.origin_name);
                                });
                            })
                            .catch(() => {
                                alert('アップロードに失敗しました。');
                            });
                    });
                },
            },
        });

        textarea.closest('form').addEventListener('submit', () => {
            if ($note.summernote('codeview.isActivated')) {
                $note.summernote('codeview.toggle');
            }

            textarea.value = $note.summernote('code');
        });
    });
});
