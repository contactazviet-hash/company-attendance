<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
  <h1>Nghỉ/Phép</h1>

  <?php if (isset($_GET['saved'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã lưu nghỉ/phép.</p></div>
  <?php endif; if (isset($_GET['deleted'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã xóa bản ghi.</p></div>
  <?php endif; ?>

  <form method="get" style="display:flex; gap:8px; align-items:center; margin:12px 0;">
    <input type="hidden" name="page" value="ca-leave" />
    <label>Tháng:
      <select name="m">
        <?php for($i=1;$i<=12;$i++): ?>
          <option value="<?php echo $i; ?>" <?php selected(intval($_GET['m']??wp_date('n')), $i); ?>><?php echo $i; ?></option>
        <?php endfor; ?>
      </select>
    </label>
    <label>Năm:
      <input type="number" name="y" value="<?php echo esc_attr(intval($_GET['y']??wp_date('Y'))); ?>" min="1970" style="width:100px">
    </label>
    <label>Nhân sự:
      <select name="user_id">
        <option value="0">— Tất cả —</option>
        <?php foreach ($users as $u): ?>
          <option value="<?php echo intval($u->ID); ?>" <?php selected(intval($_GET['user_id']??0), intval($u->ID)); ?>>
            <?php echo esc_html($u->display_name . ' (#'.$u->ID.')'); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="button button-primary">Lọc</button>
  </form>

  <h2>Thêm/Sửa</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex; gap:10px; align-items:center; margin:8px 0; flex-wrap:wrap;">
    <?php wp_nonce_field('ca_save_leave'); ?>
    <input type="hidden" name="action" value="ca_save_leave">
    <label>Nhân sự:
      <select name="user_id" required>
        <?php foreach ($users as $u): ?>
          <option value="<?php echo intval($u->ID); ?>"><?php echo esc_html($u->display_name . ' (#'.$u->ID.')'); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Ngày: <input type="date" name="work_date" required></label>
    <label>Phần: 
      <select name="part">
        <option value="full">Cả ngày</option>
        <option value="morning">Sáng</option>
        <option value="afternoon">Chiều</option>
      </select>
    </label>
    <label>Loại:
      <select name="type">
        <option value="annual">Nghỉ phép năm</option>
        <option value="paid">Nghỉ hưởng lương</option>
        <option value="compensatory">Nghỉ bù</option>
        <option value="unpaid">Nghỉ không lương</option>
      </select>
    </label>
    <label>Ghi chú: <input type="text" name="notes" style="width:220px"></label>
    <button class="button button-primary">Lưu</button>
  </form>

  <h2>Danh sách</h2>
  <table class="wp-list-table widefat fixed striped">
    <thead>
      <tr><th>Ngày</th><th>Nhân sự</th><th>Phần</th><th>Loại</th><th>Ghi chú</th><th>Hành động</th></tr>
    </thead>
    <tbody>
    <?php if (!empty($rows)): foreach ($rows as $r): ?>
      <tr>
        <td><?php echo esc_html($r->work_date); ?></td>
        <td><?php echo esc_html($r->display_name.' (#'.$r->user_id.')'); ?></td>
        <td><?php echo esc_html($r->part==='full'?'Cả ngày':($r->part==='morning'?'Sáng':'Chiều')); ?></td>
        <td><?php
          $map = ['annual'=>'Nghỉ phép năm','paid'=>'Nghỉ hưởng lương','compensatory'=>'Nghỉ bù','unpaid'=>'Nghỉ không lương'];
          echo esc_html($map[$r->type] ?? $r->type);
        ?></td>
        <td><?php echo esc_html($r->notes); ?></td>
        <td>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Xóa bản ghi này?')">
            <?php wp_nonce_field('ca_delete_leave'); ?>
            <input type="hidden" name="action" value="ca_delete_leave">
            <input type="hidden" name="id" value="<?php echo intval($r->id); ?>">
            <button class="button button-link-delete">Xóa</button>
          </form>
        </td>
      </tr>
    <?php endforeach; else: ?>
      <tr><td colspan="6">Không có dữ liệu.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>
