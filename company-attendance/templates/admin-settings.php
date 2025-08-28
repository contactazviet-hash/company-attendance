<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
  <h1>Cài đặt chấm công</h1>

  <?php if (isset($_GET['saved'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã lưu cài đặt.</p></div>
  <?php endif; if (isset($_GET['locked'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã chốt tháng.</p></div>
  <?php endif; if (isset($_GET['unlocked'])): ?>
    <div class="notice notice-success is-dismissible"><p>Đã mở khóa tháng.</p></div>
  <?php endif; ?>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="card ca-settings" style="border:1px solid #e5e7eb; padding:12px; border-radius:8px; margin-bottom:16px;">
    <?php wp_nonce_field('ca_save_settings'); ?>
    <input type="hidden" name="action" value="ca_save_settings">
    <h2>Giờ ca làm việc</h2>
    <table class="form-table">
<tr>
  <th scope="row">Ca sáng</th>
  <td>
    <div class="ca-time-grid">
      <div class="lbl">Bắt đầu:</div>
      <input type="time" name="morning_start"
             value="<?php echo esc_attr(get_option('ca_morning_start','08:15')); ?>">

      <div class="lbl">Kết thúc:</div>
      <input type="time" name="morning_end"
             value="<?php echo esc_attr(get_option('ca_morning_end','11:45')); ?>">

      <div class="lbl">Gia hạn (phút):</div>
      <input type="number" name="morning_grace" min="0" step="1"
             value="<?php echo esc_attr(get_option('ca_morning_grace',20)); ?>">
    </div>
  </td>
</tr>

<tr>
  <th scope="row">Ca chiều</th>
  <td>
    <div class="ca-time-grid">
      <div class="lbl">Bắt đầu:</div>
      <input type="time" name="afternoon_start"
             value="<?php echo esc_attr(get_option('ca_afternoon_start','13:00')); ?>">

      <div class="lbl">Kết thúc:</div>
      <input type="time" name="afternoon_end"
             value="<?php echo esc_attr(get_option('ca_afternoon_end','17:30')); ?>">

      <div class="lbl">Gia hạn (phút):</div>
      <input type="number" name="afternoon_grace" min="0" step="1"
             value="<?php echo esc_attr(get_option('ca_afternoon_grace',20)); ?>">
    </div>
  </td>
</tr>

    </table>

    <h2>Ngày công chuẩn</h2>
    <p>
<?php $std_days = (int) get_option('ca_std_days', 22); // mặc định 22 ?>
<label for="ca_std_days"><?php _e('Số ngày công chuẩn/tháng:', 'company-attendance'); ?></label>
<input id="ca_std_days"
       name="ca_std_days"
       type="number"
       min="0" max="31" step="1"
       value="<?php echo esc_attr($std_days); ?>"
       class="small-text">
    </p>

    <p><button class="button button-primary">Lưu cài đặt</button></p>
  </form>
<hr>
<h2>Thuế & Giảm trừ (TNCN)</h2>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
  <?php wp_nonce_field('ca_save_settings'); ?>
  <input type="hidden" name="action" value="ca_save_settings">
  <label>Giảm trừ bản thân (VNĐ/tháng):
    <input type="number" name="tax_personal_deduction"
           value="<?php echo esc_attr( get_option('ca_tax_personal_deduction', 11000000) ); ?>"
           style="width:160px">
  </label>
  <label>Giảm trừ mỗi người phụ thuộc (VNĐ/tháng):
    <input type="number" name="tax_dependent_deduction"
           value="<?php echo esc_attr( get_option('ca_tax_dependent_deduction', 4400000) ); ?>"
           style="width:160px">
  </label>
  <button class="button button-primary">Lưu thiết lập thuế</button>
</form>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="card" style="border:1px solid #e5e7eb; padding:12px; border-radius:8px;">
    <h2>Chốt kỳ công</h2>
    <p>Chốt tháng sẽ khóa việc sửa nhật ký & nghỉ/phép trong tháng đó (trừ khi mở khóa).</p>
    <div style="display:flex; gap:8px; align-items:center;">
      <label>Tháng:
        <select name="m">
          <?php for($i=1;$i<=12;$i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?></option><?php endfor; ?>
        </select>
      </label>
      <label>Năm:
        <input type="number" name="y" value="<?php echo esc_attr(wp_date('Y')); ?>" min="1970" style="width:100px">
      </label>

      <?php wp_nonce_field('ca_lock_month'); ?>
      <input type="hidden" name="action" value="ca_lock_month">
      <button class="button button-secondary">Chốt tháng</button>
    </div>
  </form>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="card" style="border:1px solid #e5e7eb; padding:12px; border-radius:8px; margin-top:12px;">
    <h2>Mở khóa kỳ công</h2>
    <div style="display:flex; gap:8px; align-items:center;">
      <label>Tháng:
        <select name="m">
          <?php for($i=1;$i<=12;$i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?></option><?php endfor; ?>
        </select>
      </label>
      <label>Năm:
        <input type="number" name="y" value="<?php echo esc_attr(wp_date('Y')); ?>" min="1970" style="width:100px">
      </label>

      <?php wp_nonce_field('ca_unlock_month'); ?>
      <input type="hidden" name="action" value="ca_unlock_month">
      <button class="button">Mở khóa tháng</button>
    </div>
  </form>
</div>
<?php
// --------- THÔNG BÁO & TELEGRAM ----------
$tg_on     = (int) get_option('ca_tg_on', 0);
$tg_bot    = (string) get_option('ca_tg_bot', '');
$tg_hr     = (string) get_option('ca_tg_hr', '');
$tg_preout = (int) get_option('ca_tg_preout', 15);

// đang chỉnh sửa hay đang khóa?
$tg_editing = isset($_GET['tg_edit']) && $_GET['tg_edit'] == '1';
$tg_locked  = !$tg_editing && ($tg_bot !== '' || $tg_hr !== '');

// hàm che token
if (!function_exists('ca_mask_token')) {
  function ca_mask_token($s, $keep_start = 6, $keep_end = 4) {
    $s = (string)$s; $len = strlen($s);
    if ($len <= $keep_start + $keep_end) return str_repeat('•', max(4, $len));
    return substr($s, 0, $keep_start) . '…' . str_repeat('•', max(4, $len - $keep_start - $keep_end - 1)) . '…' . substr($s, -$keep_end);
  }
}
?>
<hr id="ca-telegram-section">
<h2><?php echo esc_html__('Thông báo & Telegram', 'company-attendance'); ?></h2>

<?php if ($tg_locked): ?>
  <!-- CHẾ ĐỘ KHÓA: chỉ hiển thị đã che, có nút Chỉnh sửa -->
  <table class="form-table" role="presentation">
    <tr>
      <th scope="row"><?php echo esc_html__('Bật nhắc qua Telegram', 'company-attendance'); ?></th>
      <td><?php echo $tg_on ? '✅ '.__('Đang bật','company-attendance') : '⛔ '.__('Đang tắt','company-attendance'); ?></td>
    </tr>
    <tr>
      <th scope="row"><?php echo esc_html__('Bot Token', 'company-attendance'); ?></th>
      <td><code><?php echo $tg_bot ? esc_html(ca_mask_token($tg_bot)) : '—'; ?></code></td>
    </tr>
    <tr>
      <th scope="row"><?php echo esc_html__('Chat ID HR', 'company-attendance'); ?></th>
      <td><code><?php echo $tg_hr ? esc_html(ca_mask_token($tg_hr, 3, 3)) : '—'; ?></code></td>
    </tr>
    <tr>
      <th scope="row"><?php echo esc_html__('Nhắc trước khi hết ca (phút)', 'company-attendance'); ?></th>
      <td><?php echo intval($tg_preout); ?></td>
    </tr>
  </table>

  <p>
    <a class="button" href="<?php echo esc_url( add_query_arg(['page'=>'ca-settings','tab'=>'general','tg_edit'=>1], admin_url('admin.php')) ); ?>#ca-telegram-section">
      <?php echo esc_html__('Chỉnh sửa', 'company-attendance'); ?>
    </a>
  </p>

<?php else: ?>
  <!-- CHẾ ĐỘ CHỈNH SỬA: nhập được, lưu xong sẽ khóa lại -->
  <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
    <?php wp_nonce_field('ca_save_settings'); ?>
    <input type="hidden" name="action" value="ca_save_settings">
    <input type="hidden" name="tg_editing" value="1">

    <table class="form-table" role="presentation">
      <tr>
        <th scope="row"><?php echo esc_html__('Bật nhắc qua Telegram', 'company-attendance'); ?></th>
        <td>
          <label>
            <input type="checkbox" name="ca_tg_on" value="1" <?php checked($tg_on, 1); ?>>
            <?php echo esc_html__('Bật', 'company-attendance'); ?>
          </label>
          <p class="description"><?php echo esc_html__('Bật công tắc này để dùng Telegram bot.', 'company-attendance'); ?></p>
        </td>
      </tr>

      <tr>
        <th scope="row"><label for="ca_tg_bot"><?php echo esc_html__('Bot Token', 'company-attendance'); ?></label></th>
        <td>
          <input id="ca_tg_bot" name="ca_tg_bot" type="password" class="regular-text" placeholder="123456:ABC-DEF..." value="<?php echo esc_attr($tg_bot); ?>">
          <p class="description"><?php echo esc_html__('Token của Bot do @BotFather cấp.', 'company-attendance'); ?></p>
        </td>
      </tr>

      <tr>
        <th scope="row"><label for="ca_tg_hr"><?php echo esc_html__('Chat ID HR', 'company-attendance'); ?></label></th>
        <td>
          <input id="ca_tg_hr" name="ca_tg_hr" type="text" class="regular-text" placeholder="-1001234567890" value="<?php echo esc_attr($tg_hr); ?>">
          <p class="description"><?php echo esc_html__('Chat ID của nhóm/phòng HR để nhận cảnh báo.', 'company-attendance'); ?></p>
        </td>
      </tr>

      <tr>
        <th scope="row"><label for="ca_tg_preout"><?php echo esc_html__('Nhắc trước khi hết ca (phút)', 'company-attendance'); ?></label></th>
        <td>
          <input id="ca_tg_preout" name="ca_tg_preout" type="number" min="1" step="1" value="<?php echo esc_attr($tg_preout); ?>" style="width:100px">
          <p class="description"><?php echo esc_html__('Số phút trước giờ kết thúc ca để nhắc checkout.', 'company-attendance'); ?></p>
        </td>
      </tr>
    </table>

    <p>
      <button type="submit" class="button button-primary">
        <?php echo esc_html__('Lưu thiết lập Telegram', 'company-attendance'); ?>
      </button>
      <?php if ($tg_bot || $tg_hr): ?>
        <a class="button" href="<?php echo esc_url( remove_query_arg('tg_edit') . '#ca-telegram-section' ); ?>">
          <?php echo esc_html__('Huỷ chỉnh sửa', 'company-attendance'); ?>
        </a>
      <?php endif; ?>
    </p>
  </form>
<?php endif; ?>
