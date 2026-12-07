/* CrabHub desktop — halaman login dan sesi */
(function () {
  const $ = (s) => document.querySelector(s);
  let onReady = () => {};

  CH.auth = {
    user: () => CRAB_AUTH.current('desktop'),
    isOwner: () => { const u = CRAB_AUTH.current('desktop'); return !!u && u.role === 'owner'; }
  };

  function applyUser(u) {
    $('.user-card .avatar').textContent = u.initials;
    $('.user-card b').textContent = u.name;
    $('.user-card div span').textContent = u.roleLabel;
  }

  function showLogin() {
    document.body.classList.add('is-login');
    document.title = 'Masuk — CrabHub Owner';
    $('#loginPassword').value = '';
    $('#loginEmail').focus();
  }

  function enterApp(u) {
    applyUser(u);
    document.body.classList.remove('is-login');
    onReady();
  }

  function setPasswordVisible(on) {
    const btn = $('#loginTogglePassword');
    $('#loginPassword').type = on ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(on));
    btn.setAttribute('aria-label', on ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    btn.querySelector('use').setAttribute('href', on ? '#i-eye-off' : '#i-eye');
  }

  function showError(message) {
    const el = $('#loginError');
    el.textContent = message;
    el.hidden = !message;
  }

  function submit(e) {
    e.preventDefault();
    const email = $('#loginEmail'), password = $('#loginPassword'), btn = $('#loginSubmit');
    if (btn.disabled) return;
    const emailBad = !/^\S+@\S+\.\S+$/.test(email.value.trim());
    const passwordBad = !password.value;
    $('#eLoginEmail').textContent = emailBad ? 'Masukkan email yang valid.' : '';
    $('#eLoginPassword').textContent = passwordBad ? 'Masukkan kata sandi.' : '';
    email.setAttribute('aria-invalid', String(emailBad));
    password.setAttribute('aria-invalid', String(passwordBad));
    showError('');
    if (emailBad) return email.focus();
    if (passwordBad) return password.focus();

    btn.disabled = true;
    btn.textContent = 'Memeriksa…';
    setTimeout(() => { // meniru jeda permintaan ke server
      btn.disabled = false;
      btn.textContent = 'Masuk';
      const account = CRAB_AUTH.verify(email.value, password.value);
      password.value = '';
      setPasswordVisible(false);
      if (!account) { showError('Email atau kata sandi salah.'); return password.focus(); }
      if (account.role === 'worker') { showError('Akun pekerja lapangan masuk lewat aplikasi mobile.'); return email.focus(); }
      CRAB_AUTH.start('desktop', account);
      enterApp(account);
    }, 350);
  }

  /** Dipanggil core.js saat halaman siap; onReady menggambar dashboard. */
  CH.ui.requireLogin = function (ready) {
    onReady = ready;
    $('#loginMap').innerHTML = Array.from({ length: 90 }, (_, i) => `<i class="${i % 17 === 5 ? 'e' : i % 23 === 7 ? 'r' : i === 40 || i === 67 ? 'a' : ''}"></i>`).join('');
    $('#loginDemo').innerHTML = CRAB_AUTH.accounts.map((a) => `<button type="button" class="chip chip--sm" data-demo="${a.email}">${a.roleLabel}</button>`).join('');
    $('#loginForm').addEventListener('submit', submit);
    $('#loginTogglePassword').addEventListener('click', () => setPasswordVisible($('#loginPassword').type === 'password'));
    $('#loginForgot').addEventListener('click', () => CH.ui.toast('Tautan atur ulang kata sandi dikirim (contoh)'));
    $('#loginDemo').addEventListener('click', (e) => {
      const b = e.target.closest('[data-demo]');
      if (!b) return;
      $('#loginEmail').value = b.dataset.demo;
      $('#loginPassword').value = CRAB_AUTH.demoPassword;
      showError('');
      $('#loginSubmit').focus();
    });
    $('#logoutBtn').addEventListener('click', () => {
      CRAB_AUTH.end('desktop');
      CH.ui.drawer.close(true);
      CH.ui.modal.close(true);
      showLogin();
    });

    const user = CH.auth.user();
    if (user) enterApp(user); else showLogin();
  };
})();
