<?php
/**
 * Plugin Name: Company Attendance
 * Description: Chấm công theo ca (sáng/chiều) trong wp-admin, tự động tính công & lương; xin/duyệt nghỉ phép; phụ cấp theo danh mục.
 * Version: 0.5.0
 * Author: AZ Viet
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: company-attendance
 */
if (!defined('ABSPATH')) exit();

define('CA_PLUGIN_VERSION', '0.5.0');
define('CA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CA_PLUGIN_URL', plugin_dir_url(__FILE__));
// Chuẩn hoá hằng số dùng chung giữa các module
if (!defined('CA_PLUGIN_FILE')) define('CA_PLUGIN_FILE', __FILE__);
if (!defined('CA_PLUGIN_PATH')) define('CA_PLUGIN_PATH', plugin_dir_path(__FILE__));
// Giữ tương thích với phần còn lại
if (!defined('CA_PLUGIN_DIR'))  define('CA_PLUGIN_DIR', CA_PLUGIN_PATH);
if (!defined('CA_PLUGIN_URL'))  define('CA_PLUGIN_URL', plugin_dir_url(__FILE__));


/* ===================== Includes ===================== */
require_once CA_PLUGIN_DIR . 'includes/functions-helpers.php';
require_once CA_PLUGIN_DIR . 'includes/class-attendance-calculator.php';
require_once CA_PLUGIN_DIR . 'includes/class-attendance-logger.php';
require_once CA_PLUGIN_DIR . 'includes/class-admin-menu.php';
require_once CA_PLUGIN_DIR . 'includes/class-admin-settings.php';
require_once CA_PLUGIN_DIR . 'includes/class-admin-log.php';
require_once CA_PLUGIN_DIR . 'includes/class-leave-manager.php';
require_once CA_PLUGIN_DIR . 'includes/class-leave-center.php'; // <-- TRUNG TÂM "XIN NGHỈ" (tab nội tuyến)

/* Tasks module */
if (file_exists(CA_PLUGIN_DIR . 'includes/tasks/ca-tasks-install.php')) {
    require_once CA_PLUGIN_DIR . 'includes/tasks/ca-tasks-install.php';
}
if (file_exists(CA_PLUGIN_DIR . 'includes/tasks/class-ca-tasks.php')) {
    require_once CA_PLUGIN_DIR . 'includes/tasks/class-ca-tasks.php';
}

/* Optional modules (nếu file tồn tại) */
foreach (['class-employee-leave.php','class-leave-requests.php','class-allowances-admin.php'] as $opt) {
    $p = CA_PLUGIN_DIR . 'includes/' . $opt;
    if (file_exists($p)) require_once $p;
}

// Gộp menu: chỉ giữ "Xin nghỉ" (ca-leave-center), ẩn các mục cũ/dư thừa
add_action('admin_menu', function () {
    // Các slug có thể tạo ra mục "Xin nghỉ" cũ:
    $du_thua = [
        'ca-my-leave',        // Xin nghỉ (Nhân sự) cũ
        'ca-leave',           // Nghỉ/Phép (trang quản trị cũ)
        'ca-leave-requests',  // Đơn nghỉ (duyệt) cũ
        'ca-leave-hub',       // Hub Xin nghỉ cũ (nếu còn)
    ];
    foreach ($du_thua as $slug) {
        remove_submenu_page('ca-attendance', $slug);
    }
}, 9999);

