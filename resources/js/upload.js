import { csrf, errorMessage } from './http';

export function startUpload(form) {
    const input = form.querySelector('input[type=file]');
    const drop = form.querySelector('#drop');
    const video = drop.querySelector('video');
    const message = form.querySelector('#message');
    const button = form.querySelector('#submit');
    const maxMb = Number(form.dataset.maxMb);
    const maxSeconds = Number(form.dataset.maxSeconds);
    let file = null;
    let busy = false;
    let objectUrl = null;

    const say = (text) => (message.textContent = text);

    function reject(text) {
        file = null;
        button.disabled = true;
        video.hidden = true;
        drop.classList.remove('has-video');
        say(text);
    }

    function choose(candidate) {
        if (!candidate || busy) return;
        if (candidate.size > maxMb * 1024 * 1024) return reject(`Too large: ${maxMb} MB at most`);

        file = candidate;
        button.disabled = false;
        say('Great. Now press “Create subtitles”');

        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(file);
        video.src = objectUrl;
        video.hidden = false;
        drop.classList.add('has-video');
        video.play().catch(() => {});
    }

    video.addEventListener('loadedmetadata', () => {
        if (Number.isFinite(video.duration) && video.duration > maxSeconds + 0.5) {
            reject(`Too long: ${maxSeconds} seconds at most`);
        }
    });
    // A format this browser can't show may be perfectly fine for the server.
    video.addEventListener('error', () => {
        video.hidden = true;
        drop.classList.remove('has-video');
    });

    input.addEventListener('change', () => choose(input.files[0]));
    ['dragenter', 'dragover'].forEach((type) => drop.addEventListener(type, (event) => {
        event.preventDefault();
        drop.classList.add('is-over');
    }));
    ['dragleave', 'drop'].forEach((type) => drop.addEventListener(type, () => drop.classList.remove('is-over')));
    drop.addEventListener('drop', (event) => {
        event.preventDefault();
        choose(event.dataTransfer.files[0]);
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!file || busy) return;

        const data = new FormData();
        data.append('video', file);
        data.append('language', form.elements.language.value);

        const stop = (text) => {
            busy = false;
            button.disabled = false;
            input.disabled = false;
            say(text);
        };

        busy = true;
        button.disabled = true;
        input.disabled = true;
        say('Uploading your video…');

        // XMLHttpRequest rather than fetch: we need upload progress.
        const request = new XMLHttpRequest();
        request.open('POST', form.action);
        request.setRequestHeader('Accept', 'application/json');
        request.setRequestHeader('X-CSRF-TOKEN', csrf());
        request.responseType = 'json';
        request.upload.addEventListener('progress', (e) => {
            if (e.lengthComputable) say(`Uploading your video: ${Math.round((e.loaded / e.total) * 100)}%`);
        });
        request.addEventListener('load', () => {
            if (request.status === 201 && request.response?.url) location.href = request.response.url;
            else stop(errorMessage(request.status, request.response));
        });
        request.addEventListener('error', () => stop('Upload interrupted. Check your connection and try again.'));
        request.send(data);
    });
}
