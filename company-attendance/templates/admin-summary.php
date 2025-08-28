<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
  <h1>Bảng công (Admin)</h1>

  <?php if (!empty($empty_summary_but_has_logs)): ?>
    <div class="notice notice-warning">
      <p>Đã tìm thấy nhật ký chấm công cho nhân sự đã lọc, nhưng <strong>summary</strong> chưa được tổng hợp.
      Hãy bấm <em>Rebuild summary</em> để làm đầy dữ liệu.</p>
    </div>
  <?php endif; ?>

  <?php if (isset($_GET['rebuilt']) && intval($_GET['rebuilt']) === 1): ?>
    <div class="notice notice-success is-dismissible">
      <p>Đã rebuild summary theo khoảng lọc.</p>
    </div>
  <?php endif; ?>

  <!-- Bộ lọc tháng/năm & nhân sự -->
  <form method="get" class="ca-filter" style="margin:12px 0; display:flex; gap:8px; align-items:center;">
    <input type="hidden" name="page" value="ca-admin-summary" />
    <label>Tháng:
      <select name="m">
        <?php for ($i = 1; $i <= 12; $i++): ?>
          <option value="<?php echo $i; ?>" <?php selected($filter_month, $i); ?>>
            <?php echo $i; ?>
          </option>
        <?php endfor; ?>
      </select>
    </label>
    <label>Năm:
      <input type="number" name="y" value="<?php echo esc_attr($filter_year); ?>" min="1970" style="width:100px">
    </label>
    <label>Nhân sự:
      <select name="user_id">
        <option value="0">— Tất cả —</option>
        <?php foreach ($users as $u): ?>
          <option value="<?php echo intval($u->ID); ?>" <?php selected($filter_user, intval($u->ID)); ?>>
            <?php echo esc_html($u->display_name . ' (#' . $u->ID . ')'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="button button-primary">Lọc</button>
  </form>

  <!-- Xuất Excel theo tháng/năm + (tuỳ chọn) nhân sự -->
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:8px 0;">
  <?php wp_nonce_field('ca_export_payroll'); ?>
  <input type="hidden" name="action" value="ca_export_payroll" />
  <input type="hidden" name="m" value="<?php echo esc_attr($filter_month); ?>" />
  <input type="hidden" name="y" value="<?php echo esc_attr($filter_year); ?>" />
  <input type="hidden" name="user_id" value="<?php echo esc_attr($filter_user); ?>" />  <!-- THÊM DÒNG NÀY -->
  <button class="button button-secondary">
    Xuất Excel bảng lương tháng <?php echo esc_html($filter_month.'/'.$filter_year); ?>
  </button>
</form>


  <!-- Rebuild summary theo khoảng lọc -->
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:8px 0;">
    <?php wp_nonce_field('ca_rebuild_summary'); ?>
    <input type="hidden" name="action" value="ca_rebuild_summary" />
    <input type="hidden" name="m" value="<?php echo esc_attr($filter_month); ?>" />
    <input type="hidden" name="y" value="<?php echo esc_attr($filter_year); ?>" />
    <input type="hidden" name="user_id" value="<?php echo esc_attr($filter_user); ?>" />
    <button class="button">Rebuild summary theo khoảng lọc</button>
  </form>

  <!-- Bảng tổng hợp -->
  <h2 style="margin-top:16px;">Tổng hợp theo nhân sự</h2>
  <table class="wp-list-table widefat fixed striped">
    <thead>
      <tr>
        <th>Nhân sự</th>
        <th>Ngày công (chuẩn)</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!empty($summary)): ?>
      <?php
        $total_all = 0.0;
        foreach ($summary as $row):
          $units = (float) $row->total_units;
          $total_all += $units;
      ?>
        <tr>
          <td><?php echo esc_html($row->display_name . ' (#' . $row->user_id . ')'); ?></td>
          <td><strong><?php echo number_format($units, 1); ?></strong></td>
        </tr>
      <?php endforeach; ?>
      <tr>
        <td><strong>Tổng cộng</strong></td>
        <td><strong><?php echo number_format($total_all, 1); ?></strong></td>
      </tr>
    <?php else: ?>
      <tr><td colspan="2">Không có dữ liệu trong khoảng đã chọn.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <!-- Bảng nhật ký chi tiết -->
  <h2 style="margin-top:24px;">Nhật ký chi tiết</h2>
  <table class="wp-list-table widefat fixed striped">
    <thead>
      <tr>
        <th>Ngày</th>
        <th>Nhân sự</th>
        <th>Ca</th>
        <th>Giờ vào</th>
        <th>Giờ ra</th>
        <th>Hợp lệ</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!empty($logs)): ?>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td><?php echo esc_html($l->work_date); ?></td>
          <td><?php echo esc_html($l->display_name . ' (#' . $l->user_id . ')'); ?></td>
          <td><?php echo ($l->shift === 'morning') ? 'Sáng' : 'Chiều'; ?></td>
          <td><?php echo esc_html($l->checkin ?: '—'); ?></td>
          <td><?php echo esc_html($l->checkout ?: '—'); ?></td>
          <td><?php echo intval($l->is_valid) ? '✓' : '—'; ?></td>
        </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="6">Không có dữ liệu.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>
