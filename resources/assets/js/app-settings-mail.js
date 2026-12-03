/**
 * General Settings page (system admin) — the e-mail settings card and its "send test e-mail" button.
 * The saved password never reaches this page: an empty password field means "the saved one".
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
  const t = window.mailSettingsTranslations || {};
  const presets = window.mailSettingsPresets || {};

  const byId = id => document.getElementById(id);
  const form = byId('mailSettingsForm');
  const testForm = byId('mailTestForm');
  const okBox = byId('mail-ok');
  const errorBox = byId('mail-error');
  const testResult = byId('mail-test-result');
  const password = byId('mail_password');

  const show = (el, on) => el.classList.toggle('d-none', !on);

  function setSelect(id, value) {
    const select = byId(id);
    select.value = String(value);
    if (window.$) window.$(select).trigger('change');
  }

  /* ---- what shows and what doesn't ---- */

  function refreshHints() {
    const preset = byId('mail_preset').value;
    document.querySelectorAll('#mail-preset-hint [data-hint]').forEach(el => show(el, el.dataset.hint === preset));
    show(byId('mail-preset-hint'), !!preset);
    show(byId('mail-no-encryption'), byId('encryption').value === 'none');
  }

  // The provider whose server name is in the form, so its hint shows for saved settings too.
  function presetOf(host) {
    return Object.keys(presets).find(key => presets[key].host === host) || '';
  }

  function showLastTest(test) {
    show(byId('mail-last-test'), !!test);
    if (!test) return;

    byId('mail-last-badge').className = 'badge ' + (test.ok ? 'bg-label-success' : 'bg-label-danger');
    byId('mail-last-badge').textContent = test.ok ? t.sent : t.failed;
    byId('mail-last-at').textContent = test.at_label;
    byId('mail-last-to').textContent = test.to || '';
    byId('mail-last-message').textContent = test.ok ? '' : test.message;
    show(byId('mail-last-old'), !test.current);
  }

  function fill(data) {
    show(byId('mail-not-sending'), !data.delivers && !data.host);
    show(byId('mail-not-in-use'), !data.in_use && !!data.host);
    byId('host').value = data.host || '';
    byId('username').value = data.username || '';
    byId('from_address').value = data.from_address || '';
    byId('from_name').value = data.from_name || '';
    password.value = '';
    show(byId('mail-password-saved'), data.has_password);
    if (data.port) setSelect('port', data.port);
    if (data.encryption) setSelect('encryption', data.encryption);
    setSelect('mail_preset', presetOf(data.host));
    showLastTest(data.last_test);
    refreshHints();
  }

  /* ---- messages ---- */

  function clearFeedback() {
    [okBox, errorBox, testResult].forEach(el => show(el, false));
    document.querySelectorAll('#mailSettingsForm [data-feedback], #mailTestForm [data-feedback]').forEach(function (el) {
      el.textContent = '';
      show(el, false);
    });
  }

  function showErrors(error) {
    const errors = (error.response && error.response.status === 422 && error.response.data.errors) || {};
    Object.keys(errors).forEach(function (name) {
      const feedback = document.querySelector('[data-feedback="' + name + '"]');
      if (!feedback) return;
      feedback.textContent = errors[name][0];
      show(feedback, true);
    });

    errorBox.textContent = (error.response && error.response.data && error.response.data.message) || t.generic_error;
    show(errorBox, true);
    errorBox.scrollIntoView({ block: 'center' });
  }

  function payload() {
    return {
      host: byId('host').value.trim(),
      port: byId('port').value,
      encryption: byId('encryption').value,
      username: byId('username').value.trim(),
      password: password.value,
      from_address: byId('from_address').value.trim(),
      from_name: byId('from_name').value.trim()
    };
  }

  /* ---- wiring ---- */

  window.initGcmSelects(form);

  // Select2 announces its changes through jQuery, not as native events.
  window.$('#mail_preset').on('select2:select', function () {
    const preset = presets[byId('mail_preset').value];
    if (preset) {
      byId('host').value = preset.host;
      setSelect('port', preset.port);
      setSelect('encryption', preset.encryption);
    }
    refreshHints();
  });
  window.$('#encryption').on('change', refreshHints);

  // Typing another server name is no longer the chosen provider.
  byId('host').addEventListener('input', function () {
    setSelect('mail_preset', presetOf(byId('host').value.trim().toLowerCase()));
    refreshHints();
  });

  window.axios
    .get('/api/v1/settings/mail')
    .then(function (response) {
      fill(response.data.data);
      show(byId('mail-loading'), false);
      show(form, true);
      show(testForm, true);
    })
    .catch(function (error) {
      show(byId('mail-loading'), false);
      showErrors(error);
    });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    clearFeedback();
    window.gcmBusy.start();

    window.axios
      .patch('/api/v1/settings/mail', payload())
      .then(function (response) {
        window.gcmBusy.stop();
        fill(response.data.data);
        okBox.textContent = t.saved;
        show(okBox, true);
        okBox.scrollIntoView({ block: 'center' });
      })
      .catch(function (error) {
        window.gcmBusy.stop();
        showErrors(error);
      });
  });

  testForm.addEventListener('submit', function (e) {
    e.preventDefault();
    clearFeedback();
    window.gcmBusy.start({ message: t.testing });

    window.axios
      .post('/api/v1/settings/mail/test', Object.assign(payload(), { test_to: byId('test_to').value.trim() }))
      .then(function (response) {
        window.gcmBusy.stop();
        const test = response.data.data.last_test;
        testResult.className = 'alert mb-0 ' + (test.ok ? 'alert-success' : 'alert-danger');
        testResult.textContent = test.message;
        showLastTest(test);
      })
      .catch(function (error) {
        window.gcmBusy.stop();
        showErrors(error);
      });
  });
});
