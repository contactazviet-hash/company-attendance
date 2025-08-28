<?php
if (!defined('ABSPATH')) exit;

class CA_Employee_Leave {
    public function __construct(){
        add_action('admin_menu', [$this,'menu']);
        add_action('admin_post_ca_emp_leave_submit', [$this,'handle_submit']);
    }

    public function menu(){
        // Giữ submenu này cho nhân sự (back-compat), nhưng trung tâm chính dùng ca-leave-center
        add_submenu_page(
            'ca-attendance',
            __('Xin nghỉ (Nhân sự)','company-attendance'),
            __('Xin nghỉ','company-attendance'),
            'ca_attend',
            'ca-my-leave',
            [$this,'render']
        );
    }

    public function render(){
        if (!current_user_can('ca_attend')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        $user_id = get_current_user_id();
        global $wpdb;
        $req_table = $wpdb->prefix.'attendance_leave_request';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$req_table} WHERE user_id=%d ORDER BY created_at DESC LIMIT 30", $user_id
        ));
        $ca_embed = false;
        include CA_PLUGIN_DIR.'templates/employee-leave.php';
    }

    public function handle_submit(){
        if (!current_user_can('ca_attend')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_emp_leave');

        $user_id  = get_current_user_id();
        $work_date= sanitize_text_field($_POST['work_date'] ?? '');
        $part     = in_array($_POST['part'] ?? 'full', ['morning','afternoon','full'], true) ? $_POST['part'] : 'full';
        $type     = in_array($_POST['type'] ?? 'annual', ['annual','paid','unpaid','compensatory'], true) ? $_POST['type'] : 'annual';
        $reason   = sanitize_text_field($_POST['reason'] ?? '');

        $y = intval(substr($work_date,0,4)); $m = intval(substr($work_date,5,2));
        if (function_exists('ca_is_month_locked') && ca_is_month_locked($y,$m)) {
            wp_die(__('Kỳ công đã chốt, không thể xin nghỉ.', 'company-attendance'));
        }

        $units = function_exists('ca_leave_units') ? ca_leave_units($part) : ($part==='full'?1.0:0.5);
        if ($type === 'annual' && function_exists('ca_can_consume_annual')
            && !ca_can_consume_annual($user_id, $y, $units)) {
            wp_safe_redirect(add_query_arg(['page'=>'ca-leave-center','tab'=>'create','err'=>'not_enough_quota'], admin_url('admin.php'))); exit;
        }

        global $wpdb; $req_table = $wpdb->prefix.'attendance_leave_request';
        $wpdb->insert($req_table, [
            'user_id'=>$user_id,'work_date'=>$work_date,'part'=>$part,
            'type'=>$type,'reason'=>$reason,'status'=>'pending','created_at'=>current_time('mysql')
        ], ['%d','%s','%s','%s','%s','%s','%s']);

        // Thông báo admin đơn giản (tùy chọn)
        $admin_email = get_option('admin_email');
        if ($admin_email) {
            @wp_mail($admin_email, '[Attendance] Có đơn xin nghỉ mới',
                sprintf("User #%d xin nghỉ %s %s vào %s. Lý do: %s",
                    $user_id, $type, $part, $work_date, $reason
                ));
        }

        // Quay về Trung tâm xin nghỉ, tab Tạo đơn
        wp_safe_redirect(add_query_arg(['page'=>'ca-leave-center','tab'=>'create','sent'=>1], admin_url('admin.php'))); exit;
    }
}
new CA_Employee_Leave();
