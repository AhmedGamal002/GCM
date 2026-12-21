import './bootstrap';
import './busy';
import './gcm-errors';
import './page-loader';
import './vacation-readonly';
import './required-marks';
import './gcm-select2';
import './gcm-fetch-all';
import './gcm-map-embed';
import './gcm-affiliation';
import './gcm-prefix-check';
import './expiry-bar';
import './gcm-attachment';
import './gcm-link';
import './gcm-confirm';
import './gcm-geo';
import './gcm-camera';
import './gcm-signature-pad';
import './gcm-trip-lists';
import './gcm-otp';
import './gcm-notifications';
import './gcm-session';
/*
  Add custom scripts here
*/
import.meta.glob([
  '../assets/img/**',
  // '../assets/json/**',
  '../assets/vendor/fonts/**'
]);

// Tenant-user logout via the API — same /api/v1/auth/logout endpoint the
// mobile app will use later. See navbar.blade.php's #api-logout-link.
document.addEventListener('DOMContentLoaded', function () {
  const logoutLink = document.getElementById('api-logout-link');

  if (logoutLink) {
    logoutLink.addEventListener('click', function () {
      window.axios.post('/api/v1/auth/logout').finally(function () {
        window.location.href = '/login';
      });
    });
  }
});

// Navbar current date & time (FRD: topbar shows the current date and time
// live) — see navbar.blade.php's #navbar-datetime: the text only, the calendar
// icon beside it and the colour/weight (.gcm-navbar-datetime) stay put.
document.addEventListener('DOMContentLoaded', function () {
  const el = document.getElementById('navbar-datetime');
  if (!el) return;

  // Platform (Super Admin) pages stay English regardless of the tenant-side
  // session locale — see PROJECT_NOTES.md's Platform-pages-are-always-English rule.
  const isPlatform = window.location.pathname.startsWith('/platform');
  const arabic = !isPlatform && document.documentElement.lang === 'ar';

  // The same shape in both languages: day/month/year, then the time (17/12/2026, 12:08 PM).
  function render() {
    const now = new Date();
    el.textContent = arabic
      ? now.toLocaleString('ar-EG', { dateStyle: 'medium', timeStyle: 'short' })
      : now.toLocaleDateString('en-GB') + ', ' + now.toLocaleTimeString('en-US', { timeStyle: 'short' });
  }

  render();
  setInterval(render, 30000);
});
