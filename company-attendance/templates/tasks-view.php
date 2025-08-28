<?php
if (!defined('ABSPATH')) exit;

$task_id = isset($_GET['id']) ? absint($_GET['id']) : (isset($_GET['task_id']) ? absint($_GET['task_id']) : 0);
if (!$task_id) { echo '<div class="ca-card"><p>Thiếu ID công việc.</p></div>'; return; }
if (!class_exists('CA_Tasks')) { echo '<div class="ca-card"><p>Module Công việc (CA_Tasks) chưa nạp.</p></div>'; return; }

global $wpdb;
$tasks = new CA_Tasks();

// Data
$task         = $tasks->get_task($task_id);
if (!$task) { echo '<div class="ca-card"><p>Không tìm thấy công việc.</p></div>'; return; }
$assignee_ids = $tasks->get_assignees((int)$task->id);
$checklists   = $tasks->get_task_checklists((int)$task->id);
$comments     = $tasks->get_comments((int)$task->id);

$can_manage   = CA_Tasks::can_manage();
$can_approve  = CA_Tasks::can_approve();
$users        = CA_Tasks::get_users_for_assign();

$current      = get_current_user_id();
$is_creator   = ((int)$task->created_by === $current);
$is_assignee  = in_array($current, array_map('intval', $assignee_ids), true);
$is_overdue   = !empty($task->due_at) && $task->status !== 'done' && (strtotime($task->due_at) < current_time('timestamp'));

// Tính tiến độ
$done = 0; $total = count($checklists);
foreach ($checklists as $ck) if (!empty($ck->is_done)) $done++;
$progress_pct = $total ? round($done / $total * 100) : 0;
$allow_done   = ($total === 0) || ($done === $total);

