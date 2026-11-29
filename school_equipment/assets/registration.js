document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.register-box').forEach(form => {
    const password = form.querySelector('[name="password"]');
    const confirmPassword = form.querySelector('[name="confirm_password"]');
    const studentConfirmPassword = form.querySelector('[name="confirm"]');
    const confirmation = confirmPassword || studentConfirmPassword;
    const minimumLength = Number(form.dataset.passwordMinLength);
    if (!password || !confirmation || !Number.isInteger(minimumLength) || minimumLength < 1) return;

    const validatePassword = () => {
      const value = password.value;
      const requirements = [];
      if (value.length < minimumLength) requirements.push(`at least ${minimumLength} characters`);
      if (!/[A-Z]/.test(value)) requirements.push('an uppercase letter');
      if (!/[a-z]/.test(value)) requirements.push('a lowercase letter');
      if (!/[0-9]/.test(value)) requirements.push('a number');
      const requirementText = requirements.length < 2
        ? (requirements[0] || '')
        : requirements.length === 2
          ? requirements.join(' and ')
          : requirements.slice(0, -1).join(', ') + ', and ' + requirements[requirements.length - 1];
      const passwordMessage = requirements.length
        ? `Password needs ${requirementText}.`
        : '';
      password.setCustomValidity(passwordMessage);
      confirmation.setCustomValidity(confirmation.value && confirmation.value !== value
        ? 'Passwords do not match.' : '');
    };
    password.addEventListener('input', validatePassword);
    confirmation.addEventListener('input', validatePassword);
    form.addEventListener('submit', validatePassword);
  });

  document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.addEventListener('click', () => {
      const inputId = button.dataset.passwordToggle;
      const input = inputId ? document.getElementById(inputId) : null;
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      const toggleText = button.querySelector('.toggle-text');
      const toggleIcon = button.querySelector('.bi');
      if (toggleText) toggleText.textContent = show ? 'Hide' : 'Show';
      if (toggleIcon) toggleIcon.className = 'bi ' + (show ? 'bi-eye-slash' : 'bi-eye');
      button.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' ' + (input.dataset.passwordLabel || 'password'));
    });
  });
});
