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

/* Motion for the rest of the page */
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const $$ = (s) => [...document.querySelectorAll(s)];

  const style = document.createElement('style');
  style.textContent = `
  .nav-brand img,.footer-brand img{animation:m-halo 3s ease-in-out infinite}
  @keyframes m-halo{50%{box-shadow:0 0 0 6px rgba(242,198,109,.28)}}
  .nav-links a{position:relative}
  .nav-links a:after{content:"";position:absolute;left:12px;right:12px;bottom:3px;height:2px;background:#f2c66d;transform:scaleX(0);transition:transform .3s}
  .nav-links a:hover:after,.nav-links a.active:after{transform:scaleX(1)}
  .nav-cta,.btn-primary{position:relative;overflow:hidden}
  .nav-cta:before,.btn-primary:before{content:"";position:absolute;top:0;bottom:0;width:40%;left:-60%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.45),transparent);animation:m-sweep 3.5s infinite}
  @keyframes m-sweep{40%,100%{left:130%}}
  .team-avatar{animation:m-avatar 4s ease-in-out infinite}
  @keyframes m-avatar{50%{transform:rotate(180deg) scale(1.1);box-shadow:0 0 0 7px rgba(167,139,250,.2)}}
  .course-tags span{animation:m-bob 3s ease-in-out infinite}
  .course-tags span:nth-child(even){animation-delay:-1.5s}
  @keyframes m-bob{50%{transform:translateY(-4px)}}
  .card-link span:last-child{animation:m-nudge 1.4s ease-in-out infinite}
  @keyframes m-nudge{50%{transform:translate(4px,-4px)}}
  .cta-section,footer{background-size:250% 250%;animation:m-flow 9s ease infinite alternate}
  .cta-section{background-image:linear-gradient(120deg,#1a2540,#35508c,#4b3f86,#1a2540)}
  footer{background-image:linear-gradient(120deg,#141e35,#243058,#141e35)}
  @keyframes m-flow{to{background-position:100% 100%}}
  .team-section,#courses{position:relative;isolation:isolate}
  .m-blob{position:absolute;z-index:-1;width:220px;height:220px;border-radius:50%;pointer-events:none;background:radial-gradient(circle,rgba(74,144,226,.22),transparent 70%);animation:m-drift 11s ease-in-out infinite alternate}
  @keyframes m-drift{to{translate:80px 90px;scale:1.4}}
  `;
  document.head.appendChild(style);

  $$('.team-section,#courses').forEach((section) => {
    [['4%', '0'], ['55%', '55%']].forEach(([top, left], i) => {
      const blob = document.createElement('span');
      blob.className = 'm-blob';
      blob.style.cssText = `top:${top};left:${left};animation-delay:-${i * 5}s`;
      section.appendChild(blob);
    });
  });

  // Headings, features and footer columns animate in as they appear
  const enter = new IntersectionObserver((entries) => entries.forEach((e) => {
    if (!e.isIntersecting) return;
    const el = e.target;
    const i = [...el.parentElement.children].indexOf(el);
    const from = el.matches('.section-title')
      ? { clipPath: 'inset(0 100% 0 0)', transform: 'translateX(-30px)' }
      : { opacity: 0, transform: 'translateY(35px) scale(.92)' };
    el.animate(
      [from, { clipPath: 'inset(0 0 0 0)', opacity: 1, transform: 'none' }],
      { duration: 900, delay: i * 120, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'backwards' }
    );
    enter.unobserve(el);
  }), { threshold: 0.2 });
  $$('.section-title,.section-label,.feature,.cta-inner h2,.footer-grid>div').forEach((el) => enter.observe(el));

  // 3D tilt on cards, following mouse or finger
  $$('.course-card,.team-card,.about-visual').forEach((card) => {
    card.addEventListener('pointermove', (e) => {
      const r = card.getBoundingClientRect();
      const x = (e.clientX - r.left) / r.width - 0.5;
      const y = (e.clientY - r.top) / r.height - 0.5;
      card.style.transform = `perspective(700px) rotateX(${-y * 10}deg) rotateY(${x * 10}deg) translateY(-5px)`;
    });
    ['pointerleave', 'pointercancel', 'pointerup'].forEach((type) =>
      card.addEventListener(type, () => (card.style.transform = ''))
    );
  });

  // Sparks on click or tap
  addEventListener('pointerdown', (e) => {
    for (let i = 0; i < 10; i++) {
      const dot = document.createElement('span');
      dot.style.cssText = `position:fixed;left:${e.clientX}px;top:${e.clientY}px;width:6px;height:6px;border-radius:50%;z-index:2000;pointer-events:none;background:${i % 2 ? '#4a90e2' : '#f2c66d'}`;
      document.body.appendChild(dot);
      const a = (i / 10) * Math.PI * 2;
      dot.animate(
        [{ transform: 'none', opacity: 1 }, { transform: `translate(${Math.cos(a) * 45}px,${Math.sin(a) * 45}px) scale(0)`, opacity: 0 }],
        { duration: 600, easing: 'ease-out' }
      ).onfinish = () => dot.remove();
    }
  });
})();
