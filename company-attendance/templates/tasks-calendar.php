<?php
/**
 * Tasks Calendar (Month)
 * - Hiển thị task thật + bóng mờ recurring (TX)
 * - Tooltip khi hover: Người thực hiện, Bắt đầu, Hạn, Tiến độ
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('CA_Tasks')) {
  echo '<div class="notice notice-error"><p>Thiếu lớp CA_Tasks.</p></div>';
  return;
}

$tasks_api = new CA_Tasks();

/** ==== Xác định tháng đang xem ==== */
$y = isset($_GET['y']) ? max(1970, (int)$_GET['y']) : (int) current_time('Y');
$m = isset($_GET['m']) ? max(1, min(12, (int)$_GET['m'])) : (int) current_time('m');

$first_ts  = strtotime(sprintf('%04d-%02d-01 00:00:00', $y, $m));
$days      = (int) date('t', $first_ts);
$weekday_0 = (int) date('w', $first_ts); // 0=CN..6=T7
$todayYmd  = (int) current_time('Ymd');

$from_day = date('Y-m-01', $first_ts);
$to_day   = date('Y-m-t',  $first_ts);

/** ==== Lấy dữ liệu ==== */
$by_day = [];

/* 1) Task thật gom theo ngày (ưu tiên dùng API gom nhóm nếu có) */
if (method_exists($tasks_api, 'get_tasks_in_range_grouped')) {
  $real = $tasks_api->get_tasks_in_range_grouped($from_day, $to_day);
} else {
  // Fallback nếu class chưa có hàm gom nhóm
  $data  = CA_Tasks::fetch_tasks([
    'from'     => $from_day.' 00:00:00',
    'to'       => $to_day.' 23:59:59',
    'per_page' => 2000,
    'paged'    => 1,
    'status'   => 'all'
  ]);
  $real = [];
  foreach ((array)$data['items'] as $it) {
    $dt = $it->due_at ?: $it->start_at;
    if (!$dt) continue;
    $d = substr($dt, 0, 10);
    $real[$d][] = $it;
  }
}

/* 2) Recurring occurrences (TX) trong tháng nếu có API, không thì để trống */
$ghost = method_exists($tasks_api, 'get_recurring_occurrences_grouped')
  ? $tasks_api->get_recurring_occurrences_grouped($from_day, $to_day)
  : [];

/* 3) Trộn, tránh trùng tiêu đề trong cùng ngày */
$by_day = $real;
foreach ($ghost as $d => $items) {
  if (!isset($by_day[$d])) { $by_day[$d] = $items; continue; }
  $titles_real = array_map(function($r){ return mb_strtolower(trim((string)$r->title)); }, $by_day[$d]);
  foreach ($items as $g) {
    if (in_array(mb_strtolower(trim((string)$g->title)), $titles_real, true)) continue;
    $by_day[$d][] = $g;
  }
}

/* 4) Sắp xếp trong ngày theo thời gian */
$sort_time = function($a, $b){
  $ta = $a->due_at ?: $a->start_at; $ta = $ta ? strtotime($ta) : PHP_INT_MAX;
  $tb = $b->due_at ?: $b->start_at; $tb = $tb ? strtotime($tb) : PHP_INT_MAX;
  if ($ta === $tb) return strcasecmp((string)$a->title, (string)$b->title);
  return ($ta < $tb) ? -1 : 1;
};
foreach ($by_day as $d => &$arr) { if (is_array($arr)) usort($arr, $sort_time); }
unset($arr);

/** ==== Map người nhận cho TASK THẬT để dùng cho tooltip ==== */
$assignees_map = [];
$real_ids = [];
foreach ($by_day as $d => $items) {
  foreach ((array)$items as $row) {
    if (empty($row->is_ghost) && !empty($row->id)) $real_ids[] = (int)$row->id;
  }
}
$real_ids = array_values(array_unique($real_ids));