/* Khi activate plugin: tạo bảng của plugin + cron; đồng thời gọi installer của module tasks nếu có */
register_activation_hook(__FILE__, function () {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();

    $logs_table        = $wpdb->prefix . 'attendance_logs';
    $salary_table      = $wpdb->prefix . 'salary_config';
    $summary_table     = $wpdb->prefix . 'attendance_summary';
    $leave_table       = $wpdb->prefix . 'attendance_leave';
    $lock_table        = $wpdb->prefix . 'attendance_lock';
    $leave_req_table   = $wpdb->prefix . 'attendance_leave_request';
    $leave_quota_table = $wpdb->prefix . 'attendance_leave_quota';
    $allow_type_table  = $wpdb->prefix . 'attendance_allowance_types';
    $allow_user_table  = $wpdb->prefix . 'attendance_user_allowance';

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql1 = "CREATE TABLE $logs_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        work_date DATE NOT NULL,
        shift ENUM('morning','afternoon') NOT NULL,
        checkin DATETIME NULL,
        checkout DATETIME NULL,
        is_valid TINYINT(1) NOT NULL DEFAULT 0,
        notes VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_date (user_id, work_date),
        KEY date_shift (work_date, shift)
    ) $charset;";

    // Lương (có insurance_base & dependents)
    $sql2 = "CREATE TABLE $salary_table (
        user_id BIGINT UNSIGNED NOT NULL,
        base_salary DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        insurance_base DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        salary_coeff DECIMAL(6,3) NOT NULL DEFAULT 1.000,
        dependents SMALLINT NOT NULL DEFAULT 0,
        bhxh_rate DECIMAL(5,2) NOT NULL DEFAULT 8.00,
        bhyt_rate DECIMAL(5,2) NOT NULL DEFAULT 1.50,
        bhtn_rate DECIMAL(5,2) NOT NULL DEFAULT 1.00,
        tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
        allowances TEXT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id)
    ) $charset;";

    $sql3 = "CREATE TABLE $summary_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        work_date DATE NOT NULL,
        work_units DECIMAL(4,2) NOT NULL DEFAULT 0.00,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_user_date (user_id, work_date)
    ) $charset;";

    $sql4 = "CREATE TABLE $leave_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        work_date DATE NOT NULL,
        part ENUM('morning','afternoon','full') NOT NULL DEFAULT 'full',
        type ENUM('paid','annual','unpaid','compensatory') NOT NULL DEFAULT 'annual',
        notes VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_date (user_id, work_date)
    ) $charset;";

    $sql5 = "CREATE TABLE $lock_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        year SMALLINT NOT NULL,
        month TINYINT NOT NULL,
        locked TINYINT(1) NOT NULL DEFAULT 1,
        locked_by BIGINT UNSIGNED NULL,
        locked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_year_month (year, month)
    ) $charset;";

    // Đơn nghỉ & hạn mức phép
    $sql6 = "CREATE TABLE $leave_req_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        work_date DATE NOT NULL,
        part ENUM('morning','afternoon','full') NOT NULL DEFAULT 'full',
        type ENUM('annual','paid','unpaid','compensatory') NOT NULL DEFAULT 'annual',
        reason VARCHAR(255) NULL,
        status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
        approver_id BIGINT UNSIGNED NULL,
        decided_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_date (user_id, work_date),
        KEY status (status)
    ) $charset;";

    $sql7 = "CREATE TABLE $leave_quota_table (
        user_id BIGINT UNSIGNED NOT NULL,
        year SMALLINT NOT NULL,
        days_allocated DECIMAL(4,1) NOT NULL DEFAULT 12.0,
        days_used DECIMAL(4,1) NOT NULL DEFAULT 0.0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, year)
    ) $charset;";

    // Phụ cấp
    $sql8 = "CREATE TABLE $allow_type_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        code VARCHAR(50) NOT NULL,
        name VARCHAR(100) NOT NULL,
        taxable TINYINT(1) NOT NULL DEFAULT 1,
        default_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_code (code),
        KEY active_sort (is_active, sort_order)
    ) $charset;";

    $sql9 = "CREATE TABLE $allow_user_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        type_id BIGINT UNSIGNED NOT NULL,
        amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_user_type (user_id, type_id),
        KEY type_id (type_id)
    ) $charset;";

    dbDelta($sql1); dbDelta($sql2); dbDelta($sql3); dbDelta($sql4);
    dbDelta($sql5); dbDelta($sql6); dbDelta($sql7); dbDelta($sql8); dbDelta($sql9);

    // Seed phụ cấp mặc định nếu trống
    if ((int)$wpdb->get_var("SELECT COUNT(*) FROM $allow_type_table") === 0) {
        $defaults = [
            ['code'=>'an_trua',   'name'=>'Phụ cấp ăn trưa',   'taxable'=>0, 'default_amount'=>500000, 'is_active'=>1, 'sort_order'=>10],
            ['code'=>'xang_xe',   'name'=>'Phụ cấp xăng xe',   'taxable'=>1, 'default_amount'=>300000, 'is_active'=>1, 'sort_order'=>20],
            ['code'=>'dien_thoai','name'=>'Phụ cấp điện thoại','taxable'=>0, 'default_amount'=>200000, 'is_active'=>1, 'sort_order'=>30],
        ];
        foreach ($defaults as $d) { $wpdb->insert($allow_type_table, $d); }
    }

    // Role/cap cơ bản
    $role = get_role('employee');
    if (!$role) $role = add_role('employee', 'Nhân sự', ['read' => true]);
    if (!$role->has_cap('ca_attend')) $role->add_cap('ca_attend');
    $admin = get_role('administrator');
    if ($admin) {
        if (!$admin->has_cap('ca_attend')) $admin->add_cap('ca_attend');
        if (!$admin->has_cap('ca_manage_attendance')) $admin->add_cap('ca_manage_attendance');
    }

    // Cron: tổng hợp 23:55 theo TZ WP
    if (!wp_next_scheduled('ca_daily_summary_event')) {
        $tz  = wp_timezone();
        $now = new DateTimeImmutable('now', $tz);
        $run = (new DateTimeImmutable($now->format('Y-m-d').' 23:55:00', $tz))->getTimestamp();
        if ($run <= $now->getTimestamp()) { $run += DAY_IN_SECONDS; }
        wp_schedule_event($run, 'daily', 'ca_daily_summary_event');
    }

    // Cron: nhắc Telegram mỗi 5 phút
    if (!wp_next_scheduled('ca_notify_event')) {
        wp_schedule_event(time()+120, 'five_minutes', 'ca_notify_event');
    }

    // Gọi installer của module tasks (nếu có)
    if (function_exists('ca_tasks_install')) {
        ca_tasks_install();
    }
});

