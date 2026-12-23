/**
 * Sharing the trip's live photo (client review 2026-12-22, row 7; product owner 2026-12-23): the photo itself is sent, and
 * the user picks whom to send it to. Nothing leaves the system by itself: no public link, no WhatsApp account of ours,
 * and the browser never tells us who received it.
 *
 *   const share = sharePhoto();   share.load(url, name)   // no url = the trip has no photo
 *
 * Works on _share-photo.blade.php (the button and its texts) and the page's #trip-share-note, in the details page of
 * every role that may open the photo: GCM staff, the client's accounts and the driver.
 *
 * One button, «مشاركة», on every device (product owner, 2026-12-23):
 *  - on a phone, the phone's own share list opens with the photo in it, and WhatsApp is one of its choices;
 *  - on a computer, WhatsApp's own app opens, not its site. A link can hand the app no file, so the photo is copied and a
 *    window says to choose the chat and press Ctrl+V before the app comes to the front. The browser does not tell whether
 *    the app is installed, so the line left on this page says it must be.
 *  - Where a phone's browser cannot share files, or the copy is refused: the photo is downloaded to be attached.
 *
 * The photo is fetched when the page shows it, not on the click: a browser opens the share list, writes the clipboard or
 * opens an app only straight from the tap.
 */
'use strict';

const EXTENSIONS = { 'image/jpeg': 'jpg', 'image/png': 'png' };
const WHATSAPP_APP = 'whatsapp://';

/** A phone or a tablet. Its name is asked first: some phones with a pen answer the pointer question like a mouse would. */
const onPhone = () =>
  Boolean(navigator.userAgentData && navigator.userAgentData.mobile) ||
  /Android|iPhone|iPad|iPod/i.test(navigator.userAgent) ||
  window.matchMedia('(pointer: coarse)').matches;

const canShare = (file) => Boolean(navigator.share && navigator.canShare && navigator.canShare({ files: [file] }));

/** The clipboard takes pictures as PNG only. */
async function asPng(blob) {
  if (blob.type === 'image/png') return blob;
  const bitmap = await createImageBitmap(blob);
  const canvas = document.createElement('canvas');
  canvas.width = bitmap.width;
  canvas.height = bitmap.height;
  canvas.getContext('2d').drawImage(bitmap, 0, 0);

  return new Promise((resolve, reject) => canvas.toBlob((png) => (png ? resolve(png) : reject(new Error('No PNG'))), 'image/png'));
}

export function sharePhoto() {
  const box = document.getElementById('trip-share');
  const button = document.getElementById('trip-share-button');
  const note = document.getElementById('trip-share-note');
  const t = JSON.parse(box.dataset.texts);
  let photo = null; // the File, once it is here
  let png = null; // the same photo for the clipboard, on a computer
  let source = null; // { url, name }

  function notify(message, isError) {
    note.textContent = message;
    note.classList.toggle('d-none', !message);
    note.classList.toggle('text-danger', isError);
    note.classList.toggle('text-success', !isError);
  }

  async function fetchPhoto() {
    button.disabled = true;
    const wanted = source.url;

    try {
      const response = await fetch(wanted, { credentials: 'same-origin', headers: { Accept: 'image/*' } });
      if (!response.ok) throw new Error('HTTP ' + response.status);
      const blob = await response.blob();
      if (!EXTENSIONS[blob.type]) throw new Error('Not a photo: ' + blob.type);
      const copy = onPhone() ? null : await asPng(blob).catch(() => null);

      if (source.url === wanted) {
        photo = new File([blob], source.name + '.' + EXTENSIONS[blob.type], { type: blob.type });
        png = copy;
      }
    } catch (error) {
      photo = null; // the next press tries again
    } finally {
      button.disabled = false;
    }
  }

  function download() {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(photo);
    link.download = photo.name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 10000);
  }

  async function toDevice() {
    if (!canShare(photo)) {
      download();

      return notify(t.downloaded, false);
    }

    try {
      await navigator.share({ files: [photo] });
    } catch (error) {
      if (error.name === 'AbortError' || error.name === 'InvalidStateError') return; // closed the list, or it is already open
      if (error.name === 'NotAllowedError') return notify(t.again, true); // the tap was too long ago: the photo is ready now
      download();
      notify(t.downloaded, false);
    }
  }

  /** From a frame of its own: where no app answers the address, some browsers would replace this page with an error. */
  function openApp() {
    const frame = document.createElement('iframe');
    frame.className = 'd-none';
    frame.src = WHATSAPP_APP;
    document.body.appendChild(frame);
    setTimeout(() => frame.remove(), 5000);
  }

  async function toWhatsappApp() {
    let copied = false;

    // Copy on the press itself: once the app is in front, this page may no longer write the clipboard.
    try {
      await navigator.clipboard.write([new window.ClipboardItem({ 'image/png': png })]);
      copied = true;
    } catch (error) {
      download();
    }

    const message = copied ? t.copied : t.attach;
    const title = copied ? t.copied_title : t.attach_title;
    if (!(await window.gcmConfirm({ title, message, confirmText: t.open }))) return;

    openApp();
    notify(message + ' ' + t.no_app, false);
  }

  button.addEventListener('click', async function () {
    notify('', false);

    if (!photo) {
      await fetchPhoto();
      if (!photo) return notify(t.failed, true);
    }

    return onPhone() ? toDevice() : toWhatsappApp();
  });

  return {
    load(url, name) {
      box.classList.toggle('d-none', !url);
      if (!url || (source && source.url === url)) return;
      source = { url, name };
      photo = null;
      png = null;
      fetchPhoto();
    }
  };
}