if ($real_ids) {
  if (method_exists($tasks_api, 'get_assignees')) {
    // Nếu class đã có get_assignees(task_id) -> dùng API
    foreach ($real_ids as $tid) {
      $uids = (array) $tasks_api->get_assignees($tid);
      if ($uids) {
        $names = array_map(function($uid){
          $u = get_user_by('id', (int)$uid);
          return $u ? ($u->display_name ?: $u->user_login) : '';
        }, $uids);
        $assignees_map[$tid] = array_filter($names);
      }
    }
  } else {
    // Fallback: query DB
    global $wpdb;
    $tn        = method_exists($tasks_api,'table_names') ? $tasks_api->table_names() : [];
    $t_assign  = $tn['assign'] ?? $wpdb->prefix.'ca_task_assignees';
    $place     = implode(',', array_fill(0, count($real_ids), '%d'));
    $sql       = "SELECT a.task_id, u.display_name
                  FROM $t_assign a
                  JOIN $wpdb->users u ON u.ID=a.user_id
                  WHERE a.task_id IN ($place)";
    $rows      = $wpdb->get_results($wpdb->prepare($sql, $real_ids));
    foreach ((array)$rows as $r) {
      $assignees_map[(int)$r->task_id][] = $r->display_name;
    }
  }
}

/** ==== Helper ==== */
$prev_ts = strtotime('-1 month', $first_ts);
$next_ts = strtotime('+1 month', $first_ts);

function ca_cal_time_label_row($row){
  if (!empty($row->time_label)) return $row->time_label;
  $d = $row->due_at ?: $row->start_at;
  return $d ? date_i18n('H:i', strtotime($d)) : '';
}
function ca_guess_progress($row){
  if (isset($row->progress) && $row->progress !== '') return (int)$row->progress;
  $st = isset($row->status) ? (string)$row->status : '';
  if ($st === 'done') return 100;
  if ($st === 'in_progress') return 50;
  return 0;
}
function ca_name_of_user($uid){
  static $cache = [];
  $uid = (int)$uid;
  if (!$uid) return '';
  if (isset($cache[$uid])) return $cache[$uid];
  $u = get_user_by('id', $uid);
  $cache[$uid] = $u ? ($u->display_name ?: $u->user_login) : '';
  return $cache[$uid];
}
$status_map = [
  'todo'         => __('Cần làm','company-attendance'),
  'in_progress'  => __('Đang làm','company-attendance'),
  'done'         => __('Hoàn thành','company-attendance'),
  'on_hold'      => __('Tạm dừng','company-attendance'),
  'canceled'     => __('Hủy','company-attendance'),
  'recurring'    => __('Thường xuyên','company-attendance'),
];

