/* Used only by the exported static presentation; the Django app does not load it. */
'use strict';
(async function () {
  document.addEventListener('submit', event => {
    event.preventDefault();
    const form = event.target;
    if (form.method.toLowerCase() === 'get') {
      const destination = new URL(form.action || location.href, location.origin);
      destination.search = new URLSearchParams(new FormData(form)).toString();
      location.assign(destination.href);
    }
  });
  const root = document.querySelector('.library-main');
  if (!root) return;
  const normalize = value => value.replace(/[يك]/g, x => ({ي:'ی',ك:'ک'}[x]))
    .replace(/[۰-۹]/g, x => '۰۱۲۳۴۵۶۷۸۹'.indexOf(x))
    .replace(/[٠-٩]/g, x => '٠١٢٣٤٥٦٧٨٩'.indexOf(x))
    .replace(/\u200c/g, ' ').replace(/\s+/g, ' ').trim().toLowerCase();
  try {
    const response = await fetch('/preview-index.json');
    if (!response.ok) throw new Error('Preview index unavailable');
    const items = await response.json();
    const params = new URLSearchParams(location.search);
    const query = normalize(params.get('q') || '');
    const kind = params.get('kind') || '';
    const category = document.body.dataset.previewCategory || '';
    const grade = params.get('grade') || '';
    const matched = items.filter(item => (!query || normalize(item.search).includes(query))
      && (!kind || item.kind === kind) && (!grade || String(item.grade) === grade)
      && (!category || item.category === category || item.category.startsWith(category + '/')));
    const search = root.querySelector('input[name=q]');
    if (search) search.value = params.get('q') || '';
    const type = root.querySelector('select[name=kind]');
    if (type) type.value = kind;
    const sort = root.querySelector('select[name=sort]');
    if (sort) sort.value = params.get('sort') || 'new';
    const grid = root.querySelector('.content-grid');
    grid.replaceChildren();
    for (const item of matched) {
      // Cards were rendered and escaped by Django from the isolated sample database.
      const template = document.createElement('template');
      template.innerHTML = item.card;
      grid.append(template.content.cloneNode(true));
    }
    if (!matched.length) {
      const empty = document.createElement('div');
      empty.className = 'empty';
      const title = document.createElement('h2');
      title.textContent = 'کشف بعدی هنوز اینجا نیست.';
      const description = document.createElement('p');
      description.textContent = 'این نسخه محتوای نمونه دارد؛ عبارت یا دستهٔ دیگری را انتخاب کن.';
      const link = document.createElement('a');
      link.href = '/library/';
      link.className = 'button secondary';
      link.textContent = 'همهٔ محتواهای نمونه';
      empty.append(title, description, link);
      grid.append(empty);
    }
    root.querySelector('.results-count').textContent = matched.length.toLocaleString('fa-IR') + ' محتوای آموزشی نمونه';
  } catch (error) {
    console.warn(error.message);
  }
})();
