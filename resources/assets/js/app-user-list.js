/**
 * Users DataTable — restores the original template's DataTables-based
 * layout (search + export together in the same row, role/status filters
 * built from the loaded column data, "Processing" indicator while ajax
 * loads) instead of a hand-rolled table, wired to the real
 * /api/v1/users endpoint. Columns match the FRD's list-table spec:
 * ID / User / Affiliation / Entity / Role / Status / Actions. The
 * "Actions" column is a single link to the dedicated account-details
 * page (FRD: "رابط لصفحة تفاصيل هذا الحساب") — editing and status
 * changes happen there, not inline on this list.
 */
'use strict';

$(function () {
  const t = window.userListTranslations || {};
  const dtUserTable = $('.datatables-users');

  // name/email are user-controlled (any tenant role can set their own
  // name via the self-service profile) and this render path builds raw
  // HTML strings, so it must be escaped explicitly — DataTables inserts
  // a render callback's return value via .html(), not as text.
  function escapeHtml(value) {
    return $('<div>').text(value == null ? '' : value).html();
  }

  const statusObj = {
    active: { title: t.active || 'Active', class: 'bg-label-success' },
    on_vacation: { title: t.on_vacation || 'On Vacation', class: 'bg-label-warning' },
    deactivated: { title: t.deactivated || 'Deactivated', class: 'bg-label-secondary' }
  };

  if (new URLSearchParams(window.location.search).get('created')) {
    const box = document.getElementById('user-list-status');
    box.textContent = t.created || 'User created successfully.';
    box.classList.remove('d-none');
  }

  if (!dtUserTable.length) {
    return;
  }

  // Server-side now (see datatables-server-side.js's docblock for why —
  // this used to fetch up to 1000 rows once and filter/sort/page them
  // all in the browser, which silently dropped anyone past row 1000).
  // The role/status dropdowns used to be built FROM that loaded data;
  // now they're a fixed list of the actual possible values and just
  // trigger a fresh server request instead of a client-side re-filter.
  let currentRole = '';
  let currentStatus = '';
  let currentAffiliation = '';
  let currentCompany = '';
  let currentContractor = '';
  let currentProject = '';

  // Filters currently applied to the list — the table's own requests AND the
  // Excel/PDF export read this, so an export always matches what is on screen.
  const listParams = () => ({
    role: currentRole || undefined,
    status: currentStatus || undefined,
    affiliation: currentAffiliation || undefined,
    company_id: currentCompany || undefined,
    contractor_id: currentContractor || undefined,
    project_id: currentProject || undefined
  });

  // Client accounts only: "all projects" or the listed ones (a long list is cut to the first few + a count).
  function projectsCell(full) {
    if (full.projects_scope === 'all') return escapeHtml(t.all_projects || 'All projects');
    const projects = full.projects || [];
    if (!projects.length) return '—';
    const shown = projects.slice(0, 3).map((p) => escapeHtml(p.name)).join('<br>');
    return projects.length > 3 ? shown + '<br><small class="text-muted">+' + (projects.length - 3) + '</small>' : shown;
  }

  // Edit opens the account's own form straight away (client notes: no page in between) —
  // drivers, client accounts and contractor users each have their own.
  function editUrlOf(full) {
    const roles = full.roles || [];
    if (roles.includes('driver') && full.driver_id) return t.driver_edit_url_base + '/' + full.driver_id;
    if (roles.includes('client_project_manager') || roles.includes('client_project_auditor')) return t.client_edit_url_base + '/' + full.id;
    if (roles.includes('contractor_user')) return t.contractor_user_edit_url_base + '/' + full.id;
    return (t.edit_url_base || '/app/user/edit') + '/' + full.id;
  }

  dtUserTable.DataTable({
    processing: true,
    serverSide: true,
    searchDelay: 500,
    ajax: window.gcmServerSideAjax('/api/v1/users', listParams, t.no_permission),
    columns: [
      { data: 'id' },
      { data: 'code' },
      { data: 'name' },
      { data: 'affiliation' },
      { data: 'entity_name' },
      { data: 'projects' },
      { data: 'roles' },
      { data: 'status' },
      { data: 'id' }
    ],
    columnDefs: [
      {
        className: 'control',
        searchable: false,
        orderable: false,
        responsivePriority: 2,
        targets: 0,
        render: () => ''
      },
      {
        targets: 2,
        // Name + email, same visual pattern as the template's other user tables
        responsivePriority: 4,
        render: function (data, type, full) {
          const initials = (full.name.match(/\b\w/g) || []).slice(0, 2).join('').toUpperCase();
          return (
            '<div class="d-flex justify-content-start align-items-center user-name">' +
            '<div class="avatar-wrapper"><div class="avatar avatar-sm me-4">' +
            (full.photo_url
              ? '<img src="' + full.photo_url + '" alt="Avatar" class="rounded-circle">'
              : '<span class="avatar-initial rounded-circle bg-label-primary">' + initials + '</span>') +
            '</div></div>' +
            '<div class="d-flex flex-column">' +
            '<span class="text-heading fw-medium">' + escapeHtml(full.name) + '</span>' +
            '<small>' + escapeHtml(full.email) + '</small>' +
            '</div></div>'
          );
        }
      },
      {
        targets: 3,
        orderable: false,
        render: (data, type, full) =>
          escapeHtml(full.affiliation === 'gcm' ? 'GCM' : full.affiliation === 'client' ? t.affiliation_client || 'Client' : full.affiliation === 'contractor' ? t.affiliation_contractor || 'Contractor' : full.affiliation)
      },
      {
        targets: 4,
        orderable: false,
        render: (data, type, full) => escapeHtml(full.entity_name || '')
      },
      {
        targets: 5,
        orderable: false,
        render: (data, type, full) => projectsCell(full)
      },
      {
        targets: 6,
        orderable: false,
        render: (data, type, full) => escapeHtml((full.role_labels || full.roles).join(', '))
      },
      {
        targets: 7,
        render: function (data, type, full) {
          const status = statusObj[full.status] || { title: full.status, class: 'bg-label-secondary' };
          return '<span class="badge ' + status.class + '">' + status.title + '</span>';
        }
      },
      {
        targets: -1,
        title: t.actions || 'Actions',
        searchable: false,
        orderable: false,
        render: function (data, type, full) {
          const viewUrl = (t.view_url_base || '/app/user/view') + '/' + full.id;
          const editUrl = editUrlOf(full);
          return (
            '<div class="d-flex align-items-center">' +
            '<a href="' + viewUrl + '" class="btn btn-icon btn-text-secondary waves-effect waves-light rounded-pill" title="' +
            (t.view || 'View') + '"><i class="ti ti-eye ti-md"></i></a>' +
            '<a href="' + editUrl + '" class="btn btn-icon btn-text-secondary waves-effect waves-light rounded-pill" title="' +
            (t.edit || 'Edit') + '"><i class="ti ti-edit ti-md"></i></a>' +
            '</div>'
          );
        }
      }
    ],
    order: [[2, 'asc']],
    language: {
      sLengthMenu: '_MENU_',
      search: '',
      searchPlaceholder: t.search_user || 'Search User',
      emptyTable: t.no_users_found || 'No users found.',
      info: t.info || 'Showing _START_ to _END_ of _TOTAL_ entries',
      infoEmpty: t.info_empty || 'Showing 0 to 0 of 0 entries',
      paginate: {
        next: '<i class="ti ti-chevron-right ti-sm"></i>',
        previous: '<i class="ti ti-chevron-left ti-sm"></i>'
      }
    },
    // Search + export live in the same row as the original template's
    // layout (dt-action-buttons wraps both f=search and B=buttons).
    dom:
      '<"row"' +
      '<"col-md-2"<"ms-n2"l>>' +
      '<"col-md-10"<"dt-action-buttons text-xl-end text-lg-start text-md-end text-start d-flex align-items-center justify-content-end flex-md-row flex-column mb-6 mb-md-0 mt-n6 mt-md-0"fB>>' +
      '>t' +
      '<"row"' +
      '<"col-sm-12 col-md-6"i>' +
      '<"col-sm-12 col-md-6"p>' +
      '>',
    buttons: [
      {
        extend: 'collection',
        className: 'btn btn-label-secondary dropdown-toggle mx-4 waves-effect waves-light',
        text: '<i class="ti ti-upload me-2 ti-xs"></i>' + (t.export || 'Export'),
        buttons: [
          {
            text: '<i class="ti ti-file-spreadsheet me-2"></i>Excel',
            className: 'dropdown-item',
            action: (e, dt) => window.gcmExport('/api/v1/users/export', 'xlsx', dt, listParams)
          },
          {
            text: '<i class="ti ti-file-code-2 me-2"></i>Pdf',
            className: 'dropdown-item',
            action: (e, dt) => window.gcmExport('/api/v1/users/export', 'pdf', dt, listParams)
          }
        ]
      },
      {
        // Per the FRD: "Add User" opens a menu of the main user
        // categories, each with its own dedicated form — not a single
        // shared form with a role picker. GCM staff, client accounts,
        // contractor users and drivers.
        extend: 'collection',
        className: 'add-new btn btn-primary dropdown-toggle waves-effect waves-light',
        text: '<i class="ti ti-plus me-0 me-sm-1 ti-xs"></i><span class="d-none d-sm-inline-block">' + (t.add_user || 'Add User') + '</span>',
        buttons: [
          {
            text: '<i class="ti ti-users me-2"></i>' + (t.add_gcm_staff || 'GCM Staff'),
            className: 'dropdown-item',
            action: () => window.location.assign(t.add_user_url || '/app/user/add')
          },
          {
            text: '<i class="ti ti-building-community me-2"></i>' + (t.add_client || 'Client Account'),
            className: 'dropdown-item',
            action: () => window.location.assign(t.add_client_url || '/app/client-user/add')
          },
          {
            text: '<i class="ti ti-truck me-2"></i>' + (t.add_contractor_user || 'Contractor User'),
            className: 'dropdown-item',
            action: () => window.location.assign(t.add_contractor_user_url || '/app/contractor-user/add')
          },
          {
            text: '<i class="ti ti-steering-wheel me-2"></i>' + (t.add_driver || 'Driver'),
            className: 'dropdown-item',
            action: () => window.location.assign(t.add_driver_url || '/app/driver/add')
          }
        ]
      }
    ],
    responsive: {
      details: {
        display: $.fn.dataTable.Responsive.display.modal({
          header: (row) => 'Details of ' + row.data().name
        }),
        type: 'column',
        renderer: function (api, rowIdx, columns) {
          const data = $.map(columns, (col) =>
            col.title !== ''
              ? '<tr data-dt-row="' + col.rowIndex + '" data-dt-column="' + col.columnIndex + '">' +
                '<td>' + col.title + ':</td><td>' + col.data + '</td></tr>'
              : ''
          ).join('');
          return data ? $('<table class="table"/><tbody />').append(data) : false;
        }
      }
    },
    initComplete: function () {
      const api = this.api();

      // Both filters used to be built from whatever roles/statuses were
      // present in the client-side-loaded batch — with server-side
      // paging that data is never all in the browser at once, so these
      // are now a fixed list of the actual possible values, and changing
      // either just asks the server for a fresh filtered page.
      const roleSelect = $(
        '<select class="form-select"><option value="">' + (t.all_roles || 'All roles') + '</option></select>'
      )
        .appendTo('.user_role')
        .on('change', function () {
          currentRole = $(this).val();
          api.draw();
        });
      // A contractor's own account only ever lists its drivers and its contractor users (FRD §6.1.1).
      const roleOptions = t.contractor_scoped
        ? ['contractor_user', 'driver']
        : ['data_entry', 'auditor', 'client_project_manager', 'client_project_auditor', 'contractor_user', 'driver'];
      roleOptions.forEach((role) => {
        roleSelect.append($('<option>').val(role).text((t.role_labels || {})[role] || role));
      });

      const affiliationSelect = $(
        '<select class="form-select"><option value="">' + (t.all_affiliations || 'All affiliations') + '</option></select>'
      )
        .appendTo('.user_affiliation')
        .on('change', function () {
          currentAffiliation = $(this).val();
          api.draw();
        });
      affiliationSelect.append('<option value="gcm">' + (t.affiliation_gcm || 'GCM') + '</option>');
      affiliationSelect.append('<option value="client">' + (t.affiliation_client || 'Client') + '</option>');
      affiliationSelect.append('<option value="contractor">' + (t.affiliation_contractor || 'Contractor') + '</option>');

      // Client companies — reference data for the "entity" filter, so every
      // company is fetched (not a fixed per_page that would drop rows).
      const companySelect = $(
        '<select class="form-select"><option value="">' + (t.all_companies || 'All companies') + '</option></select>'
      )
        .appendTo('.user_company')
        .on('change', function () {
          currentCompany = $(this).val();
          api.draw();
        });
      // Not needed to show the table, so it loads after the page loader has gone instead of
      // adding a request the loader waits for.
      const loadCompanies = () =>
        window.gcmFetchAll('/api/v1/companies', { sort_by: 'name' }).then((companies) => {
          companies.forEach((c) => {
            companySelect.append($('<option>').val(c.id).text(c.name));
          });
        });
      // The company filter isn't shown to a contractor's account (and the companies list is not its to read).
      if (!t.contractor_scoped) {
        if (window.gcmPageLoader) window.gcmPageLoader.whenReady(loadCompanies);
        else loadCompanies();
      }

      // Contractors and projects — the same reference-data pattern as the companies above.
      const contractorSelect = $(
        '<select class="form-select"><option value="">' + (t.all_contractors || 'All contractors') + '</option></select>'
      )
        .appendTo('.user_contractor')
        .on('change', function () {
          currentContractor = $(this).val();
          api.draw();
        });
      const projectSelect = $(
        '<select class="form-select"><option value="">' + (t.all_projects || 'All projects') + '</option></select>'
      )
        .appendTo('.user_project')
        .on('change', function () {
          currentProject = $(this).val();
          api.draw();
        });
      const loadContractorsAndProjects = () => {
        window.gcmFetchAll('/api/v1/contractors', { sort_by: 'name' }).then((rows) => {
          rows.forEach((c) => contractorSelect.append($('<option>').val(c.id).text(c.name)));
        });
        window.gcmFetchAll('/api/v1/projects', { sort_by: 'name' }).then((rows) => {
          rows.forEach((p) => projectSelect.append($('<option>').val(p.id).text(p.code + ' — ' + p.name)));
        });
      };
      // A contractor's account lists its own people only, so neither filter is shown to it.
      if (!t.contractor_scoped) {
        if (window.gcmPageLoader) window.gcmPageLoader.whenReady(loadContractorsAndProjects);
        else loadContractorsAndProjects();
      }

      const statusSelect = $(
        '<select class="form-select"><option value="">' + (t.all_statuses || 'All statuses') + '</option></select>'
      )
        .appendTo('.user_status')
        .on('change', function () {
          currentStatus = $(this).val();
          api.draw();
        });
      ['active', 'on_vacation', 'deactivated'].forEach((status) => {
        statusSelect.append('<option value="' + status + '">' + statusObj[status].title + '</option>');
      });
    }
  });
});
