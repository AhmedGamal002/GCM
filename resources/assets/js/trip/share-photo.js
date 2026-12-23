/**
 * «مشاركة» beside the trip's live photo (client review 2026-12-22, row 7): the photo itself is sent, and the driver picks
 * whom to send it to. Nothing leaves the system by itself: no public link, no WhatsApp account of ours, and the browser
 * never tells us who received it.
 *
 *   const share = sharePhoto(button, { t, notify });   share.load(url, name)
 *
 *  - On a phone: the phone's own share list opens with the photo (WhatsApp is one of its choices).
 *  - On a computer: the photo is copied and WhatsApp Web opens in a new tab — choose the chat and paste (Ctrl+V).
 *    WhatsApp Web cannot be handed a file by another site, so the paste is the user's.
 *  - Where the browser allows neither (an old one, or a page without HTTPS): the photo is downloaded to be attached.
 *
 * The photo is fetched when the page shows it, not on the click: a browser opens the share list, writes the clipboard or
 * opens a tab only straight from the tap. `notify(message, isError, link)` shows a line under the title; `link` is
 * WhatsApp Web's address when the browser blocked the new tab.
 */
'use strict';

const EXTENSIONS = { 'image/jpeg': 'jpg', 'image/png': 'png' };
const WHATSAPP_WEB = 'https://web.whatsapp.com/';

/** A phone or a tablet: its main pointer is a finger (a laptop with a touch screen still has a mouse or a touchpad). */
const onPhone = () => window.matchMedia('(pointer: coarse)').matches;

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

export function sharePhoto(button, { t, notify }) {
  let photo = null; // the File, once it is here
  let png = null; // the same photo for the clipboard, on a computer
  let source = null; // { url, name }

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

  async function fromPhone() {
    if (!navigator.canShare || !navigator.canShare({ files: [photo] })) {
      download();

      return notify(t.share_downloaded, false);
    }

    try {
      await navigator.share({ files: [photo] });
    } catch (error) {
      if (error.name === 'AbortError' || error.name === 'InvalidStateError') return; // closed the list, or it is already open
      if (error.name === 'NotAllowedError') return notify(t.share_again, true); // the tap was too long ago: the photo is ready now
      download();
      notify(t.share_downloaded, false);
    }
  }

  async function fromComputer() {
    let copied = false;

    // Copy first: once the new tab is in front, this page may no longer write the clipboard.
    try {
      await navigator.clipboard.write([new window.ClipboardItem({ 'image/png': png })]);
      copied = true;
    } catch (error) {
      download();
    }

    const tab = window.open(WHATSAPP_WEB, '_blank');
    if (tab) tab.opener = null;
    notify(copied ? t.share_copied : t.share_attach, false, tab ? null : WHATSAPP_WEB);
  }

  button.addEventListener('click', async function () {
    notify('', false);

    if (!photo) {
      await fetchPhoto();
      if (!photo) return notify(t.share_failed, true);
    }

    return onPhone() ? fromPhone() : fromComputer();
  });

  return {
    load(url, name) {
      if (source && source.url === url) return;
      source = { url, name };
      photo = null;
      png = null;
      button.classList.remove('d-none');
      fetchPhoto();
    }
  };
}
