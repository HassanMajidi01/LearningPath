document.addEventListener('DOMContentLoaded', () => {
  const menuButton = document.querySelector('.bank-mobile-toggle');
  const mobileNav = document.getElementById('bank-mobile-nav');
  const year = document.getElementById('bank-year');

  const closeMenu = () => {
    if (!menuButton || !mobileNav) return;
    mobileNav.classList.remove('open');
    menuButton.setAttribute('aria-expanded', 'false');
    menuButton.setAttribute('aria-label', 'باز کردن منوی سایت');
  };

  if (menuButton && mobileNav) {
    menuButton.addEventListener('click', () => {
      const willOpen = !mobileNav.classList.contains('open');
      mobileNav.classList.toggle('open', willOpen);
      menuButton.setAttribute('aria-expanded', String(willOpen));
      menuButton.setAttribute('aria-label', willOpen ? 'بستن منوی سایت' : 'باز کردن منوی سایت');
    });

    mobileNav.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeMenu));
  }

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeMenu();
  });

  if (year) {
    year.textContent = new Intl.DateTimeFormat('fa-IR', { year: 'numeric' }).format(new Date());
  }
});
