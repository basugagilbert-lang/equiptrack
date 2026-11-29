(() => {
  const script = document.currentScript;
  const stylesheet = document.createElement('link');
  stylesheet.rel = 'stylesheet';
  stylesheet.href = new URL('dark-mode.css?v=2', script.src).href;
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
})();
