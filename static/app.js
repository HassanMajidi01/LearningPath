'use strict';
const $ = (s,root=document) => root.querySelector(s);
const $$ = (s,root=document) => [...root.querySelectorAll(s)];
const csrf = () => $('input[name=csrfmiddlewaretoken]')?.value || document.cookie.split('; ').find(x=>x.startsWith('csrftoken='))?.split('=')[1];
const toast = text => { const el=$('#toast');el.textContent=text;el.hidden=false;setTimeout(()=>el.hidden=true,4000); };
try{document.documentElement.dataset.theme=localStorage.getItem('roshna-theme')||'light';}catch{}
$('#theme-toggle')?.addEventListener('click',()=>{const theme=document.documentElement.dataset.theme==='dark'?'light':'dark';document.documentElement.dataset.theme=theme;try{localStorage.setItem('roshna-theme',theme);}catch{}});
// Store only tree expansion and theme locally. Never store lesson/account data here.
$$('.tree-node').forEach((node,i)=>{try{const value=sessionStorage.getItem('tree-'+i);if(value!==null&&!node.querySelector('.selected'))node.open=value==='true';}catch{}node.addEventListener('toggle',()=>{try{sessionStorage.setItem('tree-'+i,node.open);}catch{}});});
if(innerWidth<650&&$('.tree-shell'))$('.tree-shell').open=false;
const workspace=$('.content-workspace');
let activityId=null,starting=false,activityDone=false,loaded=false;
let lastInteraction=Date.now(),readProgress=false;
['pointerdown','keydown','scroll','touchstart'].forEach(type=>document.addEventListener(type,()=>{lastInteraction=Date.now();},{passive:true}));
async function startActivity(){
  if(!workspace||workspace.dataset.track!=='yes'||starting||activityId)return;
  starting=true;
  try{const response=await fetch('/activity/start/'+workspace.dataset.content+'/',{method:'POST',headers:{'X-CSRFToken':csrf()}});if(response.ok)activityId=(await response.json()).id;}catch{}finally{starting=false;}
}
$('#start-player')?.addEventListener('click',()=>{
  const frame=$('#learning-frame'),button=$('#start-player');button.disabled=true;button.textContent='در حال آماده‌شدن...';
  frame.addEventListener('load',()=>{
    loaded=true;
    frame.hidden=false;
    $('.player-cover').hidden=true;
    const nav=$('.mobile-nav');
    if(nav?.offsetHeight && frame.getBoundingClientRect().bottom > nav.getBoundingClientRect().top){
      frame.scrollIntoView({block:'start',behavior:'instant'});
    }
    startActivity();
  },{once:true});
  frame.src=button.dataset.src;
  setTimeout(()=>{if(!loaded){button.disabled=false;button.textContent='بارگذاری طول کشید؛ دوباره تلاش کن';}},12000);
});
$('#reload-player')?.addEventListener('click',()=>{const frame=$('#learning-frame');if(frame.src){loaded=false;frame.addEventListener('load',()=>loaded=true,{once:true});frame.src=frame.src;}});
$('#fullscreen-player')?.addEventListener('click',async()=>{try{if(document.fullscreenElement)await document.exitFullscreen();else await $('#player-stage').requestFullscreen();}catch{toast('نمایش تمام‌صفحه در این مرورگر پشتیبانی نمی‌شود.');}});
$('#load-video')?.addEventListener('click',()=>{const frame=$('#video-frame');frame.src=$('#load-video').dataset.src;frame.hidden=false;$('#load-video').hidden=true;startActivity();});
const lesson=$('#lesson-body');
if(lesson){
  loaded=true;startActivity();
  $$('.lesson-text h2,.lesson-text h3').forEach((heading,i)=>{heading.id='section-'+i;const link=document.createElement('a');link.href='#'+heading.id;link.textContent=heading.textContent;$('#lesson-toc').append(link);});
  addEventListener('scroll',()=>{if(lesson.getBoundingClientRect().top<innerHeight*.6)readProgress=true;},{passive:true});
}
setInterval(async()=>{
  if(!activityId||activityDone)return;
  // Sandbox internals are opaque. Focus on the iframe counts as approximate active presence.
  const focusedFrame=document.activeElement===$('#learning-frame');
  const visible=!document.hidden&&document.hasFocus()&&loaded&&(focusedFrame||Date.now()-lastInteraction<90000);
  const shortLesson=lesson&&lesson.getBoundingClientRect().height<=innerHeight;
  try{
    const response=await fetch('/activity/tick/'+activityId+'/',{method:'POST',headers:{'Content-Type':'application/json','X-CSRFToken':csrf()},body:JSON.stringify({visible,scrolled:readProgress||!!shortLesson})});
    if(!response.ok)return;
    const data=await response.json();
    if(data.valid){activityDone=true;const status=$('#activity-status');if(status){status.textContent='🌱 فعالیت معتبر امروز ثبت شد. یک قدم تازه در مسیر یادگیری!';status.classList.add('is-valid');}toast('قدم امروزت ثبت شد 🌱');}
  }catch{}
},10000);
$('#share-content')?.addEventListener('click',async()=>{try{if(navigator.share)await navigator.share({title:document.title,url:location.href});else{await navigator.clipboard.writeText(location.href);toast('پیوند محتوا کپی شد.');}}catch{toast('پیوند را از نوار نشانی مرورگر کپی کن.');}});
// Keep application/json schema data inert in the template, then emit valid JSON-LD.
if($('#resource-schema')){const el=document.createElement('script');el.type='application/ld+json';el.textContent=$('#resource-schema').textContent;document.head.append(el);}
const publishForm=$('#publish-form');
if(publishForm){
  const tree=JSON.parse($('#taxonomy-data').textContent),grade=$('#grade-select'),field=$('#field-select'),book=$('#book-select'),topic=$('#id_topic');
  const initialTopic=tree.find(n=>String(n.id)===topic.value);
  const initialBook=tree.find(n=>n.id===initialTopic?.parent_id);
  const initialField=tree.find(n=>n.id===initialBook?.parent_id&&n.kind==='field');
  function fill(select,nodes,selected){select.replaceChildren();for(const node of nodes){const option=document.createElement('option');option.value=node.id;option.textContent=node.title;option.selected=String(node.id)===String(selected);select.append(option);}if(!nodes.length){const option=document.createElement('option');option.value='';option.textContent='هنوز دسته‌ای تعریف نشده';select.append(option);}}
  fill(grade,tree.filter(n=>n.kind==='grade'),tree.find(n=>n.kind==='grade'&&n.grade===initialTopic?.grade)?.id);
  function updateTopics(selected){fill(topic,tree.filter(n=>n.kind==='topic'&&String(n.parent_id)===book.value),selected);}
  function updateBooks(selected,topicId){const parent=field.value||grade.value;fill(book,tree.filter(n=>n.kind==='book'&&String(n.parent_id)===parent),selected);updateTopics(topicId);}
  function updateFields(selected,bookId,topicId){const fields=tree.filter(n=>n.kind==='field'&&String(n.parent_id)===grade.value);fill(field,fields,selected);$('#field-select-wrap').hidden=!fields.length;if(!fields.length)field.value='';updateBooks(bookId,topicId);}
  updateFields(initialField?.id,initialBook?.id,initialTopic?.id);
  grade.addEventListener('change',()=>updateFields());field.addEventListener('change',()=>updateBooks());book.addEventListener('change',()=>updateTopics());
  function updateType(){const kind=$('#id_kind').value;$$('[data-for]').forEach(el=>{el.hidden=el.dataset.for==='package'?!['games','exercises','simulations','animations','quizzes'].includes(kind):el.dataset.for!==kind;});}
  $('#id_kind').addEventListener('change',updateType);updateType();
  $$('[data-editor]').forEach(button=>button.addEventListener('click',()=>{const area=$('#id_body'),tag=button.dataset.editor;const selected=area.value.slice(area.selectionStart,area.selectionEnd)||'متن';const inserts={ul:'<ul><li>'+selected+'</li></ul>',table:'<table><tr><th>عنوان</th><th>عنوان</th></tr><tr><td>متن</td><td>متن</td></tr></table>',a:'<a href="https://example.com">'+selected+'</a>'};area.setRangeText(inserts[tag]||'<'+tag+'>'+selected+'</'+tag+'>',area.selectionStart,area.selectionEnd,'end');area.focus();}));
  $('#preview-lesson').addEventListener('click',()=>{const frame=$('#lesson-preview');frame.srcdoc='<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><body>'+$('#id_body').value+'</body></html>';frame.hidden=false;});
  let questions=[];try{questions=JSON.parse($('#id_quiz_json').value||'[]');}catch{}
  function drawQuiz(){const root=$('#quiz-builder');root.replaceChildren();questions.forEach((q,i)=>{const panel=document.createElement('div');panel.className='editor-question';const prompt=document.createElement('input');prompt.placeholder='صورت پرسش';prompt.setAttribute('aria-label','صورت پرسش '+(i+1));prompt.value=q.prompt;prompt.addEventListener('input',()=>q.prompt=prompt.value);panel.append(prompt);q.options.forEach((value,j)=>{const option=document.createElement('input');option.placeholder='گزینه '+(j+1);option.setAttribute('aria-label','گزینه '+(j+1));option.value=value;option.addEventListener('input',()=>q.options[j]=option.value);panel.append(option);});const label=document.createElement('label');label.textContent='پاسخ صحیح';const correct=document.createElement('select');q.options.forEach((_,j)=>{const option=document.createElement('option');option.value=j;option.textContent='گزینه '+(j+1);option.selected=q.correct===j;correct.append(option);});correct.addEventListener('change',()=>q.correct=Number(correct.value));label.append(correct);panel.append(label);const remove=document.createElement('button');remove.type='button';remove.className='button secondary';remove.textContent='حذف پرسش';remove.addEventListener('click',()=>{questions.splice(i,1);drawQuiz();});panel.append(remove);root.append(panel);});}
  $('#add-question').addEventListener('click',()=>{questions.push({prompt:'',options:['','','',''],correct:0});drawQuiz();});drawQuiz();
  publishForm.addEventListener('submit',()=>{if(questions.length)$('#id_quiz_json').value=JSON.stringify(questions);});
}

