<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
  <h1>Sửa nhật ký chấm công</h1>

  <?php if (isset($_GET['saved'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã lưu bản ghi.</p></div>
  <?php endif; ?>
  <?php if (isset($_GET['deleted'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã xóa bản ghi.</p></div>
  <?php endif; ?>
  <?php if (isset($_GET['filled'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã backfill <?php echo intval($_GET['filled']); ?> ca.</p></div>
  <?php endif; ?>
  <?php if (isset($_GET['err'])): ?>
    <div class="notice notice-error is-dismissible"><p>Thiếu tham số bắt buộc.</p></div>
  <?php endif; ?>

  <!-- Lọc -->
  <form method="get" class="ca-filter" style="margin:12px 0; display:flex; gap:8px; align-items:center;">
    <input type="hidden" name="page" value="ca-admin-logs" />
    <label>Tháng:
      <select name="m">
        <?php for($i=1;$i<=12;$i++): ?>
          <option value="<?php echo $i; ?>" <?php selected($filter_month, $i); ?>><?php echo $i; ?></option>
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
            <?php echo esc_html($u->display_name . ' (#'.$u->ID.')'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="button button-primary">Lọc</button>
  </form>

  <!-- Bảng nhật ký -->
  <h2>Nhật ký trong tháng</h2>
  <table class="wp-list-table widefat fixed striped">
    <thead>
      <tr>
        <th style="width:120px">Ngày</th>
        <th>Nhân sự</th>
        <th style="width:90px">Ca</th>
        <th>Giờ vào</th>
        <th>Giờ ra</th>
        <th style="width:80px">Hợp lệ</th>
        <th>Ghi chú</th>
        <th style="width:120px">Thao tác</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!empty($logs)): foreach($logs as $l): ?>
      <tr>
        <td><?php echo esc_html($l->work_date); ?></td>
        <td><?php echo esc_html($l->display_name . ' (#'.$l->user_id.')'); ?></td>
        <td><?php echo $l->shift==='morning' ? 'Sáng' : 'Chiều'; ?></td>
        <td><?php echo esc_html($l->checkin ?: '—'); ?></td>
        <td><?php echo esc_html($l->checkout ?: '—'); ?></td>
        <td><?php echo intval($l->is_valid) ? '✓' : '—'; ?></td>
        <td><?php echo esc_html($l->notes); ?></td>
        <td>
          <details>
            <summary>Sửa</summary>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:6px">
              <?php wp_nonce_field('ca_log_save'); ?>
              <input type="hidden" name="action" value="ca_log_save">
              <input type="hidden" name="id" value="<?php echo intval($l->id); ?>">
              <input type="hidden" name="m" value="<?php echo esc_attr($filter_month); ?>">
              <input type="hidden" name="y" value="<?php echo esc_attr($filter_year); ?>">
              <input type="hidden" name="user_id" value="<?php echo esc_attr($filter_user); ?>">

              <div style="display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:8px; align-items:center;">
                <label>Nhân sự
                  <select name="user_id" required>
                    <?php foreach ($users as $u): ?>
                      <option value="<?php echo intval($u->ID); ?>" <?php selected($l->user_id, intval($u->ID)); ?>>
                        <?php echo esc_html($u->display_name); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label>Ngày
                  <input type="date" name="work_date" value="<?php echo esc_attr($l->work_date); ?>" required>
                </label>
                <label>Ca
                  <select name="shift">
                    <option value="morning"   <?php selected($l->shift,'morning'); ?>>Sáng</option>
                    <option value="afternoon" <?php selected($l->shift,'afternoon'); ?>>Chiều</option>
                  </select>
                </label>
                <label>Giờ vào
                  <input type="time" name="checkin" value="<?php echo esc_attr($l->checkin ? substr($l->checkin,11,5) : ''); ?>">
                </label>
                <label>Giờ ra
                  <input type="time" name="checkout" value="<?php echo esc_attr($l->checkout ? substr($l->checkout,11,5) : ''); ?>">
                </label>
                <label>Đánh giá hợp lệ
                  <select name="valid_mode">
                    <option value="auto">Tự động</option>
                    <option value="1" <?php selected(intval($l->is_valid),1); ?>>Bắt buộc hợp lệ</option>
                    <option value="0" <?php selected(intval($l->is_valid),0); ?>>Đánh dấu KHÔNG hợp lệ</option>
                  </select>
                </label>
              </div>
              <label>Ghi chú
                <input type="text" name="notes" value="<?php echo esc_attr($l->notes); ?>" style="width:100%">
              </label>
              <p style="margin-top:6px;">
                <button class="button button-primary">Lưu</button>
                <a class="button button-link-delete" href="<?php
                  echo esc_url( wp_nonce_url(
                    add_query_arg([
                      'action'=>'ca_log_delete',
                      'id' => intval($l->id),
                      'm'=>$filter_month,'y'=>$filter_year,'user_id'=>$filter_user
                    ], admin_url('admin-post.php')), 'ca_log_delete' ) );
                ?>">Xóa</a>
              </p>
            </form>
          </details>
        </td>
      </tr>
    <?php endforeach; else: ?>
      <tr><td colspan="8">Không có dữ liệu.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <!-- Thêm bản ghi mới -->
  <h2 style="margin-top:18px;">Thêm bản ghi</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ca-addone">
    <?php wp_nonce_field('ca_log_save'); ?>
    <input type="hidden" name="action" value="ca_log_save">
    <input type="hidden" name="m" value="<?php echo esc_attr($filter_month); ?>">
    <input type="hidden" name="y" value="<?php echo esc_attr($filter_year); ?>">
    <input type="hidden" name="user_id" value="<?php echo esc_attr($filter_user); ?>">

    <div style="display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); gap:10px;">
      <label>Nhân sự
        <select name="user_id" required>
          <?php foreach ($users as $u): ?>
            <option value="<?php echo intval($u->ID); ?>" <?php selected($filter_user, intval($u->ID)); ?>>
              <?php echo esc_html($u->display_name); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Ngày
        <input type="date" name="work_date" required>
      </label>
      <label>Ca
        <select name="shift">
          <option value="morning">Sáng</option>
          <option value="afternoon">Chiều</option>
        </select>
      </label>
      <label>Giờ vào
        <input type="time" name="checkin">
      </label>
      <label>Giờ ra
        <input type="time" name="checkout">
      </label>
      <label>Đánh giá hợp lệ
        <select name="valid_mode">
          <option value="auto">Tự động</option>
          <option value="1">Bắt buộc hợp lệ</option>
          <option value="0">Đánh dấu KHÔNG hợp lệ</option>
        </select>
      </label>
    </div>
    <label>Ghi chú
      <input type="text" name="notes" style="width:100%">
    </label>
    <p style="margin-top:8px;">
      <button class="button button-primary">Thêm</button>
    </p>
  </form>

  <!-- Backfill nhanh theo khoảng ngày -->
  <h2 style="margin-top:22px;">Backfill nhanh theo khoảng ngày</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ca-quickfill">
    <?php wp_nonce_field('ca_log_quickfill'); ?>
    <input type="hidden" name="action" value="ca_log_quickfill">
    <input type="hidden" name="m" value="<?php echo esc_attr($filter_month); ?>">
    <input type="hidden" name="y" value="<?php echo esc_attr($filter_year); ?>">
    <input type="hidden" name="user_id" value="<?php echo esc_attr($filter_user); ?>">

    <div style="display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:10px; align-items:center;">
      <label>Nhân sự
        <select name="q_user_id" required>
          <?php foreach ($users as $u): ?>
            <option value="<?php echo intval($u->ID); ?>" <?php selected($filter_user, intval($u->ID)); ?>>
              <?php echo esc_html($u->display_name); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Từ ngày
        <input type="date" name="q_from" required>
      </label>
      <label>Đến ngày
        <input type="date" name="q_to" required>
      </label>
      <label><input type="checkbox" name="q_morning" checked> Sáng</label>
      <label><input type="checkbox" name="q_afternoon" checked> Chiều</label>
    </div>
    <label style="display:block; margin-top:6px;">
      <input type="checkbox" name="q_skip_exist" checked> Bỏ qua ca đã tồn tại
    </label>
    <p class="description">Hệ thống sẽ tự sinh giờ vào/ra gần biên ca (±5’) và đánh dấu hợp lệ.</p>
    <p><button class="button button-secondary">Thực hiện backfill</button></p>
  </form>
</div>
