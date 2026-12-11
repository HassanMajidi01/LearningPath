if (location.pathname.startsWith('/game-runtime/') && parent !== window) {
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-learning-exercise]');
        if (!link) return;
        event.preventDefault();
        parent.postMessage({ majidiLearning: 1, type: 'open', exercise: link.dataset.learningExercise }, '*');
    });
}
