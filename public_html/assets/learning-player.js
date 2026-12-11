async function sendExerciseMedia(source, data) {
    if (!Number.isSafeInteger(data.id)
        || typeof data.path !== 'string' || data.path.length > 200
        || !/^assets\/(?:audio\/[\p{L}\p{M}\p{N}_ -]+\.mp3|images\/[\p{L}\p{M}\p{N}_ -]+\.(?:webp|jpe?g))$/u.test(data.path)) {
        return;
    }

    let blob = null;
    try {
        const response = await fetch('/game-files/tamrin-farsi-aval/' + data.path.split('/').map(encodeURIComponent).join('/'), {
            credentials: 'omit',
            redirect: 'error',
        });
        if (response.ok && /^(?:audio\/mpeg|image\/(?:webp|jpeg))$/.test(response.headers.get('content-type') || '')) {
            blob = await response.blob();
        }
    } catch {
        // The child can retry an unavailable media file.
    }
    source.postMessage({ type: 'exercise-media-response', id: data.id, blob }, '*');
}

const preview = document.querySelector('[data-learning-preview]');
if (preview) {
    window.addEventListener('message', (event) => {
        if (event.source !== preview.contentWindow || event.origin !== 'null') return;
        const data = event.data;
        if (data?.majidiLearning !== 1) return;
        if (data.type === 'ready') {
            document.querySelector('[data-learning-capability]').textContent = 'بازی اتصال رابط ثبت نتیجه را اعلام کرد.';
        } else if (data.type === 'exercise-media' && preview.dataset.collection === 'tamrin-farsi-aval') {
            void sendExerciseMedia(event.source, data);
        }
    });
}

const player = document.querySelector('[data-learning-player]');
if (player) {
    const frame = player.querySelector('[data-game-frame]');
    const play = player.querySelector('[data-play-game]');
    const external = player.querySelector('[data-external-exercise]');
    const restart = player.querySelector('[data-restart-game]');
    const status = player.querySelector('[data-learning-status]');
    const permitted = new Set(JSON.parse(player.dataset.exercises));
    const endpoint = player.dataset.eventUrl;
    const dynamic = player.hasAttribute('data-dynamic-exercises') || player.dataset.collection === 'tamrin-farsi-aval';
    let active = null;
    let queue = Promise.resolve();

    function enqueue(task) {
        queue = queue.then(task).catch(() => {
            status.textContent = 'ثبت پیشرفت انجام نشد. اتصال را بررسی کنید.';
        });
    }

    async function send(payload) {
        const response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': player.dataset.csrf },
            body: JSON.stringify(payload),
        });
        if (!response.ok) throw new Error('learning event rejected');
        return response.json();
    }

    function start(exercise, replacement = null) {
        if (!endpoint || !permitted.has(exercise)) return;
        const session = { exercise, id: null, sequence: 0, completed: false };
        active = session;
        enqueue(async () => {
            const data = await send({ type: 'start', exercise, attempt: replacement });
            session.id = Number(data.id);
            session.writer = data.writer_token;
            session.sequence = Number(data.event_sequence);
            session.completed = Boolean(data.completed_at);
            if (session === active) {
                restart.hidden = Boolean(external);
                status.textContent = session.completed ? 'این تلاش قبلاً تکمیل شده است.' : 'تلاش ثبت شد.';
            }
        });
    }

    function update(type, details = {}) {
        const session = active;
        if (!session) return;
        enqueue(async () => {
            if (!session.id || session.completed) return;
            const result = await send({
                ...details, type, exercise: session.exercise, attempt: session.id, writer: session.writer,
                sequence: type === 'heartbeat' ? undefined : ++session.sequence,
            });
            session.sequence = Math.max(session.sequence, Number(result.event_sequence));
            session.completed = Boolean(result.completed_at);
            if (session === active && session.completed) status.textContent = 'تلاش تکمیل شد.';
        });
    }

    play?.addEventListener('click', () => {
        play.hidden = true;
        start(player.dataset.exercise);
        frame.hidden = false;
        frame.src = frame.dataset.source;
    });
    external?.addEventListener('click', () => start(player.dataset.exercise));
    if (frame.hasAttribute('src') && player.dataset.exercise) start(player.dataset.exercise);

    restart.addEventListener('click', () => {
        if (!active?.id) return;
        if (player.dataset.collection === 'tamrin-farsi-aval') {
            start(active.exercise, active.id);
            status.textContent = 'برای شروع، تمرین را در بازی دوباره انتخاب کنید.';
        } else {
            start(active.exercise, active.id);
            frame.src = frame.dataset.source;
        }
    });

    window.addEventListener('message', (event) => {
        if (event.source !== frame.contentWindow || event.origin !== 'null') return;
        const data = event.data;
        if (data?.majidiLearning !== 1) return;

        if (data.type === 'exercise-media' && player.dataset.collection === 'tamrin-farsi-aval') {
            void sendExerciseMedia(event.source, data);
        } else if (data.type === 'collection' && player.dataset.collection === 'bank-tamrin-hamkaran') {
            location.assign(player.dataset.gameUrl);
        } else if (data.type === 'open' && player.dataset.collection === 'bank-tamrin-hamkaran'
            && permitted.has(data.exercise)) {
            const target = new URL(player.dataset.gameUrl, location.href);
            target.searchParams.set('exercise', data.exercise);
            location.assign(target);
        } else if (data.type === 'start' && dynamic
            && permitted.has(data.exercise) && active?.exercise !== data.exercise) {
            start(data.exercise);
        } else if (data.type === 'pause' && dynamic) {
            active = null;
            restart.hidden = true;
            status.textContent = '';
        } else if (data.type === 'progress' || data.type === 'complete') {
            const exercise = player.dataset.exercise || data.exercise;
            if (!exercise || active?.exercise !== exercise) return;
            const metrics = {};
            for (const key of ['correct', 'incorrect', 'score', 'progress', 'result', 'milestone']) {
                if (data[key] !== undefined) metrics[key] = data[key];
            }
            update(data.type, metrics);
        }
    });

    setInterval(() => {
        if (!external && !document.hidden) update('heartbeat');
    }, 20000);
}
