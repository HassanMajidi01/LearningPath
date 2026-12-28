(() => {
  const canvas = document.querySelector('.hero-art .orbit');
  const scene = canvas.parentElement;
  const artwork = scene.querySelector('.globe');
  const motion = matchMedia('(prefers-reduced-motion: no-preference)');
  const ctx = canvas.getContext('2d');
  if (!ctx || !window.IntersectionObserver) return;

  // Use the original illustration's coordinates for the orbit and pencil.
  canvas.width = 1086;
  canvas.height = 815;
  ctx.scale(.75, .75);
  ctx.translate(724, 356);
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

    function drawOrbit(front, angle) {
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
      if (front === (Math.sin(angle) >= 0)) {
        ctx.translate(435 * Math.cos(angle), 105 * Math.sin(angle));
        ctx.rotate(.32 + .24 * Math.sin(angle));
        const scale = .54 + .16 * Math.sin(angle);
        ctx.scale(scale, scale);
        // Anchor the graphite tip to the ellipse.
        ctx.clip(new Path2D('M-4 2 L23 -105 L165 -310 Q187 -355 237 -312 Q262 -290 236 -256 L92 -56 Z'));
        ctx.drawImage(artwork, -1142, -386);
      }
      ctx.restore();
    }

    let visible = false, request = 0, elapsed = 0, last = 0;
    function animate(now) {
      request = requestAnimationFrame(animate);
      if (last && now - last < 32) return;
      if (last) elapsed += now - last;
      last = now;
      const angle = tau * elapsed / 9500;
      ctx.clearRect(-724, -356, 1448, 1086);
      drawOrbit(false, angle);
      drawEarth(elapsed);
      drawOrbit(true, angle);
      scene.classList.add('orbit-ready');
    }

    function sync() {
      cancelAnimationFrame(request);
      last = 0;
      if (!motion.matches) {
        scene.classList.remove('orbit-ready');
        ctx.clearRect(-724, -356, 1448, 1086);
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
