const exerciseMedia = new Map();
const pendingExerciseMedia = new Map();
const exerciseAudioRequests = new WeakMap();
let nextExerciseMediaId = 0;
const embeddedExercise = parent !== window && location.pathname.startsWith('/game-runtime/');

if (embeddedExercise) {
    window.addEventListener('message', (event) => {
        const data = event.data;
        if (event.source !== parent || data?.type !== 'exercise-media-response') return;
        const resolve = pendingExerciseMedia.get(data.id);
        if (!resolve) return;
        resolve(data.blob instanceof Blob ? URL.createObjectURL(data.blob) : null);
    });
}

function exerciseMediaUrl(path) {
    if (!embeddedExercise || !path) return Promise.resolve(path);
    if (exerciseMedia.has(path)) return exerciseMedia.get(path);

    const id = ++nextExerciseMediaId;
    const request = new Promise((resolve) => {
        const finish = (url) => {
            clearTimeout(timeout);
            pendingExerciseMedia.delete(id);
            if (!url) exerciseMedia.delete(path);
            resolve(url);
        };
        const timeout = setTimeout(() => finish(null), 10000);
        pendingExerciseMedia.set(id, finish);
        parent.postMessage({ majidiLearning: 1, type: 'exercise-media', id, path }, '*');
    });
    exerciseMedia.set(path, request);
    return request;
}

function setExerciseImage(image, path) {
    exerciseMediaUrl(path).then((url) => { if (url) image.src = url; });
}

function playExerciseAudio(path, audio = new Audio()) {
    const request = {};
    exerciseAudioRequests.set(audio, request);
    audio.pause();
    const play = (url) => {
        if (!url || exerciseAudioRequests.get(audio) !== request) return;
        audio.src = url;
        audio.play().catch((error) => console.warn('پخش صدای تمرین انجام نشد.', error));
    };
    if (embeddedExercise) exerciseMediaUrl(path).then(play);
    else play(path);
}
