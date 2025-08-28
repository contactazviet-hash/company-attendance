<?php
/**
 * Template: Công việc thường xuyên
 */
if (!defined('ABSPATH')) exit;

// Lấy instance CA_Tasks
$ca = isset($GLOBALS['ca_tasks']) && $GLOBALS['ca_tasks'] instanceof CA_Tasks ? $GLOBALS['ca_tasks'] : null;
if (!$ca) { echo '<div class="notice notice-error"><p>Thiếu CA_Tasks.</p></div>'; return; }

// Dữ liệu danh sách + item đang sửa (nếu có)
$edit_id = isset($_GET['edit']) ? absint($_GET['edit']) : 0;
$items   = $ca->get_recurring_list();
$edit    = null;
if ($edit_id) {
    foreach ($items as $it) { if ((int)$it->id === $edit_id) { $edit = $it; break; } }
}

// Helpers UI
$selected_weekdays = $edit ? array_map('intval', explode(',', (string)$edit->weekdays)) : [1,2,3,4,5];
$selected_users    = $edit ? array_filter(array_map('intval', explode(',', (string)$edit->assignees))) : [];
$all_users         = get_users(['orderby'=>'display_name','order'=>'ASC','fields'=>['ID','display_name']]);
$wd_labels         = [1=>'T2',2=>'T3',3=>'T4',4=>'T5',5=>'T6',6=>'T7',7=>'CN'];

