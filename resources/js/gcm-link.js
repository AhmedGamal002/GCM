/**
 * A record's name as a link to its details page (client notes PH03 rows 9, 10 and 20).
 *
 *   window.gcmSetLink(element, text, url)
 *
 * Fills `element` with an <a href="url"> holding `text`, or with the plain text when there is no url — the page
 * passes no url when the viewer may not open that page (the Blade asks the policy), so nobody gets a link to a 403.
 * An empty text shows "—". The names are user input: they only ever go in as textContent.
 */
'use strict';

window.gcmSetLink = function (element, text, url) {
  if (!element) return element;

  const value = text === null || text === undefined || text === '' ? '—' : String(text);
  element.textContent = '';

  if (url && value !== '—') {
    const a = document.createElement('a');
    a.href = url;
    a.textContent = value;
    element.appendChild(a);
  } else {
    element.textContent = value;
  }

  return element;
};
