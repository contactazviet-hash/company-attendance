<?php
class CA_Salary_Admin {
    public function __construct() {
        add_action('admin_post_ca_save_salary', [$this, 'handle_save']);
    }

    /** Lưu cấu hình lương cho 1 nhân sự */
    public function handle_save() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_save_salary');

        $user_id       = intval($_POST['user_id'] ?? 0);
        $base_salary   = floatval($_POST['base_salary'] ?? 0);
        $insurance_base= floatval($_POST['insurance_base'] ?? 0); // lương đóng BH (có thể khác lương cơ bản)
        $salary_coeff  = floatval($_POST['salary_coeff'] ?? 1);
        $bhxh_rate     = floatval($_POST['bhxh_rate'] ?? 8);
        $bhyt_rate     = floatval($_POST['bhyt_rate'] ?? 1.5);
        $bhtn_rate     = floatval($_POST['bhtn_rate'] ?? 1);
        $tax_rate      = floatval($_POST['tax_rate'] ?? 0);
        $allowances    = wp_unslash($_POST['allowances'] ?? '');

        global $wpdb; $t = ca_tables();
        $table = $t['salary'];

        // Đảm bảo cột insurance_base tồn tại (nếu bản cũ chưa có)
        $col = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'insurance_base'));
        if (!$col) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN insurance_base DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER base_salary");
        }

        $exists = $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$table} WHERE user_id=%d LIMIT 1", $user_id));

        $row = [
            'base_salary'   => $base_salary,
            'insurance_base'=> $insurance_base,
            'salary_coeff'  => $salary_coeff,
            'bhxh_rate'     => $bhxh_rate,
            'bhyt_rate'     => $bhyt_rate,
            'bhtn_rate'     => $bhtn_rate,
            'tax_rate'      => $tax_rate,
            'allowances'    => is_string($allowances) ? trim($allowances) : '',
        ];

        if ($exists) {
            $wpdb->update($table, $row, ['user_id' => $user_id], ['%f','%f','%f','%f','%f','%f','%f','%s'], ['%d']);
        } else {
            $row['user_id'] = $user_id;
            $wpdb->insert($table, $row, ['%d','%f','%f','%f','%f','%f','%f','%s']);
        }

        wp_safe_redirect(add_query_arg(['page'=>'ca-salary','saved'=>1], admin_url('admin.php'))); exit;
    }
}
new CA_Salary_Admin();
functions-helpers.php
<?php
if (!defined('ABSPATH')) exit;

/** ====== BẢNG CSDL (CHỈ 1 HÀM) ====== */
function ca_tables() {
    global $wpdb;
    static $t = null;
    if ($t) return $t;
    $t = [
        'logs'        => $wpdb->prefix . 'attendance_logs',
        'summary'     => $wpdb->prefix . 'attendance_summary',
        'salary'      => $wpdb->prefix . 'salary_config',
        'leave'       => $wpdb->prefix . 'attendance_leave',
        'lock'        => $wpdb->prefix . 'attendance_lock',
        // Phụ cấp:
        'allow_types' => $wpdb->prefix . 'attendance_allowance_types',
        'allow_user'  => $wpdb->prefix . 'attendance_user_allowance',
    ];
    return $t;
}

/** ====== SHIFT / THỜI GIAN ====== */

/**
 * Trả về 'morning' | 'afternoon' | null theo cấu hình ca.
 * Lưu ý: dùng wp_date() để áp timezone WP đúng cách (timestamp GMT).
 */
function ca_get_current_shift($timestamp = null) {
    $opts = ca_shift_options();

    // Lấy GMT timestamp; wp_date sẽ áp timezone 1 lần
    $ts = $timestamp ?: current_time('timestamp', true);
    $H  = (int) wp_date('G', $ts);
    $i  = (int) wp_date('i', $ts);
    $minutes = $H * 60 + $i;

    if ($minutes >= $opts['morning']['start']   && $minutes <= $opts['morning']['end'])   return 'morning';
    if ($minutes >= $opts['afternoon']['start'] && $minutes <= $opts['afternoon']['end']) return 'afternoon';
    return null;
}

function ca_today() { return current_time('Y-m-d'); }
function ca_require_logged_in() { if (!is_user_logged_in()) wp_send_json_error(['message'=>'Bạn chưa đăng nhập.'], 401); }
function ca_e($str) { echo esc_html($str); }

/** ========== Settings & Utils ========== */

