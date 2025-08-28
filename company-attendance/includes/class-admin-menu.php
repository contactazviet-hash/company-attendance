<?php
class CA_Admin_Menu {
    public function __construct() {
        add_action('admin_menu', [$this, 'register_menu']);

        // Handlers
        add_action('admin_post_ca_rebuild_summary',     [$this, 'handle_rebuild_summary']);
        add_action('admin_post_ca_save_salary',         [$this, 'handle_save_salary']);
        add_action('admin_post_ca_save_std',            [$this, 'handle_save_std_workdays']);
        add_action('admin_post_ca_export_payroll',      [$this, 'handle_export_payroll']);
        add_action('admin_post_ca_save_user_allowance', [$this, 'handle_save_user_allowance']); // phụ cấp nhân sự
    }

    /* ====================== HANDLERS ====================== */

    public function handle_rebuild_summary() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_rebuild_summary');

        global $wpdb; $t = ca_tables();

        $m = isset($_POST['m']) ? max(1, min(12, intval($_POST['m']))) : intval(wp_date('n'));
        $y = isset($_POST['y']) ? max(1970, intval($_POST['y']))       : intval(wp_date('Y'));
        $user_filter = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));

        if ($user_filter) {
            $pairs = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT user_id, work_date FROM {$t['logs']}
                 WHERE work_date BETWEEN %s AND %s AND user_id=%d",
                $start, $end, $user_filter
            ));
        } else {
            $pairs = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT user_id, work_date FROM {$t['logs']}
                 WHERE work_date BETWEEN %s AND %s",
                $start, $end
            ));
        }

        if (!empty($pairs) && class_exists('CA_Attendance_Calculator')) {
            foreach ($pairs as $p) {
                CA_Attendance_Calculator::update_summary_for((int)$p->user_id, $p->work_date);
            }
        }

        $redirect = add_query_arg([
            'page'     => 'ca-admin-summary',
            'm'        => $m, 'y' => $y,
            'user_id'  => $user_filter,
            'rebuilt'  => 1
        ], admin_url('admin.php'));
        wp_safe_redirect($redirect); exit;
    }

    /** Lưu cấu hình lương (không đụng cột allowances cũ) */
    public function handle_save_salary() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_save_salary');

        global $wpdb; $t = ca_tables();

        // migrate mềm
        $col_ins  = $wpdb->get_var("SHOW COLUMNS FROM {$t['salary']} LIKE 'insurance_base'");
        $col_dep  = $wpdb->get_var("SHOW COLUMNS FROM {$t['salary']} LIKE 'dependents'");
        if (!$col_ins) $wpdb->query("ALTER TABLE {$t['salary']} ADD COLUMN insurance_base DECIMAL(15,2) NOT NULL DEFAULT 0.00");
        if (!$col_dep) $wpdb->query("ALTER TABLE {$t['salary']} ADD COLUMN dependents SMALLINT NOT NULL DEFAULT 0");

        $user_ids       = (array)($_POST['user_id']        ?? []);
        $base_salary    = (array)($_POST['base_salary']    ?? []);
        $insurance_base = (array)($_POST['insurance_base'] ?? []);
        $salary_coeff   = (array)($_POST['salary_coeff']   ?? []);
        $dependents     = (array)($_POST['dependents']     ?? []);
        $bhxh_rate      = (array)($_POST['bhxh_rate']      ?? []);
        $bhyt_rate      = (array)($_POST['bhyt_rate']      ?? []);
        $bhtn_rate      = (array)($_POST['bhtn_rate']      ?? []);
        $tax_rate       = (array)($_POST['tax_rate']       ?? []);

        $money = function($v){
            if ($v === null) return 0.0;
            $v = trim((string)$v);
            $v = str_replace([' ', ','], '', $v);
            return (float)$v;
        };

        foreach ($user_ids as $i => $uid_raw) {
            $uid = intval($uid_raw); if ($uid <= 0) continue;

            $row = [
                'user_id'        => $uid,
                'base_salary'    => $money($base_salary[$i]    ?? 0),
                'insurance_base' => $money($insurance_base[$i] ?? 0),
                'salary_coeff'   => (float)($salary_coeff[$i]  ?? 1.000),
                'dependents'     => (int)  ($dependents[$i]    ?? 0),
                'bhxh_rate'      => (float)($bhxh_rate[$i]     ?? 8.00),
                'bhyt_rate'      => (float)($bhyt_rate[$i]     ?? 1.50),
                'bhtn_rate'      => (float)($bhtn_rate[$i]     ?? 1.00),
                'tax_rate'       => (float)($tax_rate[$i]      ?? 0.00),
            ];

            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT user_id FROM {$t['salary']} WHERE user_id=%d LIMIT 1", $uid
            ));
            if ($exists) {
                $wpdb->update($t['salary'], $row, ['user_id'=>$uid],
                    ['%d','%f','%f','%f','%d','%f','%f','%f','%f'], ['%d']);
            } else {
                $wpdb->insert($t['salary'], $row,
                    ['%d','%f','%f','%f','%d','%f','%f','%f','%f']);
            }
        }

        wp_safe_redirect(add_query_arg(['page'=>'ca-salary','saved'=>1], admin_url('admin.php'))); exit;
    }

    public function handle_save_std_workdays() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_save_std');
        ca_set_standard_workdays(intval($_POST['standard_days'] ?? 26));
        wp_safe_redirect(add_query_arg(['page'=>'ca-salary','std_saved'=>1], admin_url('admin.php'))); exit;
    }

    /** Xuất Excel (tôn trọng filter nhân sự) */
    public function handle_export_payroll() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_export_payroll');

        global $wpdb; $t = ca_tables();

        $m = isset($_POST['m']) ? max(1, min(12, intval($_POST['m']))) : intval(wp_date('n'));
        $y = isset($_POST['y']) ? max(1970, intval($_POST['y']))       : intval(wp_date('Y'));
        $user_filter = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));
        $std_days = ca_get_standard_workdays();

        $sql = "
            SELECT s.user_id, u.display_name,
                   SUM(s.work_units) AS total_units,
                   sc.base_salary, sc.salary_coeff,
                   sc.bhxh_rate, sc.bhyt_rate, sc.bhtn_rate, sc.tax_rate, sc.allowances
            FROM {$t['summary']} s
            JOIN {$wpdb->users} u ON u.ID = s.user_id
            LEFT JOIN {$t['salary']} sc ON sc.user_id = s.user_id
            WHERE s.work_date BETWEEN %s AND %s
        ";
        $params = [$start, $end];
        if ($user_filter) { $sql .= " AND s.user_id = %d "; $params[] = $user_filter; }
        $sql .= " GROUP BY s.user_id, u.display_name, sc.base_salary, sc.salary_coeff, sc.bhxh_rate, sc.bhyt_rate, sc.bhtn_rate, sc.tax_rate, sc.allowances
                  ORDER BY u.display_name ASC";

        $rows = $wpdb->get_results($wpdb->prepare($sql, $params));

        $suffix = '';
        if ($user_filter) {
            if ($ud = get_userdata($user_filter)) $suffix = '-'.sanitize_file_name($ud->display_name).'-#'.$user_filter;
        }
        $filename = sprintf('bang-luong-%02d-%04d%s.xls', $m, $y, $suffix);

        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        echo "\xEF\xBB\xBF";

        echo '<table border="1" cellspacing="0" cellpadding="4">';
        echo '<tr><th colspan="20" style="font-size:16px">BẢNG LƯƠNG NHÂN VIÊN - THÁNG '.$m.'/'.$y.'</th></tr>';
        echo '<tr><td colspan="20">Ngày công chuẩn: '.$std_days.'; Đơn vị: VND</td></tr>';
        echo '<tr>';
        echo '<th>#</th><th>Họ tên</th><th>ID</th><th>Ngày công</th>';
        echo '<th>Lương cơ bản</th><th>Hệ số</th><th>Lương theo công</th>';
        echo '<th>Phụ cấp (JSON)</th><th>Tổng phụ cấp</th>';
        echo '<th>BHXH (%)</th><th>BHYT (%)</th><th>BHTN (%)</th>';
        echo '<th>BHXH</th><th>BHYT</th><th>BHTN</th>';
        echo '<th>Thuế (%)</th><th>Thuế TNCN</th>';
        echo '<th>Tổng thu nhập</th><th>Tổng khấu trừ</th><th>Thực lĩnh</th>';
        echo '</tr>';

        $i=0;
        foreach ((array)$rows as $r) {
            $i++;
            $units     = (float) ($r->total_units ?: 0);
            $base      = (float) ($r->base_salary ?: 0);
            $coeff     = (float) ($r->salary_coeff ?: 1);
            $std       = $std_days > 0 ? $std_days : 26;
            $allow_sum = ca_sum_allowances($r->allowances);

            $salary_by_days = ($base * $coeff) * ($units / $std);

            $bhxh = $base * ((float)($r->bhxh_rate ?: 0) / 100.0);
            $bhyt = $base * ((float)($r->bhyt_rate ?: 0) / 100.0);
            $bhtn = $base * ((float)($r->bhtn_rate ?: 0) / 100.0);

            $taxable = max(0, $salary_by_days + $allow_sum - ($bhxh + $bhyt + $bhtn));
            $tax     = $taxable * ((float)($r->tax_rate ?: 0) / 100.0);

            $total_income = $salary_by_days + $allow_sum;
            $total_deduct = $bhxh + $bhyt + $bhtn + $tax;
            $take_home    = $total_income - $total_deduct;

            echo '<tr>';
            echo '<td>'.$i.'</td>';
            echo '<td>'.esc_html($r->display_name).'</td>';
            echo '<td>'.$r->user_id.'</td>';
            echo '<td>'.number_format($units,1).'</td>';
            echo '<td>'.ca_vnd($base).'</td>';
            echo '<td>'.number_format($coeff,3).'</td>';
            echo '<td>'.ca_vnd($salary_by_days).'</td>';
            echo '<td>'.esc_html($r->allowances).'</td>';
            echo '<td>'.ca_vnd($allow_sum).'</td>';
            echo '<td>'.(float)$r->bhxh_rate.'</td>';
            echo '<td>'.(float)$r->bhyt_rate.'</td>';
            echo '<td>'.(float)$r->bhtn_rate.'</td>';
            echo '<td>'.ca_vnd($bhxh).'</td>';
            echo '<td>'.ca_vnd($bhyt).'</td>';
            echo '<td>'.ca_vnd($bhtn).'</td>';
            echo '<td>'.(float)$r->tax_rate.'</td>';
            echo '<td>'.ca_vnd($tax).'</td>';
            echo '<td>'.ca_vnd($total_income).'</td>';
            echo '<td>'.ca_vnd($total_deduct).'</td>';
            echo '<td><strong>'.ca_vnd($take_home).'</strong></td>';
            echo '</tr>';
        }

        if ($i === 0) echo '<tr><td colspan="20">Không có dữ liệu trong khoảng lọc.</td></tr>';
        echo '</table>';
        exit;
    }

    /** Lưu phụ cấp nhân sự */
    public function handle_save_user_allowance() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_save_user_allowance');

        $uid = intval($_POST['user_id'] ?? 0);
        if ($uid <= 0 || !get_userdata($uid)) wp_die(__('User không hợp lệ.', 'company-attendance'));

        global $wpdb; $t = ca_tables();
        $enabled = isset($_POST['enabled']) && is_array($_POST['enabled']) ? $_POST['enabled'] : [];
        $amounts = isset($_POST['amount'])  && is_array($_POST['amount'])  ? $_POST['amount']  : [];

        // xoá cũ -> chèn mới
        $wpdb->delete($t['allow_user'], ['user_id'=>$uid], ['%d']);

        foreach ($amounts as $type_id => $val) {
            $type_id = intval($type_id);
            $amt = floatval(str_replace([',',' '],'',(string)$val));
            $en  = isset($enabled[$type_id]) ? 1 : 0;
            if ($type_id <= 0) continue;
            if ($en == 0 && $amt <= 0) continue;

            $wpdb->insert($t['allow_user'], [
                'user_id' => $uid,
                'type_id' => $type_id,
                'amount'  => $amt,
                'enabled' => $en,
            ], ['%d','%d','%f','%d']);
        }

        wp_safe_redirect(add_query_arg([
            'page'    => 'ca-allow-user',
            'user_id' => $uid,
            'saved'   => 1
        ], admin_url('admin.php'))); exit;
    }

    /* ====================== MENUS & RENDERS ====================== */

    public function register_menu() {
        // TOPLEVEL: Nhân sự
        add_menu_page(
            __('Chấm công','company-attendance'),
            __('Chấm công','company-attendance'),
            'ca_attend',
            'ca-attendance',
            [$this,'render_employee'],
            'dashicons-clock',
            3
        );

        // SUBMENUS: chỉ user được chỉ định (ca_manage_attendance)
        add_submenu_page(
            'ca-attendance',
            __('Bảng công (Admin)','company-attendance'),
            __('Bảng công (Admin)','company-attendance'),
            'ca_manage_attendance',
            'ca-admin-summary',
            [$this,'render_admin_summary']
        );

add_submenu_page(
    null,
    __('Cấu hình lương','company-attendance'),
    __('Cấu hình lương','company-attendance'),
    'ca_manage_attendance',
    'ca-salary',
    [$this,'render_salary']
);

        // Lưu ý: Trang "Phụ cấp nhân sự" dùng link cầu nối (không cần hiện trong menu)
        // slug: ca-allow-user  -> render_allow_user()
        add_submenu_page(
            null, __('Phụ cấp nhân sự','company-attendance'), __('Phụ cấp nhân sự','company-attendance'),
            'ca_manage_attendance', 'ca-allow-user', [$this,'render_allow_user']
        );
    }

    /** Trang nhân sự */
    public function render_employee() {
        if (!current_user_can('ca_attend')) wp_die(__('Bạn không có quyền truy cập.', 'company-attendance'));
        include CA_PLUGIN_DIR . 'templates/admin-employee.php';
    }

    /** Trang tổng hợp công cho Admin */
    public function render_admin_summary() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền truy cập.', 'company-attendance'));

        global $wpdb; $t = ca_tables();

        $now = current_time('timestamp');
        $m = isset($_GET['m']) ? max(1, min(12, intval($_GET['m']))) : intval( wp_date('n', $now) );
        $y = isset($_GET['y']) ? max(1970, intval($_GET['y']))      : intval( wp_date('Y', $now) );
        $user_filter = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));

        $users = get_users(['orderby'=>'display_name','fields'=>['ID','display_name']]);

        $sqlSumBase = "
            SELECT s.user_id, u.display_name, SUM(s.work_units) AS total_units
            FROM {$t['summary']} s
            JOIN {$wpdb->users} u ON u.ID = s.user_id
            WHERE s.work_date BETWEEN %s AND %s
        ";
        if ($user_filter) {
            $sqlSum = $sqlSumBase . " AND s.user_id = %d GROUP BY s.user_id, u.display_name ORDER BY u.display_name ASC";
            $summary = $wpdb->get_results($wpdb->prepare($sqlSum, $start, $end, $user_filter));
        } else {
            $sqlSum = $sqlSumBase . " GROUP BY s.user_id, u.display_name ORDER BY u.display_name ASC";
            $summary = $wpdb->get_results($wpdb->prepare($sqlSum, $start, $end));
        }

        $sqlLogsBase = "
            SELECT l.id, l.user_id, u.display_name, l.work_date, l.shift, l.checkin, l.checkout, l.is_valid
            FROM {$t['logs']} l
            JOIN {$wpdb->users} u ON u.ID = l.user_id
            WHERE l.work_date BETWEEN %s AND %s
        ";
        if ($user_filter) {
            $sql = $sqlLogsBase . " AND l.user_id = %d ORDER BY l.work_date DESC, u.display_name ASC, FIELD(l.shift,'morning','afternoon')";
            $logs = $wpdb->get_results($wpdb->prepare($sql, $start, $end, $user_filter));
        } else {
            $sql = $sqlLogsBase . " ORDER BY l.work_date DESC, u.display_name ASC, FIELD(l.shift,'morning','afternoon')";
            $logs = $wpdb->get_results($wpdb->prepare($sql, $start, $end));
        }

        $empty_summary_but_has_logs = $user_filter && empty($summary) && !empty($logs);

        $filter_month = $m; $filter_year = $y; $filter_user = $user_filter;
        include CA_PLUGIN_DIR . 'templates/admin-summary.php';
    }

    /** Trang cấu hình lương */
    public function render_salary() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền truy cập.', 'company-attendance'));

        global $wpdb; $t = ca_tables();
        $std_days = ca_get_standard_workdays();

        $has_ins  = $wpdb->get_var("SHOW COLUMNS FROM {$t['salary']} LIKE 'insurance_base'") ? true : false;
        $has_dep  = $wpdb->get_var("SHOW COLUMNS FROM {$t['salary']} LIKE 'dependents'") ? true : false;

        $select_cols = "u.ID as user_id, u.display_name,
                        sc.base_salary, sc.salary_coeff,
                        sc.bhxh_rate, sc.bhyt_rate, sc.bhtn_rate, sc.tax_rate";
        if ($has_ins) $select_cols .= ", sc.insurance_base";
        if ($has_dep) $select_cols .= ", sc.dependents";

        $rows = $wpdb->get_results("
            SELECT {$select_cols}
            FROM {$wpdb->users} u
            LEFT JOIN {$t['salary']} sc ON sc.user_id = u.ID
            ORDER BY u.display_name ASC
        ");

        $fmt_money = function($v){
            if ($v === null || $v === '') return '';
            $s = (string)$v;
            if (is_numeric($s)) $s = rtrim(rtrim($s, '0'), '.');
            return $s;
        };

        $has_allow_helpers = function_exists('ca_user_allowance_sums');

        echo '<div class="wrap ca-salary-wrap"><h1>'.esc_html__('Cấu hình lương & khấu trừ','company-attendance').'</h1>';

        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="ca-std-form">';
        wp_nonce_field('ca_save_std');
        echo '<input type="hidden" name="action" value="ca_save_std" />';
        echo '<label>Số ngày công chuẩn/tháng: <input class="ca-input-small" type="number" min="1" max="31" name="standard_days" value="'.esc_attr($std_days).'" /></label>';
        echo '<button class="button">'.esc_html__('Lưu ngày công chuẩn','company-attendance').'</button>';
        echo '</form>';

        if (isset($_GET['saved']))     echo '<div class="notice notice-success is-dismissible"><p>Đã lưu cấu hình lương.</p></div>';
        if (isset($_GET['std_saved'])) echo '<div class="notice notice-success is-dismissible"><p>Đã cập nhật ngày công chuẩn.</p></div>';

        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('ca_save_salary');
        echo '<input type="hidden" name="action" value="ca_save_salary" />';

        echo '<table class="wp-list-table widefat fixed striped ca-salary-table">';
        echo '<thead><tr>
                <th class="col-user">Nhân sự</th>
                <th class="col-num">Lương cơ bản</th>';
        if ($has_ins) echo '<th class="col-num">Lương đóng BH</th>';
        echo   '<th class="col-sm">Hệ số</th>';
        if ($has_dep) echo '<th class="col-sm">Phụ thuộc</th>';
        echo   '<th class="col-sm">BHXH %</th>
                <th class="col-sm">BHYT %</th>
                <th class="col-sm">BHTN %</th>
                <th class="col-sm">Thuế %</th>
                <th class="col-allow">Phụ cấp</th>
              </tr></thead><tbody>';

        foreach ($rows as $r) {
            $allow_sum = 0;
            if ($has_allow_helpers) {
                [$taxable, $nontax] = ca_user_allowance_sums((int)$r->user_id);
                $allow_sum = $taxable + $nontax;
            }

            echo '<tr>';
            echo '<td>'.esc_html($r->display_name).' (#'.$r->user_id.')';
            echo '<input type="hidden" name="user_id[]" value="'.intval($r->user_id).'" /></td>';

            echo '<td><input class="ca-input-money" type="text" name="base_salary[]" value="'.
                  esc_attr($fmt_money($r->base_salary)).'" placeholder="VD: 8000000" /></td>';

            if ($has_ins) {
                echo '<td><input class="ca-input-money" type="text" name="insurance_base[]" value="'.
                      esc_attr($fmt_money($r->insurance_base ?? '')).'" placeholder="VD: 8000000" /></td>';
            }

            echo '<td><input class="ca-input-small" type="number" step="0.001" name="salary_coeff[]" value="'.
                  esc_attr($r->salary_coeff ?: 1).'" /></td>';

            if ($has_dep) {
                echo '<td><input class="ca-input-small" type="number" step="1" min="0" name="dependents[]" value="'.
                      esc_attr($r->dependents ?? 0).'" /></td>';
            }

            echo '<td><input class="ca-input-small" type="number" step="0.01" name="bhxh_rate[]" value="'.esc_attr($r->bhxh_rate  ?? 8.00).'" /></td>';
            echo '<td><input class="ca-input-small" type="number" step="0.01" name="bhyt_rate[]" value="'.esc_attr($r->bhyt_rate  ?? 1.50).'" /></td>';
            echo '<td><input class="ca-input-small" type="number" step="0.01" name="bhtn_rate[]" value="'.esc_attr($r->bhtn_rate  ?? 1.00).'" /></td>';
            echo '<td><input class="ca-input-small" type="number" step="0.01" name="tax_rate[]"  value="'.esc_attr($r->tax_rate   ?? 0.00).'" /></td>';

            $link_allow = admin_url('admin.php?page=ca-allow-user&user_id='.intval($r->user_id));
            echo '<td>';
            if ($has_allow_helpers) {
                echo '<div><strong>Tổng:</strong> '.ca_vnd($allow_sum).' đ</div>';
            } else {
                echo '<div class="description">Quản lý tại menu “Phụ cấp nhân sự”.</div>';
            }
            echo '<a class="button button-small" href="'.esc_url($link_allow).'">Sửa phụ cấp</a>';
            echo '</td>';

            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '<p><button class="button button-primary">Lưu cấu hình lương</button></p>';
        echo '</form></div>';
    }

    /** Trang “cầu nối” phụ cấp nhân sự (không hiện menu) */
    public function render_allow_user() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền truy cập.', 'company-attendance'));

        $uid = intval($_GET['user_id'] ?? 0);
        $user = $uid ? get_userdata($uid) : null;
        if (!$user) {
            echo '<div class="wrap"><h1>Phụ cấp nhân sự</h1><div class="notice notice-error"><p>User not found.</p></div></div>';
            return;
        }

        global $wpdb; $t = ca_tables();
        $types = function_exists('ca_get_allowance_types') ? ca_get_allowance_types(true) : [];
        if (empty($types)) {
            echo '<div class="wrap"><h1>Phụ cấp nhân sự</h1><div class="notice notice-warning"><p>Chưa có loại phụ cấp. Vui lòng cấu hình trước.</p></div></div>';
            return;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT type_id, amount, enabled FROM {$t['allow_user']} WHERE user_id=%d", $uid
        ));
        $map = [];
        foreach ($rows as $r) { $map[intval($r->type_id)] = $r; }

        echo '<div class="wrap"><h1>Phụ cấp nhân sự: '.esc_html($user->display_name).' (#'.$uid.')</h1>';

        if (isset($_GET['saved'])) echo '<div class="notice notice-success is-dismissible"><p>Đã lưu phụ cấp.</p></div>';

        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('ca_save_user_allowance');
        echo '<input type="hidden" name="action" value="ca_save_user_allowance" />';
        echo '<input type="hidden" name="user_id" value="'.intval($uid).'" />';

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>
                <th>Loại phụ cấp</th>
                <th>Tính thuế?</th>
                <th>Số tiền (VND)</th>
                <th>Bật</th>
              </tr></thead><tbody>';

        foreach ($types as $tp) {
            $cur = $map[intval($tp->id)] ?? null;
            $amt = $cur ? (float)$cur->amount : 0;
            $en  = $cur ? (int)$cur->enabled : 0;

            echo '<tr>';
            echo '<td>'.esc_html($tp->name).'</td>';
            echo '<td>'.(intval($tp->taxable) ? 'Có' : 'Không').'</td>';
            echo '<td><input type="text" name="amount['.intval($tp->id).']" value="'.
                  esc_attr($amt ? rtrim(rtrim((string)$amt,'0'),'.') : '').'" placeholder="VD: 500000" /></td>';
            echo '<td><label><input type="checkbox" name="enabled['.intval($tp->id).']" value="1" '.checked($en,1,false).' /> Bật</label></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '<p><button class="button button-primary">Lưu phụ cấp</button> ';
        echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=ca-salary')).'">Quay lại cấu hình lương</a></p>';
        echo '</form></div>';
    }
}
new CA_Admin_Menu();

