window.reportMajidiExercise = (type, metrics) => {
  if (parent !== window && location.pathname.startsWith('/game-runtime/')) {
    parent.postMessage({ majidiLearning: 1, type, ...metrics }, '*');
  }
};

document.addEventListener('DOMContentLoaded', () => {
  if (!document.querySelector('link[href*="exercise-shell.css"], style[data-exercise-style="exercise-shell.css"]')) {
    const stylesheet = document.createElement('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = '../exercise-shell.css?v=20261022-2';
    document.head.appendChild(stylesheet);
  }

  const existingIcon = document.querySelector('link[rel~="icon"]');
  const icon = existingIcon || document.createElement('link');
  icon.rel = 'icon';
  icon.type = 'image/webp';
  icon.href = '/assets/majidischool-mark.svg?v=2';
  if (!existingIcon) document.head.appendChild(icon);

  if (document.querySelector('.majidi-exercise-dock')) return;

  const dock = document.createElement('nav');
  dock.className = 'majidi-exercise-dock';
  dock.setAttribute('aria-label', 'دسترسی سریع تمرین');
  dock.innerHTML = `
    <a href="/" target="_blank" rel="noopener" aria-label="صفحه اصلی مدرسه مجازی مجیدی">
      <img class="majidi-exercise-home-logo" src="/assets/majidischool-mark.svg?v=2" alt="" width="34" height="34">
      <span class="majidi-exercise-home-label">مدرسه مجازی مجیدی</span>
    </a>
    <a class="majidi-exercise-back" href="../index.html">بازگشت به بانک تمرینات</a>
  `;
  if (parent !== window && location.pathname.startsWith('/game-runtime/')) {
    dock.querySelector('.majidi-exercise-back').addEventListener('click', (event) => {
      event.preventDefault();
      parent.postMessage({ majidiLearning: 1, type: 'collection' }, '*');
    });
  }
  document.body.appendChild(dock);
});
