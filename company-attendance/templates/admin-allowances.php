<?php if (!defined('ABSPATH')) exit; ?>
<?php $ca_embed = isset($ca_embed) ? (bool)$ca_embed : false; ?>
<?php if (!$ca_embed): ?>
<div class="wrap"><h1><?php _e('Cấu hình phụ cấp','company-attendance'); ?></h1>
<?php endif; ?>

<?php if (isset($_GET['saved'])): ?>
  <div class="notice notice-success is-dismissible"><p>Đã lưu phụ cấp.</p></div>
<?php elseif (isset($_GET['deleted'])): ?>
  <div class="notice notice-success is-dismissible"><p>Đã xoá phụ cấp.</p></div>
<?php endif; ?>

  <h2 class="title">Danh sách loại phụ cấp</h2>
  <table class="wp-list-table widefat striped">
    <thead>
      <tr>
        <th>Mã</th><th>Tên</th><th>Chịu thuế</th><th>Mặc định (VNĐ)</th><th>Kích hoạt</th><th>Thứ tự</th><th>Hành động</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!empty($types)): foreach ($types as $t): ?>
        <tr>
          <td><?php echo esc_html($t->code); ?></td>
          <td><?php echo esc_html($t->name); ?></td>
          <td><?php echo $t->taxable ? 'Có' : 'Không'; ?></td>
          <td><?php echo number_format($t->default_amount,0,',','.'); ?></td>
          <td><?php echo $t->is_active ? '✓' : '—'; ?></td>
          <td><?php echo intval($t->sort_order); ?></td>
          <td>
            <button class="button button-small" onclick="caEditType(<?php echo intval($t->id); ?>,'<?php echo esc_js($t->code); ?>','<?php echo esc_js($t->name); ?>',<?php echo intval($t->taxable); ?>,<?php echo intval($t->is_active); ?>,<?php echo esc_js($t->default_amount); ?>,<?php echo intval($t->sort_order); ?>)">Sửa</button>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
              <?php wp_nonce_field('ca_allowance_delete'); ?>
              <input type="hidden" name="action" value="ca_allowance_delete">
              <input type="hidden" name="id" value="<?php echo intval($t->id); ?>">
              <button class="button button-small" onclick="return confirm('Xoá phụ cấp này?')">Xoá</button>
            </form>
          </td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="7">Chưa có phụ cấp.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <h2 class="title" id="ca-type-form-title">Thêm/Sửa phụ cấp</h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ca-type-form">
    <?php wp_nonce_field('ca_allowance_save'); ?>
    <input type="hidden" name="action" value="ca_allowance_save">
    <input type="hidden" name="id" id="ca_type_id" value="">
    <table class="form-table" role="presentation">
      <tr>
        <th scope="row"><label for="ca_code">Mã</label></th>
        <td><input name="code" id="ca_code" type="text" class="regular-text" placeholder="vd: an_trua" required></td>
      </tr>
      <tr>
        <th scope="row"><label for="ca_name">Tên</label></th>
        <td><input name="name" id="ca_name" type="text" class="regular-text" placeholder="Phụ cấp ăn trưa" required></td>
      </tr>
      <tr>
        <th scope="row">Chịu thuế?</th>
        <td><label><input type="checkbox" name="taxable" id="ca_taxable" value="1"> Có</label></td>
      </tr>
      <tr>
        <th scope="row"><label for="ca_amount">Mặc định (VNĐ)</label></th>
        <td><input name="default_amount" id="ca_amount" type="number" step="1" min="0" value="0"></td>
      </tr>
      <tr>
        <th scope="row">Kích hoạt?</th>
        <td><label><input type="checkbox" name="is_active" id="ca_active" value="1" checked> Hiển thị trong danh sách</label></td>
      </tr>
      <tr>
        <th scope="row"><label for="ca_sort">Thứ tự</label></th>
        <td><input name="sort_order" id="ca_sort" type="number" step="1" value="0"></td>
      </tr>
    </table>
    <p><button class="button button-primary">Lưu phụ cấp</button></p>
  </form>

  <script>
  function caEditType(id, code, name, taxable, active, amount, sort) {
    document.getElementById('ca_type_id').value = id;
    document.getElementById('ca_code').value = code;
    document.getElementById('ca_name').value = name;
    document.getElementById('ca_taxable').checked = !!taxable;
    document.getElementById('ca_active').checked  = !!active;
    document.getElementById('ca_amount').value = amount;
    document.getElementById('ca_sort').value   = sort;
    document.getElementById('ca-type-form-title').innerText = 'Sửa phụ cấp';
    window.scrollTo({top:document.getElementById('ca-type-form-title').offsetTop - 60, behavior:'smooth'});
  }
  </script>

<?php if (!$ca_embed): ?>
</div>
<?php endif; ?>