/** Chuỗi giờ -> số phút trong ngày. Hỗ trợ "13:05", "2:45 pm", "2:45 chiều" ... */
function ca_time_to_minutes($s) {
    if (!is_string($s) || $s === '') return null;
    $s = trim($s);
    $s = preg_replace('/\s+/', ' ', $s);

    // Chuẩn hoá tiếng Việt -> am/pm
    $low = mb_strtolower($s, 'UTF-8');
    $low = str_replace(['.', '  '], ['',' '], $low);
    $low = preg_replace('/\b(chieu|chiều|ch)\b/u', ' pm', $low);
    $low = preg_replace('/\b(sang|sáng|sa)\b/u',   ' am', $low);

    // 24h: HH:MM hoặc HH:MM:SS
    if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $low, $m)) {
        $h = max(0, min(23, intval($m[1])));
        $i = max(0, min(59, intval($m[2])));
        return $h * 60 + $i;
    }

    // 12h: HH:MM (am|pm)
    if (preg_match('/^(\d{1,2}):(\d{2})\s*(am|pm)$/i', $low, $m)) {
        $h = intval($m[1]); $i = intval($m[2]);
        $ampm = strtolower($m[3]);
        if ($ampm === 'pm' && $h < 12) $h += 12;
        if ($ampm === 'am' && $h == 12) $h = 0;
        $h = max(0, min(23, $h)); $i = max(0, min(59, $i));
        return $h * 60 + $i;
    }
    return null;
}

function ca_minutes_to_hhmm($min) {
    $h = floor($min/60); $i = $min%60;
    return sprintf('%02d:%02d', $h, $i);
}

/** Lấy cấu hình ca từ options (đơn vị phút) */
function ca_shift_options() {
    $mor_s = get_option('ca_morning_start', '08:15');
    $mor_e = get_option('ca_morning_end',   '11:45');
    $mor_g = intval(get_option('ca_morning_grace', 20));
    $aft_s = get_option('ca_afternoon_start','13:00');
    $aft_e = get_option('ca_afternoon_end',  '17:30');
    $aft_g = intval(get_option('ca_afternoon_grace', 20));

    return [
        'morning'   => ['start'=> ca_time_to_minutes($mor_s) ?? 495,  'end'=> ca_time_to_minutes($mor_e) ?? 705,  'grace'=> max(0,$mor_g)],
        'afternoon' => ['start'=> ca_time_to_minutes($aft_s) ?? 780,  'end'=> ca_time_to_minutes($aft_e) ?? 1050, 'grace'=> max(0,$aft_g)],
    ];
}

/** Ngày công chuẩn */
function ca_get_standard_workdays() {
    $v = intval(get_option('ca_standard_workdays', 26));
    return ($v > 0 && $v <= 31) ? $v : 26;
}
function ca_set_standard_workdays($days) {
    $d = intval($days);
    if ($d <= 0 || $d > 31) $d = 26;
    update_option('ca_standard_workdays', $d);
}

/** Tổng phụ cấp từ JSON phẳng (giữ để tương thích cũ) */
function ca_sum_allowances($json) {
    if (empty($json)) return 0;
    $sum = 0; $arr = json_decode($json, true);
    if (is_array($arr)) { foreach ($arr as $v) if (is_numeric($v)) $sum += floatval($v); }
    return $sum;
}

function ca_vnd($n) { return number_format((float)$n, 0, ',', '.'); }

/** Khóa tháng */
function ca_is_month_locked($year, $month) {
    global $wpdb; $t = ca_tables();
    return (int)$wpdb->get_var($wpdb->prepare(
        "SELECT locked FROM {$t['lock']} WHERE year=%d AND month=%d LIMIT 1", $year, $month
    )) === 1;
}
function ca_set_month_lock($year, $month, $locked) {
    global $wpdb; $t = ca_tables();
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$t['lock']} WHERE year=%d AND month=%d LIMIT 1", $year, $month
    ));
    $row = [
        'year' => intval($year), 'month' => intval($month),
        'locked' => $locked ? 1 : 0,
        'locked_by' => get_current_user_id(),
        'locked_at' => current_time('mysql'),
    ];
    if ($exists) {
        $wpdb->update($t['lock'], $row, ['id'=>$exists], ['%d','%d','%d','%d','%s'], ['%d']);
    } else {
        $wpdb->insert($t['lock'], $row, ['%d','%d','%d','%d','%s']);
    }
    return true;
}

