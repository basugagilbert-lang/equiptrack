(() => {
  const script = document.currentScript;
  const stylesheet = document.createElement('link');
  stylesheet.rel = 'stylesheet';
  stylesheet.href = new URL('dark-mode.css?v=6', script.src).href;
  document.head.appendChild(stylesheet);

  const button = document.createElement('button');
  button.className = 'global-theme-toggle';
  button.type = 'button';
  button.innerHTML = '<i class="bi bi-moon-stars" aria-hidden="true"></i>';
  const brand = document.querySelector('.brand, .profile-brand, .portal-brand, .admin-brand, .auth-brandbar');
  if (brand && brand.parentNode) {
    const tools = document.createElement('div');
    tools.className = 'theme-brand-tools';
    brand.parentNode.insertBefore(tools, brand);
    tools.append(brand, button);
  } else {
    button.classList.add('theme-floating');
    document.body.appendChild(button);
  }

  const applyTheme = theme => {
    document.body.dataset.theme = theme;
    button.innerHTML = theme === 'dark'
      ? '<i class="bi bi-sun" aria-hidden="true"></i>'
      : '<i class="bi bi-moon-stars" aria-hidden="true"></i>';
    button.setAttribute('aria-label', theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
    button.title = theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
  };

  let savedTheme = 'light';
  try { savedTheme = localStorage.getItem('equiptrack-theme') || 'light'; } catch (_) {}
  applyTheme(savedTheme);
  button.addEventListener('click', () => {
    const nextTheme = document.body.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('equiptrack-theme', nextTheme); } catch (_) {}
    applyTheme(nextTheme);
  });

  const mobileNavToggle = document.querySelector('.mobile-nav-toggle');
  const landingHeader = mobileNavToggle && mobileNavToggle.closest('.site-header');
  if (mobileNavToggle && landingHeader) {
    const closeMobileNav = () => {
      landingHeader.classList.remove('nav-open');
      mobileNavToggle.setAttribute('aria-expanded', 'false');
      mobileNavToggle.setAttribute('aria-label', 'Open navigation');
      mobileNavToggle.innerHTML = '<i class="bi bi-list" aria-hidden="true"></i>';
    };
    mobileNavToggle.addEventListener('click', () => {
      const isOpen = landingHeader.classList.toggle('nav-open');
      mobileNavToggle.setAttribute('aria-expanded', String(isOpen));
      mobileNavToggle.setAttribute('aria-label', isOpen ? 'Close navigation' : 'Open navigation');
      mobileNavToggle.innerHTML = isOpen
        ? '<i class="bi bi-x-lg" aria-hidden="true"></i>'
        : '<i class="bi bi-list" aria-hidden="true"></i>';
    });
    landingHeader.querySelectorAll('nav a').forEach(link => link.addEventListener('click', closeMobileNav));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeMobileNav(); });
    window.addEventListener('resize', () => { if (window.innerWidth > 900) closeMobileNav(); });
  }

  const revealTargets = document.querySelectorAll([
    '.hero-copy', '.hero-art', '.stats-strip > div', '.process-step',
    '.feature-card', '.role-card', '.access-section',
    '.portal-content > h2', '.portal-content > .stats > *', '.portal-content > section',
    '.admin-page-heading', '.admin-stat', '.admin-chart-card', '.admin-main > section'
  ].join(','));
  if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.body.classList.add('scroll-reveal-enabled');
    const observer = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('scroll-revealed');
        observer.unobserve(entry.target);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -36px 0px' });
    revealTargets.forEach((element, index) => {
      element.classList.add('scroll-reveal');
      element.style.setProperty('--reveal-delay', `${(index % 5) * 70}ms`);
      observer.observe(element);
    });
  }
})();
