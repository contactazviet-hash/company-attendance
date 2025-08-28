<?php
class CA_Admin_Log {
    public function __construct() {
        add_action('admin_menu', [$this, 'menu']);

        // CRUD 1 bản ghi
        add_action('admin_post_ca_log_save',   [$this, 'handle_save']);
        add_action('admin_post_ca_log_delete', [$this, 'handle_delete']);

        // Backfill nhanh theo khoảng ngày
        add_action('admin_post_ca_log_quickfill', [$this, 'handle_quickfill']);
    }

    public function menu() {
        // Trang con dưới menu Chấm công
        add_submenu_page(
            'ca-attendance',
            __('Sửa nhật ký', 'company-attendance'),
            __('Sửa nhật ký', 'company-attendance'),
            'ca_manage_attendance',
            'ca-admin-logs',
            [$this, 'render']
        );
    }

    /* ---------------- RENDER PAGE ---------------- */
    public function render() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));

        global $wpdb; $t = ca_tables();

        // Bộ lọc
        $now = current_time('timestamp');
        $m = isset($_GET['m']) ? max(1, min(12, intval($_GET['m']))) : intval(wp_date('n', $now));
        $y = isset($_GET['y']) ? max(1970, intval($_GET['y']))       : intval(wp_date('Y', $now));
        $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));

        $users = get_users(['orderby'=>'display_name','fields'=>['ID','display_name']]);

        // Lấy log theo khoảng
        $sql = "
            SELECT l.*, u.display_name
            FROM {$t['logs']} l
            JOIN {$wpdb->users} u ON u.ID = l.user_id
            WHERE l.work_date BETWEEN %s AND %s
        ";
        $params = [$start, $end];
        if ($user_id) { $sql .= " AND l.user_id = %d "; $params[] = $user_id; }
        $sql .= " ORDER BY l.work_date DESC, u.display_name ASC, FIELD(l.shift,'morning','afternoon')";
        $logs = $wpdb->get_results($wpdb->prepare($sql, $params));

        // Chuyển biến sang template
        $filter_month = $m; $filter_year = $y; $filter_user = $user_id;
        include CA_PLUGIN_DIR . 'templates/admin-log-edit.php';
    }

    /* ---------------- HELPERS ---------------- */

    private function build_dt_mysql($date_ymd, $time_hm) {
        // time input dạng HH:MM hoặc rỗng
        $time_hm = trim((string)$time_hm);
        if ($time_hm === '') return null;
        // Chuẩn hoá hh:mm
        if (!preg_match('/^\d{1,2}:\d{2}$/', $time_hm)) return null;
        return $date_ymd . ' ' . $time_hm . ':00';
    }

    private function valid_mode_to_bool($mode, $work_date, $shift, $in, $out) {
        // 'auto' | '1' | '0'
        if ($mode === '1' || $mode === 1) return 1;
        if ($mode === '0' || $mode === 0) return 0;
        if (class_exists('CA_Attendance_Calculator')) {
            return (int) CA_Attendance_Calculator::evaluate_log_validity($work_date, $shift, $in, $out);
        }
        return 0;
    }

    private function month_locked_die_if_needed($ymd) {
        $y = intval(substr($ymd, 0, 4));
        $m = intval(substr($ymd, 5, 2));
        if (function_exists('ca_is_month_locked') && ca_is_month_locked($y, $m)) {
            wp_die(__('Tháng này đã bị khóa, không thể chỉnh sửa.', 'company-attendance'));
        }
    }

    private function redirect_back($extra = []) {
        $args = [
            'page' => 'ca-admin-logs',
        ];
        foreach (['m','y','user_id'] as $k) {
            if (isset($_POST[$k])) $args[$k] = sanitize_text_field($_POST[$k]);
            if (isset($_GET[$k]))  $args[$k] = sanitize_text_field($_GET[$k]);
        }
        $args = array_merge($args, $extra);
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    /* ---------------- SAVE ONE ---------------- */
    public function handle_save() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_log_save');

        global $wpdb; $t = ca_tables();

        $id       = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $user_id  = intval($_POST['user_id']);
        $work_date= sanitize_text_field($_POST['work_date']); // Y-m-d
        $shift    = $_POST['shift'] === 'afternoon' ? 'afternoon' : 'morning';
        $notes    = sanitize_text_field($_POST['notes'] ?? '');

        // Chặn thao tác tháng đã khoá
        $this->month_locked_die_if_needed($work_date);

        // Giờ vào/ra dạng HH:MM
        $checkin  = $this->build_dt_mysql($work_date, $_POST['checkin'] ?? '');
        $checkout = $this->build_dt_mysql($work_date, $_POST['checkout'] ?? '');

        $valid_mode = $_POST['valid_mode'] ?? 'auto';
        $is_valid   = $this->valid_mode_to_bool($valid_mode, $work_date, $shift, $checkin, $checkout);

        if ($id > 0) {
            // Update
            $wpdb->update($t['logs'], [
                'user_id'   => $user_id,
                'work_date' => $work_date,
                'shift'     => $shift,
                'checkin'   => $checkin,
                'checkout'  => $checkout,
                'is_valid'  => $is_valid,
                'notes'     => $notes,
            ], ['id'=>$id], ['%d','%s','%s','%s','%s','%d','%s'], ['%d']);
        } else {
            // Insert
            $wpdb->insert($t['logs'], [
                'user_id'   => $user_id,
                'work_date' => $work_date,
                'shift'     => $shift,
                'checkin'   => $checkin,
                'checkout'  => $checkout,
                'is_valid'  => $is_valid,
                'notes'     => $notes,
                'created_at'=> current_time('mysql'),
            ], ['%d','%s','%s','%s','%s','%d','%s','%s']);
        }

        // Cập nhật summary của ngày đó
        if (class_exists('CA_Attendance_Calculator')) {
            CA_Attendance_Calculator::update_summary_for($user_id, $work_date);
        }

        $this->redirect_back(['saved'=>1]);
    }

    /* ---------------- DELETE ONE ---------------- */
    public function handle_delete() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_log_delete');

        global $wpdb; $t = ca_tables();
        $id = intval($_GET['id'] ?? 0);

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['logs']} WHERE id=%d", $id));
        if ($row) {
            $this->month_locked_die_if_needed($row->work_date);
            $wpdb->delete($t['logs'], ['id'=>$id], ['%d']);
            if (class_exists('CA_Attendance_Calculator')) {
                CA_Attendance_Calculator::update_summary_for(intval($row->user_id), $row->work_date);
            }
        }
        $this->redirect_back(['deleted'=>1]);
    }

    /* ---------------- QUICK FILL RANGE ---------------- */
    public function handle_quickfill() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_log_quickfill');

        global $wpdb; $t = ca_tables();

        $uid   = intval($_POST['q_user_id']);
        $from  = sanitize_text_field($_POST['q_from'] ?? '');
        $to    = sanitize_text_field($_POST['q_to'] ?? '');
        $do_m  = isset($_POST['q_morning']) ? 1 : 0;
        $do_a  = isset($_POST['q_afternoon']) ? 1 : 0;
        $skip  = isset($_POST['q_skip_exist']) ? 1 : 0;

        if (!$uid || !$from || !$to || (!$do_m && !$do_a)) {
            $this->redirect_back(['err'=>1]);
        }

        // ca times
        $opts = ca_shift_options();
        $m_in  = ca_minutes_to_hhmm(($opts['morning']['start'] ?? 495) + 5);
        $m_out = ca_minutes_to_hhmm(($opts['morning']['end']   ?? 705) - 5);
        $a_in  = ca_minutes_to_hhmm(($opts['afternoon']['start'] ?? 780) + 5);
        $a_out = ca_minutes_to_hhmm(($opts['afternoon']['end']   ?? 1050)- 5);

        $cur = strtotime($from);
        $end = strtotime($to);
        $added = 0;
        while ($cur !== false && $cur <= $end) {
            $d = wp_date('Y-m-d', $cur);

            // Khóa tháng?
            $this->month_locked_die_if_needed($d);

            foreach (['morning','afternoon'] as $sh) {
                if ($sh==='morning' && !$do_m) continue;
                if ($sh==='afternoon' && !$do_a) continue;

                // tồn tại?
                if ($skip) {
                    $exists = $wpdb->get_var($wpdb->prepare(
                        "SELECT id FROM {$t['logs']} WHERE user_id=%d AND work_date=%s AND shift=%s LIMIT 1",
                        $uid, $d, $sh
                    ));
                    if ($exists) continue;
                }

                $in  = $sh==='morning' ? ($d.' '.$m_in.':00') : ($d.' '.$a_in.':00');
                $out = $sh==='morning' ? ($d.' '.$m_out.':00') : ($d.' '.$a_out.':00');

                $wpdb->insert($t['logs'], [
                    'user_id'   => $uid,
                    'work_date' => $d,
                    'shift'     => $sh,
                    'checkin'   => $in,
                    'checkout'  => $out,
                    'is_valid'  => 1,
                    'notes'     => 'Backfill',
                    'created_at'=> current_time('mysql'),
                ], ['%d','%s','%s','%s','%s','%d','%s','%s']);

                $added++;
            }

            // cập nhật summary cho ngày đó
            if (class_exists('CA_Attendance_Calculator')) {
                CA_Attendance_Calculator::update_summary_for($uid, $d);
            }

            $cur = strtotime('+1 day', $cur);
        }

        $this->redirect_back(['filled'=>$added]);
    }
}
new CA_Admin_Log();