?>
<div class="ca-card">
  <h2><?php printf(esc_html__('Lịch công việc (%s)', 'company-attendance'), esc_html(date_i18n('m/Y', $first_ts))); ?></h2>

  <p>
    <a class="button" href="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'calendar','y'=>date('Y',$prev_ts),'m'=>date('n',$prev_ts)], admin_url('admin.php'))); ?>">« <?php _e('Tháng trước','company-attendance');?></a>
    <a class="button" href="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'calendar','y'=>date('Y'),'m'=>date('n')], admin_url('admin.php'))); ?>"><?php _e('Tháng này','company-attendance');?></a>
    <a class="button" href="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'calendar','y'=>date('Y',$next_ts),'m'=>date('n',$next_ts)], admin_url('admin.php'))); ?>"><?php _e('Tháng sau','company-attendance');?> »</a>
  </p>

  <div class="ca-legend">
    <span><i class="dot todo"></i><?php _e('Cần làm','company-attendance');?></span>
    <span><i class="dot inprog"></i><?php _e('Đang làm','company-attendance');?></span>
    <span><i class="dot hold"></i><?php _e('Tạm dừng','company-attendance');?></span>
    <span><i class="dot done"></i><?php _e('Hoàn thành','company-attendance');?></span>
    <span><i class="dot cancel"></i><?php _e('Hủy','company-attendance');?></span>
    <span><i class="dot recurring"></i><?php _e('Thường xuyên','company-attendance');?></span>
  </div>

  <div class="ca-cal">
    <?php
      // Header thứ
      $w_names = [__('CN','company-attendance'), __('T2','company-attendance'), __('T3','company-attendance'),
                  __('T4','company-attendance'), __('T5','company-attendance'), __('T6','company-attendance'),
                  __('T7','company-attendance')];
      foreach ($w_names as $n) echo '<div class="head">'.esc_html($n).'</div>';

      // Ô trống trước ngày 1
      for ($i=0; $i<$weekday_0; $i++) echo '<div class="cell muted"></div>';

      // Các ngày trong tháng
      for ($d=1; $d<=$days; $d++) {
        $cell_ts  = strtotime(sprintf('%04d-%02d-%02d 00:00:00', $y, $m, $d));
        $cell_ymd = date('Y-m-d', $cell_ts);
        $is_today = ((int)date('Ymd', $cell_ts) === $todayYmd);
        $is_weekend = in_array((int)date('w', $cell_ts), [0,6], true);

        $cls = 'cell';
        if ($is_today)   $cls .= ' is-today';
        if ($is_weekend) $cls .= ' is-weekend';

        $items = isset($by_day[$cell_ymd]) ? $by_day[$cell_ymd] : [];
        $count = is_array($items) ? count($items) : 0;

        echo '<div class="'.esc_attr($cls).'">';
          echo '<div class="cell-header"><span class="day">'.esc_html($d).'</span><span class="count">'.esc_html($count).'</span></div>';
          echo '<div class="tasks">';

          foreach ((array)$items as $row) {
            $isGhost = !empty($row->is_ghost);
            $overdue = (!$isGhost && !empty($row->due_at) && $row->status !== 'done' && (strtotime($row->due_at) < current_time('timestamp')));

            $classes = ['task-pill'];
            $classes[] = $isGhost ? 'status-recurring' : 'status-'.sanitize_html_class((string)$row->status);
            if ($overdue) $classes[] = 'overdue';

            $prio = isset($row->priority) ? strtolower((string)$row->priority) : 'normal';
            if ($prio === 'high')   $classes[] = 'priority-high';
            if ($prio === 'urgent') $classes[] = 'priority-urgent';

            $time_txt = ca_cal_time_label_row($row);
            $title    = (string)($row->title ?? '');
            $href     = $isGhost ? '#' : add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>(int)$row->id], admin_url('admin.php'));

            // ===== Tooltip: Người nhận, Bắt đầu, Hạn, Tiến độ =====
            // Người nhận:
            if ($isGhost) {
              $ids = array_filter(array_map('intval', explode(',', (string)($row->assignees ?? ''))));
              $names = $ids ? array_map('ca_name_of_user', $ids) : [];
            } else {
              $names = $assignees_map[(int)$row->id] ?? [];
            }
            $names_txt  = $names ? implode(', ', array_map('wp_kses_post', $names)) : '—';

            // Thời gian + tiến độ
            $start_txt  = !empty($row->start_at) ? date_i18n('d/m/Y H:i', strtotime($row->start_at)) : '—';
            $due_txt    = !empty($row->due_at)   ? date_i18n('d/m/Y H:i', strtotime($row->due_at))   : '—';
            $progress   = ca_guess_progress($row);
            $progress_t = $progress.'%';
            $status_t   = $status_map[$row->status] ?? (string)$row->status;

            // Nội dung tooltip (HTML)
            $tip_html  = '<div class="tt-title">'.esc_html($title).($isGhost?' <em>(TX)</em>':'').'</div>';
            $tip_html .= '<div class="tt-line"><strong>'.esc_html__('Người thực hiện:','company-attendance').'</strong> '.esc_html($names_txt).'</div>';
            $tip_html .= '<div class="tt-line"><strong>'.esc_html__('Bắt đầu:','company-attendance').'</strong> '.esc_html($start_txt).'</div>';
            $tip_html .= '<div class="tt-line"><strong>'.esc_html__('Hạn:','company-attendance').'</strong> '.esc_html($due_txt).'</div>';
            $tip_html .= '<div class="tt-line"><strong>'.esc_html__('Tiến độ:','company-attendance').'</strong> '.esc_html($progress_t).'</div>';
            $tip_html .= '<div class="tt-line"><strong>'.esc_html__('Trạng thái:','company-attendance').'</strong> '.esc_html($status_t).'</div>';

            $classes[] = 'has-tip';

            echo '<a class="'.esc_attr(implode(' ', $classes)).'" href="'.esc_url($href).'"'
               . ($isGhost ? ' onclick="return false"' : '')
               . ' data-ca-tip="'.esc_attr($tip_html).'"'
               . ' title="'.esc_attr($title).'">';

              if ($time_txt) echo '<span class="time">'.esc_html($time_txt).'</span>';
              echo '<span class="title">'.esc_html($title).'</span>';
              if ($isGhost) echo '<em class="badge-tx">TX</em>';

            echo '</a>';
          }

          echo '</div>'; // .tasks
        echo '</div>'; // .cell
      }

      // Ô trống cuối
      $filled = $weekday_0 + $days;
      $tail   = (7 - ($filled % 7)) % 7;
      for ($i=0; $i<$tail; $i++) echo '<div class="cell muted"></div>';
    ?>
  </div>
</div>
