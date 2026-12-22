(() => {
  const find = selector => document.querySelector(selector);
  const button = find('#find'), search = find('#quick-search');
  function toggleSearch(open) {
    search.hidden = !open;
    button.setAttribute('aria-expanded', String(open));
    (open ? search.querySelector('input') : button).focus();
  }
  button.onclick = () => toggleSearch(search.hidden);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !search.hidden) toggleSearch(false);
  });
  const music = find('#music');
  let audio, timer, index = 0;
  function note() {
    const tones = [293.66,369.99,440,554.37,493.88,440,369.99,329.63,246.94,293.66,369.99,440,392,369.99,329.63,220];
    const oscillator = audio.createOscillator(), gain = audio.createGain(), now = audio.currentTime;
    oscillator.frequency.value = tones[index++ % tones.length];
    gain.gain.setValueAtTime(0, now);
    gain.gain.linearRampToValueAtTime(.045, now + .08);
    gain.gain.exponentialRampToValueAtTime(.0001, now + 2);
    oscillator.connect(gain).connect(audio.destination);
    oscillator.start(); oscillator.stop(now+2);
  }
  music.onclick = () => {
    if (audio) {
      clearInterval(timer); audio.close(); audio = null;
    } else {
      audio = new AudioContext(); note(); timer = setInterval(note, 620);
    }
    music.setAttribute('aria-pressed', String(!!audio));
    music.title = audio ? 'قطع موسیقی' : 'پخش موسیقی';
    music.setAttribute('aria-label', music.title);
  };
  const role = find('#id_role'), grade = find('#id_grade');
  if (role && grade) {
    role.onchange = () => {
      grade.disabled = grade.closest('p').hidden = role.value === 'teacher';
      grade.required = !grade.disabled;
    };
    role.onchange();
  }
  document.querySelectorAll('#id_first_name,#id_last_name,input[type=password]').forEach(input => {
    const hint = document.createElement('small');
    hint.setAttribute('role','status');
    input.after(hint);
    input.addEventListener('input', () => {
      hint.textContent = /[\u0600-\u06ff]/.test(input.value) ? 'کیبوردت را انگلیسی کن.' : '';
    });
  });
  const tour = find('#tour');
  const steps = [
    ['به روشنا خوش آمدی','از بانک یادگیری، پایه و کتابت را انتخاب کن. برای دیدن منابع به حساب نیاز نداری.'],
    ['دنبال موضوع خاصی هستی؟','روی ذره‌بین بالای صفحه بزن و نام مبحث را بنویس. با ♫ هم می‌توانی موسیقی را روشن یا خاموش کنی.'],
    ['مسیرت را ببین','با ورود به پنل، روزهای فعالیت و تاریخچه‌ات را ببین. راهنمای تصویری و تخته مجازی هم پایین هر صفحه هستند.']
  ];
  let step = 0;
  function showStep(){
    tour.querySelector('span').textContent = (step+1).toLocaleString('fa')+' از ۳';
    tour.querySelector('h2').textContent = steps[step][0];
    tour.querySelector('p').textContent = steps[step][1];
    tour.querySelector('.primary').textContent = step === 2 ? 'شروع کنیم' : 'بعدی';
  }
  tour.querySelector('.primary').onclick = () => ++step === steps.length ? tour.close() : showStep();
  tour.querySelector('.secondary').onclick = () => tour.close();
  tour.onclose = () => {try {localStorage.setItem('roshna-tour','done')} catch {}};
  try {
    if (!localStorage.getItem('roshna-tour') && !location.pathname.startsWith('/reset/')) {
      showStep(); tour.showModal();
    }
  } catch {}
  const date = find('.date-orb');
  if (date) {
    const calendar = new Intl.DateTimeFormat('fa-IR-u-ca-persian',{dateStyle:'full',timeZone:'Asia/Tehran'});
    date.textContent = calendar.format(new Date(date.dateTime));
    const number = new Intl.DateTimeFormat('fa-IR-u-ca-persian',{day:'numeric',timeZone:'Asia/Tehran'});
    document.querySelectorAll('.calendar-day').forEach(day => {
      const d = new Date(day.title);
      day.title = calendar.format(d);
      day.setAttribute('aria-label',day.title + (day.classList.contains('is-active') ? ' فعال' : ' بدون فعالیت'));
      day.textContent = number.format(d);
    });
  }
})();
