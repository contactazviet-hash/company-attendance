<?php
if (!defined('ABSPATH')) exit;
$nonce = wp_create_nonce('ca_task_nonce');

// Chỉ hiển thị công việc của tôi (created_by = tôi hoặc tôi là assignee)
$status   = isset($_GET['st']) ? sanitize_key($_GET['st']) : 'all';
$paged    = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;

$args = ['status'=>$status, 'only_my'=>1, 'paged'=>$paged];
$data = CA_Tasks::fetch_tasks($args);
?>
<style>
.ca-badge{display:inline-block;padding:2px 6px;border-radius:8px;font-size:11px;line-height:1.4;margin-left:6px}
.ca-badge--overdue{background:#dc3232;color:#fff}
</style>

<div class="ca-card">
  <h2><?php _e('Tạo đề xuất công việc', 'company-attendance'); ?></h2>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:grid;grid-template-columns:repeat(2,1fr);gap:12px;">
    <?php wp_nonce_field('ca_task_nonce'); ?>
    <input type="hidden" name="action" value="ca_task_save"/>
    <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'my'], admin_url('admin.php'))); ?>"/>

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
    <div style="grid-column:1/-1"><button class="button button-primary">Gửi đề xuất</button></div>
  </form>
</div>

<div class="ca-card">
  <h2><?php _e('Công việc của tôi', 'company-attendance'); ?></h2>
  <form method="get" style="margin-bottom:8px">
    <input type="hidden" name="page" value="ca-tasks"/>
    <input type="hidden" name="view" value="my"/>
    <label><?php _e('Trạng thái'); ?>
      <select name="st">
        <?php
          $st_opts = ['all'=>'Tất cả','pending_approval'=>'Chờ duyệt','todo'=>'Cần làm','in_progress'=>'Đang làm','done'=>'Hoàn thành','on_hold'=>'Tạm dừng','canceled'=>'Hủy'];
          foreach ($st_opts as $k=>$lbl) echo '<option value="'.esc_attr($k).'" '.selected($status,$k,false).'>'.esc_html($lbl).'</option>';
        ?>
      </select>
    </label>
    <button class="button"><?php _e('Lọc'); ?></button>
  </form>

  <table class="widefat striped">
    <thead><tr>
      <th>#</th><th>Tiêu đề</th><th>Ưu tiên</th><th>Trạng thái</th><th>Bắt đầu</th><th>Hạn</th><th>Hành động</th>
    </tr></thead>
    <tbody>
    <?php if (empty($data['items'])): ?>
      <tr><td colspan="7">Chưa có công việc.</td></tr>
    <?php else: foreach ($data['items'] as $it): ?>
      <tr>
        <td><?php echo (int)$it->id; ?></td>
        <td>
  <a href="<?php echo esc_url( add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>(int)$it->id], admin_url('admin.php')) ); ?>">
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
        <td>
          <?php if ($it->status === 'todo' || $it->status === 'on_hold'): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
              <?php wp_nonce_field('ca_task_nonce'); ?>
              <input type="hidden" name="action" value="ca_task_status"/>
              <input type="hidden" name="task_id" value="<?php echo (int)$it->id; ?>"/>
              <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'my'], admin_url('admin.php'))); ?>"/>
              <button class="button button-primary" name="new_status" value="in_progress">Nhận việc</button>
            </form>
          <?php endif; ?>
          <?php if ($it->status === 'in_progress'): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
              <?php wp_nonce_field('ca_task_nonce'); ?>
              <input type="hidden" name="action" value="ca_task_status"/>
              <input type="hidden" name="task_id" value="<?php echo (int)$it->id; ?>"/>
              <input type="hidden" name="_redirect" value="<?php echo esc_url(add_query_arg(['page'=>'ca-tasks','view'=>'my'], admin_url('admin.php'))); ?>"/>
              <button class="button" name="new_status" value="done">Hoàn thành</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <?php
    $total_pages = max(1, ceil($data['total'] / $data['per_page']));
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
