(function () {
  'use strict';

  const form = document.getElementById('gradpath-login-form');
  const emailInput = document.getElementById('login-email');
  const passwordInput = document.getElementById('login-password');
  const toggleBtn = document.getElementById('toggle-password-btn');
  const submitBtn = document.getElementById('login-submit-btn');
  const errorBox = document.getElementById('login-error-box');
  const errorText = document.getElementById('login-error-text');

  if (!form || !emailInput || !passwordInput || !submitBtn) return;

  function showInlineError(message) {
    if (!errorBox || !errorText) return;
    errorText.textContent = message;
    errorBox.classList.remove('hidden');
    errorBox.classList.add('flex');
  }

  function clearInlineError() {
    if (!errorBox || !errorText) return;
    errorText.textContent = '';
    errorBox.classList.add('hidden');
    errorBox.classList.remove('flex');
  }

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      const isPassword = passwordInput.type === 'password';
      passwordInput.type = isPassword ? 'text' : 'password';
      toggleBtn.textContent = isPassword ? 'Tutup' : 'Lihat';
    });
  }

  emailInput.addEventListener('input', clearInlineError);
  passwordInput.addEventListener('input', clearInlineError);

  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    clearInlineError();

    const email = emailInput.value.trim();
    const password = passwordInput.value;

    if (!email || !password) {
      showInlineError('Mohon masukkan email dan kata sandi Anda.');
      return;
    }

    submitBtn.disabled = true;
    submitBtn.textContent = 'Memproses...';

    try {
      const result = await window.GradPathApi.login(email, password);
      const role = result && result.role ? result.role : 'mahasiswa';
      const targetRoutes = {
        mahasiswa: '/mahasiswa/dashboard',
        dosen: '/dosen/dashboard',
        kaprodi: '/kaprodi/dashboard',
      };
      window.location.assign(targetRoutes[role] || '/');
    } catch (err) {
      const message =
        err && err.message
          ? err.message
          : 'Email atau kata sandi tidak sesuai. Silakan periksa kembali kredensial Anda.';
      showInlineError(message);
      window.GradPathToast.showApiError(err);
    } finally {
      submitBtn.disabled = false;
      submitBtn.textContent = 'Masuk';
    }
  });
})();
