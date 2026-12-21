/**
 * The sign-in lasts a fixed time (SignInWindow). Ten minutes before the end every open page says so, and once it is over
 * the notice stays with a link that opens the login page in a new tab: what was typed here is not lost — after signing in
 * there, the same form saves (axios sends the new session's cookies).
 *
 * window.gcmSignInEndsIn = seconds left when the page was built (commonMaster.blade.php); missing for guests.
 */
const WARN_SECONDS = 600;

document.addEventListener('DOMContentLoaded', () => {
  if (typeof window.gcmSignInEndsIn !== 'number') return;

  const t = window.gcmI18n || {};
  const endsAt = Date.now() + window.gcmSignInEndsIn * 1000;
  let holder = null;
  let over = false;

  function show(text, link) {
    if (!holder) {
      holder = document.createElement('div');
      holder.id = 'gcm-session-notice';
      holder.setAttribute('role', 'alert');
      holder.className = 'bg-body rounded shadow-lg';
      holder.style.cssText = 'position:fixed;inset-inline:1rem;bottom:1rem;z-index:1100;max-width:40rem;margin-inline:auto';
      document.body.appendChild(holder);
    }
    holder.textContent = '';
    const box = document.createElement('div');
    box.className = 'alert d-flex align-items-center gap-3 mb-0 ' + (link ? 'alert-danger' : 'alert-warning');
    holder.appendChild(box);
    const words = document.createElement('div');
    words.className = 'flex-grow-1 text-heading';
    words.textContent = text;
    box.appendChild(words);
    if (link) {
      const a = document.createElement('a');
      a.href = '/login';
      a.target = '_blank';
      a.className = 'btn btn-sm btn-danger text-nowrap';
      a.textContent = t.session_sign_in || '';
      box.appendChild(a);
    }
  }

  function hide() {
    if (holder) holder.remove();
    holder = null;
  }

  function ended() {
    over = true;
    clearInterval(timer);
    show(t.session_over || '', true);
  }

  function tick() {
    const left = Math.round((endsAt - Date.now()) / 1000);
    if (left <= 0) ended();
    else if (left <= WARN_SECONDS) show((t.session_ends_in || '').replace(':m', Math.ceil(left / 60)), false);
  }

  const timer = setInterval(tick, 15000);
  tick();

  if (window.axios) {
    window.axios.interceptors.response.use(
      (response) => {
        // signed in again in another tab: this page works again
        if (over) {
          over = false;
          hide();
        }
        return response;
      },
      (error) => {
        if (error && error.response && error.response.status === 401) ended();
        return Promise.reject(error);
      }
    );
  }
});