/** ============= Nghỉ phép (helpers) ============= */
function ca_leave_units($part){
    return ($part === 'full') ? 1.0 : 0.5;
}
function ca_default_annual_quota(){
    $v = get_option('ca_annual_quota_default', 12);
    $v = floatval($v);
    return ($v > 0 && $v <= 365) ? $v : 12.0;
}
function ca_get_annual_quota($user_id, $year){
    global $wpdb;
    $table = $wpdb->prefix.'attendance_leave_quota';
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT days_allocated, days_used FROM {$table} WHERE user_id=%d AND year=%d LIMIT 1",
        $user_id, $year
    ));
    if (!$row) {
        $wpdb->insert($table, [
            'user_id'=>$user_id,'year'=>$year,'days_allocated'=>ca_default_annual_quota(),'days_used'=>0
        ], ['%d','%d','%f','%f']);
        return (object)['days_allocated'=>ca_default_annual_quota(), 'days_used'=>0.0];
    }
    return $row;
}
function ca_can_consume_annual($user_id, $year, $units){
    $q = ca_get_annual_quota($user_id, $year);
    return ($q->days_used + $units) <= $q->days_allocated + 1e-6;
}
function ca_consume_annual($user_id, $year, $units){
    global $wpdb; $table = $wpdb->prefix.'attendance_leave_quota';
    $q = ca_get_annual_quota($user_id, $year);
    $new = max(0, floatval($q->days_used) + floatval($units));
    $wpdb->update($table, ['days_used'=>$new], ['user_id'=>$user_id,'year'=>$year], ['%f'], ['%d','%d']);
}

/** ====== Giai đoạn 2: Helpers lương & thuế ====== */

/**
 * Cộng phụ cấp từ JSON (tương thích cũ).
 * Hỗ trợ:
 * - {"taxable":{"an_trua":500000},"nontaxable":{"dien_thoai":200000}}
 * - {"an_trua":500000,"xang_xe":300000} (mặc định taxable)
 * @return array [$taxable_sum, $nontaxable_sum]
 */
function ca_json_allowance_sums($json) {
    $tax = 0.0; $nontax = 0.0;
    if (!$json) return [0.0, 0.0];
    $arr = json_decode($json, true);
    if (!is_array($arr)) return [0.0, 0.0];

    if (isset($arr['taxable']) || isset($arr['nontaxable'])) {
        if (is_array($arr['taxable'] ?? null)) {
            foreach ($arr['taxable'] as $v) if (is_numeric($v)) $tax += floatval($v);
        }
        if (is_array($arr['nontaxable'] ?? null)) {
            foreach ($arr['nontaxable'] as $v) if (is_numeric($v)) $nontax += floatval($v);
        }
        return [$tax, $nontax];
    }

    foreach ($arr as $v) if (is_numeric($v)) $tax += floatval($v);
    return [$tax, 0.0];
}

/** Giảm trừ bản thân/tháng (VNĐ) */
function ca_tax_personal_deduction() {
    return floatval(get_option('ca_tax_personal_deduction', 11000000));
}
/** Giảm trừ mỗi người phụ thuộc/tháng (VNĐ) */
function ca_tax_dependent_deduction() {
    return floatval(get_option('ca_tax_dependent_deduction', 4400000));
}

/** Lấy danh sách loại phụ cấp đang active */
function ca_get_allowance_types($only_active = true) {
    global $wpdb; $t = ca_tables();
    $sql = "SELECT * FROM {$t['allow_types']}";
    if ($only_active) $sql .= " WHERE is_active=1";
    $sql .= " ORDER BY sort_order ASC, name ASC";
    return $wpdb->get_results($sql);
}

/** Tổng phụ cấp theo nhân sự (taxable / non-taxable) */
function ca_user_allowance_sums($user_id) {
    global $wpdb; $t = ca_tables();
    // Nếu chưa có bảng -> 0,0
    $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t['allow_user']));
    if (!$exists) return [0.0, 0.0];

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT au.amount, au.enabled, at.taxable
         FROM {$t['allow_user']} au
         JOIN {$t['allow_types']} at ON at.id = au.type_id AND at.is_active=1
         WHERE au.user_id=%d", intval($user_id)
    ));
    $tax = 0.0; $nontax = 0.0;
    foreach ($rows as $r) {
        if (!intval($r->enabled)) continue;
        if (intval($r->taxable)) $tax += floatval($r->amount);
        else $nontax += floatval($r->amount);
    }
    return [$tax, $nontax];
}
