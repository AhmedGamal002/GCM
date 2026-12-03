/**
 * A "are you sure?" box for an action that changes data (taking an asset out of its project, …):
 *
 *   window.gcmConfirm({ title, message, confirmText, danger: true }).then((ok) => { if (ok) … });
 *
 * Resolves true on Confirm, false when the user closes it. The texts are set with textContent (they may
 * carry user input, such as a project's name). One Bootstrap modal, built on first use and reused.
 */
'use strict';

const label = (key, fallback) => (window.gcmI18n && window.gcmI18n[key]) || fallback;

let modalEl = null;

function build() {
  if (modalEl) return modalEl;

  modalEl = document.createElement('div');
  modalEl.className = 'modal fade';
  modalEl.id = 'gcm-confirm-modal';
  modalEl.tabIndex = -1;
  modalEl.setAttribute('aria-hidden', 'true');
  modalEl.innerHTML =
    '<div class="modal-dialog modal-dialog-centered">' +
    '<div class="modal-content">' +
    '<div class="modal-header"><h5 class="modal-title"></h5>' +
    '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>' +
    '<div class="modal-body"><p class="mb-0" data-confirm-message></p></div>' +
    '<div class="modal-footer">' +
    '<button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal" data-confirm-cancel></button>' +
    '<button type="button" class="btn btn-primary" data-confirm-ok></button>' +
    '</div></div></div>';
  document.body.appendChild(modalEl);

  return modalEl;
}

window.gcmConfirm = function (options) {
  const opts = options || {};
  const el = build();
  const modal = window.bootstrap.Modal.getOrCreateInstance(el);
  const ok = el.querySelector('[data-confirm-ok]');

  el.querySelector('.modal-title').textContent = opts.title || label('confirm_title', 'Are you sure?');
  el.querySelector('[data-confirm-message]').textContent = opts.message || '';
  el.querySelector('[data-confirm-cancel]').textContent = opts.cancelText || label('confirm_cancel', 'Cancel');
  ok.textContent = opts.confirmText || label('confirm_ok', 'Confirm');
  ok.className = 'btn ' + (opts.danger ? 'btn-danger' : 'btn-primary');

  return new Promise((resolve) => {
    let confirmed = false;
    const onOk = () => {
      confirmed = true;
      modal.hide();
    };
    const onHidden = () => {
      ok.removeEventListener('click', onOk);
      el.removeEventListener('hidden.bs.modal', onHidden);
      resolve(confirmed);
    };
    ok.addEventListener('click', onOk);
    el.addEventListener('hidden.bs.modal', onHidden);
    modal.show();
  });
};
