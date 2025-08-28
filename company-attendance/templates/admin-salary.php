<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap ca-salary-wrap">
  <h1>Cấu hình lương & khấu trừ</h1>

  <?php if (isset($_GET['saved'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã lưu cấu hình lương.</p></div>
  <?php endif; if (isset($_GET['std_saved'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã cập nhật ngày công chuẩn.</p></div>
  <?php endif; ?>

  <!-- Ngày công chuẩn -->
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ca-std-form">
    <?php wp_nonce_field('ca_save_std'); ?>
    <input type="hidden" name="action" value="ca_save_std" />
    <label>Số ngày công chuẩn/tháng:
      <input type="number" min="1" max="31" name="standard_days" value="<?php echo esc_attr($std_days); ?>" class="ca-input-small">
    </label>
    <button class="button">Lưu ngày công chuẩn</button>
  </form>


  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('ca_save_salary'); ?>
    <input type="hidden" name="action" value="ca_save_salary" />

    <table class="wp-list-table widefat fixed striped ca-salary-table">
      <thead>
        <tr>
          <th class="col-user">Nhân sự</th>
          <th class="col-num">Lương cơ bản</th>
          <th class="col-num">Lương đóng BH</th>
          <th class="col-sm">Hệ số</th>
          <th class="col-sm">Phụ thuộc (người)</th>
          <th class="col-sm">BHXH %</th>
          <th class="col-sm">BHYT %</th>
          <th class="col-sm">BHTN %</th>
          <th class="col-sm">Thuế %</th>
          <th class="col-allow">Phụ cấp</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($rows)): foreach ($rows as $r): ?>
          <?php
            // Tính tổng phụ cấp để hiển thị gợi ý
            $json_allow = $r->allowances ?? '';
            if (function_exists('ca_json_allowance_sums')) {
              list($sum_tax, $sum_nontax) = ca_json_allowance_sums($json_allow);
            } else { $sum_tax = $sum_nontax = 0; }
          ?>
          <tr>
            <td class="col-user">
              <?php echo esc_html($r->display_name).' (#'.intval($r->user_id).')'; ?>
              <input type="hidden" name="user_id[]" value="<?php echo intval($r->user_id); ?>">
            </td>

            <td class="col-num"><input type="text"   name="base_salary[]"     value="<?php echo esc_attr($r->base_salary ?? ''); ?>" class="ca-input-money" placeholder="VD: 8000000"></td>
            <td class="col-num"><input type="text"   name="insurance_base[]"  value="<?php echo esc_attr($r->insurance_base ?? ''); ?>" class="ca-input-money" placeholder="VD: 4680000"></td>

            <td class="col-sm"><input type="number" step="0.001" name="salary_coeff[]" value="<?php echo esc_attr($r->salary_coeff ?? 1); ?>" class="ca-input-small"></td>
            <td class="col-sm"><input type="number" step="1"     name="dependents[]"   value="<?php echo esc_attr($r->dependents ?? 0); ?>" class="ca-input-small" min="0"></td>

            <td class="col-sm"><input type="number" step="0.01"  name="bhxh_rate[]" value="<?php echo esc_attr($r->bhxh_rate ?? 8);   ?>" class="ca-input-small"></td>
            <td class="col-sm"><input type="number" step="0.01"  name="bhyt_rate[]" value="<?php echo esc_attr($r->bhyt_rate ?? 1.5); ?>" class="ca-input-small"></td>
            <td class="col-sm"><input type="number" step="0.01"  name="bhtn_rate[]" value="<?php echo esc_attr($r->bhtn_rate ?? 1);   ?>" class="ca-input-small"></td>
            <td class="col-sm"><input type="number" step="0.01"  name="tax_rate[]"  value="<?php echo esc_attr($r->tax_rate ?? 0);    ?>" class="ca-input-small"></td>

<td class="col-allow">
  <?php
    list($sum_tax, $sum_nontax) = function_exists('ca_user_allowance_sums')
        ? ca_user_allowance_sums($r->user_id)
        : [0,0];
    $link = add_query_arg(['page'=>'ca-user-allowances','user_id'=>$r->user_id], admin_url('admin.php'));
  ?>
  <a class="button button-small" href="<?php echo esc_url($link); ?>">Thiết lập</a>
  <div class="ca-allow-hint">
    Tổng: <strong>chịu thuế <?php echo number_format($sum_tax,0,',','.'); ?></strong> —
    <strong>không thuế <?php echo number_format($sum_nontax,0,',','.'); ?></strong>
  </div>
</td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="10">Chưa có người dùng.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>

    <p><button class="button button-primary">Lưu cấu hình lương</button></p>
  </form>
</div>
