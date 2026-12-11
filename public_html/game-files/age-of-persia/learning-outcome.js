// The strategy bundle calls this from its end-turn handler after resolving the mission.
window.reportPersiaOutcome = (status, mission, victory, turn) => {
    if (parent === window || !location.pathname.startsWith('/game-runtime/')) return;
    if (status === 'playing') {
        parent.postMessage({ majidiLearning: 1, type: 'progress', milestone: 'نوبت ' + turn }, '*');
        return;
    }
    parent.postMessage({
        majidiLearning: 1,
        type: 'complete',
        result: status === 'won' ? 'passed' : 'failed',
        milestone: status === 'won' ? (victory || mission) : mission,
    }, '*');
};
