/**
 * The dashboard (FRD V01.14 "لوحة التحكم" 8.3, redesigned by the client's PH03 spec «GCM_dashboard_all_roles»):
 * draws what GET /api/v1/dashboard sends for this user, card by card —
 *
 *   row 1: welcome (Blade; not on the driver's Statistics page, where the slider takes the row) · today's total (`today_total`) · the statistics slider (`trips_today` + `resources`)
 *   row 2: trips of the last 30 days stacked by status (`trips_30_days[].by_status`, the cancelled too — ق1) ·
 *          all-time trips by status with the completed share (`trip_statuses` + `trips_overall`, ق0ب)
 *   row 3: purchase orders, number and cost by status (`purchase_orders_cost`) · main services (`services_share`,
 *          approved or completed trips — DashboardStats::APPROVED_STATUSES)
 *   row 4: the latest ten notifications.
 *
 * A section the user may not see is absent from the answer, so its card stays hidden and the row closes up around
 * it (no role check here — the server decides). Every label and value is set as text (service names are user input).
 */
'use strict';

$(function () {
  const cfg = window.dashboardConfig;
  const t = cfg.t;
  const $id = (x) => document.getElementById(x);
  const dark = !!window.isDarkStyle;
  const colors = (window.config && window.config.colors) || {};
  const theme = (dark && window.config && window.config.colors_dark) || colors;
  const palette = [colors.primary, '#168f4c', colors.info, colors.warning, colors.danger, colors.secondary, colors.success].filter(Boolean);
  const numbers = new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 });
  const num = (v) => numbers.format(Number(v) || 0);
  // the card stamps read like the client's images whatever the language: 2026-12-10 | 1:49 PM (ق5)
  const stamp = () => moment().locale('en').format('YYYY-MM-DD | h:mm A');

  const el = (tag, cls, text) => {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined && text !== null) node.textContent = text;

    return node;
  };
  const show = (node) => node.classList.remove('d-none');

  /** Statuses as the client's images list them, each with its colour and icon. */
  const statusStyle = {
    completed: { color: 'success', icon: 'ti-flag-check', chart: '#28dac6' },
    client_approved: { color: 'info', icon: 'ti-circle-check', chart: '#5ef2c5' },
    awaiting_client_approval: { color: 'warning', icon: 'ti-hourglass', chart: '#a7f5cc' },
    client_issue: { color: 'danger', icon: 'ti-alert-triangle', chart: colors.danger || '#ff4c51' },
    cancelled: { color: 'secondary', icon: 'ti-ban', chart: '#b5b7c4' }
  };
  const chartOrder = ['completed', 'client_approved', 'awaiting_client_approval', 'client_issue', 'cancelled'];
  let statusLabels = {};

  // ---------------------------------------------------------------- row 1

  /** Sizes the three cards of row 1 by which of them came: the welcome card takes what the others leave. */
  function layoutFirstRow(hasToday, hasSlider) {
    const welcome = $id('db-welcome-col');
    const today = $id('db-today-col');
    const slider = $id('db-slider-col');
    if (!welcome) {
      today.className = hasToday ? 'col-xxl-6 col-12' : 'col-12 d-none';
      slider.className = hasSlider ? (hasToday ? 'col-xxl-6 col-12' : 'col-12') : 'col-12 d-none';

      return;
    }
    // three across on wide screens (the spec's 1600px images); below that the slider takes its own line
    if (hasSlider) {
      welcome.className = hasToday ? 'col-xxl-3 col-md-6 col-12' : 'col-xxl-6 col-12';
      today.className = 'col-xxl-3 col-md-6 col-12';
      slider.className = 'col-xxl-6 col-12';
    } else {
      welcome.className = hasToday ? 'col-md-6 col-12' : 'col-12';
      today.className = 'col-md-6 col-12';
      slider.className = 'col-12 d-none';
    }
    if (!hasToday) today.classList.add('d-none');
  }

  function renderToday(today) {
    $id('db-today-count').textContent = num(today.total);
    const series = (today.series || []).map((p) => Number(p.count) || 0);
    if (!series.length) return;
    new window.ApexCharts($id('db-today-chart'), {
      chart: { type: 'area', height: 80, sparkline: { enabled: true }, fontFamily: 'inherit' },
      series: [{ name: t.trips_chart, data: series }],
      labels: (today.series || []).map((p) => String(p.hour).padStart(2, '0') + ':00'),
      stroke: { width: 2, curve: 'smooth' },
      colors: ['#42ba7b'],
      fill: { type: 'gradient', gradient: { shadeIntensity: 0.6, opacityFrom: 0.35, opacityTo: 0.05, stops: [0, 95, 100] } },
      tooltip: { x: { show: true }, y: { formatter: (v) => num(v) + ' ' + t.trips_word } }
    }).render();
  }

  /** One slide: title, a sub line, "Total: n unit", the counts in pills, and the illustration at the end side. */
  function slide({ title, sub, subLtr, total, unit, items, image }) {
    const item = el('div', 'carousel-item h-100');
    const wrap = el('div', 'db-slide d-flex align-items-center h-100 gap-3');
    const body = el('div', 'db-slide-body flex-grow-1');
    body.appendChild(el('h5', 'db-slide-title mb-1', title));
    const subLine = el('p', 'db-slide-sub mb-4', sub);
    if (subLtr) subLine.dir = 'ltr';
    body.appendChild(subLine);
    body.appendChild(el('p', 'db-slide-total mb-3', t.total + ' ' + num(total) + ' ' + unit));
    const grid = el('div', 'db-slide-grid');
    items.forEach((i) => {
      const col = el('div', 'd-flex align-items-center gap-2');
      col.appendChild(el('span', 'db-slide-num', num(i.value)));
      col.appendChild(el('span', 'db-slide-label', i.label));
      grid.appendChild(col);
    });
    body.appendChild(grid);
    wrap.appendChild(body);
    if (image) {
      const img = el('img', 'db-slide-img d-none d-sm-block');
      img.src = image;
      img.alt = '';
      wrap.appendChild(img);
    }
    item.appendChild(wrap);

    return item;
  }

  function tripsTodaySlide(today) {
    const byStatus = {};
    (today.statuses || []).forEach((s) => (byStatus[s.status] = s));
    // the client's image: completed · approved · cancelled, then awaiting · rejected
    const order = ['completed', 'client_approved', 'cancelled', 'awaiting_client_approval', 'client_issue'];

    return slide({
      title: t.today_trips_title,
      sub: stamp(),
      subLtr: true,
      total: today.total,
      unit: t.trip_word,
      items: order.filter((s) => byStatus[s]).map((s) => ({ label: byStatus[s].label, value: byStatus[s].count })),
      image: cfg.images.trips
    });
  }

  function resourceSlides(res) {
    const sum = (counts, keys) => keys.reduce((a, k) => a + (Number(counts[k]) || 0), 0);
    const slides = [];
    if (res.drivers) {
      slides.push(slide({
        title: t.drivers_title,
        sub: t.resources_scope,
        total: sum(res.drivers, ['active', 'on_vacation', 'deactivated']),
        unit: t.driver_unit,
        items: [
          { label: t.active, value: res.drivers.active },
          { label: t.on_vacation, value: res.drivers.on_vacation },
          { label: t.account_deactivated, value: res.drivers.deactivated }
        ],
        image: cfg.images.drivers
      }));
    }
    if (res.vehicles) {
      slides.push(slide({
        title: t.vehicles_title,
        sub: t.resources_scope,
        total: sum(res.vehicles, ['active', 'on_maintenance', 'deactivated']),
        unit: t.vehicle_unit,
        items: [
          { label: t.active_f, value: res.vehicles.active },
          { label: t.on_maintenance, value: res.vehicles.on_maintenance },
          { label: t.deactivated_f, value: res.vehicles.deactivated }
        ],
        image: cfg.images.vehicles
      }));
    }
    [['containers', t.containers_title, t.container_unit], ['tanks', t.tanks_title, t.tank_unit]].forEach(([key, title, unit]) => {
      const c = res[key];
      if (!c) return;
      // "active" = available (in no project) + in projects (ق2), so the total is still active + maintenance + deactivated
      const items = [
        { label: t.available, value: c.available },
        { label: t.in_projects, value: c.in_project },
        { label: t.deactivated_f, value: c.deactivated },
        { label: t.on_maintenance, value: c.on_maintenance }
      ];
      slides.push(slide({
        title,
        sub: t.resources_scope,
        total: sum(c, ['active', 'on_maintenance', 'deactivated']),
        unit,
        items,
        image: cfg.images[key]
      }));
    });

    return slides;
  }

  /** Dragging with the mouse turns the slides as the finger does (Bootstrap's carousel swipes for touch and pen only). */
  function dragWithMouse(slider, carousel) {
    let from = null;
    slider.addEventListener('pointerdown', (e) => {
      if (e.pointerType !== 'mouse' || e.button !== 0 || e.target.closest('button')) return;
      from = e.clientX;
      slider.classList.add('db-dragging');
      slider.setPointerCapture(e.pointerId); // the release counts even outside the card
    });
    const end = (e) => {
      if (from === null || e.pointerType !== 'mouse') return;
      const moved = e.clientX - from;
      from = null;
      slider.classList.remove('db-dragging');
      if (e.type === 'pointercancel' || Math.abs(moved) <= 40) return;
      // the same directions as the finger: to the left is the next slide, the previous one in Arabic
      const rtl = document.documentElement.dir === 'rtl';
      if (moved < 0 !== rtl) carousel.next();
      else carousel.prev();
    };
    slider.addEventListener('pointerup', end);
    slider.addEventListener('pointercancel', end);
    slider.addEventListener('dragstart', (e) => e.preventDefault()); // the picture itself must not be dragged
  }

  /** The slider: the slides that came, the first one shown; dots and cycling only when there is more than one. */
  function renderSlider(slides) {
    const holder = $id('db-slides');
    const dots = $id('db-slider-dots');
    slides.forEach((s, i) => {
      if (i === 0) s.classList.add('active');
      holder.appendChild(s);
      if (slides.length > 1) {
        const dot = el('button', i === 0 ? 'active' : '');
        dot.type = 'button';
        dot.dataset.bsTarget = '#db-slider';
        dot.dataset.bsSlideTo = String(i);
        dot.setAttribute('aria-label', t.slide + ' ' + (i + 1));
        if (i === 0) dot.setAttribute('aria-current', 'true');
        dots.appendChild(dot);
      }
    });
    if (slides.length < 2) {
      dots.remove();

      return;
    }
    if (window.bootstrap && window.bootstrap.Carousel) {
      const carousel = window.bootstrap.Carousel.getOrCreateInstance($id('db-slider'), { interval: 6000, ride: 'carousel', pause: 'hover' });
      dragWithMouse($id('db-slider'), carousel);
      $id('db-slider').classList.add('db-draggable');
    }
  }

  // ---------------------------------------------------------------- row 2

  function axisFloor(max) {
    return {
      min: 0,
      // A month with no trips at all made the axis 0..0 and ApexCharts labelled it "Infinity": give it a floor of 4.
      max: max > 0 ? undefined : 4,
      tickAmount: 4,
      forceNiceScale: true,
      labels: { formatter: (v) => (Number.isFinite(v) ? Math.round(v) : 0), style: { colors: theme.textMuted } }
    };
  }

  function renderTripsChart(days) {
    show($id('db-trips-card'));
    const series = chartOrder.map((s) => ({ name: statusLabels[s] || s, data: days.map((d) => Number(d.by_status[s]) || 0) }));
    const max = Math.max(0, ...days.map((d) => Object.values(d.by_status).reduce((a, b) => a + (Number(b) || 0), 0)));

    new window.ApexCharts($id('db-trips-chart'), {
      chart: { type: 'area', height: 320, stacked: true, toolbar: { show: false }, fontFamily: 'inherit', parentHeightOffset: 0 },
      series,
      colors: chartOrder.map((s) => statusStyle[s].chart),
      dataLabels: { enabled: false },
      stroke: { show: false, curve: 'straight' },
      fill: { type: 'solid', opacity: 1 },
      legend: {
        show: true,
        position: 'top',
        horizontalAlign: 'start',
        labels: { colors: theme.bodyColor },
        markers: { offsetX: -3 },
        itemMargin: { horizontal: 10, vertical: 2 }
      },
      grid: { borderColor: theme.borderColor, xaxis: { lines: { show: true } } },
      xaxis: {
        categories: days.map((d) => moment(d.date).format('D/M')),
        tickAmount: 10,
        tickPlacement: 'on',
        labels: { rotate: 0, hideOverlappingLabels: true, style: { colors: theme.textMuted } },
        axisBorder: { show: false },
        axisTicks: { show: false }
      },
      // on a phone ten dates run into each other
      responsive: [{ breakpoint: 576, options: { xaxis: { tickAmount: 5 } } }],
      yaxis: axisFloor(max),
      tooltip: { shared: true, y: { formatter: (v) => num(v) } },
      noData: { text: t.no_trips }
    }).render();
  }

  function overallStatus(row) {
    const style = statusStyle[row.status] || statusStyle.cancelled;
    const line = el('div', 'd-flex align-items-center gap-3');
    const avatar = el('div', 'avatar flex-shrink-0');
    const tile = el('span', 'avatar-initial rounded bg-label-' + style.color);
    tile.appendChild(el('i', 'ti ' + style.icon + ' ti-26px'));
    avatar.appendChild(tile);
    line.appendChild(avatar);
    const text = el('div');
    text.appendChild(el('p', 'db-status-label mb-0', row.label));
    text.appendChild(el('h6', 'db-status-count mb-0', num(row.count)));
    line.appendChild(text);

    return line;
  }

  /** The all-time card: total, the five statuses, and the completed share = completed ÷ that same total (ق0ب). */
  function renderOverall(statuses, overall) {
    show($id('db-overall-card'));
    const percent = Number(overall.completed_percent) || 0;
    $id('db-overall-total').textContent = num(overall.total);

    const holder = $id('db-overall-statuses');
    const first = el('div', 'col-sm-7 col-12 d-flex flex-column gap-4');
    const second = el('div', 'col-sm-5 col-12 d-flex flex-column gap-4');
    statuses.forEach((s) => (s.status === 'completed' ? second : first).appendChild(overallStatus(s)));
    holder.appendChild(first);
    holder.appendChild(second);

    new window.ApexCharts($id('db-overall-gauge'), {
      chart: { type: 'radialBar', height: 300, fontFamily: 'inherit', sparkline: { enabled: false } },
      series: [Math.round(percent * 10) / 10],
      labels: [t.completed_trips],
      colors: [colors.primary],
      plotOptions: {
        radialBar: {
          offsetY: 10,
          startAngle: -140,
          endAngle: 130,
          hollow: { size: '65%' },
          track: { background: 'transparent', strokeWidth: '100%' },
          dataLabels: {
            name: { offsetY: -20, color: theme.textMuted, fontSize: '13px', fontWeight: '400' },
            value: { offsetY: 10, color: theme.headingColor, fontSize: '38px', fontWeight: '500', formatter: (v) => v + '%' }
          }
        }
      },
      fill: {
        type: 'gradient',
        gradient: { shade: 'dark', shadeIntensity: 0.5, gradientToColors: [colors.primary], inverseColors: true, opacityFrom: 1, opacityTo: 0.6, stops: [30, 70, 100] }
      },
      stroke: { dashArray: 10 },
      grid: { padding: { top: -20, bottom: 5 } },
      states: { hover: { filter: { type: 'none' } }, active: { filter: { type: 'none' } } }
    }).render();
  }

  // ---------------------------------------------------------------- row 3

  /** Purchase orders: the number and the cost (the sum of the items' maximums, ق0د) in all and by status. */
  function renderPurchaseOrders(cost) {
    show($id('db-pos'));
    const money = (v) => num(v) + ' ' + cost.currency;
    const keys = [
      ['valid', 'primary', 'ti-currency-dollar'],
      ['near_exhaustion', 'info', 'ti-chart-pie'],
      ['exhausted', 'danger', 'ti-receipt-off']
    ];
    const countOf = (k) => Number(cost[k].count) || 0;
    const total = Number(cost.total.count) || 0;

    $id('db-po-count').textContent = num(total);
    $id('db-po-cost').textContent = money(cost.total.cost);

    const holder = $id('db-po-statuses');
    keys.forEach(([key, color, icon]) => {
      const col = el('div', 'col-md-4 col-12');
      const head = el('div', 'd-flex align-items-center gap-2 mb-3');
      const avatar = el('div', 'avatar avatar-sm flex-shrink-0');
      const tile = el('span', 'avatar-initial rounded bg-label-' + color);
      tile.appendChild(el('i', 'ti ' + icon + ' ti-20px'));
      avatar.appendChild(tile);
      head.appendChild(avatar);
      head.appendChild(el('span', 'db-po-status-label', t[key]));
      col.appendChild(head);

      const figures = el('div', 'd-flex align-items-center flex-wrap gap-2 mb-3');
      figures.appendChild(el('span', 'db-po-status-count', num(countOf(key))));
      figures.appendChild(el('span', 'badge db-cost-pill bg-label-' + color, money(cost[key].cost)));
      col.appendChild(figures);

      // the bar = this status's share of all the contracts on the card (ق0د)
      const bar = el('div', 'progress db-po-bar');
      const fill = el('div', 'progress-bar bg-' + color);
      fill.style.width = (total > 0 ? Math.round((countOf(key) * 100) / total) : 0) + '%';
      fill.setAttribute('role', 'progressbar');
      bar.appendChild(fill);
      col.appendChild(bar);
      holder.appendChild(col);
    });
  }

  function renderServices(rows, fullWidth) {
    const card = $id('db-services-card');
    card.className = fullWidth ? 'col-12' : 'col-xxl-6 col-12';
    const holder = $id('db-services-chart');
    if (!rows.length) {
      holder.appendChild(el('p', 'text-muted text-center my-6', t.no_trips));

      return;
    }
    new window.ApexCharts(holder, {
      chart: { type: 'donut', height: fullWidth ? 280 : 320, fontFamily: 'inherit' },
      series: rows.map((r) => Number(r.count) || 0),
      labels: rows.map((r) => r.name),
      colors: palette,
      legend: { position: 'bottom', labels: { colors: theme.bodyColor } },
      dataLabels: { enabled: true, formatter: (v) => Math.round(v) + '%' },
      plotOptions: { pie: { donut: { size: '62%' } } },
      tooltip: { y: { formatter: (v) => num(v) + ' ' + t.trips_word } },
      stroke: { width: 0 }
    }).render();
  }

  // ---------------------------------------------------------------- row 4

  function renderNotifications(rows) {
    const body = $id('db-notifications');
    body.textContent = '';
    if (!rows.length) {
      const tr = el('tr');
      const td = el('td', 'text-center text-muted py-5', t.no_notifications);
      td.colSpan = 3;
      tr.appendChild(td);
      body.appendChild(tr);

      return;
    }
    rows.forEach((row) => {
      const tr = el('tr');
      const when = el('td');
      when.appendChild(el('span', '', row.created_at ? moment(row.created_at).format('YYYY-MM-DD hh:mm A') : ''));
      when.firstChild.dir = 'ltr';
      if (!row.read) when.appendChild(el('span', 'badge bg-label-primary ms-1', t.new_label));
      tr.appendChild(when);
      tr.appendChild(el('td', 'fw-medium', row.type_label));
      const detail = el('td');
      if (row.url) {
        const a = el('a', '', row.detail);
        a.href = row.url;
        detail.appendChild(a);
      } else {
        detail.textContent = row.detail;
      }
      tr.appendChild(detail);
      body.appendChild(tr);
    });
  }

  document.querySelectorAll('[data-db-stamp]').forEach((node) => (node.textContent = stamp()));

  window.axios
    .get('/api/v1/dashboard')
    .then((response) => {
      const d = response.data.data;
      (d.trip_statuses || []).forEach((s) => (statusLabels[s.status] = s.label));

      // row 1
      const slides = [];
      if (d.trips_today) slides.push(tripsTodaySlide(d.trips_today));
      if (d.resources) slides.push(...resourceSlides(d.resources));
      layoutFirstRow(!!d.today_total, slides.length > 0);
      if (d.today_total) renderToday(d.today_total);
      if (slides.length) renderSlider(slides);

      // row 2
      if (d.trips_30_days) renderTripsChart(d.trips_30_days);
      if (d.trip_statuses && d.trips_overall) renderOverall(d.trip_statuses, d.trips_overall);

      // row 3 — the services take the whole row when there is no contracts card
      const hasPos = !!d.purchase_orders_cost;
      if (hasPos) renderPurchaseOrders(d.purchase_orders_cost);
      if (d.services_share) renderServices(d.services_share, !hasPos);

      renderNotifications(d.notifications || []);
    })
    .catch((error) => {
      const alert = el('div', 'col-12');
      alert.appendChild(el('div', 'alert alert-danger mb-0', window.gcmErrorMessage(error)));
      $id('db-root').prepend(alert);
    });
});
