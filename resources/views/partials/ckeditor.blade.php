{{-- CKEditor 5 (lokalnie, public/vendor/ckeditor5) dla pól $fields (selektor CSS). Bez skryptu zostaje zwykłe pole; serwer czyści HTML. --}}
<script src="{{ asset('vendor/ckeditor5/ckeditor.js') }}"></script>
<script src="{{ asset('vendor/ckeditor5/translations/pl.js') }}"></script>
<script>
document.querySelectorAll({{ \Illuminate\Support\Js::from($fields) }}).forEach(function (textarea) {
    if (!window.ClassicEditor) return;
    var label = document.querySelector('label[for="' + textarea.id + '"]');
    var describedBy = textarea.getAttribute('aria-describedby');
    ClassicEditor.create(textarea, {
        language: 'pl',
        toolbar: {{ \Illuminate\Support\Js::from($toolbar ?? ['bold', 'italic', 'link', '|', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo']) }},
        removePlugins: ['CKFinder', 'CKFinderUploadAdapter', 'EasyImage', 'CloudServices', 'CKBox', 'Image', 'ImageCaption', 'ImageStyle',
            'ImageToolbar', 'ImageUpload', 'PictureEditing', 'MediaEmbed', 'Table', 'TableToolbar'],
        link: { defaultProtocol: 'https://' }
    }).then(function (editor) {
        var view = editor.editing.view;
        view.change(function (writer) {
            var root = view.document.getRoot();
            if (label) writer.setAttribute('aria-label', label.textContent.trim(), root);
            if (describedBy) writer.setAttribute('aria-describedby', describedBy, root);
            if (textarea.getAttribute('aria-invalid')) writer.setAttribute('aria-invalid', 'true', root);
        });
        if (label) label.addEventListener('click', function () { editor.editing.view.focus(); });
        textarea.form.addEventListener('submit', function () { editor.updateSourceElement(); });
    }).catch(function (error) { console.error(error); });
});
</script>