// Tên người nhận nếu object chưa có
if (empty($task->assignees)) {
  $names = [];
  foreach ($assignee_ids as $aid) { $u = get_user_by('id', (int)$aid); if ($u) $names[] = $u->display_name.' (#'.$u->ID.')'; }
  $task->assignees = implode(', ', $names);
}
?>
<style>
.ca-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px;margin:16px 0}
.ca-badge{display:inline-block;padding:2px 6px;border-radius:8px;font-size:11px;line-height:1.4;margin-left:6px}
.ca-badge--overdue{background:#dc3232;color:#fff}
.ca-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
@media (max-width: 1024px){ .ca-grid-2{grid-template-columns:1fr} }
</style>

<div class="ca-card">
  <h2><?php echo esc_html($task->title); ?></h2>
  <p>
    <strong>Trạng thái:</strong> <?php echo esc_html($task->status); ?>
    <?php if ($is_overdue) echo ' <span class="ca-badge ca-badge--overdue">Quá hạn</span>'; ?>
    &nbsp;&nbsp; <strong>Ưu tiên:</strong> <?php echo esc_html($task->priority); ?>
    &nbsp;&nbsp; <strong>Người tạo:</strong> <?php $u=get_user_by('id', $task->created_by); echo $u? esc_html($u->display_name) : ('#'.$task->created_by); ?>
    &nbsp;&nbsp; <strong>Giao cho:</strong> <?php echo esc_html($task->assignees ?? ''); ?>
    <?php if ($total): ?>
      &nbsp;&nbsp; <strong>Tiến độ:</strong> <?php echo esc_html("{$done}/{$total} ({$progress_pct}%)"); ?>
    <?php endif; ?>
  </p>
  <p>
    <strong>Bắt đầu:</strong> <?php echo esc_html($task->start_at ?: '—'); ?>
    &nbsp;&nbsp; <strong>Thực tế bắt đầu:</strong> <?php echo esc_html($task->actual_start_at ?: '—'); ?>
    &nbsp;&nbsp; <strong>Hạn:</strong> <?php echo esc_html($task->due_at ?: '—'); ?>
    &nbsp;&nbsp; <strong>Kết thúc:</strong> <?php echo esc_html($task->end_at ?: '—'); ?>
  </p>

  <div>
    <?php if ($task->status === 'pending_approval' && $can_approve): ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
        <?php wp_nonce_field('ca_task_nonce'); ?>
        <input type="hidden" name="action" value="ca_task_status"/>
        <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
        <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>
        <button class="button button-primary" name="new_status" value="approve">Duyệt</button>
        <button class="button" name="new_status" value="reject">Từ chối</button>
      </form>
    <?php endif; ?>

    <?php if ($task->status !== 'pending_approval' && ($is_assignee || $is_creator || $can_manage)): ?>
      <?php if (in_array($task->status, ['todo','on_hold'], true)): ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
          <?php wp_nonce_field('ca_task_nonce'); ?>
          <input type="hidden" name="action" value="ca_task_status"/>
          <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
          <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>
          <button class="button button-primary" name="new_status" value="in_progress">Nhận việc</button>
        </form>
      <?php endif; ?>

      <?php if ($task->status === 'in_progress' && $allow_done): ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
          <?php wp_nonce_field('ca_task_nonce'); ?>
          <input type="hidden" name="action" value="ca_task_status"/>
          <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
          <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>
          <button class="button" name="new_status" value="done">Hoàn thành</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<div class="ca-grid-2">
  <div class="ca-card">
    <h2>Chỉnh sửa</h2>
    <?php if ($can_manage || ($is_creator && $task->status==='pending_approval')): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:grid;grid-template-columns:repeat(2,1fr);gap:12px;">
      <?php wp_nonce_field('ca_task_nonce'); ?>
      <input type="hidden" name="action" value="ca_task_save"/>
      <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
      <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>

      <label>Tiêu đề<br/><input type="text" name="title" value="<?php echo esc_attr($task->title); ?>" required/></label>
      <label>Độ ưu tiên<br/>
        <select name="priority">
          <?php foreach (['low'=>'Thấp','normal'=>'Bình thường','high'=>'Cao','urgent'=>'Khẩn'] as $k=>$lbl): ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($task->priority,$k); ?>><?php echo esc_html($lbl); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Bắt đầu<br/><input type="datetime-local" name="start_at" value="<?php echo $task->start_at ? esc_attr(date('Y-m-d\TH:i', strtotime($task->start_at))) : ''; ?>"/></label>
      <label>Hạn hoàn thành<br/><input type="datetime-local" name="due_at" value="<?php echo $task->due_at ? esc_attr(date('Y-m-d\TH:i', strtotime($task->due_at))) : ''; ?>"/></label>
      <label style="grid-column:1/-1">Mô tả<br/><textarea name="content" rows="5" style="width:100%"><?php echo esc_textarea($task->content); ?></textarea></label>

      <?php if ($can_manage): ?>
      <label style="grid-column:1/-1">Giao cho<br/>
        <select name="assignees[]" multiple size="5" style="width:100%">
          <?php foreach ($users as $u): ?>
            <option value="<?php echo (int)$u->ID; ?>" <?php echo in_array((int)$u->ID, array_map('intval',$assignee_ids), true) ? 'selected' : ''; ?>>
              <?php echo esc_html($u->display_name).' (#'.$u->ID.')'; ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>

      <div style="grid-column:1/-1"><button class="button button-primary">Lưu</button></div>
    </form>
    <?php else: ?>
      <p><em>Bạn không có quyền chỉnh sửa mục này.</em></p>
    <?php endif; ?>
  </div>

  <div class="ca-card">
    <h2>Checklist</h2>
    <?php if (!empty($checklists)): ?>
      <ul>
        <?php foreach ($checklists as $ck): ?>
          <li>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
              <?php wp_nonce_field('ca_task_nonce'); ?>
              <input type="hidden" name="action" value="ca_task_check_toggle"/>
              <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
              <input type="hidden" name="item_id" value="<?php echo (int)$ck->id; ?>"/>
              <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>
              <button class="button" style="min-width:80px"><?php echo !empty($ck->is_done) ? 'Bỏ dấu' : 'Hoàn tất'; ?></button>
            </form>
            <?php echo !empty($ck->is_done) ? '<del>'.esc_html($ck->label).'</del>' : esc_html($ck->label); ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;margin-left:8px">
              <?php wp_nonce_field('ca_task_nonce'); ?>
              <input type="hidden" name="action" value="ca_task_check_move"/>
              <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
              <input type="hidden" name="item_id" value="<?php echo (int)$ck->id; ?>"/>
              <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>
              <button class="button" name="dir" value="up">▲</button>
              <button class="button" name="dir" value="down">▼</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p>Chưa có checklist.</p>
    <?php endif; ?>

    <?php if ($can_manage || $is_assignee || $is_creator): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:10px">
      <?php wp_nonce_field('ca_task_nonce'); ?>
      <input type="hidden" name="action" value="ca_task_check_add"/>
      <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
      <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>
      <input type="text" name="label" placeholder="Thêm mục checklist..." style="width:70%" required/>
      <button class="button">Thêm</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<div class="ca-card">
  <h2>Bình luận</h2>
  <?php if (!empty($comments)): ?>
    <ul>
      <?php foreach ($comments as $c): ?>
        <li><strong><?php echo esc_html($c->display_name ?? $c->user_name ?? ''); ?>:</strong>
            <?php echo wp_kses_post($c->content); ?>
            <em style="opacity:.7"> (<?php echo esc_html($c->created_at ?? ''); ?>)</em></li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?><p>Chưa có bình luận.</p><?php endif; ?>

  <?php if ($can_manage || $is_assignee || $is_creator): ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('ca_task_nonce'); ?>
    <input type="hidden" name="action" value="ca_task_comment"/>
    <input type="hidden" name="task_id" value="<?php echo (int)$task->id; ?>"/>
    <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); ?>"/>
    <p><textarea name="comment" rows="3" style="width:100%" placeholder="Nhập bình luận..."></textarea></p>
    <p><button class="button button-primary">Gửi bình luận</button></p>
  </form>
  <?php else: ?><p><em>Bạn không có quyền bình luận.</em></p><?php endif; ?>
</div>