// Move only decorative layers. Keep hit areas and the symmetry axis stable.
const allowMotion = matchMedia('(prefers-reduced-motion: no-preference)');
const scene = $('.hero-art');
const backdrop = $('.ambient-two');
let motionFrame = 0;
let pointer = null;

function paintDepth() {
  motionFrame = 0;
  const bounds = scene?.getBoundingClientRect();
  // Wrap by one row of the repeating dot pattern, even on long pages.
  backdrop?.style.setProperty('--drift', -(scrollY * .18 % 28) + 'px');
  if (!bounds || bounds.bottom <= 0 || bounds.top >= innerHeight) return;

  const clamp = value => Math.max(-1, Math.min(1, value));
  const x = pointer ? clamp(2 * (pointer.x - bounds.left) / bounds.width - 1) : 0;
  const y = pointer ? clamp(2 * (pointer.y - bounds.top) / bounds.height - 1) : 0;
  const scroll = clamp((innerHeight - bounds.top - bounds.bottom) / innerHeight);
  scene.style.setProperty('--depth-x', x * bounds.width * .035 + 'px');
  scene.style.setProperty('--depth-y', (y * .025 - scroll * .07) * bounds.width + 'px');
  scene.style.setProperty('--light-x', 30 + x * 25 + '%');
  scene.style.setProperty('--light-y', 14 + y * 12 + '%');
}

