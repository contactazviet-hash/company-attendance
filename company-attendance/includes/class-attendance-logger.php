<?php
class CA_Attendance_Logger {
    public function __construct() {
        // Toggle checkin/checkout
        add_action('wp_ajax_ca_toggle_attendance',        [$this, 'toggle_attendance']);
        add_action('wp_ajax_nopriv_ca_toggle_attendance', [$this, 'deny_guest']);

        // Lấy log hôm nay
        add_action('wp_ajax_ca_fetch_today',        [$this, 'fetch_today']);
        add_action('wp_ajax_nopriv_ca_fetch_today', [$this, 'deny_guest']);

        // Dashboard nhân sự (theo tháng)
        add_action('wp_ajax_ca_employee_dashboard',        [$this, 'employee_dashboard']);
        add_action('wp_ajax_nopriv_ca_employee_dashboard', [$this, 'deny_guest']);

        // NEW: dữ liệu lịch theo tháng
        add_action('wp_ajax_ca_fetch_month',        [$this, 'fetch_month']);
        add_action('wp_ajax_nopriv_ca_fetch_month', [$this, 'deny_guest']);
    }

    public function deny_guest() {
        wp_send_json_error(['message' => 'Vui lòng đăng nhập.'], 401);
    }

    /** Checkin/Checkout ca đang diễn ra (theo ca_get_current_shift) */
    public function toggle_attendance() {
        check_ajax_referer('ca_attendance_nonce', 'nonce');
        ca_require_logged_in();

        if (!current_user_can('ca_attend')) {
            wp_send_json_error(['message' => 'Không có quyền chấm công.'], 403);
        }

        $user_id = get_current_user_id();
        $shift   = ca_get_current_shift();
        if (!$shift) {
            wp_send_json_error(['message' => 'Ngoài khung giờ ca làm.'], 400);
        }

        global $wpdb;
        $t         = ca_tables();
        $today     = ca_today();
        $now_mysql = current_time('mysql');

        // Tìm bản ghi của ca hôm nay
        $log = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$t['logs']} WHERE user_id=%d AND work_date=%s AND shift=%s LIMIT 1",
            $user_id, $today, $shift
        ));

        if (!$log) {
            // CHECK-IN
            $wpdb->insert($t['logs'], [
                'user_id'   => $user_id,
                'work_date' => $today,
                'shift'     => $shift,
                'checkin'   => $now_mysql,
                'is_valid'  => 0,
            ], ['%d','%s','%s','%s','%d']);

            wp_send_json_success([
                'action'  => 'checkin',
                'shift'   => $shift,
                'time'    => $now_mysql,
                'message' => 'Đã ghi nhận vào ca.',
            ]);
        } else {
            // CHECK-OUT
            if (empty($log->checkout)) {
                $wpdb->update(
                    $t['logs'],
                    ['checkout' => $now_mysql],
                    ['id' => $log->id],
                    ['%s'],
                    ['%d']
                );

                // Đánh giá hợp lệ & cập nhật summary
                $log2 = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['logs']} WHERE id=%d", $log->id));
                $is_valid = 0;
                if (class_exists('CA_Attendance_Calculator') && $log2) {
                    $is_valid = (int) CA_Attendance_Calculator::evaluate_log_validity(
                        $log2->work_date, $log2->shift, $log2->checkin, $log2->checkout
                    );
                    $wpdb->update($t['logs'], ['is_valid' => $is_valid], ['id' => $log2->id], ['%d'], ['%d']);
                    // tổng hợp lại ngày đó
                    CA_Attendance_Calculator::update_summary_for($user_id, $today);
                }

                wp_send_json_success([
                    'action'  => 'checkout',
                    'shift'   => $shift,
                    'time'    => $now_mysql,
                    'message' => 'Đã ghi nhận ra ca.',
                    'valid'   => $is_valid
                ]);
            } else {
                wp_send_json_error(['message' => 'Ca này đã hoàn tất.'], 409);
            }
        }
    }

    /** Lấy log hôm nay của user hiện tại */
    public function fetch_today() {
        check_ajax_referer('ca_attendance_nonce', 'nonce');
        ca_require_logged_in();

        if (!current_user_can('ca_attend')) {
            wp_send_json_error(['message' => 'Không có quyền.'], 403);
        }

        $user_id = get_current_user_id();
        $today   = ca_today();

        global $wpdb; $t = ca_tables();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT shift, checkin, checkout, is_valid
             FROM {$t['logs']}
             WHERE user_id=%d AND work_date=%s
             ORDER BY FIELD(shift,'morning','afternoon')",
            $user_id, $today
        ));

        wp_send_json_success(['date' => $today, 'rows' => $rows]);
    }

    /** Dashboard nhân sự (theo tháng) + ước tính lương */
    public function employee_dashboard() {
        check_ajax_referer('ca_attendance_nonce', 'nonce');
        ca_require_logged_in();
        if (!current_user_can('ca_attend')) {
            wp_send_json_error(['message' => 'Không có quyền.'], 403);
        }

        $user_id = get_current_user_id();
        $m = isset($_POST['m']) ? max(1, min(12, intval($_POST['m']))) : intval(wp_date('n'));
        $y = isset($_POST['y']) ? max(1970, intval($_POST['y']))      : intval(wp_date('Y'));

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));
        $std_days = ca_get_standard_workdays();

        global $wpdb; $t = ca_tables();

        // Tổng số "ngày công" (đơn vị) trong tháng
        $month_units = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(work_units),0) FROM {$t['summary']}
             WHERE user_id=%d AND work_date BETWEEN %s AND %s",
            $user_id, $start, $end
        ));

        // Xu hướng 12 tháng (tính theo tổng units)
        $end_ts   = strtotime($end);
        $start12  = wp_date('Y-m-01', strtotime('-11 months', $end_ts));
        $trendMap = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE_FORMAT(work_date,'%%Y-%%m') ym, SUM(work_units) units
             FROM {$t['summary']}
             WHERE user_id=%d AND work_date BETWEEN %s AND %s
             GROUP BY ym ORDER BY ym ASC",
            $user_id, $start12, $end
        ), OBJECT_K);

        $trend_labels = []; $trend_units = [];
        for ($i = 11; $i >= 0; $i--) {
            $ym = wp_date('Y-m', strtotime("-{$i} months", $end_ts));
            $trend_labels[] = $ym;
            $trend_units[]  = isset($trendMap[$ym]) ? (float)$trendMap[$ym]->units : 0.0;
        }

        // Thống kê số ca hợp lệ/không hợp lệ trong tháng
        $shiftStats = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(CASE WHEN shift='morning'   AND is_valid=1 THEN 1 ELSE 0 END) AS m_valid,
                SUM(CASE WHEN shift='afternoon' AND is_valid=1 THEN 1 ELSE 0 END) AS a_valid,
                SUM(CASE WHEN is_valid=0 AND checkout IS NOT NULL THEN 1 ELSE 0 END) AS invalid_done
             FROM {$t['logs']}
             WHERE user_id=%d AND work_date BETWEEN %s AND %s",
            $user_id, $start, $end
        ));

        // Lương hiện tại (config)
        $salary = $wpdb->get_row($wpdb->prepare(
            "SELECT base_salary, insurance_base, salary_coeff, dependents,
                    bhxh_rate, bhyt_rate, bhtn_rate, tax_rate, allowances
             FROM {$t['salary']} WHERE user_id=%d LIMIT 1",
            $user_id
        ));

        $base   = (float)($salary->base_salary   ?? 0);
        $ins    = (float)($salary->insurance_base ?? 0); // base đóng BH
        $ins    = $ins > 0 ? $ins : $base;               // fallback
        $coeff  = (float)($salary->salary_coeff  ?? 1);
        $deps   = (int)  ($salary->dependents    ?? 0);

        $bhxhR  = (float)($salary->bhxh_rate  ?? 8.0);
        $bhytR  = (float)($salary->bhyt_rate  ?? 1.5);
        $bhtnR  = (float)($salary->bhtn_rate  ?? 1.0);
        $taxR   = (float)($salary->tax_rate   ?? 0.0);

        // Phụ cấp: ưu tiên theo loại; nếu chưa có → fallback JSON cũ
        $allow_taxable = 0.0; $allow_nontax = 0.0; $allow_sum = 0.0;
        if (function_exists('ca_user_allowance_sums')) {
            list($allow_taxable, $allow_nontax) = ca_user_allowance_sums($user_id);
        }
        if (($allow_taxable + $allow_nontax) == 0 && !empty($salary->allowances) && function_exists('ca_json_allowance_sums')) {
            list($allow_taxable, $allow_nontax) = ca_json_allowance_sums($salary->allowances);
        }
        $allow_sum = $allow_taxable + $allow_nontax;

        // Lương theo công trong tháng
        $salary_by_days = ($base * $coeff) * ($std_days > 0 ? ($month_units / $std_days) : 0);

        // BH tính theo insurance_base
        $bhxh = $ins * $bhxhR / 100.0;
        $bhyt = $ins * $bhytR / 100.0;
        $bhtn = $ins * $bhtnR / 100.0;

        // Thu nhập chịu thuế cơ sở = lương theo công + phụ cấp CHỊU thuế
        $taxable_income_base = $salary_by_days + $allow_taxable;

        // Giảm trừ cá nhân & phụ thuộc
        $personal = function_exists('ca_tax_personal_deduction')   ? ca_tax_personal_deduction()   : 11000000;
        $per_dep  = function_exists('ca_tax_dependent_deduction') ? ca_tax_dependent_deduction() : 4400000;
        $deduct_common = $bhxh + $bhyt + $bhtn + $personal + ($deps * $per_dep);

        // Thu nhập tính thuế đơn giản hoá (nếu dùng tax_rate làm “effective rate”)
        $taxable_after_deduct = max(0, $taxable_income_base - $deduct_common);
        $tax = $taxable_after_deduct * ($taxR / 100.0);

        // Tổng thu nhập = lương theo công + (tất cả phụ cấp)
        $total_income = $salary_by_days + $allow_sum;
        // Tổng khấu trừ = BH + thuế
        $total_deduct = $bhxh + $bhyt + $bhtn + $tax;
        // Thực lĩnh
        $take_home    = $total_income - $total_deduct;

        wp_send_json_success([
            'month' => [
                'm' => $m, 'y' => $y,
                'start' => $start, 'end' => $end,
                'std_days' => $std_days
            ],
            'units' => ['month_units' => $month_units],
            'shifts' => [
                'morning_valid'   => intval($shiftStats->m_valid ?? 0),
                'afternoon_valid' => intval($shiftStats->a_valid ?? 0),
                'invalid_done'    => intval($shiftStats->invalid_done ?? 0),
            ],
            'trend' => [
                'labels' => $trend_labels,
                'units'  => $trend_units
            ],
            'salary' => [
                'base_salary'    => $base,
                'insurance_base' => $ins,
                'salary_coeff'   => $coeff,
                'dependents'     => $deps,
                'bhxh_rate'      => $bhxhR,
                'bhyt_rate'      => $bhytR,
                'bhtn_rate'      => $bhtnR,
                'tax_rate'       => $taxR,
                // dữ liệu phụ cấp (để hiển thị)
                'allow_taxable'   => $allow_taxable,
                'allow_nontax'    => $allow_nontax,
                'allow_sum'       => $allow_sum,
                'allowances_legacy_json' => $salary->allowances ?? '',
            ],
            'estimation' => [
                'salary_by_days' => $salary_by_days,
                'bhxh' => $bhxh, 'bhyt' => $bhyt, 'bhtn' => $bhtn,
                'personal_deduction'   => $personal,
                'dependent_deduction'  => $per_dep * $deps,
                'taxable_after_deduct' => $taxable_after_deduct,
                'tax'  => $tax,
                'total_income' => $total_income,
                'total_deduct' => $total_deduct,
                'take_home'    => $take_home,
            ]
        ]);
    }

    /** NEW: dữ liệu lịch chấm công theo tháng cho nhân sự */
    public function fetch_month() {
        check_ajax_referer('ca_attendance_nonce', 'nonce');
        ca_require_logged_in();

        if (!current_user_can('ca_attend')) {
            wp_send_json_error(['message' => 'Không có quyền.'], 403);
        }

        $user_id = get_current_user_id();
        $m = isset($_POST['m']) ? max(1, min(12, intval($_POST['m']))) : intval(wp_date('n'));
        $y = isset($_POST['y']) ? max(1970, intval($_POST['y']))      : intval(wp_date('Y'));

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));

        global $wpdb; $t = ca_tables();

        // Lấy logs trong khoảng
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT work_date, shift, checkin, checkout, is_valid
             FROM {$t['logs']}
             WHERE user_id=%d AND work_date BETWEEN %s AND %s
             ORDER BY work_date ASC",
            $user_id, $start, $end
        ));

        // Lấy nghỉ phép (nếu có bảng)
        $leaves = [];
        $leave_table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t['leave']));
        if ($leave_table_exists) {
            $lv = $wpdb->get_results($wpdb->prepare(
                "SELECT work_date, part, type
                 FROM {$t['leave']}
                 WHERE user_id=%d AND work_date BETWEEN %s AND %s",
                $user_id, $start, $end
            ));
            foreach ($lv as $r) {
                $d = $r->work_date;
                if (!isset($leaves[$d])) $leaves[$d] = [];
                $leaves[$d][] = ['part' => $r->part, 'type' => $r->type];
            }
        }

        // Gom dữ liệu theo ngày
        $days = [];
        foreach ($rows as $r) {
            $d = $r->work_date;
            if (!isset($days[$d])) $days[$d] = ['m'=>null,'a'=>null];
            $obj = [
                'in'  => $r->checkin,
                'out' => $r->checkout,
                'ok'  => intval($r->is_valid) ? 1 : 0,
            ];
            if ($r->shift === 'morning')   $days[$d]['m'] = $obj;
            if ($r->shift === 'afternoon') $days[$d]['a'] = $obj;
        }

        // Gắn nghỉ phép
        foreach ($leaves as $d => $arr) {
            if (!isset($days[$d])) $days[$d] = ['m'=>null,'a'=>null];
            $days[$d]['leave'] = $arr; // mảng {part,type}
        }

        wp_send_json_success([
            'month' => ['m'=>$m, 'y'=>$y, 'start'=>$start, 'end'=>$end],
            'days'  => $days,
            'today' => ca_today(),
        ]);
    }
}
new CA_Attendance_Logger();


