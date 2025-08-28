<?php
if (!defined('ABSPATH')) exit;

$can_manage  = class_exists('CA_Tasks') && is_callable(['CA_Tasks','can_manage']) ? CA_Tasks::can_manage() : current_user_can('manage_options');
$can_approve = class_exists('CA_Tasks') && is_callable(['CA_Tasks','can_approve']) ? CA_Tasks::can_approve() : current_user_can('manage_options');
$is_admin    = current_user_can('administrator');
$nonce       = wp_create_nonce('ca_task_nonce');

// Filters
$status   = isset($_GET['st']) ? sanitize_key($_GET['st']) : 'all';
$assignee = isset($_GET['as']) ? absint($_GET['as']) : 0;
$from     = isset($_GET['from']) ? sanitize_text_field($_GET['from']) : '';
$to       = isset($_GET['to']) ? sanitize_text_field($_GET['to']) : '';
$paged    = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;

$args  = ['status'=>$status, 'assignee'=>$assignee, 'from'=>$from, 'to'=>$to, 'paged'=>$paged];
$data  = is_callable(['CA_Tasks','fetch_tasks']) ? CA_Tasks::fetch_tasks($args) : ['items'=>[], 'total'=>0, 'paged'=>1, 'per_page'=>20];
$users = is_callable(['CA_Tasks','get_users_for_assign']) ? CA_Tasks::get_users_for_assign() : get_users(['fields'=>['ID','display_name']]);
?>
<style>
.ca-badge{display:inline-block;padding:2px 6px;border-radius:8px;font-size:11px;line-height:1.4;margin-left:6px}
.ca-badge--overdue{background:#dc3232;color:#fff}
.ca-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px;margin:16px 0}
</style>

<div class="ca-card">
  <h2><?php _e('Bộ lọc', 'company-attendance'); ?></h2>
  <form method="get" style="display:grid;grid-template-columns:repeat(6,1fr);gap:8px;align-items:end">
    <input type="hidden" name="page" value="ca-tasks"/>
    <input type="hidden" name="view" value="list"/>
    <label><?php _e('Trạng thái'); ?><br/>
      <select name="st">
        <?php
          $st_opts = ['all'=>'Tất cả','pending_approval'=>'Chờ duyệt','todo'=>'Cần làm','in_progress'=>'Đang làm','done'=>'Hoàn thành','on_hold'=>'Tạm dừng','canceled'=>'Hủy'];
          foreach ($st_opts as $k=>$lbl) echo '<option value="'.esc_attr($k).'" '.selected($status,$k,false).'>'.esc_html($lbl).'</option>';
        ?>
      </select>
    </label>
    <label><?php _e('Người nhận'); ?><br/>
      <select name="as">
        <option value="0">-- Tất cả --</option>
        <?php foreach ($users as $u) echo '<option value="'.esc_attr($u->ID).'" '.selected($assignee,$u->ID,false).'>'.esc_html($u->display_name).' (#'.$u->ID.')</option>'; ?>
      </select>
    </label>
    <label><?php _e('Từ ngày'); ?><br/><input type="date" name="from" value="<?php echo esc_attr($from); ?>"/></label>
    <label><?php _e('Đến ngày'); ?><br/><input type="date" name="to" value="<?php echo esc_attr($to); ?>"/></label>
    <div><button class="button"><?php _e('Lọc'); ?></button></div>
    <div><a class="button" href="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'list'], admin_url('admin.php'))); ?>"><?php _e('Xóa lọc'); ?></a></div>
  </form>
</div>

<?php if ($can_manage): ?>
<div class="ca-card">
  <h2><?php _e('Tạo công việc', 'company-attendance'); ?></h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:grid;grid-template-columns:repeat(2,1fr);gap:12px;">
    <?php wp_nonce_field('ca_task_nonce'); ?>
    <input type="hidden" name="action" value="ca_task_save"/>
    <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'list'], admin_url('admin.php'))); ?>"/>

    <label>Tiêu đề<br/><input type="text" name="title" required/></label>
    <label>Độ ưu tiên<br/>
      <select name="priority">
        <option value="normal">Bình thường</option>
        <option value="high">Cao</option>
        <option value="urgent">Khẩn</option>
        <option value="low">Thấp</option>
      </select>
    </label>
    <label>Bắt đầu<br/><input type="datetime-local" name="start_at"/></label>
    <label>Hạn hoàn thành<br/><input type="datetime-local" name="due_at"/></label>
    <label style="grid-column:1/-1">Mô tả<br/><textarea name="content" rows="4" style="width:100%"></textarea></label>
    <label style="grid-column:1/-1">Giao cho<br/>
      <select name="assignees[]" multiple size="5" style="width:100%">
        <?php foreach ($users as $u) echo '<option value="'.esc_attr($u->ID).'">'.esc_html($u->display_name).' (#'.$u->ID.')</option>'; ?>
      </select>
    </label>
    <div style="grid-column:1/-1"><button class="button button-primary">Tạo công việc</button></div>
  </form>