/* Nếu module tasks có installer riêng, đăng ký hook riêng cho chắc */
if (function_exists('ca_tasks_install')) {
    register_activation_hook(__FILE__, 'ca_tasks_install');
}

/* ===================== Deactivate: gỡ cron ===================== */
register_deactivation_hook(__FILE__, function () {
    if ($ts = wp_next_scheduled('ca_daily_summary_event')) wp_unschedule_event($ts, 'ca_daily_summary_event');
    if ($ts = wp_next_scheduled('ca_notify_event'))        wp_unschedule_event($ts, 'ca_notify_event');
});

/* ===================== Cron tổng hợp công ===================== */
add_action('ca_daily_summary_event', function () {
    if (class_exists('CA_Attendance_Calculator')) {
        CA_Attendance_Calculator::rebuild_summary_for_date(current_time('Y-m-d'));
    }
});

/* ===================== Telegram helpers & cron nhắc ===================== */
function ca_tg_enabled(){ return (int)get_option('ca_tg_on',0) === 1 && get_option('ca_tg_bot'); }
function ca_tg_send($chat_id, $text){
    if (!ca_tg_enabled() || empty($chat_id) || empty($text)) return false;
    $bot = get_option('ca_tg_bot','');
    $url = "https://api.telegram.org/bot{$bot}/sendMessage";
    $args = ['timeout'=>10,'body'=>['chat_id'=>$chat_id,'text'=>$text,'parse_mode'=>'HTML']];
    $res = wp_remote_post($url,$args);
    return !is_wp_error($res) && wp_remote_retrieve_response_code($res)===200;
}
// interval 5 phút
add_filter('cron_schedules', function($s){ $s['five_minutes'] = ['interval'=>300,'display'=>'Every 5 Minutes']; return $s; });
add_action('ca_notify_event', 'ca_run_notify_tick');

function ca_run_notify_tick(){
    if (!ca_tg_enabled()) return;

    $opts   = function_exists('ca_shift_options') ? ca_shift_options() : [
        'morning' => ['start'=>8*60+15,'end'=>11*60+45,'grace'=>20],
        'afternoon'=> ['start'=>13*60,'end'=>17*60+30,'grace'=>20],
    ];
    $now_ts = current_time('timestamp');
    $today  = current_time('Y-m-d');

    $preout_min = max(1, (int)get_option('ca_tg_preout', 15));
    $H = (int) wp_date('G',$now_ts); $i = (int) wp_date('i',$now_ts); $nowMin = $H*60+$i;

    static $sent = [];
    global $wpdb;
    $t = function_exists('ca_tables') ? ca_tables() : [
        'logs' => $wpdb->prefix.'attendance_logs'
    ];
    $users = get_users(['fields'=>['ID','display_name']]);

    foreach ($users as $u) {
        if (!user_can($u->ID, 'ca_attend')) continue;

        $log_m = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$t['logs']} WHERE user_id=%d AND work_date=%s AND shift='morning' LIMIT 1", $u->ID, $today
        ));
        $log_a = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$t['logs']} WHERE user_id=%d AND work_date=%s AND shift='afternoon' LIMIT 1", $u->ID, $today
        ));

        foreach (['morning'=>$log_m,'afternoon'=>$log_a] as $shift=>$log) {
            $start = $opts[$shift]['start']; $grace = $opts[$shift]['grace']; $end = $opts[$shift]['end'];

            // quá giờ start+grace chưa checkin -> báo HR
            if ($nowMin > ($start + $grace)) {
                $key = "late-{$u->ID}-{$today}-{$shift}";
                if (empty($log) || empty($log->checkin)) {
                    if (empty($sent[$key])) {
                        ca_tg_send(get_option('ca_tg_hr',''), "⚠️ <b>{$u->display_name}</b> chưa checkin ca <b>".($shift==='morning'?'Sáng':'Chiều')."</b> hôm nay ({$today}).");
                        $sent[$key]=1;
                    }
                }
            }
            // sắp hết ca -> nhắc checkout
            if ($nowMin >= ($end - $preout_min) && $nowMin <= $end) {
                if (!empty($log) && !empty($log->checkin) && empty($log->checkout)) {
                    $key = "preout-{$u->ID}-{$today}-{$shift}";
                    if (empty($sent[$key])) {
                        $chat = get_user_meta($u->ID, 'ca_tg_chat', true);
                        $text = "⏰ Sắp hết ca <b>".($shift==='morning'?'Sáng':'Chiều')."</b> — đừng quên checkout nhé!";
                        if ($chat) ca_tg_send($chat, $text); else ca_tg_send(get_option('ca_tg_hr',''), "🔔 ".$u->display_name.": ".$text);
                        $sent[$key]=1;
                    }
                }
            }
        }
    }

    // tổng kết 18:30: ai thiếu checkout
    if ($nowMin >= 18*60+30) {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT u.display_name, l.shift FROM {$t['logs']} l
             JOIN {$wpdb->users} u ON u.ID=l.user_id
             WHERE l.work_date=%s AND l.checkin IS NOT NULL AND l.checkout IS NULL
             ORDER BY u.display_name ASC", $today
        ));
        if (!empty($rows)) {
            $list = array_map(function($r){ return "• {$r->display_name} (".($r->shift==='morning'?'Sáng':'Chiều').")"; }, $rows);
            ca_tg_send(get_option('ca_tg_hr',''), "📋 Thiếu checkout hôm nay ({$today}):\n".implode("\n",$list));
        }
    }
}

