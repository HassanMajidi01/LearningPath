(() => {
  const canvas = document.querySelector('.hero-art .orbit');
  if (!canvas) return;
  const scene = canvas.parentElement;
  const book = scene.querySelector('.hero-book-hover');
  const artwork = scene.querySelector('.globe');
  const lab = scene.querySelector('.lab-motion');
  const motion = matchMedia('(prefers-reduced-motion: no-preference)');
  const sheet = document.createElement('canvas');
  const page = sheet.getContext('2d');
  let pageFrame = 0;

  function drawPage(progress) {
    page.clearRect(0, 0, 724, 543);
    const angle = Math.PI * progress ** 2 * (3 - 2 * progress);
    const curl = Math.sin(Math.PI * progress);
    const side = Math.cos(angle);
    const hingeX = 362;
    const backHinge = 421;
    const frontHinge = 486;

    // Project both curved edges from the same spine. The near corner leads the lift.
    function edge(distance, spineY, width, slope, curlAmount) {
      const rotation = angle + curl * distance * curlAmount;
      return [
        hingeX + width * distance * side * (1 - .16 * curl * (1 - distance)),
        spineY - slope * Math.sin(distance * Math.PI / 2) * Math.abs(Math.cos(rotation))
          - 128 * distance * Math.sin(rotation),
      ];
    }

    const back = distance => edge(distance, backHinge, 184, 74, .24);
    const front = distance => edge(distance, frontHinge, 227, 100, .50);
    const backCorner = back(1);
    const frontCorner = front(1);
    page.beginPath();
    page.moveTo(hingeX, backHinge);
    page.bezierCurveTo(...back(.22), ...back(.68), ...backCorner);
    page.quadraticCurveTo((backCorner[0] + frontCorner[0]) / 2 + 9 * curl * side,
      (backCorner[1] + frontCorner[1]) / 2 - 7 * curl, ...frontCorner);
    page.bezierCurveTo(...front(.68), ...front(.22), hingeX, frontHinge);
    page.closePath();

    const light = page.createLinearGradient(hingeX, (backHinge + frontHinge) / 2,
      (backCorner[0] + frontCorner[0]) / 2, (backCorner[1] + frontCorner[1]) / 2);
    light.addColorStop(0, '#178ce04d');
    light.addColorStop(.48, `hsl(203 85% ${52 + 8 * side}% / .24)`);
    light.addColorStop(.78, '#55cfff59');
    light.addColorStop(1, '#cef6ff99');
    page.globalAlpha = Math.min(1, progress / .13, (1 - progress) / .17);
    page.fillStyle = light;
    page.fill();
    page.lineWidth = 1.5;
    page.strokeStyle = '#b6f2ffd9';
    page.stroke();
  }

  function turnPage() {
    if (!page || !motion.matches || pageFrame) return;
    const start = performance.now();
    function tick(now) {
      const progress = Math.max(0, Math.min(1, (now - start) / 960));
      drawPage(progress);
      pageFrame = progress < 1 ? requestAnimationFrame(tick) : 0;
    }
    pageFrame = requestAnimationFrame(tick);
  }

  if (page) {
    sheet.width = 1448;
    sheet.height = 1086;
    page.scale(2, 2);
    scene.querySelector('.hero-page').append(sheet);
    book.addEventListener('pointerenter', event => {
      if (event.pointerType !== 'touch') turnPage();
    });
    scene.addEventListener('focus', () => {
      if (scene.matches(':focus-visible')) turnPage();
    });
    motion.addEventListener('change', () => {
      if (motion.matches) return;
      cancelAnimationFrame(pageFrame);
      pageFrame = 0;
      page.clearRect(0, 0, 724, 543);
    });
  }

  const ctx = canvas.getContext('2d');
  const labCtx = lab.getContext('2d');
  if (!ctx || !labCtx || !window.IntersectionObserver) return;

  // Use the original illustration's coordinates for the orbit and student.
  canvas.width = 1086;
  canvas.height = 815;
  ctx.scale(.75, .75);
  ctx.translate(724, 356);
  // Share the instruments' coordinate space so motion follows their parallax.
  lab.width = 1448;
  lab.height = 1086;
  labCtx.scale(2, 2);
  const map = new Image();
  map.src = canvas.dataset.map;

  Promise.all([map.decode(), artwork.decode()]).then(() => {
    const surface = document.createElement('canvas');
    surface.width = map.width;
    surface.height = map.height;
    const globe = surface.getContext('2d');
    globe.drawImage(map, 0, 0);
    const texture = new Uint32Array(globe.getImageData(0, 0, map.width, map.height).data.buffer);

    // Precompute the visible hemisphere. Only longitude changes during rotation.
    const size = 480;
    surface.width = surface.height = size;
    const frame = globe.createImageData(size, size);
    const pixels = new Uint32Array(frame.data.buffer);
    const rows = new Uint32Array(size);
    const longitude = new Int16Array(size * size);
    const inset = new Uint16Array(size);
    for (let y = 0; y < size; y++) {
      const v = (2 * y + 1) / size - 1;
      const radius = Math.sqrt(1 - v * v);
      rows[y] = Math.floor((.5 + Math.asin(v) / Math.PI) * map.height) * map.width;
      inset[y] = Math.round((1 - radius) * size / 2);
      for (let x = inset[y]; x < size - inset[y]; x++) {
        const u = (2 * x + 1) / size - 1;
        longitude[y * size + x] = Math.round(Math.asin(u / radius) * map.width / (2 * Math.PI));
      }
    }

    const tau = 2 * Math.PI;
    const atomOrbits = [
      {x: 118, y: 107, width: 81, height: 27, tilt: -.50, period: 3400, phase: -.45},
      {x: 116, y: 106, width: 77, height: 27, tilt: .51, period: -4200, phase: .60},
      {x: 119, y: 103, width: 74, height: 27, tilt: -1.47, period: 2900, phase: 2.25},
    ];
    const bubbles = [
      {x: 75, y: 306, rise: 124, radius: 4.3, duration: 2380, delay: 400, drift: -10},
      {x: 100, y: 324, rise: 144, radius: 3.4, duration: 2730, delay: 1240, drift: 14},
      {x: 87, y: 286, rise: 117, radius: 2.8, duration: 2040, delay: 2150, drift: 2},
    ];

    // Cover the two painted electrons and trace the blue track through each patch.
    const atomPatch = document.createElement('canvas');
    atomPatch.width = 392;
    atomPatch.height = 260;
    const patch = atomPatch.getContext('2d');
    patch.scale(2, 2);
    for (const spot of [
      {x: 60, y: 113.5, track: 'M 46 130 Q 59 111 77 100'},
      {x: 174, y: 65, track: 'M 156 65.5 Q 180 61 189 70'},
    ]) {
      const cover = patch.createRadialGradient(spot.x, spot.y, 10, spot.x, spot.y, 14);
      cover.addColorStop(0, '#000');
      cover.addColorStop(1, '#0000');
      patch.fillStyle = cover;
      patch.fillRect(spot.x - 14, spot.y - 14, 28, 28);
      patch.save();
      patch.beginPath();
      patch.arc(spot.x, spot.y, 13, 0, tau);
      patch.clip();
      const track = new Path2D(spot.track);
      patch.shadowColor = '#00aaff';
      patch.shadowBlur = 8;
      patch.strokeStyle = '#246caf';
      patch.lineWidth = 3.6;
      patch.stroke(track);
      patch.strokeStyle = '#69dcff';
      patch.lineWidth = 1.25;
      patch.stroke(track);
      patch.restore();
    }

    function drawLab(time) {
      labCtx.clearRect(0, 0, 724, 543);
      labCtx.drawImage(atomPatch, 0, 0, 196, 130);
      for (const orbit of atomOrbits) {
        const angle = orbit.phase + tau * time / orbit.period;
        const along = orbit.width * Math.cos(angle);
        const across = orbit.height * Math.sin(angle);
        const x = orbit.x + along * Math.cos(orbit.tilt) - across * Math.sin(orbit.tilt);
        const y = orbit.y + along * Math.sin(orbit.tilt) + across * Math.cos(orbit.tilt);
        const radius = 5.6 + .9 * Math.sin(angle);
        const light = labCtx.createRadialGradient(x - 2, y - 2, .3, x, y, radius);
        light.addColorStop(0, '#efffff');
        light.addColorStop(.45, '#54dfff');
        light.addColorStop(.8, '#147ad0');
        light.addColorStop(1, '#8ef4ff');
        labCtx.beginPath();
        labCtx.arc(x, y, radius, 0, tau);
        labCtx.fillStyle = light;
        labCtx.shadowColor = '#16bfff';
        labCtx.shadowBlur = 14;
        labCtx.fill();
      }
      labCtx.shadowColor = '#be70ff';
      labCtx.shadowBlur = 9;
      for (const bubble of bubbles) {
        const age = (time + bubble.delay) % 3200;
        if (age >= bubble.duration) continue;
        const progress = age / bubble.duration;
        const y = bubble.y - bubble.rise * progress;
        // Converge on the narrow neck, then drift once clear of the rim.
        const neck = Math.min(1, Math.max(0, (285 - y) / 40));
        const air = Math.max(0, (211 - y) / 44);
        const x = bubble.x + (92 - bubble.x) * neck
          + 2.5 * Math.sin(progress * 9 + bubble.delay) + bubble.drift * air;
        const radius = bubble.radius * (.7 + .55 * progress);
        labCtx.globalAlpha = Math.min(1, progress * 9, (1 - progress) * 5);
        labCtx.beginPath();
        labCtx.arc(x, y, radius, 0, tau);
        labCtx.fillStyle = '#9f62e64d';
        labCtx.fill();
        labCtx.strokeStyle = '#e6aaff';
        labCtx.lineWidth = 1.15;
        labCtx.stroke();
        labCtx.beginPath();
        labCtx.arc(x - radius * .34, y - radius * .34, .9, 0, tau);
        labCtx.fillStyle = '#fff0ff';
        labCtx.fill();
      }
      labCtx.globalAlpha = 1;
      labCtx.shadowBlur = 0;
    }

    const light = ctx.createRadialGradient(0, 0, 0, 0, 0, 322);
    light.addColorStop(0, '#00247c00');
    light.addColorStop(.7, '#007aff22');
    light.addColorStop(.94, '#17cfff80');
    light.addColorStop(1, '#acffffed');

    function drawEarth(time) {
      const center = Math.floor(map.width * (.43 - time / 28000));
      for (let y = 0; y < size; y++) {
        const end = (y + 1) * size - inset[y];
        for (let i = y * size + inset[y]; i < end; i++) {
          const x = (center + longitude[i]) & (map.width - 1);
          pixels[i] = texture[rows[y] + x];
        }
      }
      globe.putImageData(frame, 0, 0);
      ctx.drawImage(surface, -322, -322, 644, 644);
      ctx.beginPath();
      ctx.arc(0, 0, 322, 0, tau);
      ctx.fillStyle = light;
      ctx.fill();
      ctx.save();
      ctx.shadowBlur = 16;
      ctx.shadowColor = '#009aff';
      ctx.strokeStyle = '#baffff';
      ctx.lineWidth = 4;
      ctx.stroke();
      ctx.restore();
    }

    const ink = '#061329', gold = '#ffcf70', mint = '#57f5bf';
    const colors = {x:ink,w:'#eefcff',b:'#89ddff',s:'#ee9565',
      f:'#ffca86',t:'#098882',m:mint,g:gold,h:'#49263b',
      a:'#a45639',r:'#ee6339',d:'#416193'};
    const sprite = [
      '.....ah..aa',
      '...haaaaahhhh',
      '..haahhhhhhhhh',
      '..hhhhsfhffhh',
      '..hhhsfffffff',
      '..hhxxxxxfxxxx',
      '..hsfxwbxxxwbx',
      '..hsfxbxxfxbxx',
      '...hsxxxxfxxxx',
      '....sffffhhff',
      '.rrr.wssffff',
      'rgggrmmwwmt',
      'rggrtmmgmmtt',
      'rrgrtmmgmmxff',
      'rggrtmmgmmx',
      '.rrr.ddddd'
    ];

    function drawStudent(x, y, direction, tilt = 0, startled = false, size = 1) {
      ctx.save();
      ctx.translate(x, y);
      ctx.rotate(tilt);
      ctx.scale(direction * 5 * size, 5 * size);
      ctx.translate(-7, -18);
      sprite.forEach((row, rowIndex) => {
        [...row].forEach((pixel, column) => {
          if (!colors[pixel]) return;
          ctx.fillStyle = colors[pixel];
          ctx.fillRect(column, rowIndex, 1, 1);
        });
      });
      ctx.fillStyle = colors.d;
      ctx.fillRect(4, 16, 3, 1);
      ctx.fillRect(9, 16, 3, 1);
      ctx.fillStyle = colors.g;
      ctx.fillRect(3, 17, 5, 1);
      ctx.fillRect(9, 17, 5, 1);
      if (startled) {
        ctx.fillStyle = colors.x;
        ctx.fillRect(10, 9, 2, 2);
        ctx.fillStyle = colors.g;
        ctx.fillRect(14, -5, 2, 4);
        ctx.fillRect(14, 0, 2, 1);
      }
      ctx.restore();
    }

    function drawGhost(target, progress) {
      const rise = 1 - (1 - progress) ** 1.5;
      const sway = Math.sin(progress * tau) * 20;
      const size = .48 + .58 * rise;
      ctx.save();
      ctx.translate(target.x - 120 * rise + sway, target.y - 290 * rise);
      ctx.scale(size, size);
      ctx.rotate(-.14 + sway / 170);
      ctx.globalAlpha = Math.min(1, progress * 8, (1 - progress) * 3);

      const glow = ctx.createLinearGradient(0, -48, 0, 49);
      glow.addColorStop(0, '#e1ffffed');
      glow.addColorStop(.48, '#7fdfffdf');
      glow.addColorStop(1, '#b58cff42');
      ctx.beginPath();
      ctx.moveTo(-37, -4);
      ctx.bezierCurveTo(-42, -29, -24, -49, 1, -49);
      ctx.bezierCurveTo(30, -49, 44, -24, 38, -1);
      ctx.bezierCurveTo(48, 8, 45, 19, 33, 18);
      ctx.bezierCurveTo(24, 16, 26, 40, 5 + sway, 48);
      ctx.bezierCurveTo(12 + sway, 32, -32, 43, -31, 17);
      ctx.bezierCurveTo(-48, 21, -50, 7, -37, -4);
      ctx.closePath();
      ctx.shadowColor = '#47d9ff';
      ctx.shadowBlur = 23;
      ctx.fillStyle = glow;
      ctx.fill();
      ctx.shadowBlur = 0;
      ctx.strokeStyle = '#c0f7ffb8';
      ctx.lineWidth = 2;
      ctx.stroke();

      ctx.fillStyle = '#163568';
      ctx.beginPath();
      for (const x of [-13, 12]) {
        ctx.moveTo(x + 4.2, -14);
        ctx.ellipse(x, -14, 4.2, 5.6, 0, 0, tau);
      }
      ctx.fill();
      ctx.beginPath();
      ctx.moveTo(-6, -3);
      ctx.quadraticCurveTo(0, 4, 6, -3);
      ctx.strokeStyle = '#163568';
      ctx.lineWidth = 2.5;
      ctx.lineCap = 'round';
      ctx.stroke();
      ctx.restore();
    }

    function orbitPoint(angle) {
      const x = 435 * Math.cos(angle);
      const y = 105 * Math.sin(angle);
      return {
        x: x * Math.cos(.32) + y * Math.sin(.32),
        y: -x * Math.sin(.32) + y * Math.cos(.32),
      };
    }

    function drawOrbit(front) {
      ctx.save();
      ctx.rotate(-.32);
      ctx.beginPath();
      ctx.ellipse(0, 0, 435, 105, 0, front ? 0 : Math.PI, front ? Math.PI : tau);
      ctx.shadowColor = '#00cbff';
      ctx.shadowBlur = 13;
      ctx.strokeStyle = '#00caff';
      ctx.lineWidth = 10;
      ctx.stroke();
      ctx.strokeStyle = 'white';
      ctx.lineWidth = 5;
      ctx.stroke();
      ctx.restore();
    }

    let visible = false, request = 0, elapsed = 0, last = 0;
    let pointer, fall, handledHover = false;
    scene.addEventListener('pointermove', (event) => {
      if (event.pointerType !== 'touch') pointer = {x: event.clientX, y: event.clientY};
    });
    scene.addEventListener('pointerleave', () => {
      pointer = undefined;
      handledHover = false;
    });

    function localPoint(x, y, bounds) {
      return {
        x: (x - bounds.left) * 1448 / bounds.width - 724,
        y: (y - bounds.top) * (815 / .75) / bounds.height - 356,
      };
    }

    function bookTarget() {
      const bounds = book.getBoundingClientRect();
      return localPoint(bounds.left + bounds.width / 2, bounds.bottom, canvas.getBoundingClientRect());
    }

    function animate(now) {
      request = requestAnimationFrame(animate);
      if (last && now - last < 32) return;
      if (last) elapsed += now - last;
      last = now;
      drawLab(elapsed);
      const angle = tau * elapsed / 9500;
      const point = orbitPoint(angle);
      const front = Math.sin(angle) >= 0;
      const direction = Math.sin(angle) > 0 ? -1 : 1;
      if (pointer && !fall) {
        const mouse = localPoint(pointer.x, pointer.y, canvas.getBoundingClientRect());
        const onStudent = (front || Math.hypot(mouse.x, mouse.y) > 322)
          && Math.abs(mouse.x - point.x) <= 43
          && mouse.y >= point.y - 96 && mouse.y <= point.y + 8;
        if (onStudent && !handledHover) {
          fall = {point, direction, start: elapsed};
          handledHover = true;
        } else if (!onStudent) {
          handledHover = false;
        }
      }

      ctx.clearRect(-724, -356, 1448, 1087);
      drawOrbit(false);
      if (!front && !fall) drawStudent(point.x, point.y, direction, .12 * direction, false, .86);
      drawEarth(elapsed);
      drawOrbit(true);
      if (!fall && front) drawStudent(point.x, point.y, direction, .12 * direction);
      if (fall) {
        const time = elapsed - fall.start;
        if (time < 170) {
          drawStudent(fall.point.x, fall.point.y - 24 * Math.sin(Math.PI * time / 170),
            fall.direction, -.14 * fall.direction, true);
        } else if (time < 740) {
          const target = bookTarget();
          const progress = (time - 170) / 570;
          drawStudent(fall.point.x + (target.x - fall.point.x) * progress,
            fall.point.y + (target.y - fall.point.y) * progress ** 2,
            fall.direction, progress * 1.5 * fall.direction, true, 1 - progress ** 3 * .84);
        } else if (!fall.landed) {
          fall.landed = true;
          turnPage();
        } else {
          const progress = (time - 860) / 1380;
          if (progress >= 1) {
            fall = undefined;
          } else if (progress > 0) {
            drawGhost(bookTarget(), progress);
          }
        }
      }
      scene.classList.add('orbit-ready');
    }

    function sync() {
      cancelAnimationFrame(request);
      last = 0;
      if (!motion.matches) {
        scene.classList.remove('orbit-ready');
        fall = undefined;
        ctx.clearRect(-724, -356, 1448, 1086);
        labCtx.clearRect(0, 0, 724, 543);
      } else if (visible && !document.hidden) {
        request = requestAnimationFrame(animate);
      }
    }
    motion.addEventListener('change', sync);
    document.addEventListener('visibilitychange', sync);
    new IntersectionObserver(([entry]) => {
      visible = entry.isIntersecting;
      sync();
    }).observe(scene);
  }).catch(() => {
    // Keep the original image if either asset cannot be decoded.
  });
})();