</div>
<?php endif; ?>

<div class="ca-card">
  <h2><?php _e('Danh sách công việc', 'company-attendance'); ?></h2>
  <table class="widefat striped">
    <thead>
      <tr>
        <th>#</th><th>Tiêu đề</th><th>Ưu tiên</th><th>Trạng thái</th><th>Bắt đầu</th><th>Hạn</th><th>Người nhận</th><th>Hành động</th><th style="width:140px">Quản trị</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($data['items'])): ?>
        <tr><td colspan="9">Chưa có công việc.</td></tr>
      <?php else: foreach ($data['items'] as $it): ?>
        <?php $tid = isset($it->id) ? (int)$it->id : (isset($it->task_id) ? (int)$it->task_id : 0); ?>
        <tr>
          <td><?php echo $tid; ?></td>
          <td>
            <a href="<?php echo esc_url( add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$tid], admin_url('admin.php')) ); ?>">
              <?php echo esc_html($it->title); ?>
            </a>
          </td>
          <td><?php echo esc_html(ucfirst($it->priority)); ?></td>
          <td>
            <?php
              $is_overdue = !empty($it->due_at) && $it->status !== 'done' && (strtotime($it->due_at) < current_time('timestamp'));
              echo esc_html($it->status);
              if ($is_overdue) echo ' <span class="ca-badge ca-badge--overdue">Quá hạn</span>';
            ?>
          </td>
          <td><?php echo esc_html($it->start_at); ?></td>
          <td><?php echo esc_html($it->due_at); ?></td>
          <td><?php echo esc_html($it->assignees ?? ''); ?></td>
          <td>
            <?php if ($can_approve && $it->status === 'pending_approval'): ?>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                <?php wp_nonce_field('ca_task_nonce'); ?>
                <input type="hidden" name="action" value="ca_task_status"/>
                <input type="hidden" name="task_id" value="<?php echo $tid; ?>"/>
                <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'list'], admin_url('admin.php'))); ?>"/>
                <button class="button" name="new_status" value="approve">Duyệt</button>
                <button class="button link-delete" name="new_status" value="reject">Từ chối</button>
              </form>
            <?php endif; ?>
            <?php if ($can_manage && $it->status !== 'pending_approval'): ?>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                <?php wp_nonce_field('ca_task_nonce'); ?>
                <input type="hidden" name="action" value="ca_task_status"/>
                <input type="hidden" name="task_id" value="<?php echo $tid; ?>"/>
                <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'list'], admin_url('admin.php'))); ?>"/>
                <select name="new_status">
                  <?php foreach (['todo'=>'Cần làm','in_progress'=>'Đang làm','done'=>'Hoàn thành','on_hold'=>'Tạm dừng','canceled'=>'Hủy'] as $k=>$lbl) echo '<option value="'.esc_attr($k).'" '.selected($it->status,$k,false).'>'.esc_html($lbl).'</option>'; ?>
                </select>
                <button class="button">Cập nhật</button>
              </form>
            <?php endif; ?>
          </td>
          <td>
            <a class="button" href="<?php echo esc_url( add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$tid], admin_url('admin.php')) ); ?>">Sửa</a>
            <?php if ($is_admin): ?>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline" onsubmit="return confirm('Xóa công việc này?');">
                <?php wp_nonce_field('ca_task_delete_'.$tid); ?>
                <input type="hidden" name="action" value="ca_task_delete">
                <input type="hidden" name="task_id" value="<?php echo $tid; ?>">
                <button class="button button-link-delete">Xóa</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
  <?php
    $total_pages = max(1, ceil(($data['total'] ?: 0) / ($data['per_page'] ?: 20)));
    if ($total_pages > 1) {
      echo '<div style="margin-top:10px">';
      for ($i=1; $i<=$total_pages; $i++) {
        $url = add_query_arg(array_merge($_GET, ['paged'=>$i]));
        $cls = $i==$data['paged'] ? 'button button-primary' : 'button';
        echo '<a class="'.$cls.'" href="'.esc_url($url).'">'.$i.'</a> ';
      }
      echo '</div>';
    }
  ?>
</div>
