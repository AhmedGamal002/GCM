/**
 * General Settings page (system admin) — how many hours a sign-in lasts.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
  const t = window.settingsTranslations || {};
  const URL = '/api/v1/settings/general';

  const loading = document.getElementById('general-loading');
  const form = document.getElementById('generalSettingsForm');
  const okBox = document.getElementById('general-ok');
  const errorBox = document.getElementById('general-error');
  const fields = ['sign_in_hours'];

  function fill(data) {
    fields.forEach(function (name) {
      document.getElementById(name).value = data[name] === null ? '' : data[name];
    });
  }

  function showBox(box, text) {
    box.textContent = text;
    box.classList.remove('d-none');
    box.scrollIntoView({ block: 'center' });
  }

  function clearFeedback() {
    okBox.classList.add('d-none');
    errorBox.classList.add('d-none');
    form.querySelectorAll('[data-feedback]').forEach(function (el) {
      el.textContent = '';
      el.classList.add('d-none');
    });
  }

  window.axios
    .get(URL)
    .then(function (response) {
      fill(response.data.data);
      loading.classList.add('d-none');
      form.classList.remove('d-none');
    })
    .catch(function (error) {
      loading.classList.add('d-none');
      showBox(errorBox, window.gcmErrorMessage(error));
    });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    clearFeedback();

    const payload = {};
    fields.forEach(function (name) {
      payload[name] = document.getElementById(name).value;
    });

    window.gcmBusy.start();

    window.axios
      .patch(URL, payload)
      .then(function (response) {
        window.gcmBusy.stop();
        fill(response.data.data);
        showBox(okBox, t.saved);
      })
      .catch(function (error) {
        window.gcmBusy.stop();

        const errors = (error.response && error.response.status === 422 && error.response.data.errors) || {};
        fields.forEach(function (name) {
          if (!errors[name]) return;
          const feedback = document.getElementById(name).parentElement.querySelector('[data-feedback]');
          feedback.textContent = errors[name][0];
          feedback.classList.remove('d-none');
        });

        showBox(errorBox, window.gcmErrorMessage(error));
      });
  });
});
