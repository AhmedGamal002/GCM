/**
 * Sharing the trip's live photo (client review 2026-12-22, row 7; product owner 2026-12-23): the photo itself is sent, and
 * the user picks whom to send it to. Nothing leaves the system by itself: no public link, no WhatsApp account of ours,
 * and the browser never tells us who received it.
 *
 *   const share = sharePhoto();   share.load(url, name)   // no url = the trip has no photo
 *
 * Works on _share-photo.blade.php (the two buttons and their texts) and the page's #trip-share-note, in the details page of
 * every role that may open the photo: GCM staff, the client's accounts and the driver.
 *
 * One button, «مشاركة», that does the same on every device (product owner, 2026-12-23): the device's own share window
 * opens with the photo in it, the user picks WhatsApp, then the person. No link and nothing to paste.
 *  - A browser that cannot share files, or a share window that failed: on a computer the photo is copied, a window says to
 *    choose the chat and press Ctrl+V, and WhatsApp's app opens (its app, not its site); on a phone it is downloaded.
 *  - Copying refused: the photo is downloaded to be attached.
 *
 * Beside it «تحميل» (product owner, 2026-12-24): the same photo saved on the device, named after the trip.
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

/** By the photo's first bytes, not the name the server gives its type: a photo the page shows is a photo to send or save. */
async function photoType(blob) {
  const [a, b] = new Uint8Array(await blob.slice(0, 2).arrayBuffer());
  if (a === 0xff && b === 0xd8) return 'image/jpeg';

  return a === 0x89 && b === 0x50 ? 'image/png' : null;
}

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
  const shareButton = document.getElementById('trip-share-button');
  const downloadButton = document.getElementById('trip-download-button');
  const note = document.getElementById('trip-share-note');
  const t = JSON.parse(box.dataset.texts);
  let photo = null; // the File, once it is here
  let png = null; // a promise of the same photo for the clipboard, where the browser cannot share files
  let source = null; // { url, name }
  let loading = null; // the fetch under way

  function notify(message, isError) {
    note.textContent = message;
    note.classList.toggle('d-none', !message);
    note.classList.toggle('text-danger', isError);
    note.classList.toggle('text-success', !isError);
  }

  function fetchPhoto() {
    const wanted = source;

    const mine = (async () => {
      try {
        const response = await fetch(wanted.url, { credentials: 'same-origin', headers: { Accept: 'image/*' } });
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const blob = await response.blob();
        const type = await photoType(blob);
        if (!type) throw new Error('Not a photo: ' + blob.type);
        if (source !== wanted) return;

        photo = new File([blob], wanted.name + '.' + EXTENSIONS[type], { type });

        if (!onPhone() && !canShare(photo)) {
          png = asPng(photo);
          png.catch(() => {}); // the copy itself reports it
        }
      } catch (error) {
        // no photo: the next press tries again
      } finally {
        if (loading === mine) loading = null;
      }
    })();

    loading = mine;

    return mine;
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

  async function send() {
    if (canShare(photo)) {
      try {
        return await navigator.share({ files: [photo] });
      } catch (error) {
        if (error.name === 'AbortError' || error.name === 'InvalidStateError') return; // closed the window, or it is already open
        if (error.name === 'NotAllowedError') return notify(t.again, true); // the tap was too long ago: the photo is ready now
      }
    }

    if (!onPhone()) return toWhatsappApp();

    download();
    notify(t.downloaded, false);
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
      await navigator.clipboard.write([new window.ClipboardItem({ 'image/png': png || asPng(photo) })]);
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

  /**
   * Runs a button's action on the photo. Pressed before a large photo has arrived, it says so and carries on by itself;
   * a photo that did not load with the page is asked for again first.
   */
  async function withPhoto(button, action) {
    if (!photo) {
      button.disabled = true;
      notify(t.loading, false);
      await (loading || fetchPhoto());
      button.disabled = false;
      if (!photo) return notify(t.failed, true);
    }

    notify('', false);

    return action();
  }

  shareButton.addEventListener('click', () => withPhoto(shareButton, send));
  downloadButton.addEventListener('click', () => withPhoto(downloadButton, download));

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