?>
<div class="ca-card">
  <h2><?php esc_html_e('Công việc thường xuyên','company-attendance'); ?></h2>

  <div class="ca-grid-2"><!-- cột trái: form / cột phải: danh sách -->
    <div>
      <h3><?php echo $edit ? esc_html__('Sửa mẫu','company-attendance') : esc_html__('Thêm mẫu','company-attendance'); ?></h3>

      <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
        <?php wp_nonce_field('ca_recurring_save'); ?>
        <input type="hidden" name="action" value="ca_recurring_save">
        <?php if ($edit): ?>
          <input type="hidden" name="id" value="<?php echo (int)$edit->id; ?>">
        <?php endif; ?>

        <table class="form-table">
          <tr>
            <th><label for="r_title"><?php _e('Tiêu đề','company-attendance'); ?></label></th>
            <td>
              <input type="text" id="r_title" name="title" class="regular-text" required
                     value="<?php echo esc_attr($edit->title ?? ''); ?>">
            </td>
          </tr>

          <tr>
            <th><label for="r_desc"><?php _e('Mô tả','company-attendance'); ?></label></th>
            <td>
              <textarea id="r_desc" name="description" rows="4" class="large-text"><?php
                echo esc_textarea($edit->description ?? '');
              ?></textarea>
            </td>
          </tr>

          <tr>
            <th><?php _e('Lặp lại vào','company-attendance'); ?></th>
            <td>
              <?php foreach ($wd_labels as $val => $lb): ?>
                <label style="margin-right:10px">
                  <input type="checkbox" name="weekdays[]" value="<?php echo (int)$val; ?>"
                    <?php checked(in_array($val, $selected_weekdays, true)); ?>>
                  <?php echo esc_html($lb); ?>
                </label>
              <?php endforeach; ?>
              <p class="description"><?php _e('Chọn các ngày trong tuần sẽ tự động tạo việc.', 'company-attendance'); ?></p>
            </td>
          </tr>

          <tr>
            <th><?php _e('Giờ bắt đầu / Hạn','company-attendance'); ?></th>
            <td>
              <input type="time" name="start_time" value="<?php echo esc_attr($edit->start_time ?? ''); ?>"> &nbsp;→&nbsp;
              <input type="time" name="due_time"   value="<?php echo esc_attr($edit->due_time   ?? ''); ?>">
              <p class="description"><?php _e('Để trống nếu không cần cố định giờ bắt đầu/hạn.', 'company-attendance'); ?></p>
            </td>
          </tr>

          <tr>
            <th><label for="r_prio"><?php _e('Ưu tiên','company-attendance'); ?></label></th>
            <td>
              <?php $prio = $edit->priority ?? 'normal'; ?>
              <select id="r_prio" name="priority">
                <option value="low"     <?php selected($prio,'low'); ?>><?php _e('Thấp','company-attendance'); ?></option>
                <option value="normal"  <?php selected($prio,'normal'); ?>><?php _e('Bình thường','company-attendance'); ?></option>
                <option value="high"    <?php selected($prio,'high'); ?>><?php _e('Cao','company-attendance'); ?></option>
                <option value="urgent"  <?php selected($prio,'urgent'); ?>><?php _e('Khẩn','company-attendance'); ?></option>
              </select>
            </td>
          </tr>

          <tr>
            <th><label for="r_ass"><?php _e('Giao cho','company-attendance'); ?></label></th>
            <td>
              <select id="r_ass" name="assignees[]" size="7" multiple style="min-width:280px">
                <?php foreach ($all_users as $u): ?>
                  <option value="<?php echo (int)$u->ID; ?>"
                    <?php selected(in_array((int)$u->ID, $selected_users, true)); ?>>
                    <?php echo esc_html($u->display_name . ' (#' . $u->ID . ')'); ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <p class="description"><?php _e('Giữ Ctrl/Cmd để chọn nhiều người.', 'company-attendance'); ?></p>
            </td>
          </tr>

          <tr>
            <th><?php _e('Kích hoạt','company-attendance'); ?></th>
            <td>
              <label>
                <input type="checkbox" name="active" value="1"
                  <?php checked( $edit ? (int)$edit->active : 1, 1 ); ?>>
                <?php _e('Đang bật','company-attendance'); ?>
              </label>
            </td>
          </tr>
        </table>

        <p>
          <button class="button button-primary">
            <?php echo $edit ? esc_html__('Lưu','company-attendance') : esc_html__('Thêm','company-attendance'); ?>
          </button>
          <?php if ($edit): ?>
            <a class="button" href="<?php echo esc_url( add_query_arg(['page'=>'ca-tasks','view'=>'recurring'], admin_url('admin.php')) ); ?>">
              <?php _e('Hủy','company-attendance'); ?>
            </a>
          <?php endif; ?>
        </p>
      </form>
    </div>

    <div>
      <h3><?php _e('Danh sách mẫu','company-attendance'); ?></h3>

      <!-- Sinh việc cho hôm nay -->
      <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="margin-bottom:12px">
        <?php wp_nonce_field('ca_recurring_spawn'); ?>
        <input type="hidden" name="action" value="ca_recurring_spawn">
        <button class="button"><?php _e('Tạo việc cho hôm nay ngay','company-attendance'); ?></button>
      </form>

      <table class="widefat striped">
        <thead>
          <tr>
            <th><?php _e('Tiêu đề','company-attendance'); ?></th>
            <th><?php _e('Lịch','company-attendance'); ?></th>
            <th><?php _e('Giờ','company-attendance'); ?></th>
            <th><?php _e('Giao cho','company-attendance'); ?></th>
            <th><?php _e('Trạng thái','company-attendance'); ?></th>
            <th><?php _e('Gần nhất','company-attendance'); ?></th>
            <th><?php _e('Hành động','company-attendance'); ?></th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($items)): ?>
          <tr><td colspan="7"><?php _e('Chưa có mẫu.','company-attendance'); ?></td></tr>
        <?php else: foreach ($items as $row):
          $wds = array_filter(array_map('intval', explode(',', (string)$row->weekdays)));
          $wd_text = $wds ? implode(',', array_map(function($v) use ($wd_labels){ return $wd_labels[$v] ?? $v; }, $wds)) : '—';

          $ass_ids = array_filter(array_map('intval', explode(',', (string)$row->assignees)));
          $ass_text = '—';
          if ($ass_ids) {
              $names = [];
              foreach ($ass_ids as $uid) { $u = get_user_by('id', $uid); if ($u) $names[] = $u->display_name; }
              $ass_text = $names ? implode(', ', $names) : '—';
          }

          $edit_url = add_query_arg(['page'=>'ca-tasks','view'=>'recurring','edit'=>(int)$row->id], admin_url('admin.php'));
          ?>
          <tr>
            <td><strong><?php echo esc_html($row->title); ?></strong></td>
            <td><?php echo esc_html($wd_text); ?></td>
            <td><?php echo esc_html( trim( ($row->start_time?:'') . ' → ' . ($row->due_time?:'') ) ?: '—' ); ?></td>
            <td><?php echo esc_html($ass_text); ?></td>
            <td>
              <?php if ($row->active): ?>
                <span class="ca-badge" style="background:#e6ffed;color:#065f46">ON</span>
              <?php else: ?>
                <span class="ca-badge" style="background:#fee2e2;color:#991b1b">OFF</span>
              <?php endif; ?>
            </td>
            <td><?php echo $row->last_spawn_date ? esc_html( date_i18n('d/m/Y', strtotime($row->last_spawn_date)) ) : '—'; ?></td>
            <td style="white-space:nowrap">
              <a class="button" href="<?php echo esc_url($edit_url); ?>"><?php _e('Sửa','company-attendance'); ?></a>

              <!-- Bật/Tắt -->
              <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="display:inline">
                <?php wp_nonce_field('ca_recurring_toggle'); ?>
                <input type="hidden" name="action" value="ca_recurring_toggle">
                <input type="hidden" name="id"     value="<?php echo (int)$row->id; ?>">
                <input type="hidden" name="active" value="<?php echo $row->active ? 0 : 1; ?>">
                <button class="button" type="submit">
                  <?php echo $row->active ? esc_html__('Tắt','company-attendance') : esc_html__('Bật','company-attendance'); ?>
                </button>
              </form>

              <!-- Xoá -->
              <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js(__('Xoá mẫu?', 'company-attendance')); ?>');">
                <?php wp_nonce_field('ca_recurring_delete'); ?>
                <input type="hidden" name="action" value="ca_recurring_delete">
                <input type="hidden" name="id"     value="<?php echo (int)$row->id; ?>">
                <button class="button" type="submit"><?php _e('Xoá','company-attendance'); ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php
// Thông báo trạng thái
if (isset($_GET['saved'])) {
    echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Đã lưu mẫu.', 'company-attendance').'</p></div>';
}
if (isset($_GET['toggled'])) {
    echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Đã cập nhật trạng thái mẫu.', 'company-attendance').'</p></div>';
}
if (isset($_GET['deleted'])) {
    echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Đã xoá mẫu.', 'company-attendance').'</p></div>';
}
if (isset($_GET['spawned'])) {
    echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Đã tạo việc cho hôm nay.', 'company-attendance').'</p></div>';
}
?>
