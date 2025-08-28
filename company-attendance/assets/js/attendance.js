(function($){
  /** =================== HÔM NAY =================== */
  function fetchToday() {
    const $tbody = $('#ca-today-rows');
    if (!$tbody.length) return;

    $.post(CA_Ajax.ajax_url, {
      action: 'ca_fetch_today',
      nonce: CA_Ajax.nonce
    }).done(function(res){
      $tbody.empty();
      if(!res || !res.success || !res.data) {
        $tbody.append('<tr><td colspan="4">Không lấy được dữ liệu.</td></tr>');
        return;
      }
      const rows = res.data.rows || [];
      if(rows.length === 0) {
        $tbody.append('<tr><td colspan="4">Chưa có bản ghi nào hôm nay.</td></tr>');
        return;
      }
      rows.forEach(function(r){
        $tbody.append(
          '<tr>'
          + '<td>' + (r.shift === 'morning' ? 'Sáng' : 'Chiều') + '</td>'
          + '<td>' + (r.checkin || '-') + '</td>'
          + '<td>' + (r.checkout || '-') + '</td>'
          + '<td>' + (parseInt(r.is_valid) ? '✓' : '—') + '</td>'
          + '</tr>'
        );
      });
    }).fail(function(xhr){
      var msg = 'Không thể tải dữ liệu.';
      if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
        msg = xhr.responseJSON.data.message;
      } else if (xhr && typeof xhr.responseText === 'string' && xhr.responseText.trim() !== '') {
        msg = xhr.responseText;
      }
      console.log('AJAX error (fetch_today):', xhr && xhr.status, xhr && xhr.responseText);
      $tbody.html('<tr><td colspan="4">'+ msg +'</td></tr>');
    });
  }

  $(document).on('click', '#ca-toggle', function(){
    const $btn = $(this);
    $btn.prop('disabled', true).text('Đang gửi...');
    $('#ca-status').text('');

    $.post(CA_Ajax.ajax_url, {
      action: 'ca_toggle_attendance',
      nonce: CA_Ajax.nonce
    }).done(function(res){
      if(res && res.success) {
        $('#ca-status').text(res.data.message || 'Đã cập nhật.');
        fetchToday();
        if ($('#ca-emp-filter').length) loadEmpDashboard();
        if (calState.m && calState.y) loadCalendar(calState.m, calState.y);
      } else {
        const msg = res && res.data && res.data.message ? res.data.message : 'Lỗi không xác định.';
        $('#ca-status').text(msg);
      }
    }).fail(function(xhr){
      var msg = 'Không thể kết nối máy chủ.';
      if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
        msg = xhr.responseJSON.data.message;
      } else if (xhr && typeof xhr.responseText === 'string' && xhr.responseText.trim() !== '') {
        msg = xhr.responseText;
      }
      console.log('AJAX error (toggle_attendance):', xhr && xhr.status, xhr && xhr.responseText);
      $('#ca-status').text(msg);
    }).always(function(){
      $btn.prop('disabled', false).text('Chấm công (vào/ra)');
    });
  });

  /** =================== DASHBOARD =================== */
  let chartTrend = null;
  let chartShifts = null;

