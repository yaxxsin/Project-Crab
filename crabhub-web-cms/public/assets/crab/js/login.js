/* CrabHub web — halaman login. Validasi ringan di browser; pemeriksaan akun di server (Auth::attempt). */
(function () {
  const $ = (s) => document.querySelector(s);

  function setPasswordVisible(on) {
    const btn = $('#loginTogglePassword');
    $('#loginPassword').type = on ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(on));
    btn.setAttribute('aria-label', on ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    btn.querySelector('use').setAttribute('href', on ? '#i-eye-off' : '#i-eye');
  }

  function submit(e) {
    const email = $('#loginEmail'), password = $('#loginPassword'), btn = $('#loginSubmit');
    const emailBad = !/^\S+@\S+\.\S+$/.test(email.value.trim());
    const passwordBad = !password.value;
    $('#eLoginEmail').textContent = emailBad ? 'Masukkan email yang valid.' : '';
    $('#eLoginPassword').textContent = passwordBad ? 'Masukkan kata sandi.' : '';
    email.setAttribute('aria-invalid', String(emailBad));
    password.setAttribute('aria-invalid', String(passwordBad));
    $('#loginError').hidden = true;
    if (emailBad || passwordBad) {
      e.preventDefault();
      (emailBad ? email : password).focus();
      return;
    }
    btn.disabled = true;
    btn.textContent = 'Memeriksa…';
  }

  document.addEventListener('DOMContentLoaded', () => {
    $('#loginForm').addEventListener('submit', submit);
    $('#loginTogglePassword').addEventListener('click', () => setPasswordVisible($('#loginPassword').type === 'password'));
    $('#loginForgot').addEventListener('click', () => CH.ui.toast('Atur ulang kata sandi: hubungi owner tambak'));
    const demo = $('#loginDemo');
    if (demo) demo.addEventListener('click', (e) => {
      const b = e.target.closest('[data-demo]');
      if (!b) return;
      $('#loginEmail').value = b.dataset.demo;
      $('#loginPassword').value = demo.dataset.password;
      $('#loginSubmit').focus();
    });
    ($('#loginEmail').value ? $('#loginPassword') : $('#loginEmail')).focus();
  });
})();