/* ===================== Assets ===================== */
add_action('admin_enqueue_scripts', function ($hook) {
    $screens = [
        'toplevel_page_ca-attendance',
        'attendance_page_ca-admin-summary',
        'attendance_page_ca-salary',
        'attendance_page_ca-admin-logs',
        'attendance_page_ca-leave',
        'attendance_page_ca-settings',
        'attendance_page_ca-my-leave',
        'attendance_page_ca-leave-requests',
        'attendance_page_ca-allowances',       // danh mục phụ cấp
        'attendance_page_ca-user-allowances',  // phụ cấp nhân sự (nếu có)
        'attendance_page_ca-allow-user',       // trang “cầu nối” sửa phụ cấp cho 1 user
        'attendance_page_ca-tasks',            // trang Công việc (router)
        'attendance_page_ca-leave-center',     // <-- Leave Center mới
    ];
    if (!in_array($hook, $screens, true)) return;

    wp_enqueue_style('ca-attendance-css', CA_PLUGIN_URL . 'assets/css/attendance.css', [], CA_PLUGIN_VERSION);

    if ($hook === 'toplevel_page_ca-attendance') {
        wp_enqueue_script('chartjs', 'https://cdn.jsdelivr.net/npm/chart.js', [], '4.4.1', true);
    }
    wp_enqueue_script('ca-attendance-js', CA_PLUGIN_URL . 'assets/js/attendance.js', ['jquery'], CA_PLUGIN_VERSION, true);
    wp_localize_script('ca-attendance-js', 'CA_Ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('ca_attendance_nonce'),
    ]);
});

/* ===================== Quyền nâng cao (đã bỏ whitelist theo user) ===================== */
/* Admin-role checker */
if (!function_exists('ca_user_is_admin_role')) {
    function ca_user_is_admin_role($user_id = 0) {
        $u = $user_id ? get_user_by('id', (int) $user_id) : wp_get_current_user();
        if (!$u || empty($u->roles)) return false;
        return in_array('administrator', (array) $u->roles, true);
    }
}

/* Back-compat: tránh fatal nếu vẫn còn chỗ gọi ca_user_is_privileged() (đã bỏ tính năng này) */
if (!function_exists('ca_user_is_privileged')) {
    function ca_user_is_privileged($user_id = 0) {
        return false;
    }
}

/* Enforce capability via map_meta_cap */
add_filter('map_meta_cap', function ($caps, $cap, $user_id, $args = []) {
    if ($cap === 'ca_manage_attendance') {
        return ca_user_is_admin_role($user_id) ? ['exist'] : ['do_not_allow'];
    }
    return $caps;
}, 5, 4);

/* Guard direct URL access (admin-only cho các trang quản trị plugin; nhân sự xem trang được phép) */
add_action('admin_init', function () {
    if (!is_admin()) return;
    $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
    if (!$page || strpos($page, 'ca-') !== 0) return;
    // Cho phép mọi vai trò (bao gồm Nhân sự) truy cập các trang dành cho nhân viên
    // THÊM 'ca-tasks' để hỗ trợ router Công việc
    $allowed_for_all = ['ca-attendance', 'ca-my-leave', 'ca-my-tasks', 'ca-tasks', 'ca-leave-center']; // <-- thêm leave-center
    $uid = get_current_user_id();
    if (!ca_user_is_admin_role($uid) && !in_array($page, $allowed_for_all, true)) {
        wp_die(__('Bạn không có quyền truy cập trang này.', 'company-attendance'), 403);
    }
});

/* Ẩn bớt submenu trùng/không dùng cho TẤT CẢ vai trò (UI gọn – trang vẫn tồn tại) */
add_action('admin_menu', function () {
    foreach (['ca-my-leave','ca-leave-requests','ca-allowances','ca-user-allowances','ca-salary','ca-leave','ca-allow-user'] as $slug) {
        remove_submenu_page('ca-attendance', $slug);
    }
}, 9999);