function formatVND(n) {
  if (isNaN(n)) return '0';
  return Math.round(Number(n)).toLocaleString('vi-VN'); // làm tròn về đồng
}


  function drawTrend(labels, data) {
    if (!window.Chart) return;
    const ctx = document.getElementById('ca-chart-trend');
    if (!ctx) return;
    if (chartTrend) chartTrend.destroy();
    chartTrend = new Chart(ctx, {
      type: 'bar',
      data: { labels: labels, datasets: [{ label: 'Ngày công', data: data }] },
      options: { responsive: true, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
  }

  function drawShifts(morning, afternoon, invalid) {
    if (!window.Chart) return;
    const ctx = document.getElementById('ca-chart-shifts');
    if (!ctx) return;
    if (chartShifts) chartShifts.destroy();
    chartShifts = new Chart(ctx, {
      type: 'doughnut',
      data: { labels: ['Sáng hợp lệ', 'Chiều hợp lệ', 'Không hợp lệ'], datasets: [{ data: [morning, afternoon, invalid] }] },
      options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
    });
  }

  function loadEmpDashboard() {
    if (!$('#ca-emp-filter').length) return;
    const m = parseInt($('#ca-filter-m').val(), 10);
    const y = parseInt($('#ca-filter-y').val(), 10);

    $.post(CA_Ajax.ajax_url, {
      action: 'ca_employee_dashboard',
      nonce: CA_Ajax.nonce,
      m: m, y: y
    }).done(function(res){
      if(!res || !res.success || !res.data) return;
      const d = res.data;

      $('#ca-month-label').text(d.month.m + '/' + d.month.y);
      $('#ca-month-units').text((d.units.month_units || 0).toFixed(1));
      $('#ca-std-days').text(d.month.std_days);

      $('#ca-m-valid').text(d.shifts.morning_valid);
      $('#ca-a-valid').text(d.shifts.afternoon_valid);
      $('#ca-invalid').text(d.shifts.invalid_done);

      $('#ca-payroll-est').text(formatVND(d.estimation.take_home || 0));
      $('#ca-total-income').text(formatVND(d.estimation.total_income || 0));
      $('#ca-total-deduct').text(formatVND(d.estimation.total_deduct || 0));

      $('#ca-s-base').text(formatVND(d.salary.base_salary || 0));
      $('#ca-s-coeff').text((d.salary.salary_coeff || 1).toFixed(3));
      $('#ca-s-bhxh').text((d.salary.bhxh_rate || 0));
      $('#ca-s-bhyt').text((d.salary.bhyt_rate || 0));
      $('#ca-s-bhtn').text((d.salary.bhtn_rate || 0));
      $('#ca-s-tax').text((d.salary.tax_rate || 0));

      $('#ca-s-allow-json').text(d.salary.allowances_legacy_json || '—');
      $('#ca-s-allow-sum').text(formatVND(d.salary.allow_sum || 0));

      drawTrend(d.trend.labels, d.trend.units);
      drawShifts(d.shifts.morning_valid, d.shifts.afternoon_valid, d.shifts.invalid_done);
    });
  }

  $(document).on('submit', '#ca-emp-filter', function(e){
    e.preventDefault();
    loadEmpDashboard();
    if (calState.m && calState.y) loadCalendar(calState.m, calState.y);
  });

  /** =================== LỊCH CHẤM CÔNG =================== */
  let calState = { m:null, y:null, today:null };

  function pad2(n){ return (n<10?'0':'')+n; }
  function viMonthTitle(m, y){ return 'Tháng ' + m + '/' + y; }

  function renderCalendar(m, y, daysData, todayStr) {
    const $grid = $('#ca-cal-grid');
    if (!$grid.length) return;

    $grid.empty();
    $('#ca-cal-title').text(viMonthTitle(m, y));

    const weekNames = ['T2','T3','T4','T5','T6','T7','CN'];
    const $head = $('<div class="ca-cal-row ca-cal-head"></div>');
    weekNames.forEach(function(n){ $head.append('<div class="cell head">'+n+'</div>'); });
    $grid.append($head);

    const first = new Date(y, m-1, 1);
    const firstDow = (first.getDay()+6)%7; // Mon=0..Sun=6
    const lastDay = new Date(y, m, 0).getDate();

    let d = 1 - firstDow;

    for (let r=0; r<6; r++) {
      const $row = $('<div class="ca-cal-row"></div>');
      for (let c=0; c<7; c++, d++) {
        const cellDate = new Date(y, m-1, d);
        const inMonth = (cellDate.getMonth() === (m-1));
        const yyyy = cellDate.getFullYear();
        const mm = pad2(cellDate.getMonth()+1);
        const dd = pad2(cellDate.getDate());
        const key = yyyy + '-' + mm + '-' + dd;

        const isToday = (key === todayStr);
        const data = (daysData && daysData[key]) ? daysData[key] : {};
        const mShift = data.m || null;
        const aShift = data.a || null;
        const leaves = data.leave || [];

        function shiftBadge(s) {
          if (!s) return '<span class="badge none">–</span>';
          if (s.out && s.ok) return '<span class="badge ok">✔</span>';
          if (s.out && !s.ok) return '<span class="badge invalid">⚠</span>';
          if (s.in && !s.out) return '<span class="badge in">⏱</span>';
          return '<span class="badge none">–</span>';
        }

        let html = '<div class="cell '+(inMonth?'':'dim')+' '+(isToday?'today':'')+'">';
        html += '<div class="date">'+ cellDate.getDate() +'</div>';
        html += '<div class="shifts"><div class="s">Sáng: '+ shiftBadge(mShift) +'</div><div class="s">Chiều: '+ shiftBadge(aShift) +'</div></div>';
        if (leaves.length) {
          html += '<div class="leave">🅛 '+ leaves.map(function(l){ return (l.part==='full'?'cả ngày':(l.part==='morning'?'sáng':'chiều')); }).join(', ') +'</div>';
        }
        if (isToday) {
          html += '<div class="actions"><button type="button" class="button button-small" id="ca-cal-toggle">Chấm hôm nay</button></div>';
        }
        html += '</div>';
        $row.append(html);
      }
      $grid.append($row);
      if (d > lastDay && (firstDow + lastDay) <= (r+1)*7) break;
    }
  }

  function loadCalendar(m, y){
    if (!$('#ca-cal-grid').length) return;
    $.post(CA_Ajax.ajax_url, {
      action: 'ca_fetch_month',
      nonce: CA_Ajax.nonce,
      m: m, y: y
    }).done(function(res){
      if (!res || !res.success || !res.data) return;
      const d = res.data;
      calState.m = d.month.m; calState.y = d.month.y; calState.today = d.today;
      renderCalendar(d.month.m, d.month.y, d.days || {}, d.today);
    }).fail(function(err){
      console && console.error('fetch_month failed', err);
    });
  }

  $(document).on('click', '#ca-cal-prev', function(){
    let m = calState.m || (new Date().getMonth()+1);
    let y = calState.y || (new Date().getFullYear());
    m--; if (m<1) { m=12; y--; }
    loadCalendar(m,y);
  });
  $(document).on('click', '#ca-cal-next', function(){
    let m = calState.m || (new Date().getMonth()+1);
    let y = calState.y || (new Date().getFullYear());
    m++; if (m>12) { m=1; y++; }
    loadCalendar(m,y);
  });
  $(document).on('click', '#ca-cal-today', function(){
    const now = new Date();
    loadCalendar(now.getMonth()+1, now.getFullYear());
  });

  $(document).on('click', '#ca-cal-toggle', function(){
    const $btn = $(this).prop('disabled', true).text('Đang gửi…');
    $.post(CA_Ajax.ajax_url, {
      action: 'ca_toggle_attendance',
      nonce: CA_Ajax.nonce
    }).done(function(res){
      if (res && res.success) {
        if (calState.m && calState.y) loadCalendar(calState.m, calState.y);
        fetchToday();
        if ($('#ca-emp-filter').length) loadEmpDashboard();
      }
      $('#ca-status').text(res && res.data ? res.data.message : 'Đã cập nhật.');
    }).fail(function(){
      $('#ca-status').text('Không thể kết nối máy chủ.');
    }).always(function(){ $btn.prop('disabled', false).text('Chấm hôm nay'); });
  });

  /** =================== BOOT =================== */
  $(document).ready(function(){
    if ($('#ca-emp-filter').length) {
      fetchToday();
      loadEmpDashboard();
    }
    if ($('#ca-cal-grid').length) {
      const now = new Date();
      loadCalendar(now.getMonth()+1, now.getFullYear());
    }
  });
})(jQuery);
