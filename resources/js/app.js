import { startUpload } from './upload';
import { startEditor } from './editor';
import { startPolling } from './polling';

const upload = document.querySelector('#upload');
const editor = document.querySelector('#editor');
const working = document.querySelector('[data-poll]');

if (upload) startUpload(upload);
if (editor) startEditor(editor);
if (working) startPolling(working);

document.querySelectorAll('[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!confirm(form.dataset.confirm)) event.preventDefault();
    });
});
