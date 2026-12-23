/**
 * Sharing the trip's live photo (client review 2026-12-22, row 7; product owner 2026-12-23): the photo itself is sent, and
 * the driver picks whom to send it to. Nothing leaves the system by itself: no public link, no WhatsApp account of ours,
 * and the browser never tells us who received it.
 *
 *   const share = sharePhoto({ share: button, web: button }, { t, notify });   share.load(url, name)
 *
 *  - «مشاركة»: the device's own share list opens with the photo in it, on a phone and on a computer whose browser can.
 *    WhatsApp is one of its choices where its app is installed. It never opens WhatsApp without the photo.
 *  - «واتساب ويب», on a computer only: another site can hand WhatsApp Web no file, so the photo is copied, a window says
 *    to choose the chat and press Ctrl+V, and its button opens WhatsApp Web. Said before the tab opens: a line left on
 *    this page was behind it, and an empty WhatsApp looked like a failure.
 *  - Where a phone's browser cannot share files, or the copy is refused: the photo is downloaded to be attached.
 *
 * The photo is fetched when the page shows it, not on the click: a browser opens the share list, writes the clipboard or
 * opens a tab only straight from the tap. `notify(message, isError, link)` shows a line under the title; `link` is
 * WhatsApp Web's address when the browser blocked the new tab.
 */
'use strict';

const EXTENSIONS = { 'image/jpeg': 'jpg', 'image/png': 'png' };
const WHATSAPP_WEB = 'https://web.whatsapp.com/';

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

export function sharePhoto({ share, web }, { t, notify }) {
  let photo = null; // the File, once it is here
  let png = null; // the same photo for the clipboard, on a computer
  let source = null; // { url, name }

  async function fetchPhoto() {
    share.disabled = web.disabled = true;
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
      share.disabled = web.disabled = false;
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

  async function toWhatsappWeb() {
    let copied = false;

    // Copy on the press itself: once the new tab is in front, this page may no longer write the clipboard.
    try {
      await navigator.clipboard.write([new window.ClipboardItem({ 'image/png': png })]);
      copied = true;
    } catch (error) {
      download();
    }

    const message = copied ? t.share_copied : t.share_attach;
    const title = copied ? t.share_copied_title : t.share_attach_title;
    if (!(await window.gcmConfirm({ title, message, confirmText: t.share_open }))) return;

    const tab = window.open(WHATSAPP_WEB, '_blank');
    if (tab) tab.opener = null;
    notify(message, false, tab ? null : WHATSAPP_WEB);
  }

  const onClick = (send) =>
    async function () {
      notify('', false);

      if (!photo) {
        await fetchPhoto();
        if (!photo) return notify(t.share_failed, true);
      }

      return send();
    };

  share.addEventListener('click', onClick(toDevice));
  web.addEventListener('click', onClick(toWhatsappWeb));

  return {
    load(url, name) {
      if (source && source.url === url) return;
      source = { url, name };
      photo = null;
      png = null;
      const phone = onPhone();
      share.classList.toggle('d-none', !phone && !canShare(new File(['-'], 'photo.jpg', { type: 'image/jpeg' })));
      web.classList.toggle('d-none', phone);
      fetchPhoto();
    }
  };
}
