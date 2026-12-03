/**
 * Add client companies from an Excel file: template → preview (saves nothing) → import → what was added and what was
 * refused. The same file is sent again to import; the server keeps nothing between the two calls. Every cell shown
 * here comes from the user's file, so it is always escaped.
 */
'use strict';

document.addEventListener('DOMContentLoaded', () => {
  const t = window.companyImportTranslations || {};
  const columns = window.companyImportColumns || [];
  const form = document.getElementById('companyImportForm');
  if (!form) return;

  const $id = (id) => document.getElementById(id);
  const fileInput = $id('file');
  const feedback = fileInput.parentElement.querySelector('[data-feedback]');
  const errorBox = $id('company-import-error');
  const confirmBtn = $id('company-import-confirm');
  const tables = {};
  let rejectedFile = null;

  const esc = (value) => $('<div>').text(value ?? '').html();
  const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.replace(`:${key}`, value), text);
  // Free text follows the page's direction; numbers, links and codes read left to right even in Arabic.
  const FREE_TEXT = ['name', 'business_sector', 'address', 'operational_status', 'additional_data'];

  const dataColumns = columns.map((column) => ({
    title: esc(column.label),
    data: null,
    render: (data, type, row) => {
      const value = row.data[column.key] || '';
      if (type !== 'display') return value;
      return FREE_TEXT.includes(column.key) ? esc(value) : `<bdi dir="ltr">${esc(value)}</bdi>`;
    }
  }));
  const rowColumn = { title: esc(t.row), data: 'row' };
  const reasonColumn = {
    title: esc(t.notes),
    data: null,
    className: 'text-wrap text-danger',
    width: '20rem',
    // Every other column is nowrap, so without a minimum width this one is squeezed to a word or two per line.
    render: (data, type, row) => `<div style="min-width: 22rem">${row.errors.map(esc).join('<br>')}</div>`
  };

  function drawTable(id, tableColumns, rows) {
    if (tables[id]) {
      tables[id].destroy();
      $(`#${id}`).empty();
    }
    tables[id] = $(`#${id}`).DataTable({
      data: rows,
      columns: tableColumns,
      order: [],
      autoWidth: false,
      pageLength: 10,
      language: {
        sLengthMenu: '_MENU_',
        search: '',
        searchPlaceholder: t.search,
        info: t.info,
        infoEmpty: t.info_empty,
        paginate: {
          next: '<i class="ti ti-chevron-right ti-sm"></i>',
          previous: '<i class="ti ti-chevron-left ti-sm"></i>'
        }
      },
      dom:
        '<"row mx-2"<"col-sm-6"l><"col-sm-6"f>>' +
        '<"table-responsive"t>' +
        '<"row mx-2"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>'
    });
  }

  const show = (id, visible) => $id(id).classList.toggle('d-none', !visible);

  function showError(message) {
    errorBox.textContent = message || '';
    errorBox.classList.toggle('d-none', !message);
    if (message) window.scrollTo(0, 0);
  }

  function fileError(message) {
    feedback.textContent = message || '';
    feedback.classList.toggle('d-none', !message);
  }

  function failed(error) {
    window.gcmBusy.stop();
    const errors = error.response?.data?.errors;
    showError(errors?.file?.[0] || window.gcmErrorMessage(error));
  }

  function send(url) {
    const data = new FormData();
    data.append('file', fileInput.files[0]);
    window.gcmBusy.start({ progress: true });
    return window.axios.post(url, data, {
      headers: { 'Content-Type': 'multipart/form-data' },
      onUploadProgress: window.gcmBusy.onUploadProgress
    });
  }

  function reset() {
    rejectedFile = null;
    show('company-import-preview', false);
    show('company-import-result', false);
    show('company-import-upload', true);
    showError('');
    fileError('');
  }

  $id('company-import-template').addEventListener('click', () => window.gcmDownload('/api/v1/companies/import/template'));

  fileInput.addEventListener('change', reset);

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    reset();

    if (!fileInput.files.length) {
      fileError(t.choose_file);
      return;
    }
    const tooLarge = window.gcmFileGuard(form, { default: 2048 });
    if (tooLarge) {
      fileError(tooLarge);
      return;
    }

    send('/api/v1/companies/import/preview')
      .then((response) => {
        window.gcmBusy.stop();
        const { rows, summary, rejected_file: file } = response.data.data;
        rejectedFile = file;
        show('company-import-preview-download', summary.invalid > 0);

        $id('company-import-summary').textContent = fill(t.summary, summary);
        confirmBtn.textContent = fill(t.add_valid, { count: summary.valid });
        confirmBtn.disabled = summary.valid === 0;
        show('company-import-preview', true);

        // the rows with errors first, so they are seen without paging through the file
        const ordered = [...rows].sort((a, b) => (b.errors.length > 0) - (a.errors.length > 0) || a.row - b.row);
        const statusColumn = {
          title: esc(t.status),
          data: null,
          render: (data, type, row) =>
            row.errors.length
              ? `<span class="badge bg-label-danger">${esc(t.rejected)}</span>`
              : `<span class="badge bg-label-success">${esc(t.ready)}</span>`
        };
        drawTable('company-import-preview-table', [rowColumn, statusColumn, reasonColumn, ...dataColumns], ordered);
        // the preview sits under the upload card: bring it into view
        $id('company-import-preview').scrollIntoView({ behavior: 'smooth', block: 'start' });
      })
      .catch(failed);
  });

  $id('company-import-cancel').addEventListener('click', () => {
    form.reset();
    reset();
  });

  confirmBtn.addEventListener('click', () => {
    confirmBtn.disabled = true;
    showError('');

    send('/api/v1/companies/import')
      .then((response) => {
        window.gcmBusy.stop();
        const { created, rejected, rejected_file: file } = response.data.data;
        rejectedFile = file;

        show('company-import-upload', false);
        show('company-import-preview', false);
        show('company-import-result', true);
        show('company-import-created', created.length > 0);
        show('company-import-rejected', rejected.length > 0);

        const added = $id('company-import-added');
        added.textContent = created.length ? fill(t.added, { count: created.length }) : t.none_added;
        added.className = `alert alert-${created.length ? 'success' : 'warning'}`;

        if (created.length) {
          const codeColumn = {
            title: esc(t.id),
            data: 'code',
            render: (code) => `<bdi dir="ltr">${esc(code)}</bdi>`
          };
          const actions = {
            title: esc(t.actions),
            data: null,
            orderable: false,
            render: (data, type, row) =>
              `<a href="${t.view_url_base}/${Number(row.id)}">${esc(t.view)}</a>` +
              ` · <a href="${t.edit_url_base}/${Number(row.id)}">${esc(t.edit)}</a>`
          };
          drawTable('company-import-created-table', [codeColumn, actions, ...dataColumns], created);
        }
        if (rejected.length) {
          $id('company-import-rejected-title').textContent = fill(t.rejected_title, { count: rejected.length });
          drawTable('company-import-rejected-table', [rowColumn, reasonColumn, ...dataColumns], rejected);
        }
        window.scrollTo(0, 0);
      })
      .catch((error) => {
        confirmBtn.disabled = false;
        failed(error);
      });
  });

  function downloadRejected() {
    if (!rejectedFile) return;
    const bytes = Uint8Array.from(window.atob(rejectedFile), (char) => char.charCodeAt(0));
    const link = document.createElement('a');
    link.href = URL.createObjectURL(
      new Blob([bytes], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    );
    link.download = 'client-companies-rejected.xlsx';
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(link.href);
  }

  // the same file on both screens: before adding the good rows, and after
  $id('company-import-preview-download').addEventListener('click', downloadRejected);
  $id('company-import-rejected-download').addEventListener('click', downloadRejected);

  $id('company-import-again').addEventListener('click', () => {
    form.reset();
    reset();
    window.scrollTo(0, 0);
  });
});