/* Hide admin-only submenus cho non-admin (UI only) — giữ nguyên để chắc chắn */
add_action('admin_menu', function(){
    $uid = get_current_user_id();
    if (ca_user_is_admin_role($uid)) return;
    $to_remove = [
        'ca-admin-summary','ca-salary','ca-admin-logs','ca-settings',
        'ca-leave','ca-leave-requests','ca-allow-user','ca-allowance-types',
        'ca-allowances','ca-user-allowances'
        // không xoá 'ca-tasks' và 'ca-my-tasks'
    ];
    foreach ($to_remove as $slug) {
        remove_submenu_page('ca-attendance', $slug);
    }
}, 9999);

/* One-time cleanup: remove ca_manage_attendance wrongly assigned to non-admin roles */
add_action('admin_init', function () {
    if (!current_user_can('administrator')) return;
    if (!get_option('ca_caps_sanitized')) {
        $wp_roles = wp_roles();
        foreach ($wp_roles->roles as $role_key => $role_data) {
            if ($role_key === 'administrator') continue;
            $role = get_role($role_key);
            if ($role && $role->has_cap('ca_manage_attendance')) {
                $role->remove_cap('ca_manage_attendance');
            }
        }
        update_option('ca_caps_sanitized', 1, false);
    }
});

/* ===================== Đảm bảo cap & migrate mềm ===================== */
add_action('admin_init', function () {
    if ($r = get_role('administrator')) { if (!$r->has_cap('ca_attend')) $r->add_cap('ca_attend'); }
    if ($r = get_role('employee'))      { if (!$r->has_cap('ca_attend')) $r->add_cap('ca_attend'); }

    // migrate cột lương nếu thiếu
    global $wpdb;
    $salary_table = $wpdb->prefix . 'salary_config';
    $cols = $wpdb->get_col("SHOW COLUMNS FROM $salary_table", 0);
    if (is_array($cols)) {
        if (!in_array('insurance_base', $cols, true)) {
            $wpdb->query("ALTER TABLE $salary_table ADD COLUMN insurance_base DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER base_salary");
        }
        if (!in_array('dependents', $cols, true)) {
            $wpdb->query("ALTER TABLE $salary_table ADD COLUMN dependents SMALLINT NOT NULL DEFAULT 0 AFTER salary_coeff");
        }
    }
});

/* ===================== Giới hạn theo vai trò 'nhân sự' (trong plugin) ===================== */
if (!function_exists('ca_employee_role_slugs')) {
    function ca_employee_role_slugs() {
        // Có thể ghi đè qua filter 'ca_employee_roles'
        $defaults = ['nhan_su','nhan-su','nhansu','employee','staff'];
        $roles = apply_filters('ca_employee_roles', $defaults);
        return array_unique(array_map('strval', (array) $roles));
    }
}
if (!function_exists('ca_is_employee_role')) {
    function ca_is_employee_role($user_id = 0) {
        $u = $user_id ? get_user_by('id', (int)$user_id) : wp_get_current_user();
        if (!$u || empty($u->roles)) return false;
        $targets = ca_employee_role_slugs();
        foreach ((array)$u->roles as $r) {
            if (in_array($r, $targets, true)) return true;
        }
        return false;
    }
}
// Danh sách trang dành cho nhân sự
if (!function_exists('ca_employee_allowed_pages')) {
    function ca_employee_allowed_pages() { return ['ca-attendance','ca-my-leave','ca-my-tasks','ca-tasks','ca-leave-center']; } // <-- thêm leave-center
}
if (!function_exists('ca_employee_allowed_screens')) {
    function ca_employee_allowed_screens() {
        $pages = ca_employee_allowed_pages();
        $screens = ['toplevel_page_ca-attendance'];
        foreach ($pages as $p) { $screens[] = 'attendance_page_' . $p; }
        return $screens;
    }
}

// Chặn nhân sự vào trang quản trị của plugin (URL)
add_action('admin_init', function () {
    if (!is_admin()) return;
    $uid = get_current_user_id();
    if (!ca_is_employee_role($uid)) return;
    $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
    if ($page && strpos($page, 'ca-') === 0 && !in_array($page, ca_employee_allowed_pages(), true)) {
        wp_die(__('Bạn không có quyền truy cập trang này.', 'company-attendance'), 403);
    }
}, 1);

// Chặn nhân sự theo screen id
add_action('current_screen', function ($screen) {
    if (!is_object($screen)) return;
    $uid = get_current_user_id();
    if (!ca_is_employee_role($uid)) return;
    $sid = (string)$screen->id;
    if ((strpos($sid, 'toplevel_page_ca-') !== false || strpos($sid, 'attendance_page_ca-') !== false)
        && !in_array($sid, ca_employee_allowed_screens(), true)) {
        wp_die(__('Bạn không có quyền truy cập trang này.', 'company-attendance'), 403);
    }
}, 1);

