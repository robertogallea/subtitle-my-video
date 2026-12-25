import { send } from './http';

const clock = (ms) => `${Math.floor(ms / 60000)}:${String(Math.floor(ms / 1000) % 60).padStart(2, '0')}`;

export function startEditor(root) {
    const video = root.querySelector('video');
    const caption = root.querySelector('#caption');
    const captionText = caption.querySelector('.caption__text');
    const list = root.querySelector('#cues');
    const error = root.querySelector('#editor-error');
    const buttons = [root.querySelector('#render'), root.querySelector('#srt')];
    const cues = JSON.parse(root.querySelector('#cue-data').textContent).map((cue) => ({ ...cue }));
    let current = null;
    let dirty = false;

    const style = () => root.querySelector('input[name=style]:checked').value;

    function draw() {
        const now = video.currentTime * 1000;
        const active = cues.find((cue) => now >= cue.start_ms && now < cue.end_ms) ?? null;

        caption.className = `caption caption--${style()}`;
        captionText.textContent = active?.text.trim() ?? '';
        caption.hidden = !captionText.textContent;

        if (active === current) return;
        current?.row?.classList.remove('is-active');
        active?.row?.classList.add('is-active');
        current = active;
        // Don't let the list run away while someone is typing.
        if (active && !video.paused) active.row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    function addRow(cue) {
        const row = document.createElement('li');
        const time = document.createElement('button');
        const text = document.createElement('textarea');
        const remove = document.createElement('button');

        row.className = 'cue';
        time.type = remove.type = 'button';
        time.className = 'cue__time';
        time.textContent = clock(cue.start_ms);
        time.setAttribute('aria-label', `Go to ${clock(cue.start_ms)}`);
        time.addEventListener('click', () => (video.currentTime = cue.start_ms / 1000 + 0.01));

        text.value = cue.text;
        text.rows = 1;
        text.maxLength = 300;
        text.setAttribute('aria-label', `Subtitle at ${clock(cue.start_ms)}`);
        text.addEventListener('focus', () => {
            video.pause();
            video.currentTime = cue.start_ms / 1000 + 0.01;
        });
        text.addEventListener('input', () => {
            cue.text = text.value;
            dirty = true;
            draw();
        });

        remove.className = 'cue__remove';
        remove.textContent = '×';
        remove.setAttribute('aria-label', `Delete the subtitle at ${clock(cue.start_ms)}`);
        remove.addEventListener('click', () => {
            cues.splice(cues.indexOf(cue), 1);
            row.remove();
            dirty = true;
            draw();
        });

        row.append(time, text, remove);
        list.append(row);
        cue.row = row;
    }

    async function save() {
        const payload = cues
            .filter((cue) => cue.text.trim())
            .map(({ start_ms, end_ms, text }) => ({ start_ms, end_ms, text: text.trim() }));
        await send('PUT', root.dataset.update, { style: style(), cues: payload });
        dirty = false;
    }

    async function run(action) {
        error.hidden = true;
        buttons.forEach((button) => (button.disabled = true));
        try {
            await save();
            await action();
        } catch (e) {
            error.textContent = e.message;
            error.hidden = false;
        } finally {
            buttons.forEach((button) => (button.disabled = false));
        }
    }

    cues.forEach(addRow);
    root.querySelectorAll('input[name=style]').forEach((input) => input.addEventListener('change', () => {
        dirty = true;
        draw();
    }));
    buttons[0].addEventListener('click', () => run(async () => {
        location.href = (await send('POST', root.dataset.render)).url;
    }));
    buttons[1].addEventListener('click', () => run(() => (location.href = root.dataset.srt)));
    window.addEventListener('beforeunload', (event) => {
        if (dirty) event.preventDefault();
    });

    // timeupdate fires only about 4 times a second: subtitles need every frame.
    const loop = () => {
        draw();
        if (!video.paused) requestAnimationFrame(loop);
    };
    video.addEventListener('play', loop);
    video.addEventListener('seeked', draw);

    if (cues.length) video.currentTime = cues[0].start_ms / 1000 + 0.01;
    draw();
}
