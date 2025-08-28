<?php
if (!defined('ABSPATH')) exit;

class CA_Leave_Requests {
    public function __construct(){
        add_action('admin_menu', [$this,'menu']);
        add_action('admin_post_ca_approve_leave', [$this,'approve']);
        add_action('admin_post_ca_reject_leave',  [$this,'reject']);
    }

    public function menu(){
        // Trang ẩn: vẫn giữ để back-compat, nhưng UI chính đi qua ca-leave-center
        add_submenu_page(
            null,
            __('Đơn nghỉ (duyệt)','company-attendance'),
            __('Đơn nghỉ (duyệt)','company-attendance'),
            'ca_manage_attendance',
            'ca-leave-requests',
            [$this, 'render']
        );
    }

    public function render(){
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        global $wpdb;
        $table = $wpdb->prefix.'attendance_leave_request';

        $status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : 'pending';
        if (!in_array($status, ['pending','approved','rejected','cancelled'], true)) $status = 'pending';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT r.*, u.display_name FROM {$table} r
             JOIN {$wpdb->users} u ON u.ID = r.user_id
             WHERE r.status=%s ORDER BY r.created_at DESC",
            $status
        ));
        $ca_embed = false;
        include CA_PLUGIN_DIR.'templates/admin-leave-requests.php';
    }

    public function approve(){
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_decide_leave');

        global $wpdb; $t = ca_tables();
        $req_table = $wpdb->prefix.'attendance_leave_request';

        $id = intval($_POST['id'] ?? 0);
        $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$req_table} WHERE id=%d", $id));
        if (!$r || $r->status !== 'pending') wp_die(__('Đơn không hợp lệ.', 'company-attendance'));

        $y = intval(substr($r->work_date,0,4)); $m = intval(substr($r->work_date,5,2));
        if (function_exists('ca_is_month_locked') && ca_is_month_locked($y,$m)) {
            wp_die(__('Kỳ công đã chốt, không thể duyệt.', 'company-attendance'));
        }

        $units = function_exists('ca_leave_units') ? ca_leave_units($r->part) : ($r->part==='full'?1.0:0.5);

        if ($r->type === 'annual' && function_exists('ca_can_consume_annual')
            && !ca_can_consume_annual($r->user_id, $y, $units)) {
            wp_safe_redirect(add_query_arg(['page'=>'ca-leave-center','tab'=>'approve','err'=>'quota'], admin_url('admin.php'))); exit;
        }

        // Ghi vào bảng nghỉ chính nếu chưa có
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$t['leave']} WHERE user_id=%d AND work_date=%s AND part=%s LIMIT 1",
            $r->user_id, $r->work_date, $r->part
        ));
        if (!$exists) {
            $wpdb->insert($t['leave'], [
                'user_id'=>$r->user_id,'work_date'=>$r->work_date,'part'=>$r->part,
                'type'=>$r->type,'notes'=>$r->reason
            ], ['%d','%s','%s','%s','%s']);
        }

        if ($r->type === 'annual' && function_exists('ca_consume_annual')) {
            ca_consume_annual($r->user_id, $y, $units);
        }

        if (class_exists('CA_Attendance_Calculator')) {
            CA_Attendance_Calculator::update_summary_for($r->user_id, $r->work_date);
        }

        $wpdb->update($req_table, [
            'status'=>'approved','approver_id'=>get_current_user_id(),'decided_at'=>current_time('mysql')
        ], ['id'=>$id], ['%s','%d','%s'], ['%d']);

        $user = get_userdata($r->user_id);
        if ($user && $user->user_email) {
            @wp_mail($user->user_email, '[Attendance] Đơn xin nghỉ đã được duyệt',
                sprintf("Đơn nghỉ %s (%s) ngày %s của bạn đã được chấp nhận.", $r->type, $r->part, $r->work_date));
        }

        wp_safe_redirect(add_query_arg(['page'=>'ca-leave-center','tab'=>'approve','ok'=>'1'], admin_url('admin.php'))); exit;
    }

    public function reject(){
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_decide_leave');

        global $wpdb;
        $req_table = $wpdb->prefix.'attendance_leave_request';
        $id = intval($_POST['id'] ?? 0);

        $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$req_table} WHERE id=%d", $id));
        if (!$r || $r->status !== 'pending') wp_die(__('Đơn không hợp lệ.', 'company-attendance'));

        $wpdb->update($req_table, [
            'status'=>'rejected','approver_id'=>get_current_user_id(),'decided_at'=>current_time('mysql')
        ], ['id'=>$id], ['%s','%d','%s'], ['%d']);

        $user = get_userdata($r->user_id);
        if ($user && $user->user_email) {
            @wp_mail($user->user_email, '[Attendance] Đơn xin nghỉ bị từ chối',
                sprintf("Đơn nghỉ %s (%s) ngày %s của bạn đã bị từ chối.", $r->type, $r->part, $r->work_date));
        }

        wp_safe_redirect(add_query_arg(['page'=>'ca-leave-center','tab'=>'approve','rej'=>'1'], admin_url('admin.php'))); exit;
    }
}
new CA_Leave_Requests();
