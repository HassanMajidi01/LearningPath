document.addEventListener('DOMContentLoaded', () => {
  const siteMenuButton = document.querySelector('.learning-mobile-toggle');
  const siteMenu = document.getElementById('learning-mobile-nav');
  const lessonMenuButton = document.getElementById('menu-toggle');
  const lessonSidebar = document.getElementById('sidebar');
  const year = document.getElementById('learning-year');

  const closeSiteMenu = () => {
    if (!siteMenuButton || !siteMenu) return;
    siteMenu.classList.remove('open');
    siteMenuButton.setAttribute('aria-expanded', 'false');
    siteMenuButton.setAttribute('aria-label', 'باز کردن منوی سایت');
  };

  if (siteMenuButton && siteMenu) {
    siteMenuButton.addEventListener('click', () => {
      const willOpen = !siteMenu.classList.contains('open');
      siteMenu.classList.toggle('open', willOpen);
      siteMenuButton.setAttribute('aria-expanded', String(willOpen));
      siteMenuButton.setAttribute('aria-label', willOpen ? 'بستن منوی سایت' : 'باز کردن منوی سایت');
    });

    siteMenu.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeSiteMenu));
  }

  if (lessonMenuButton && lessonSidebar) {
    const syncLessonMenuState = () => {
      lessonMenuButton.setAttribute('aria-expanded', String(lessonSidebar.classList.contains('open')));
    };

    lessonMenuButton.addEventListener('click', () => requestAnimationFrame(syncLessonMenuState));
    document.getElementById('sidebar-overlay')?.addEventListener('click', () => requestAnimationFrame(syncLessonMenuState));
  }

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeSiteMenu();
  });

  if (year) {
    year.textContent = new Intl.DateTimeFormat('fa-IR', { year: 'numeric' }).format(new Date());
  }
});
