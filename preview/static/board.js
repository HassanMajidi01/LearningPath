(() => {
  const get = id => document.getElementById(id);
  const board = get('board'), canvas = board.querySelector('canvas');
  const ctx = canvas.getContext('2d'), layer = document.createElement('canvas');
  layer.width = canvas.width; layer.height = canvas.height;
  const pen = layer.getContext('2d'), tool = get('tool');
  const done = [], undone = [];
  let active;
  function paint({type,color,width,points,text}) {
    if (type === 'clear') return pen.clearRect(0,0,1600,900);
    const [x,y] = points[0], [u,v] = points.at(-1);
    pen.save();
    pen.lineCap = pen.lineJoin = 'round';
    pen.strokeStyle = pen.fillStyle = color;
    pen.lineWidth = width;
    pen.beginPath();
    if (type === 'text') {
      pen.font = (26+width*2)+'px Vazirmatn';
      pen.direction = 'rtl';
      pen.fillText(text,x,y);
    } else if (type === 'ellipse') {
      pen.ellipse((x+u)/2,(y+v)/2,Math.abs(x-u)/2,Math.abs(y-v)/2,0,0,2*Math.PI);
    } else if (type === 'rect') pen.rect(x,y,u-x,v-y);
    else if (type === 'triangle') {
      pen.moveTo((x+u)/2,y); pen.lineTo(x,v); pen.lineTo(u,v); pen.closePath();
    } else if (type === 'line' || type === 'arrow') {
      pen.moveTo(x,y); pen.lineTo(u,v);
      if (type === 'arrow') {
        const angle = Math.atan2(v-y,u-x), length = 20 + width;
        for (const a of [angle-.5,angle+.5]) {
          pen.moveTo(u,v); pen.lineTo(u-length*Math.cos(a),v-length*Math.sin(a));
        }
      }
    } else {
      if (type === 'erase') pen.globalCompositeOperation = 'destination-out';
      if (type === 'marker') pen.globalAlpha = .28;
      if (type !== 'pen') pen.lineWidth += 22;
      pen.moveTo(x,y);
      points.forEach(p => pen.lineTo(...p));
    }
    pen.stroke(); pen.restore();
  }
  function render() {
    const sheet = get('sheet').value;
    ctx.fillStyle = 'white'; ctx.fillRect(0,0,1600,900);
    if (sheet !== 'blank') {
      ctx.fillStyle = '#d7e6ef';
      for(let i=0;i<1600;i+=50) {
        ctx.fillRect(0,i,1600,2);
        if(sheet !== 'lines') ctx.fillRect(i,0,2,900);
      }
      if(sheet === 'axes') {
        ctx.fillStyle = '#567188'; ctx.fillRect(800,0,3,900); ctx.fillRect(0,450,1600,3);
      }
    }
    pen.clearRect(0,0,1600,900);
    done.forEach(paint);
    if (active) paint(active);
    ctx.drawImage(layer,0,0);
    get('undo').disabled = !done.length;
    get('redo').disabled = !undone.length;
  }
  function position(e) {
    const box = canvas.getBoundingClientRect();
    return [(e.clientX-box.left)*1600/box.width,(e.clientY-box.top)*900/box.height];
  }
  function commit(action) {
    done.push(action); undone.length = 0; active = null; render();
  }
  canvas.onpointerdown = e => {
    if (active || e.button !== 0) return;
    canvas.setPointerCapture(e.pointerId);
    active = {id:e.pointerId,type:tool.value,color:get('ink').value,width:+get('size').value,
      points:[position(e)],text:get('words').value};
  };
  canvas.onpointermove = e => {
    if (active?.id !== e.pointerId) return;
    active.points.push(position(e)); render();
  };
  canvas.onpointerup = e => {
    if (active?.id !== e.pointerId) return;
    active.points.push(position(e)); commit(active);
  };
  canvas.onpointercancel = () => {active = null; render()};
  get('sheet').onchange = render;
  tool.onchange = () => {get('caption').hidden = tool.value !== 'text'};
  get('undo').onclick = () => {undone.push(done.pop()); render()};
  get('redo').onclick = () => {done.push(undone.pop()); render()};
  get('clear').onclick = () => commit({type:'clear'});
  get('expand').onclick = () => document.fullscreenElement ? document.exitFullscreen() : board.requestFullscreen();
  get('expand').hidden = !document.fullscreenEnabled;
  get('save').onclick = () => {
    const link = document.createElement('a');
    link.download = 'farasoo.png'; link.href = canvas.toDataURL(); link.click();
  };
  render();
})();