// Ẩn submenu không dành cho nhân sự (tăng chắc chắn)
add_action('admin_menu', function (){
    $uid = get_current_user_id();
    if (!ca_is_employee_role($uid)) return;
    global $submenu;
    $allowed = ca_employee_allowed_pages();
    if (isset($submenu['ca-attendance']) && is_array($submenu['ca-attendance'])) {
        foreach ($submenu['ca-attendance'] as $index => $item) {
            $slug = isset($item[2]) ? $item[2] : '';
            if (!in_array($slug, $allowed, true)) {
                remove_submenu_page('ca-attendance', $slug);
            }
        }
    }
}, 9999);

/* ===================== Đồng bộ quyền 'quản lý' → 'nhân sự' (trong plugin) =====================
 * Mục tiêu: 'nhân sự' có quyền đăng bài, chỉnh trang, nhập sản phẩm như 'quản lý' (trừ cap nguy hiểm),
 *           nhưng vẫn bị giới hạn trong plugin chấm công (nhờ gate ở trên).
 * Cách chạy: tự động 1 lần khi admin vào trang /wp-admin. Có thể ép chạy lại bằng ?ca_rs_resync=1.
 */
if (!function_exists('ca_rs_manager_role_candidates')) {
    function ca_rs_manager_role_candidates() {
        // Đọc từ option (UI Cài đặt). Fallback 'editor' nếu chưa có.
        $from_opt = get_option('ca_rs_source_role');
        if (is_string($from_opt) && $from_opt !== '') {
            return [$from_opt];
        }
        $defaults = ['editor','shop_manager','manager','quan_ly','quan-ly'];
        return $defaults;
    }
}
if (!function_exists('ca_rs_employee_roles')) {
    function ca_rs_employee_roles() {
        // Đọc từ option (UI Cài đặt). Fallback ['employee'] nếu chưa có.
        $from_opt = get_option('ca_rs_employee_roles');
        if (is_array($from_opt) && !empty($from_opt)) return $from_opt;
        if (is_string($from_opt) && $from_opt !== '') {
            $arr = array_filter(array_map('trim', explode(',', $from_opt)));
            if (!empty($arr)) return $arr;
        }
        return ['employee'];
    }
}
if (!function_exists('ca_rs_blacklist_caps')) {
    function ca_rs_blacklist_caps() {
        return [
            // Hệ thống
            'manage_options','edit_theme_options','activate_plugins','delete_plugins',
            'install_plugins','update_plugins','delete_themes','install_themes','update_themes',
            'edit_plugins','edit_themes','manage_network','manage_sites','create_sites',
            'promote_users','delete_users','create_users',
            // Woo & plugin
            'manage_woocommerce', // không cho vào Settings Woo
            'ca_manage_attendance', // không cấp cap của plugin
        ];
    }
}
if (!function_exists('ca_rs_editor_caps')) {
    function ca_rs_editor_caps() {
        return [
            // Posts
            'edit_posts','edit_others_posts','edit_published_posts','publish_posts',
            'delete_posts','delete_others_posts','delete_published_posts',
            // Pages
            'edit_pages','edit_others_pages','edit_published_pages','publish_pages',
            'delete_pages','delete_others_pages','delete_published_pages',
            // Upload
            'upload_files',
        ];
    }
}
if (!function_exists('ca_rs_product_caps')) {
    function ca_rs_product_caps() {
        return [
            'read_product','read_private_products',
            'edit_product','edit_products','edit_others_products','edit_published_products',
            'publish_products','delete_products','delete_others_products','delete_published_products',
            'assign_product_terms','edit_product_terms','delete_product_terms','manage_product_terms',
        ];
    }
}
if (!function_exists('ca_rs_get_first_existing_role')) {
    function ca_rs_get_first_existing_role($candidates) {
        foreach ((array)$candidates as $slug) {
            $r = get_role($slug);
            if ($r instanceof WP_Role) return [$slug, $r];
        }
        return [null, null];
    }
}
if (!function_exists('ca_rs_sync_caps_now')) {
    function ca_rs_sync_caps_now() {
        list($src_slug, $src_role) = ca_rs_get_first_existing_role(ca_rs_manager_role_candidates());
        if (!$src_role) return false; // không tìm thấy role nguồn
        $black = array_fill_keys(ca_rs_blacklist_caps(), true);
        $extra_editor = ca_rs_editor_caps();
        $extra_product = ca_rs_product_caps();

        $changed = false;
        foreach (ca_rs_employee_roles() as $dst_slug) {
            $dst_role = get_role($dst_slug);
            if (!$dst_role instanceof WP_Role) continue;

            // 1) Copy toàn bộ cap từ vai trò nguồn (trừ blacklist)
            foreach ((array)$src_role->capabilities as $cap => $grant) {
                if (!$grant) continue;
                if (isset($black[$cap])) continue;
                if (!$dst_role->has_cap($cap)) {
                    $dst_role->add_cap($cap, true);
                    $changed = true;
                }
            }
            // 2) Đảm bảo đủ cap để đăng bài/chỉnh trang
            foreach ($extra_editor as $cap) {
                if (!$dst_role->has_cap($cap)) {
                    $dst_role->add_cap($cap, true);
                    $changed = true;
                }
            }
            // 3) Đảm bảo cap thao tác sản phẩm (không cấp manage_woocommerce)
            foreach ($extra_product as $cap) {
                if (!$dst_role->has_cap($cap)) {
                    $dst_role->add_cap($cap, true);
                    $changed = true;
                }
            }
        }
        return $changed;
    }
}

