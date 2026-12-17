/**
 * The "Trips" table of a details page — the trips of ONE vehicle, driver or contractor (FRD V01.14 §1.5 / §1.6:
 * "جدول يشمل الرحلات … قابل للـ (البحث / التصفية / التصدير)"; PH03 for the contractor) or of one client company,
 * project, main service, sub service or PO (rows 5, 7, 10, 11, 12 of the 12-12 PH03 sheet) — from /api/v1/trips with that entity's id
 * fixed (`fixedParam`), so the rows, the scope (Trip::scopeVisibleTo) and the fields (TripFieldVisibility) are exactly
 * the trips list's. Filters: status, time range and — for GCM staff, who may read the lists behind them — the pickers
 * the page names (company, project, driver, main service). The export is the same list: gcmExport with the same params.
 *
 * `window.entityTripsConfig` (set by tenant/trips/_entity-trips.blade.php): {kind, entityId, fixedParam,
 * columns: {driver, vehicle, client, project}, pickers: [...], viewUrlBase, t}.
 */
'use strict';

export function initEntityTrips() {
  const cfg = window.entityTripsConfig;
  const table = $('#et-table');
  if (!cfg || !table.length) return;

  const t = cfg.t;
  const escapeHtml = (value) => $('<div>').text(value == null ? '' : value).html();
  const statusClass = {
    awaiting_client_approval: 'bg-label-warning',
    client_approved: 'bg-label-info',
    client_issue: 'bg-label-danger',
    completed: 'bg-label-success',
    cancelled: 'bg-label-secondary'
  };

  const filters = { status: '', company_id: '', project_id: '', driver_id: '', main_service_id: '' };
  const dateFrom = document.getElementById('et-date-from');
  const dateTo = document.getElementById('et-date-to');

  // One list of params feeds the table and the export (PROJECT_NOTES.md: the export must match the screen).
  const listParams = () => {
    const params = { [cfg.fixedParam]: cfg.entityId, date_from: (dateFrom && dateFrom.value) || undefined, date_to: (dateTo && dateTo.value) || undefined };
    Object.keys(filters).forEach((key) => {
      // the page's own entity stays fixed (a picker for it is never shown)
      if (key === cfg.fixedParam) return;
      params[key] = filters[key] || undefined;
    });

    return params;
  };

  const link = (full) => cfg.viewUrlBase + '/' + full.id;
  const plain = (data, value) => ({ data, orderable: false, render: (d, type, full) => escapeHtml(value(full)) });

  // Same order as the partial's headers.
  const columns = [
    { data: 'code', responsivePriority: 1, render: (d, type, full) => '<a href="' + link(full) + '" class="fw-medium" dir="ltr">' + escapeHtml(full.code) + '</a>' },
    {
      data: 'trip_at',
      render: (d, type, full) => (type === 'display' ? '<span dir="ltr">' + escapeHtml(full.trip_at ? moment(full.trip_at).format('YYYY-MM-DD HH:mm') : '') + '</span>' : full.trip_at)
    },
    ...(cfg.columns.driver ? [plain('driver', (full) => full.driver && full.driver.name)] : []),
    ...(cfg.columns.vehicle
      ? [{ data: 'vehicle', orderable: false, render: (d, type, full) => '<span dir="ltr">' + escapeHtml(full.vehicle && full.vehicle.plate) + '</span>' }]
      : []),
    ...(cfg.columns.client ? [plain('company', (full) => full.company && full.company.name)] : []),
    ...(cfg.columns.project ? [plain('project', (full) => full.project && full.project.name)] : []),
    {
      data: 'status',
      render: (d, type, full) =>
        type === 'display' ? '<span class="badge ' + (statusClass[full.status] || 'bg-label-secondary') + '">' + escapeHtml(full.status_label) + '</span>' : full.status
    },
    {
      data: 'id',
      searchable: false,
      orderable: false,
      render: (d, type, full) =>
        '<a href="' + link(full) + '" class="btn btn-icon btn-text-secondary waves-effect waves-light rounded-pill" title="' + escapeHtml(t.view) + '"><i class="ti ti-eye ti-md"></i></a>'
    }
  ];

  table.DataTable({
    processing: true,
    serverSide: true,
    searchDelay: 500,
    ajax: window.gcmServerSideAjax('/api/v1/trips', listParams, t.no_permission),
    columns,
    order: [[1, 'desc']],
    language: {
      sLengthMenu: '_MENU_',
      search: '',
      searchPlaceholder: t.search,
      emptyTable: t.no_trips,
      info: t.info,
      infoEmpty: t.info_empty,
      paginate: { next: '<i class="ti ti-chevron-right ti-sm"></i>', previous: '<i class="ti ti-chevron-left ti-sm"></i>' }
    },
    dom:
      '<"row mx-2 my-3"<"col-md-2"<"ms-n2"l>><"col-md-10"<"dt-action-buttons text-xl-end text-lg-start text-md-end text-start d-flex align-items-center justify-content-end flex-md-row flex-column mb-6 mb-md-0 mt-n6 mt-md-0"fB>>>t' +
      '<"row mx-2"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
    buttons: [
      {
        extend: 'collection',
        className: 'btn btn-label-secondary dropdown-toggle mx-4 waves-effect waves-light',
        text: '<i class="ti ti-upload me-2 ti-xs"></i>' + t.export,
        buttons: [
          { text: '<i class="ti ti-file-spreadsheet me-2"></i>Excel', className: 'dropdown-item', action: (e, api) => window.gcmExport('/api/v1/trips/export', 'xlsx', api, listParams) },
          { text: '<i class="ti ti-file-code-2 me-2"></i>Pdf', className: 'dropdown-item', action: (e, api) => window.gcmExport('/api/v1/trips/export', 'pdf', api, listParams) }
        ]
      }
    ],
    initComplete: function () {
      const api = this.api();

      const status = $('#et-status').on('change', function () {
        filters.status = $(this).val();
        api.draw();
      });
      Object.entries(t.statuses || {}).forEach(([value, label]) => status.append($('<option>').val(value).text(label)));
      [dateFrom, dateTo].forEach((input) => input && input.addEventListener('change', () => api.draw()));

      /** A live-search list over an ordinary list endpoint (`{data, meta}`), cleared with the x. */
      const live = (selector, placeholder, key, url, label, extra, onChange) => {
        const $el = $(selector);
        if (!$el.length) return null;
        $el.wrap('<div class="position-relative"></div>').select2({
          dropdownParent: $el.parent(),
          width: '100%',
          allowClear: true,
          placeholder,
          ajax: {
            delay: 250,
            cache: false,
            transport: (params, success, failure) =>
              window.axios.get(url, { params: Object.assign({ search: params.data.search, page: params.data.page, per_page: 20 }, extra ? extra() : {}) }).then(success).catch(failure),
            data: (params) => ({ search: params.term || '', page: params.page || 1 }),
            processResults: (response) => ({
              results: response.data.data.map((row) => ({ id: row.id, text: label(row) })),
              pagination: { more: response.data.meta.current_page < response.data.meta.last_page }
            })
          }
        });
        $el.on('select2:select select2:clear', function () {
          filters[key] = $el.val() || '';
          if (onChange) onChange();
          api.draw();
        });

        return $el;
      };

      // Only GCM staff get the pickers (the partial renders none for the others). Set up after the page loader is
      // gone, like the trips list does (PROJECT_NOTES.md).
      const setUp = () => {
        if (!cfg.pickers || !cfg.pickers.length) return;
        // the projects of the company picked — or of the page's company
        const companyOfProjects = () => (cfg.kind === 'company' ? cfg.entityId : filters.company_id) || undefined;
        const project = live('#et-project', t.all_projects, 'project_id', '/api/v1/projects', (p) => p.name, () => ({ company_id: companyOfProjects() }));
        live('#et-company', t.all_clients, 'company_id', '/api/v1/companies', (c) => c.name, null, () => {
          filters.project_id = '';
          if (project) project.val(null).trigger('change');
        });
        live('#et-driver', t.all_drivers, 'driver_id', '/api/v1/drivers', (d) => d.name + (d.code ? ' (' + d.code + ')' : ''));
        live('#et-service', t.all_services, 'main_service_id', '/api/v1/main-services', (s) => s.name);
      };

      if (window.gcmPageLoader && window.gcmPageLoader.whenReady) window.gcmPageLoader.whenReady(setUp);
      else setUp();
    }
  });
}
