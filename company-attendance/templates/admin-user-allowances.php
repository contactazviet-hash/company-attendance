<?php if (!defined('ABSPATH')) exit; ?>
<?php $ca_embed = isset($ca_embed) ? (bool)$ca_embed : false; ?>

<?php if (!$ca_embed): ?>
<div class="wrap">
  <h1>Phụ cấp của: <?php echo esc_html($user->display_name).' (#'.intval($user->ID).')'; ?></h1>
<?php else: ?>
  <h2 style="margin-top:0;">Phụ cấp của: <?php echo esc_html($user->display_name).' (#'.intval($user->ID).')'; ?></h2>
<?php endif; ?>

<?php if (isset($_GET['saved'])): ?>
  <div class="notice notice-success is-dismissible"><p>Đã lưu phụ cấp cho nhân sự.</p></div>
<?php endif; ?>

<?php if (!$ca_embed): ?>
  <p><a class="button" href="<?php echo esc_url(add_query_arg(['page'=>'ca-salary'], admin_url('admin.php'))); ?>">← Quay lại Cấu hình lương</a></p>
<?php else: ?>
  <p><a class="button" href="<?php echo esc_url(add_query_arg(['page'=>'ca-settings','tab'=>'user-allowances'], admin_url('admin.php'))); ?>">← Quay lại danh sách</a></p>
<?php endif; ?>

<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
  <?php wp_nonce_field('ca_user_allow_save'); ?>
  <input type="hidden" name="action" value="ca_user_allow_save">
  <input type="hidden" name="user_id" value="<?php echo intval($user->ID); ?>">

  <table class="wp-list-table widefat striped">
    <thead>
      <tr><th>Loại phụ cấp</th><th>Chịu thuế</th><th>Bật</th><th>Khoản (VNĐ)</th></tr>
    </thead>
    <tbody>
      <?php if (!empty($types)): $i=0; foreach ($types as $type):
        $row = null;
        if (!empty($rows)) { foreach ($rows as $r) { if ((int)$r->type_id === (int)$type->id) { $row=$r; break; } } }
        $enabled = isset($row->enabled) ? (int)$row->enabled : 0;
        $amount  = isset($row->amount)  ? (float)$row->amount  : (float)$type->default_amount;
      ?>
        <tr>
          <td>
            <?php echo esc_html($type->name).' ('.$type->code.')'; ?>
            <input type="hidden" name="type_id[<?php echo $i; ?>]" value="<?php echo intval($type->id); ?>">
          </td>
          <td><?php echo $type->taxable ? 'Có' : 'Không'; ?></td>
          <td><input type="checkbox" name="enabled[<?php echo $i; ?>]" <?php checked($enabled,1); ?>></td>
          <td><input type="number" name="amount[<?php echo $i; ?>]" step="1" min="0" value="<?php echo esc_attr($amount); ?>" style="width:140px"></td>
        </tr>
      <?php $i++; endforeach; else: ?>
        <tr><td colspan="4">Chưa có loại phụ cấp. Hãy thêm tại tab <strong>Phụ cấp</strong>.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <p><button class="button button-primary">Lưu phụ cấp</button></p>
</form>

<?php if (!$ca_embed): ?>
</div>
<?php endif; ?>
