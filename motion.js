/* AIFLA motion graphics. Add before </body>: <script src="motion.js"></script> */
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];

  const style = document.createElement('style');
  style.textContent = `
  .m-net{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
  .m-bar{position:fixed;left:0;top:0;height:3px;width:100%;z-index:1100;transform-origin:0 50%;transform:scaleX(0);background:linear-gradient(90deg,#4a90e2,#a78bfa,#f2c66d)}
  .hero h1,.hero-badge,.hero-copy>p,.hero-stats{animation:fadeUp .8s both}
  .hero h1{animation-delay:.15s}.hero-copy>p{animation-delay:.35s}.hero-stats{animation-delay:.5s}
  .hero h1 span{background-image:linear-gradient(90deg,#69b7ff,#b4a0ff,#f2c66d,#69b7ff);background-size:300% 100%;animation:m-shine 8s linear infinite}
  @keyframes m-shine{to{background-position:300% 0}}
  .logo-halo>img{animation:m-float 5s ease-in-out infinite}
  @keyframes m-float{50%{transform:translateY(-10px)}}
  .m-orbit{position:absolute;inset:-4px;z-index:2;pointer-events:none;animation:spin 18s linear infinite}
  .m-orbit b{position:absolute;width:44px;height:44px;margin:-22px;display:grid;place-items:center;border-radius:50%;background:#243058;border:1px solid #69b7ff;color:#fff;font-size:12px;box-shadow:0 0 18px rgba(105,183,255,.55);animation:spin 18s linear infinite reverse}
  .course-icon{animation:m-glow 3s ease-in-out infinite}
  @keyframes m-glow{50%{box-shadow:0 0 0 8px rgba(74,144,226,.14)}}
  .about-visual:before{animation:m-ring 6s ease-in-out infinite}
  @keyframes m-ring{50%{transform:scale(1.08)}}
  `;
  document.head.appendChild(style);

  // Symbols orbiting the logo
  const halo = $('.logo-halo');
  if (halo) {
    const orbit = document.createElement('div');
    orbit.className = 'm-orbit';
    orbit.setAttribute('aria-hidden', 'true');
    orbit.innerHTML = [['AI', 50, 0], ['Py', 93, 75], ['</>', 7, 75]]
      .map(([t, x, y]) => `<b style="left:${x}%;top:${y}%">${t.replace(/</g, '&lt;')}</b>`)
      .join('');
    halo.appendChild(orbit);
  }

  // Scroll progress bar
  const bar = document.createElement('div');
  bar.className = 'm-bar';
  document.body.appendChild(bar);
  const progress = () => {
    const max = document.documentElement.scrollHeight - innerHeight;
    bar.style.transform = `scaleX(${max > 0 ? scrollY / max : 0})`;
  };
  addEventListener('scroll', progress, { passive: true });
  progress();

  // Staggered card entrances
  $$('.course-grid,.team-grid').forEach((grid) =>
    [...grid.children].forEach((card, i) => {
      card.style.transitionDelay = `${(i % 4) * 0.12}s`;
      card.addEventListener('transitionend', () => (card.style.transitionDelay = '0s'), { once: true });
    })
  );

  // Animated neural network behind the hero
  const hero = $('.hero-bg');
  if (!hero) return;
  const canvas = document.createElement('canvas');
  canvas.className = 'm-net';
  hero.appendChild(canvas);
  const ctx = canvas.getContext('2d');
  let w, h, nodes, frame = 0, visible = true;

  function resize() {
    const r = hero.getBoundingClientRect();
    const dpr = Math.min(devicePixelRatio || 1, 2);
    w = r.width; h = r.height;
    canvas.width = w * dpr; canvas.height = h * dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    nodes = Array.from({ length: w < 600 ? 28 : 65 }, () => ({
      x: Math.random() * w, y: Math.random() * h,
      vx: (Math.random() - 0.5) * 0.35, vy: (Math.random() - 0.5) * 0.35
    }));
  }

  function draw(time) {
    frame = 0;
    ctx.clearRect(0, 0, w, h);
    nodes.forEach((a, i) => {
      a.x += a.vx; a.y += a.vy;
      if (a.x < 0 || a.x > w) a.vx *= -1;
      if (a.y < 0 || a.y > h) a.vy *= -1;
      ctx.fillStyle = 'rgba(140,195,255,.7)';
      ctx.beginPath(); ctx.arc(a.x, a.y, 2, 0, 7); ctx.fill();
      for (let j = i + 1; j < nodes.length; j++) {
        const b = nodes[j], d = Math.hypot(a.x - b.x, a.y - b.y);
        if (d > 130) continue;
        ctx.strokeStyle = `rgba(130,170,255,${0.3 * (1 - d / 130)})`;
        ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke();
        if ((i + j) % 9 === 0) { // data pulse travelling along the link
          const t = (time / 1600 + i * 0.13) % 1;
          ctx.fillStyle = '#f2c66d';
          ctx.beginPath(); ctx.arc(a.x + (b.x - a.x) * t, a.y + (b.y - a.y) * t, 1.7, 0, 7); ctx.fill();
        }
      }
    });
    if (visible) frame = requestAnimationFrame(draw);
  }

  resize();
  let lastWidth = innerWidth;
  addEventListener('resize', () => {
    if (innerWidth !== lastWidth) { lastWidth = innerWidth; resize(); }
  });
  new IntersectionObserver(([e]) => {
    visible = e.isIntersecting;
    if (visible && !frame) frame = requestAnimationFrame(draw);
  }).observe(hero);
})();
