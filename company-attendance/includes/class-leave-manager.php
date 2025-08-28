<?php
class CA_Leave_Manager {
    public function __construct() {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_post_ca_save_leave',   [$this, 'handle_save']);
        add_action('admin_post_ca_delete_leave', [$this, 'handle_delete']);
    }

public function menu() {
    // HUB "Xin nghỉ" hiển thị ở sidebar cho Admin
    add_submenu_page(
        'ca-attendance',
        __('Xin nghỉ','company-attendance'),
        __('Xin nghỉ','company-attendance'),
        'ca_manage_attendance',
        'ca-leave-hub',
        [$this, 'render_hub']
    );

    // ẨN khỏi sidebar: trang quản trị nghỉ/ phép chi tiết
    add_submenu_page(
        null,
        __('Nghỉ/Phép','company-attendance'),
        __('Nghỉ/Phép','company-attendance'),
        'ca_manage_attendance',
        'ca-leave',
        [$this, 'render'] // hàm render gốc hiện có (không đổi)
    );
}
    public function render() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        global $wpdb; $t = ca_tables();

        $now = current_time('timestamp');
        $m = isset($_GET['m']) ? max(1, min(12, intval($_GET['m']))) : intval(wp_date('n', $now));
        $y = isset($_GET['y']) ? max(1970, intval($_GET['y'])) : intval(wp_date('Y', $now));
        $user_filter = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));

        $users = get_users(['orderby'=>'display_name','fields'=>['ID','display_name']]);

        $sql = "
            SELECT lv.*, u.display_name
            FROM {$t['leave']} lv
            JOIN {$wpdb->users} u ON u.ID = lv.user_id
            WHERE lv.work_date BETWEEN %s AND %s
        ";
        $args = [$start, $end];
        if ($user_filter) { $sql .= " AND lv.user_id=%d "; $args[] = $user_filter; }
        $sql .= " ORDER BY lv.work_date DESC, u.display_name ASC";
        $rows = $wpdb->get_results($wpdb->prepare($sql, $args));

        include CA_PLUGIN_DIR.'templates/admin-leave.php';
    }

    public function handle_save() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_save_leave');
        global $wpdb; $t = ca_tables();

        $user_id  = intval($_POST['user_id'] ?? 0);
        $work_date= sanitize_text_field($_POST['work_date'] ?? '');
        $part     = in_array($_POST['part'] ?? 'full', ['morning','afternoon','full'], true) ? $_POST['part'] : 'full';
        $type     = in_array($_POST['type'] ?? 'annual', ['paid','annual','unpaid','compensatory'], true) ? $_POST['type'] : 'annual';
        $notes    = sanitize_text_field($_POST['notes'] ?? '');

        // Khóa tháng?
        $y = intval(substr($work_date,0,4)); $m = intval(substr($work_date,5,2));
        if (ca_is_month_locked($y,$m)) wp_die(__('Tháng này đã chốt, không thể thêm/sửa.', 'company-attendance'));

        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            $wpdb->update($t['leave'], [
                'user_id'=>$user_id,'work_date'=>$work_date,'part'=>$part,'type'=>$type,'notes'=>$notes
            ], ['id'=>$id], ['%d','%s','%s','%s','%s'], ['%d']);
        } else {
            $wpdb->insert($t['leave'], [
                'user_id'=>$user_id,'work_date'=>$work_date,'part'=>$part,'type'=>$type,'notes'=>$notes
            ], ['%d','%s','%s','%s','%s']);
        }

        CA_Attendance_Calculator::update_summary_for($user_id, $work_date);

        wp_safe_redirect(add_query_arg(['page'=>'ca-leave','saved'=>1], admin_url('admin.php'))); exit;
    }

    public function handle_delete() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_delete_leave');
        global $wpdb; $t = ca_tables();

        $id = intval($_POST['id'] ?? 0);
        $row = $wpdb->get_row($wpdb->prepare("SELECT user_id, work_date FROM {$t['leave']} WHERE id=%d", $id));
        if ($row) {
            $y = intval(substr($row->work_date,0,4)); $m = intval(substr($row->work_date,5,2));
            if (ca_is_month_locked($y,$m)) wp_die(__('Tháng này đã chốt, không thể xóa.', 'company-attendance'));

            $wpdb->delete($t['leave'], ['id'=>$id], ['%d']);
            CA_Attendance_Calculator::update_summary_for($row->user_id, $row->work_date);
        }
        wp_safe_redirect(add_query_arg(['page'=>'ca-leave','deleted'=>1], admin_url('admin.php'))); exit;
    }

 public function render_hub() {
    if (!current_user_can('ca_manage_attendance')) {
        wp_die(__('Bạn không có quyền.', 'company-attendance'));
    }

    echo '<div class="wrap">';
    echo '<h1>' . esc_html__('Xin nghỉ', 'company-attendance') . '</h1>';

    // Tabs điều hướng 2 trang ẨN
    echo '<h2 class="nav-tab-wrapper" style="margin-bottom:12px">';
    $tabs = [
        'ca-leave'           => __('Nghỉ/Phép','company-attendance'),
        'ca-leave-requests'  => __('Đơn nghỉ (duyệt)','company-attendance'),
    ];
    foreach ($tabs as $slug => $label) {
        $url = admin_url('admin.php?page='.$slug);
        echo '<a class="nav-tab" href="'.esc_url($url).'">'.esc_html($label).'</a>';
    }
    echo '</h2>';

    echo '<p>' . esc_html__('Chọn tab để quản lý dữ liệu nghỉ.', 'company-attendance') . '</p>';
    echo '</div>';
}
   
}
new CA_Leave_Manager();