function queueDepth() {
  if (allowMotion.matches && !motionFrame) motionFrame = requestAnimationFrame(paintDepth);
}

scene?.addEventListener('pointermove', event => {
  if (!allowMotion.matches || event.pointerType !== 'mouse') return;
  pointer = {x:event.clientX, y:event.clientY};
  queueDepth();
});
scene?.addEventListener('pointerleave', () => {
  pointer = null;
  queueDepth();
});

function syncMotion() {
  if (allowMotion.matches) {
    addEventListener('scroll', queueDepth, {passive:true});
    addEventListener('resize', queueDepth);
    queueDepth();
  } else {
    removeEventListener('scroll', queueDepth);
    removeEventListener('resize', queueDepth);
    cancelAnimationFrame(motionFrame);
    motionFrame = 0;
    pointer = null;
  }
}
allowMotion.addEventListener('change', syncMotion);
syncMotion();

if (allowMotion.matches && 'IntersectionObserver' in window && Element.prototype.animate) {
  const reveal = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      reveal.unobserve(entry.target);
      if (allowMotion.matches && entry.boundingClientRect.top > 0) {
        entry.target.animate([{transform:'translateY(14px)',opacity:.75},{transform:'translateY(0)',opacity:1}],
          {duration:420,easing:'cubic-bezier(.2,.7,.2,1)'});
      }
    }
  });
  $$('.grade-grid,.type-grid,.content-grid,.community-grid,.dashboard-grid').forEach(grid=>reveal.observe(grid));
}