// Thực thi đồng bộ 1 lần (có thể ép chạy lại bằng ?ca_rs_resync=1)
add_action('admin_init', function(){
    if (!current_user_can('administrator')) return;
    $force = isset($_GET['ca_rs_resync']) && $_GET['ca_rs_resync'] === '1';
    if (!$force && get_option('ca_rs_synced_v2')) return;
    $changed = ca_rs_sync_caps_now();
    if ($changed) {
        // Đánh dấu đã sync (chỉ khi có thay đổi)
        if (!$force) update_option('ca_rs_synced_v2', time(), false);
        // Hiện notice một lần ở trang admin
        add_action('admin_notices', function(){
            echo '<div class="notice notice-success is-dismissible"><p><strong>Đã đồng bộ quyền "nhân sự" ≈ "quản lý"</strong> (trừ cap nguy hiểm & cap plugin). Bạn có thể ép chạy lại bằng cách truy cập URL có thêm <code>?ca_rs_resync=1</code>.</p></div>';
        });
    }
}, 20);

/* ====== Role Sync Settings Handlers ====== */
add_action('admin_post_ca_rs_save', function(){
    if (!current_user_can('ca_manage_attendance') && !current_user_can('administrator')) {
        wp_die(__('Bạn không có quyền.', 'company-attendance'));
    }
    check_admin_referer('ca_rs_save','ca_rs_nonce');

    $src = isset($_POST['ca_rs_source_role']) ? sanitize_key($_POST['ca_rs_source_role']) : 'editor';
    $emp = isset($_POST['ca_rs_employee_roles']) ? (array) $_POST['ca_rs_employee_roles'] : ['employee'];
    $emp = array_values(array_unique(array_filter(array_map('sanitize_key', $emp))));

    update_option('ca_rs_source_role', $src, false);
    update_option('ca_rs_employee_roles', $emp, false);

    wp_safe_redirect( add_query_arg(['page'=>'ca-settings','ca_msg'=>'saved'], admin_url('admin.php')) );
    exit;
});

add_action('admin_post_ca_rs_resync', function(){
    if (!current_user_can('ca_manage_attendance') && !current_user_can('administrator')) {
        wp_die(__('Bạn không có quyền.', 'company-attendance'));
    }
    check_admin_referer('ca_rs_resync','ca_rs_resync_nonce');
    if (function_exists('ca_rs_sync_caps_now')) {
        ca_rs_sync_caps_now();
    }
    wp_safe_redirect( add_query_arg(['page'=>'ca-settings','ca_msg'=>'resynced'], admin_url('admin.php')) );
    exit;
});

// Nạp CSS cho trang Cài đặt của plugin (có cache-busting)
add_action('admin_enqueue_scripts', function($hook){
    $ok = ($hook === 'attendance_page_ca-settings') || (isset($_GET['page']) && $_GET['page']==='ca-settings');
    if ($ok){
        $css_path = CA_PLUGIN_DIR . 'assets/css/ca-admin-settings.css';
        $ver = file_exists($css_path) ? filemtime($css_path) : CA_PLUGIN_VERSION;
        wp_enqueue_style('ca-admin-settings', plugins_url('assets/css/ca-admin-settings.css', __FILE__), [], $ver);
    }
});

/* Đăng ký activate/deactivate cho module Tasks nếu có class */
if (class_exists('CA_Tasks')) {
    register_activation_hook(CA_PLUGIN_FILE, ['CA_Tasks','activate']);
    register_deactivation_hook(CA_PLUGIN_FILE, ['CA_Tasks','deactivate']);
}

/* ==== TELEGRAM RESTORE / COMPAT & CRON WATCHDOG ==== */
/* Bọc để không “đụng” code sẵn có */
if (!function_exists('ca_tg_opt')) {
    // Lấy option theo danh sách key (support nhiều tên cũ/mới)
    function ca_tg_opt($keys, $default = '') {
        foreach ((array)$keys as $k) {
            $v = get_option($k, null);
            if ($v !== null && $v !== '' && $v !== false) return $v;
        }
        return $default;
    }
}

if (!function_exists('ca_tg_enabled')) {
    // BẬT nếu có bot token; nếu có công tắc thì phải bật (1)
    function ca_tg_enabled() {
        $bot = ca_tg_opt(['ca_tg_bot','telegram_bot_token','ca_telegram_bot_token'], '');
        $on  = ca_tg_opt(['ca_tg_on','attendance_tg_on'], null); // null = không có công tắc
        return !empty($bot) && ($on === null || intval($on) === 1);
    }
}

