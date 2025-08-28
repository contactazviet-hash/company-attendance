<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
  <h1>Xin nghỉ (nhân sự)</h1>

  <?php if (isset($_GET['sent'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã gửi đơn xin nghỉ. Vui lòng chờ duyệt.</p></div>
  <?php endif; if (isset($_GET['err']) && $_GET['err']==='not_enough_quota'): ?>
    <div class="notice notice-error is-dismissible"><p>Bạn không còn đủ ngày phép có lương cho đơn này.</p></div>
  <?php endif; ?>

  <h2>Tạo đơn</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
    <?php wp_nonce_field('ca_emp_leave'); ?>
    <input type="hidden" name="action" value="ca_emp_leave_submit">
    <label>Ngày:
      <input type="date" name="work_date" required>
    </label>
    <label>Phần:
      <select name="part">
        <option value="full">Cả ngày</option>
        <option value="morning">Sáng</option>
        <option value="afternoon">Chiều</option>
      </select>
    </label>
    <label>Loại:
      <select name="type">
        <option value="annual">Nghỉ phép (có lương)</option>
        <option value="paid">Nghỉ hưởng lương</option>
        <option value="compensatory">Nghỉ bù</option>
        <option value="unpaid">Nghỉ không lương</option>
      </select>
    </label>
    <label>Lý do:
      <input type="text" name="reason" style="width:260px">
    </label>
    <button class="button button-primary">Gửi đơn</button>
  </form>

  <h2>Đơn của tôi (gần đây)</h2>
  <table class="wp-list-table widefat fixed striped">
    <thead>
      <tr><th>Ngày</th><th>Phần</th><th>Loại</th><th>Trạng thái</th><th>Gửi lúc</th></tr>
    </thead>
    <tbody>
      <?php if(!empty($rows)): foreach($rows as $r): ?>
        <tr>
          <td><?php echo esc_html($r->work_date); ?></td>
          <td><?php echo esc_html($r->part==='full'?'Cả ngày':($r->part==='morning'?'Sáng':'Chiều')); ?></td>
          <td><?php
            $map=['annual'=>'Phép có lương','paid'=>'Hưởng lương','compensatory'=>'Nghỉ bù','unpaid'=>'Không lương'];
            echo esc_html($map[$r->type] ?? $r->type);
          ?></td>
          <td><?php
            $m=['pending'=>'Chờ duyệt','approved'=>'Đã duyệt','rejected'=>'Từ chối','cancelled'=>'Đã huỷ'];
            echo esc_html($m[$r->status] ?? $r->status);
          ?></td>
          <td><?php echo esc_html($r->created_at); ?></td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="5">Chưa có đơn.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
