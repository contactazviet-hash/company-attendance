<?php
/**
 * Tasks Board (Kanban)
 * Hiển thị bảng kéo-thả đổi trạng thái (AJAX: ca_move_task).
 * CSS:  assets/css/ca-tasks.css, assets/css/ca-tasks-board.css
 * JS:   assets/js/ca-tasks-board.js (đã enqueue trong enqueue_admin_assets)
 */
if ( ! defined('ABSPATH') ) exit;

if ( ! class_exists('CA_Tasks') ) {
  echo '<div class="notice notice-error"><p>Thiếu lớp CA_Tasks.</p></div>';
  return;
}

/** Các cột trên board */
$cols = [
  'todo'        => __('Cần làm', 'company-attendance'),
  'in_progress' => __('Đang làm', 'company-attendance'),
  'on_hold'     => __('Tạm dừng', 'company-attendance'),
  'done'        => __('Hoàn thành', 'company-attendance'),
  'canceled'    => __('Hủy', 'company-attendance'),
];

/** Lấy dữ liệu theo cột; privacy/permission đã xử lý trong fetch_tasks */
$all = [];
foreach ( array_keys($cols) as $st ) {
  $data      = CA_Tasks::fetch_tasks(['status' => $st, 'per_page' => 1000, 'paged' => 1]);
  $all[$st]  = isset($data['items']) ? $data['items'] : [];
}

$detail_url = admin_url('admin.php?page=ca-tasks&view=view');
?>
<div class="ca-card">
  <h2><?php _e('Bảng công việc (kéo-thả đổi trạng thái)', 'company-attendance'); ?></h2>

  <div class="ca-board" id="caBoard">
    <?php foreach ($cols as $key => $label): ?>
      <div class="ca-col" data-status="<?php echo esc_attr($key); ?>">
        <h3><?php echo esc_html($label); ?></h3>

        <div class="ca-drop" aria-label="<?php echo esc_attr($label); ?>" data-status="<?php echo esc_attr($key); ?>">
          <?php if ( ! empty($all[$key]) ): ?>
            <?php foreach ($all[$key] as $it):
              // Quá hạn: due_at < now && status != done
              $overdue = ( ! empty($it->due_at) && $key !== 'done' && ( strtotime($it->due_at) < current_time('timestamp') ) );

              $card_classes  = 'ca-card-task ca-task-card';
              if ( $overdue ) $card_classes .= ' overdue';

              $title   = (string) $it->title;
              $assignees_text = isset($it->assignees) ? (string) $it->assignees : '';
              $due_text = '';
              if ( ! empty($it->due_at) ) {
                $due_text = date_i18n('d/m H:i', strtotime($it->due_at));
              }

              $url = add_query_arg(['id' => (int) $it->id], $detail_url);
            ?>
              <div
                class="<?php echo esc_attr($card_classes); ?>"
                draggable="true"
                data-task-id="<?php echo (int) $it->id; ?>"
                data-current="<?php echo esc_attr($key); ?>"
                aria-grabbed="false"
              >
                <div><strong><?php echo esc_html($title); ?></strong></div>

                <div class="meta">
                  <?php
                    $meta = [];
                    if ( $assignees_text !== '' ) $meta[] = $assignees_text;
                    if ( $due_text !== '' )       $meta[] = sprintf(__('Hạn: %s', 'company-attendance'), $due_text);
                    echo esc_html( implode(' · ', $meta) );
                  ?>
                </div>

                <div>
                  <a class="button button-small" href="<?php echo esc_url($url); ?>">
                    <?php _e('Chi tiết', 'company-attendance'); ?>
                  </a>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