if (!function_exists('ca_tg_send')) {
    function ca_tg_send($chat_id, $text){
        $chat_id = trim((string)$chat_id);
        $text    = (string)$text;
        if ($chat_id === '' || $text === '') return false;
        $bot = ca_tg_opt(['ca_tg_bot','telegram_bot_token','ca_telegram_bot_token'], '');
        if ($bot === '') return false;
        $res = wp_remote_post("https://api.telegram.org/bot{$bot}/sendMessage", [
            'timeout' => 10,
            'body' => ['chat_id'=>$chat_id,'text'=>$text,'parse_mode'=>'HTML'],
        ]);
        return !is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200;
    }
}

/* Khoảng thời gian 5 phút nếu trước đó chưa có */
add_filter('cron_schedules', function($s){
    if (!isset($s['five_minutes'])) {
        $s['five_minutes'] = ['interval'=>300,'display'=>'Every 5 Minutes'];
    }
    return $s;
});

/* Watchdog: nếu chưa có cron nhắc thì tự đăng ký */
add_action('admin_init', function(){
    if (!wp_next_scheduled('ca_notify_event')) {
        wp_schedule_event(time()+120, 'five_minutes', 'ca_notify_event');
    }
});

/* Nếu plugin chưa định nghĩa ca_run_notify_tick thì tạo bản tương thích */
if (!function_exists('ca_run_notify_tick')) {
    add_action('ca_notify_event', function (){
        if (!ca_tg_enabled()) return;

        // Lấy cấu hình ca (fallback nếu thiếu)
        $opts = function_exists('ca_shift_options') ? ca_shift_options() : [
            'morning'   => ['start'=>8*60+15,  'end'=>11*60+45, 'grace'=>20],
            'afternoon' => ['start'=>13*60,    'end'=>17*60+30, 'grace'=>20],
        ];

        $preout_min = max(1, (int) ca_tg_opt(['ca_tg_preout','attendance_tg_preout'], 15));
        $today   = current_time('Y-m-d');
        $now_ts  = current_time('timestamp');
        $nowMin  = (int)wp_date('G',$now_ts) * 60 + (int)wp_date('i',$now_ts);

        global $wpdb;
        $logs = $wpdb->prefix.'attendance_logs';
        $users = get_users(['fields'=>['ID','display_name']]);

        $hr_chat = ca_tg_opt(['ca_tg_hr','telegram_chat_hr','ca_telegram_chat_hr'], '');

        foreach ($users as $u) {
            if (!user_can($u->ID, 'ca_attend')) continue;

            // Lấy log sáng/chiều
            $log_m = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $logs WHERE user_id=%d AND work_date=%s AND shift='morning' LIMIT 1", $u->ID, $today
            ));
            $log_a = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $logs WHERE user_id=%d AND work_date=%s AND shift='afternoon' LIMIT 1", $u->ID, $today
            ));

            foreach (['morning'=>$log_m,'afternoon'=>$log_a] as $shift=>$log) {
                $start = (int)$opts[$shift]['start'];
                $end   = (int)$opts[$shift]['end'];
                $grace = (int)$opts[$shift]['grace'];

                // Quá giờ vào + grace mà chưa checkin -> báo HR
                if ($nowMin > ($start + $grace) && (empty($log) || empty($log->checkin))) {
                    if ($hr_chat) {
                        ca_tg_send($hr_chat, "⚠️ <b>{$u->display_name}</b> chưa checkin ca <b>".($shift==='morning'?'Sáng':'Chiều')."</b> hôm nay ($today).");
                    }
                }

                // Sắp hết ca -> nhắc user checkout (nếu có checkin mà chưa checkout)
                if ($nowMin >= ($end - $preout_min) && $nowMin <= $end) {
                    if (!empty($log) && !empty($log->checkin) && empty($log->checkout)) {
                        $chat = get_user_meta($u->ID, 'ca_tg_chat', true);
                        if ($chat) {
                            ca_tg_send($chat, "⏰ Sắp hết ca <b>".($shift==='morning'?'Sáng':'Chiều')."</b> — đừng quên checkout nhé!");
                        }
                    }
                }
            }
        }

        // 18:30 tổng hợp thiếu checkout gửi HR
        if ($nowMin >= 18*60+30 && $hr_chat) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.display_name, l.shift FROM $logs l
                 JOIN {$wpdb->users} u ON u.ID=l.user_id
                 WHERE l.work_date=%s AND l.checkin IS NOT NULL AND l.checkout IS NULL
                 ORDER BY u.display_name ASC", $today
            ));
            if (!empty($rows)) {
                $list = array_map(function($r){
                    return '• '.$r->display_name.' ('.($r->shift==='morning'?'Sáng':'Chiều').')';
                }, $rows);
                ca_tg_send($hr_chat, "📋 Thiếu checkout hôm nay ($today):\n".implode("\n", $list));
            }
        }
    });
}
