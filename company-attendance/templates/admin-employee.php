<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap ca-panel">
  <h1>Chấm công & Thống kê của tôi</h1>

  <!-- LỊCH CHẤM CÔNG -->
  <div class="ca-cal card">
    <div class="ca-cal-bar">
      <button type="button" class="button" id="ca-cal-prev">‹</button>
      <strong id="ca-cal-title">Tháng/năm</strong>
      <button type="button" class="button" id="ca-cal-next">›</button>
      <button type="button" class="button button-secondary" id="ca-cal-today">Hôm nay</button>
    </div>
    <div class="ca-cal-grid" id="ca-cal-grid"></div>
    <div class="ca-cal-legend">
      <span class="badge ok">✔ đủ ca</span>
      <span class="badge in">⏱ đang dở</span>
      <span class="badge invalid">⚠ không hợp lệ</span>
      <span class="badge leave">🅛 nghỉ</span>
    </div>
  </div>

  <!-- Chấm nhanh hôm nay -->
  <div class="ca-actions" style="margin-bottom:14px;">
    <button id="ca-toggle" class="ca-btn button button-primary">Chấm công (vào/ra)</button>
    <span id="ca-status" class="ca-status"></span>
  </div>

  <table class="wp-list-table widefat fixed striped ca-table" style="margin-bottom:16px;">
    <thead>
      <tr>
        <th style="width:120px">Ca</th>
        <th>Giờ vào</th>
        <th>Giờ ra</th>
        <th style="width:100px">Hợp lệ</th>
      </tr>
    </thead>
    <tbody id="ca-today-rows">
      <tr><td colspan="4">Đang tải...</td></tr>
    </tbody>
  </table>

  <!-- Bộ lọc tháng/năm cho thống kê -->
  <form id="ca-emp-filter" style="display:flex; gap:10px; align-items:center; margin:10px 0;">
    <?php
      $now_ts = current_time('timestamp');
      $m = isset($_GET['m']) ? max(1, min(12, intval($_GET['m']))) : intval( wp_date('n', $now_ts) );
      $y = isset($_GET['y']) ? max(1970, intval($_GET['y'])) : intval( wp_date('Y', $now_ts) );
    ?>
    <label>Tháng:
      <select id="ca-filter-m" name="m">
        <?php for($i=1;$i<=12;$i++): ?>
          <option value="<?php echo $i; ?>" <?php selected($m, $i); ?>><?php echo $i; ?></option>
        <?php endfor; ?>
      </select>
    </label>
    <label>Năm:
      <input id="ca-filter-y" type="number" name="y" value="<?php echo esc_attr($y); ?>" min="1970" style="width:100px">
    </label>
    <button class="button">Xem thống kê</button>
  </form>

  <!-- Thẻ thống kê -->
  <div class="ca-cards" style="display:grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap:12px; margin:12px 0;">
    <div class="card" style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
      <div style="font-size:13px; color:#6b7280;">Ngày công tháng <span id="ca-month-label"></span></div>
      <div style="font-size:24px; font-weight:700;"><span id="ca-month-units">0</span></div>
      <div style="font-size:12px; color:#6b7280;">Ngày công chuẩn: <span id="ca-std-days">—</span></div>
    </div>
    <div class="card" style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
      <div style="font-size:13px; color:#6b7280;">Lương ước tính (tháng)</div>
      <div style="font-size:24px; font-weight:700;"><span id="ca-payroll-est">0</span> đ</div>
      <div style="font-size:12px; color:#6b7280;">Thu nhập: <span id="ca-total-income">0</span> • Khấu trừ: <span id="ca-total-deduct">0</span></div>
    </div>
    <div class="card" style="border:1px solid #e5e7eb; border-radius:10px; padding:12px;">
      <div style="font-size:13px; color:#6b7280;">Ca hợp lệ (tháng)</div>
      <div style="font-size:24px; font-weight:700;">
        Sáng: <span id="ca-m-valid">0</span> • Chiều: <span id="ca-a-valid">0</span>
      </div>
      <div style="font-size:12px; color:#6b7280;">Không hợp lệ: <span id="ca-invalid">0</span></div>
    </div>
  </div>

  <!-- Lương hiện tại -->
  <h2 style="margin-top:6px;">Chế độ lương hiện tại</h2>
  <table class="wp-list-table widefat fixed striped" style="margin-bottom:12px;">
    <thead>
      <tr>
        <th>Lương cơ bản</th><th>Hệ số</th>
        <th>BHXH %</th><th>BHYT %</th><th>BHTN %</th><th>Thuế %</th>
        <th>Phụ cấp (JSON)</th><th>Tổng phụ cấp</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td id="ca-s-base">—</td>
        <td id="ca-s-coeff">—</td>
        <td id="ca-s-bhxh">—</td>
        <td id="ca-s-bhyt">—</td>
        <td id="ca-s-bhtn">—</td>
        <td id="ca-s-tax">—</td>
        <td id="ca-s-allow-json" style="white-space:pre-wrap">—</td>
        <td id="ca-s-allow-sum">—</td>
      </tr>
    </tbody>
  </table>

  <!-- Biểu đồ -->
  <div class="charts" style="display:grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap:16px;">
    <div>
      <h3>Xu hướng ngày công 12 tháng</h3>
      <canvas id="ca-chart-trend" height="140"></canvas>
    </div>
    <div>
      <h3>Phân bổ ca hợp lệ (tháng)</h3>
      <canvas id="ca-chart-shifts" height="140"></canvas>
    </div>
  </div>

  <p class="ca-note" style="margin-top:10px;">Khung giờ: Ca sáng 8:15–11:45 • Ca chiều 13:00–17:30</p>
</div>
