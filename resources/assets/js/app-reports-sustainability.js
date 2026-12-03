/**
 * The sustainability reports card of the reports page (FRD V01.14 "تقرير الاستدامة" / "التقرير المختصر", part 8.5).
 *
 * "Prepare report" sends the page's filters (window.gcmReportParams, the same ones as the table and the charts) with
 * the report kind and the documents to include: POST /api/v1/reports/sustainability. The report is built in the
 * background — "My reports" (GET /api/v1/reports/sustainability) shows its progress, re-read every few seconds while
 * one is in progress, and its download link when it is ready. Every value from the server is set as text.
 */
'use strict';

$(function () {
  const card = document.getElementById('sustainability');
  if (!card) return; // the client's project auditor has the Excel only

  const t = window.reportsConfig.t;
  const $id = (x) => document.getElementById(x);
  const form = $id('sr-form');
  const body = $id('sr-list').querySelector('tbody');
  let timer = null;

  const kind = () => form.querySelector('input[name="kind"]:checked').value;
  const documents = () => [...form.querySelectorAll('input[name="documents[]"]:checked')].map((el) => el.value);

  function syncDocuments() {
    const detailed = kind() === 'detailed';
    $id('sr-documents').classList.toggle('opacity-50', !detailed);
    form.querySelectorAll('input[name="documents[]"]').forEach((el) => (el.disabled = !detailed));
  }

  function showError(message) {
    $id('sr-error').textContent = message || '';
    $id('sr-error').classList.toggle('d-none', !message);
  }

  const cell = (content, className) => {
    const td = document.createElement('td');
    if (className) td.className = className;
    if (content instanceof Node) td.appendChild(content);
    else td.textContent = content == null || content === '' ? '—' : content;
    return td;
  };

  function sizeLabel(bytes) {
    if (!bytes) return '';
    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
  }

  function statusCell(report) {
    const wrap = document.createElement('div');
    const label = document.createElement('div');
    label.className = 'small mb-1';
    label.textContent = report.status_label;
    wrap.appendChild(label);

    if (['queued', 'running', 'assembling'].includes(report.status)) {
      const bar = document.createElement('div');
      bar.className = 'progress';
      bar.style.height = '6px';
      const fill = document.createElement('div');
      fill.className = 'progress-bar progress-bar-striped progress-bar-animated';
      fill.style.width = report.progress + '%';
      bar.appendChild(fill);
      wrap.appendChild(bar);

      if (report.trips_total > 0) {
        const note = document.createElement('div');
        note.className = 'small text-muted mt-1';
        note.textContent = t.trips_progress.replace(':done', report.trips_done.toLocaleString()).replace(':total', report.trips_total.toLocaleString());
        wrap.appendChild(note);
      }
    } else if (report.status === 'ready') {
      const note = document.createElement('div');
      note.className = 'small text-muted';
      note.textContent = [t.pages.replace(':count', (report.pages || 0).toLocaleString()), sizeLabel(report.file_size)].filter(Boolean).join(' · ');
      wrap.appendChild(note);
      label.classList.add('text-success', 'fw-medium');
    } else if (report.status === 'failed') {
      label.classList.add('text-danger');
    }

    return wrap;
  }

  function downloadCell(report) {
    if (!report.download_url) return '';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-label-primary';
    button.innerHTML = '<i class="ti ti-download me-1"></i>';
    button.appendChild(document.createTextNode(t.download));
    button.addEventListener('click', () => window.gcmDownload(report.download_url));
    if (report.expires_at) button.title = t.expires.replace(':date', moment(report.expires_at).format('YYYY-MM-DD'));
    return button;
  }

  function render(reports) {
    body.textContent = '';

    if (!reports.length) {
      const tr = document.createElement('tr');
      const td = cell(t.no_reports, 'text-center text-muted');
      td.colSpan = 6;
      tr.appendChild(td);
      body.appendChild(tr);
      return;
    }

    reports.forEach((report) => {
      const tr = document.createElement('tr');
      tr.append(
        cell(report.kind_label),
        cell(report.scope),
        cell(report.period_label),
        cell(moment(report.created_at).format('YYYY-MM-DD HH:mm'), 'text-nowrap'),
        cell(statusCell(report)),
        cell(downloadCell(report), 'text-end')
      );
      body.appendChild(tr);
    });
  }

  function load() {
    return window.axios.get('/api/v1/reports/sustainability').then((response) => {
      const reports = response.data.data;
      render(reports);

      clearTimeout(timer);
      if (reports.some((r) => ['queued', 'running', 'assembling'].includes(r.status))) {
        timer = setTimeout(load, 4000);
      }
    });
  }

  form.addEventListener('change', (e) => {
    if (e.target.name === 'kind') syncDocuments();
    showError('');
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    showError('');

    if (kind() === 'detailed' && documents().length === 0) {
      showError(t.pick_document);
      return;
    }

    const payload = Object.assign({}, window.gcmReportParams ? window.gcmReportParams() : {}, { kind: kind() });
    if (kind() === 'detailed') payload.documents = documents();

    window.gcmBusy.start();
    window.axios
      .post('/api/v1/reports/sustainability', payload)
      .then(() => {
        window.gcmBusy.stop();
        if (window.toastr) window.toastr.success(t.asked);
        return load();
      })
      .catch((error) => {
        window.gcmBusy.stop();
        showError(error.response && error.response.data ? error.response.data.message : window.gcmErrorMessage(error));
      });
  });

  syncDocuments();
  window.gcmPageLoader && window.gcmPageLoader.whenReady ? window.gcmPageLoader.whenReady(load) : load();
});
