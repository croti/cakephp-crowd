/*!
 * Crowd: the two-factor pages (MIT). A file instead of inline scripts, so
 * that the pages also work under a Content Security Policy with
 * `script-src 'self'`. Loaded as a module.
 *
 *   #crowd-qr[data-uri]        QR code of the otpauth:// address
 *   [data-crowd-copy]          copies the text of the elements the selector
 *                              finds, one per line; data-crowd-copied: text
 *                              of the button afterwards
 *   [data-crowd-print]         prints the page
 */
import qrcode from './qrcode.mjs';

const box = document.getElementById('crowd-qr');
if (box && box.dataset.uri) {
  const qr = qrcode(0, 'M');
  qr.addData(box.dataset.uri);
  qr.make();
  box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
}

document.addEventListener('click', (event) => {
  const copy = event.target.closest('[data-crowd-copy]');
  if (copy) {
    const text = [...document.querySelectorAll(copy.dataset.crowdCopy)].map((element) => element.textContent).join('\n');
    navigator.clipboard.writeText(text).then(() => {
      if (copy.dataset.crowdCopied) {
        copy.textContent = copy.dataset.crowdCopied;
      }
    });
    return;
  }
  if (event.target.closest('[data-crowd-print]')) {
    window.print();
  }
});
