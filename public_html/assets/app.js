const toggle = document.querySelector('.menu-toggle');
const mobileNav = document.querySelector('.mobile-nav');

if (toggle && mobileNav) {
  const setMenuOpen = (open) => {
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'بستن منو' : 'باز کردن منو');
    mobileNav.classList.toggle('open', open);
  };

  toggle.addEventListener('click', () => {
    setMenuOpen(toggle.getAttribute('aria-expanded') !== 'true');
  });

  mobileNav.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', () => setMenuOpen(false));
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
      setMenuOpen(false);
      toggle.focus();
    }
  });
}

document.querySelectorAll('.flash').forEach((notice) => {
  window.setTimeout(() => notice.classList.add('leaving'), 4500);
});

const courseButtons = [...document.querySelectorAll('[data-course-filter]')];
const courseCards = [...document.querySelectorAll('[data-course-grade]')];
const courseMore = document.querySelector('#course-more');
let activeCourseFilter = 'all';
let coursesExpanded = false;

const renderCourses = () => {
  const matching = courseCards.filter((card) => activeCourseFilter === 'all' || card.dataset.courseGrade === activeCourseFilter);
  courseCards.forEach((card) => {
    const position = matching.indexOf(card);
    card.hidden = position < 0 || (!coursesExpanded && position >= 3);
  });
  courseButtons.forEach((button) => {
    const active = button.dataset.courseFilter === activeCourseFilter;
    button.classList.toggle('active', active);
    button.setAttribute('aria-pressed', String(active));
  });
  if (courseMore) {
    courseMore.parentElement.hidden = matching.length <= 3;
    courseMore.setAttribute('aria-expanded', String(coursesExpanded));
    courseMore.textContent = coursesExpanded ? 'نمایش کمتر' : 'مشاهده بیشتر';
  }
};

courseButtons.forEach((button) => button.addEventListener('click', () => {
  activeCourseFilter = button.dataset.courseFilter || 'all';
  coursesExpanded = false;
  renderCourses();
}));

courseMore?.addEventListener('click', () => {
  coursesExpanded = !coursesExpanded;
  renderCourses();
});

if (courseCards.length) renderCourses();

const gameFrame = document.querySelector('.game-shell iframe');
if (gameFrame) {
  gameFrame.addEventListener('load', () => {
    try {
      const documentInside = gameFrame.contentDocument;
      documentInside?.querySelectorAll('.site-header, .site-footer, .skip-link').forEach((element) => {
        element.style.display = 'none';
      });
    } catch (_) {
      // Paid games may later be isolated on a separate origin.
    }
  });
}

