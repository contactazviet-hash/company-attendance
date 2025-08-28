<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
  <h1>Đơn nghỉ (duyệt)</h1>

  <?php if (isset($_GET['ok'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã duyệt đơn.</p></div>
  <?php endif; if (isset($_GET['rej'])): ?>
    <div class="notice notice-warning is-dismissible"><p>Đã từ chối đơn.</p></div>
  <?php endif; if (isset($_GET['err']) && $_GET['err']==='quota'): ?>
    <div class="notice notice-error is-dismissible"><p>Không đủ ngày phép có lương để duyệt.</p></div>
  <?php endif; ?>

  <form method="get" style="margin:10px 0; display:flex; gap:8px; align-items:center;">
    <input type="hidden" name="page" value="ca-leave-requests">
    <label>Trạng thái:
      <select name="status">
        <?php foreach(['pending'=>'Chờ duyệt','approved'=>'Đã duyệt','rejected'=>'Từ chối','cancelled'=>'Đã huỷ'] as $k=>$v): ?>
          <option value="<?php echo esc_attr($k); ?>" <?php selected($_GET['status'] ?? 'pending', $k); ?>><?php echo esc_html($v); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="button">Lọc</button>
  </form>

  <table class="wp-list-table widefat fixed striped">
    <thead>
      <tr><th>Nhân sự</th><th>Ngày</th><th>Phần</th><th>Loại</th><th>Lý do</th><th>Gửi lúc</th><th>Hành động</th></tr>
    </thead>
    <tbody>
      <?php if(!empty($rows)): foreach($rows as $r): ?>
        <tr>
          <td><?php echo esc_html($r->display_name.' (#'.$r->user_id.')'); ?></td>
          <td><?php echo esc_html($r->work_date); ?></td>
          <td><?php echo esc_html($r->part==='full'?'Cả ngày':($r->part==='morning'?'Sáng':'Chiều')); ?></td>
          <td><?php
            $map=['annual'=>'Phép có lương','paid'=>'Hưởng lương','compensatory'=>'Nghỉ bù','unpaid'=>'Không lương'];
            echo esc_html($map[$r->type] ?? $r->type);
          ?></td>
          <td><?php echo esc_html($r->reason); ?></td>
          <td><?php echo esc_html($r->created_at); ?></td>
          <td>
          <?php if($r->status==='pending'): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
              <?php wp_nonce_field('ca_decide_leave'); ?>
              <input type="hidden" name="action" value="ca_approve_leave">
              <input type="hidden" name="id" value="<?php echo intval($r->id); ?>">
              <button class="button button-primary">Duyệt</button>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
              <?php wp_nonce_field('ca_decide_leave'); ?>
              <input type="hidden" name="action" value="ca_reject_leave">
              <input type="hidden" name="id" value="<?php echo intval($r->id); ?>">
              <button class="button">Từ chối</button>
            </form>
          <?php else: ?>
            — 
          <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="7">Không có đơn.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
