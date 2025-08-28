<?php
if (!defined('ABSPATH')) exit;

/**
 * CA_Tasks — quản lý Công việc (Tasks) cho plugin Company Attendance
 * ĐÃ TÍCH HỢP:
 * - Menu + Router (Danh sách, Bảng, Lịch, Của tôi, Thường xuyên)
 * - Enqueue assets theo view
 * - CRUD công việc, giao việc, đổi trạng thái, xóa
 * - Checklist (thêm / toggle / sắp xếp)
 * - Bình luận
 * - AJAX đổi trạng thái nhanh
 * - Việc Thường Xuyên (liệt kê / lưu / bật-tắt / xoá / spawn theo ngày + cron hằng ngày)
 * - Shim/Adapter cho template cũ (get_checklists)
 * - Bootstrap tự khởi tạo nếu main plugin chưa làm
 */

/* Fallback constants nếu file chính chưa define */
if (!defined('CA_PLUGIN_PATH')) {
    define('CA_PLUGIN_PATH', rtrim(dirname(__FILE__, 3), '/\\') . '/');
}
if (!defined('CA_PLUGIN_URL')) {
    $main_file = rtrim(dirname(__FILE__, 3), '/\\') . '/company-attendance.php';
    define('CA_PLUGIN_URL', file_exists($main_file) ? plugin_dir_url($main_file)
        : plugins_url('/' . basename(rtrim(dirname(__FILE__, 3), '/\\')) . '/'));
}

class CA_Tasks {

    public function __construct() {
        /* Menu & Router */
        add_action('admin_menu',            [$this, 'register_menus'], 20);
        add_filter('submenu_file',          [$this, 'highlight_parent_submenu'], 10, 2);

        /* Assets */
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);

        /* CRUD & status */
        add_action('admin_post_ca_task_save',         [$this, 'handle_save_task']);
        add_action('admin_post_nopriv_ca_task_save',  [$this, 'block_nopriv']);
        add_action('admin_post_ca_task_status',       [$this, 'handle_status_change']);
        add_action('admin_post_ca_task_assign',       [$this, 'handle_assign']);
        add_action('admin_post_ca_task_delete',       [$this, 'handle_task_delete']);

        /* Checklist */
        add_action('admin_post_ca_task_check_add',     [$this, 'handle_check_add']);
        add_action('admin_post_ca_task_check_toggle',  [$this, 'handle_check_toggle']);
        add_action('admin_post_ca_task_check_move',    [$this, 'handle_check_move']);

        /* Comments */
        add_action('admin_post_ca_task_comment',       [$this, 'handle_comment_add']);

        /* AJAX quick status */
        add_action('wp_ajax_ca_task_quick_status',     [$this, 'ajax_quick_status']);

        /* Recurring */
        add_action('admin_post_ca_recurring_save',     [$this, 'handle_recurring_save']);
        add_action('admin_post_ca_recurring_toggle',   [$this, 'handle_recurring_toggle']);
        add_action('admin_post_ca_recurring_delete',   [$this, 'handle_recurring_delete']);
        add_action('admin_post_ca_recurring_spawn',    [$this, 'handle_recurring_spawn_today']);
        add_action('ca_tasks_recurring_spawn',         [$this, 'cron_spawn_recurring']); // daily
    }

    public function block_nopriv() { wp_die(__('Bạn cần đăng nhập.', 'company-attendance')); }

    /* ===================== MENU & ROUTER ===================== */

    public function register_menus() {
        // Capability: đảm bảo admin thấy menu. Có thể filter sau.
        $cap = apply_filters('ca_tasks_menu_cap', 'manage_options');

        // A) top-level fallback (đảm bảo xuất hiện)
        add_menu_page(
            __('Công việc', 'company-attendance'),
            __('Công việc', 'company-attendance'),
            $cap,
            'ca-tasks',
            [$this, 'render_router'],
            'dashicons-clipboard',
            56
        );

        // B) nếu có parent “Chấm công” thì gắn submenu vào đó và ẩn top-level
        $parent_candidates = ['ca-attendance','company-attendance','attendance','ca-root'];
        $parent = null;
        global $admin_page_hooks;
        foreach ($parent_candidates as $cand) {
            if (isset($admin_page_hooks[$cand])) { $parent = $cand; break; }
        }
        if ($parent) {
            add_submenu_page(
                $parent,
                __('Công việc', 'company-attendance'),
                __('Công việc', 'company-attendance'),
                $cap,
                'ca-tasks',
                [$this, 'render_router'],
                30
            );
            add_action('admin_menu', function () {
                remove_menu_page('ca-tasks');
            }, 99);
        }
    }

    public function highlight_parent_submenu($submenu_file, $parent_file) {
        $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
        if (in_array($page, ['ca-tasks-board','ca-tasks-calendar','ca-my-tasks'], true)) {
            return 'ca-tasks';
        }
        return $submenu_file;
    }

    public function render_router() {
        if (!current_user_can('administrator') && !current_user_can('manage_options') && !current_user_can('ca_attend')) {
            wp_die(__('Bạn không có quyền.', 'company-attendance'));
        }
        $view   = isset($_GET['view']) ? sanitize_key($_GET['view']) : 'list';
        $tpldir = trailingslashit(CA_PLUGIN_PATH . 'templates/');

        // Tabs
        $tabs = [
            'list'     => __('Danh sách', 'company-attendance'),
            'board'    => __('Bảng',      'company-attendance'),
            'calendar' => __('Lịch',      'company-attendance'),
            'my'       => __('Của tôi',   'company-attendance'),
        ];
        if ($this->can_manage()) $tabs['recurring'] = __('Thường xuyên', 'company-attendance');

        echo '<h2 class="nav-tab-wrapper">';
        foreach ($tabs as $k => $label) {
            $url = add_query_arg(['page'=>'ca-tasks','view'=>$k], admin_url('admin.php'));
            $cls = ($view === $k) ? 'nav-tab nav-tab-active' : 'nav-tab';
            echo '<a class="'.esc_attr($cls).'" href="'.esc_url($url).'">'.esc_html($label).'</a>';
        }
        echo '</h2>';

        switch ($view) {
            case 'board':     $file = $tpldir.'tasks-board.php';     break;
            case 'calendar':  $file = $tpldir.'tasks-calendar.php';  break;
            case 'my':        $file = $tpldir.'tasks-my.php';        break;
            case 'recurring': $file = $this->can_manage() ? $tpldir.'tasks-recurring.php' : ''; break;
            case 'view':
            case 'detail':    $file = $tpldir.'tasks-view.php';      break;
            case 'list':
            default:          $file = $tpldir.'tasks-list.php';      break;
        }
        if (!$file || !file_exists($file)) {
            echo '<div class="ca-card"><p>'.esc_html__('Chưa có template cho view này.', 'company-attendance').'</p></div>';
            return;
        }
        require $file;
    }

    /* ===================== PERMISSIONS ===================== */

    public static function can_manage()     { return current_user_can('administrator') || current_user_can('manage_options') || current_user_can('ca_tasks_manage') || current_user_can('ca_tasks_assign') || current_user_can('ca_tasks_view_all'); }
    public static function can_approve()    { return current_user_can('administrator') || current_user_can('manage_options') || current_user_can('ca_tasks_approve'); }
    public static function can_create_own() { return current_user_can('administrator') || current_user_can('manage_options') || current_user_can('ca_tasks_create_own'); }

    /* ===================== DB HELPERS ===================== */

    private function table_names() {
        global $wpdb;
        return [
            'tasks'     => $wpdb->prefix.'ca_tasks',
            'assign'    => $wpdb->prefix.'ca_task_assignees',
            'check'     => $wpdb->prefix.'ca_task_checklists',
            'comments'  => $wpdb->prefix.'ca_task_comments',
            'activity'  => $wpdb->prefix.'ca_task_activity',
            'recurring' => $wpdb->prefix.'ca_task_recurring',
        ];
    }
    private function table_exists($table) {
        global $wpdb;
        return (bool)$wpdb->get_var( $wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table)) );
    }
    private function table_columns($table) {
        global $wpdb;
        $cols = $wpdb->get_col( $wpdb->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s", $table) );
        return $cols ? array_map('strval', $cols) : [];
    }
    private function column_exists(string $table, string $column): bool {
        return in_array($column, $this->table_columns($table), true);
    }
    private function pk_name($table_tasks) {
        if ($this->column_exists($table_tasks,'id')) return 'id';
        if ($this->column_exists($table_tasks,'task_id')) return 'task_id';
        return 'id';
    }

    /* ===================== ASSETS ===================== */

    public function enqueue_admin_assets($hook = '') {
        if (empty($_GET['page']) || $_GET['page'] !== 'ca-tasks') return;
        $view = isset($_GET['view']) ? sanitize_key($_GET['view']) : 'list';
        $ver  = function($rel){ $p = CA_PLUGIN_PATH . ltrim($rel,'/'); return file_exists($p) ? filemtime($p) : '1.0.0'; };

        wp_enqueue_style('ca-tasks', CA_PLUGIN_URL.'assets/css/ca-tasks.css', [], $ver('assets/css/ca-tasks.css'));

        if ($view === 'board') {
            wp_enqueue_style('ca-tasks-board', CA_PLUGIN_URL.'assets/css/ca-tasks-board.css', ['ca-tasks'], $ver('assets/css/ca-tasks-board.css'));
            wp_enqueue_script('ca-tasks-board', CA_PLUGIN_URL.'assets/js/ca-tasks-board.js', ['jquery'], $ver('assets/js/ca-tasks-board.js'), true);
            wp_localize_script('ca-tasks-board', 'CATasksBoard', [
                'ajax'  => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('ca_task_nonce'),
                'i18n'  => ['moving'=>__('Đang cập nhật...','company-attendance'),'error'=>__('Không thể cập nhật.','company-attendance')],
            ]);
        }
        if ($view === 'calendar') {
            wp_enqueue_style('ca-tasks-calendar', CA_PLUGIN_URL.'assets/css/ca-tasks-calendar.css', ['ca-tasks'], $ver('assets/css/ca-tasks-calendar.css'));
            wp_enqueue_script('ca-tasks-calendar', CA_PLUGIN_URL.'assets/js/ca-tasks-calendar.js', [], $ver('assets/js/ca-tasks-calendar.js'), true);
        }
    }

    /* ===================== DATA FETCHERS ===================== */

    private function get_task($task_id) {
        global $wpdb; $t = $this->table_names();
        $task_id = absint($task_id);
        if (!$task_id) return null;

        $pk   = $this->pk_name($t['tasks']);
        $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['tasks']} WHERE {$pk}=%d LIMIT 1", $task_id));
        if (!$task) return null;
        if ($pk !== 'id' && !isset($task->id) && isset($task->{$pk})) $task->id = (int)$task->{$pk};

        // Gắn assignees (fallback tên bảng)
        $assign_tbl = $t['assign'];
        if (!$this->table_exists($assign_tbl)) {
            foreach ([$wpdb->prefix.'ca_tasks_assignees', $wpdb->prefix.'ca_task_assign', $wpdb->prefix.'ca_tasks_assign'] as $cand) {
                if ($this->table_exists($cand)) { $assign_tbl = $cand; break; }
            }
        }
        if ($this->table_exists($assign_tbl)) {
            $names = $wpdb->get_col($wpdb->prepare(
                "SELECT u.display_name FROM {$assign_tbl} a JOIN {$wpdb->users} u ON u.ID=a.user_id WHERE a.task_id=%d ORDER BY u.display_name ASC",
                (int)$task->id
            ));
            $task->assignees = $names ? implode(', ', $names) : '';
        }
        return $task;
    }

    /* adapter cho template cũ */
    public function get_checklists($task_id) { return $this->get_task_checklists((int)$task_id); }

    public function get_assignees(int $task_id): array {
        global $wpdb; $t = $this->table_names();
        return (array)$wpdb->get_col($wpdb->prepare("SELECT user_id FROM {$t['assign']} WHERE task_id=%d", $task_id));
    }
    public function get_task_checklists(int $task_id): array {
        global $wpdb; $t = $this->table_names();
        return (array)$wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$t['check']} WHERE task_id=%d ORDER BY sort_order, id", $task_id)
        );
    }
    public function get_comments(int $task_id): array {
        global $wpdb; $t = $this->table_names();
        return (array)$wpdb->get_results(
            $wpdb->prepare("
                SELECT c.*, u.display_name 
                  FROM {$t['comments']} c
             LEFT JOIN {$wpdb->users} u ON u.ID=c.user_id
                 WHERE c.task_id=%d
              ORDER BY c.id ASC
            ", $task_id)
        );
    }
    public static function get_users_for_assign() {
        $roles = apply_filters('ca_tasks_assign_roles', ['administrator','editor','author','contributor','employee']);
        return get_users(['role__in'=>$roles,'orderby'=>'display_name','order'=>'ASC']);
    }

    public static function fetch_tasks($args = []) {
        global $wpdb;
        $t_tasks  = $wpdb->prefix.'ca_tasks';
        $t_assign = $wpdb->prefix.'ca_task_assignees';

        $where  = ['1=1'];
        $params = [];

        // Quyền xem
        $can_view_all = current_user_can('administrator') || current_user_can('manage_options') || current_user_can('ca_tasks_view_all');
        if (!$can_view_all) {
            $viewer = get_current_user_id();
            $where[] = "(EXISTS (SELECT 1 FROM $t_assign a2 WHERE a2.task_id=t.id AND a2.user_id=%d)
                      OR (t.created_by=%d AND t.status='pending_approval'))";
            $params[] = $viewer; $params[] = $viewer;
        }

        if (!empty($args['status']) && $args['status'] !== 'all') { $where[] = "t.status=%s"; $params[] = $args['status']; }
        if (!empty($args['assignee'])) { $where[] = "EXISTS (SELECT 1 FROM $t_assign a WHERE a.task_id=t.id AND a.user_id=%d)"; $params[] = absint($args['assignee']); }
        if (!empty($args['from'])) { $where[] = "(t.start_at IS NOT NULL AND t.start_at >= %s)"; $params[] = $args['from']; }
        if (!empty($args['to']))   { $where[] = "(t.due_at   IS NOT NULL AND t.due_at   <= %s)"; $params[] = $args['to']; }

        $page  = max(1, (int)($args['paged'] ?? 1));
        $pp    = min(100, max(5, (int)($args['per_page'] ?? 20)));
        $off   = ($page - 1) * $pp;

        $order_by = "ORDER BY COALESCE(t.due_at, t.start_at) IS NULL,
                             COALESCE(t.due_at, t.start_at) ASC,
                             t.priority DESC, t.id DESC";

        $sql_count = "SELECT COUNT(*) FROM $t_tasks t WHERE ".implode(' AND ', $where);
        $total = (int)$wpdb->get_var($wpdb->prepare($sql_count, $params));

        $sql = "SELECT t.*,
                (SELECT GROUP_CONCAT(u.display_name SEPARATOR ', ')
                   FROM $t_assign a JOIN {$wpdb->users} u ON u.ID=a.user_id
                  WHERE a.task_id=t.id) AS assignees
                FROM $t_tasks t
                WHERE ".implode(' AND ', $where)."
                $order_by
                LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($params, [$pp, $off])));

        return ['items'=>$rows, 'total'=>$total, 'paged'=>$page, 'per_page'=>$pp];
    }

    /* ===================== CRUD ===================== */

    public function handle_save_task() {
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'ca_task_nonce')) wp_die(__('Nonce không hợp lệ.', 'company-attendance'));

        $current    = get_current_user_id();
        $is_manager = $this->can_manage();
        $may_create = $this->can_create_own();
        if (!$is_manager && !$may_create) wp_die(__('Bạn không có quyền tạo/sửa công việc.', 'company-attendance'));

        global $wpdb; $t = $this->table_names();

        $task_id  = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        $title    = isset($_POST['title']) ? wp_strip_all_tags($_POST['title']) : '';
        $content  = isset($_POST['content']) ? wp_kses_post($_POST['content']) : '';
        $priority = isset($_POST['priority']) ? sanitize_key($_POST['priority']) : 'normal';
        $start_at = isset($_POST['start_at']) ? sanitize_text_field($_POST['start_at']) : '';
        $due_at   = isset($_POST['due_at'])   ? sanitize_text_field($_POST['due_at'])   : '';
        $start_at = $start_at ? date('Y-m-d H:i:s', strtotime($start_at)) : null;
        $due_at   = $due_at   ? date('Y-m-d H:i:s', strtotime($due_at))   : null;

        $assignees = [];
        if ($is_manager && isset($_POST['assignees']) && is_array($_POST['assignees'])) {
            $assignees = array_values(array_unique(array_filter(array_map('absint', $_POST['assignees']))));
        }

        if ($task_id) {
            $pk   = $this->pk_name($t['tasks']);
            $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['tasks']} WHERE {$pk}=%d", $task_id));
            if (!$task) wp_die(__('Không tìm thấy công việc.', 'company-attendance'));
            if (!$is_manager && ((int)$task->created_by !== $current || $task->status !== 'pending_approval')) {
                wp_die(__('Bạn không có quyền sửa công việc này.', 'company-attendance'));
            }

            $wpdb->update($t['tasks'], [
                'title'     => $title,
                'content'   => $content,
                'priority'  => in_array($priority, ['low','normal','high','urgent'], true) ? $priority : 'normal',
                'start_at'  => $start_at,
                'due_at'    => $due_at,
                'updated_at'=> current_time('mysql'),
            ], [$pk=>$task_id]);

            if ($is_manager) $this->save_assignees($task_id, $assignees);

            $redirect_to = !empty($_POST['_redirect']) ? esc_url_raw($_POST['_redirect'])
                : add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'));
            wp_safe_redirect($redirect_to); exit;

        } else {
            $status = $is_manager ? 'todo' : 'pending_approval';
            $wpdb->insert($t['tasks'], [
                'title'      => $title,
                'content'    => $content,
                'priority'   => in_array($priority, ['low','normal','high','urgent'], true) ? $priority : 'normal',
                'status'     => $status,
                'start_at'   => $start_at,
                'due_at'     => $due_at,
                'created_by' => $current,
                'is_employee_proposed' => $is_manager ? 0 : 1,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ]);
            $new_id = (int)$wpdb->insert_id;

            if ($is_manager) $this->save_assignees($new_id, $assignees);

            $redirect_to = !empty($_POST['_redirect']) ? esc_url_raw($_POST['_redirect'])
                : add_query_arg(['page'=>'ca-tasks','view'=> ($is_manager ? 'list' : 'my')], admin_url('admin.php'));
            wp_safe_redirect($redirect_to); exit;
        }
    }

    private function save_assignees($task_id, $assignees) {
        global $wpdb; $t = $this->table_names();
        $task_id = (int)$task_id;
        $wpdb->delete($t['assign'], ['task_id'=>$task_id]);
        foreach ((array)$assignees as $uid) {
            $wpdb->insert($t['assign'], [
                'task_id'     => $task_id,
                'user_id'     => (int)$uid,
                'assigned_by' => get_current_user_id(),
                'assigned_at' => current_time('mysql'),
            ]);
        }
    }

    public function handle_assign() {
        if (!current_user_can('ca_tasks_assign') && !current_user_can('administrator') && !current_user_can('manage_options')) wp_die(__('Bạn không có quyền giao việc.', 'company-attendance'));
        check_admin_referer('ca_task_nonce');
        $task_id   = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        $assignees = isset($_POST['assignees']) && is_array($_POST['assignees']) ? array_map('absint', $_POST['assignees']) : [];
        if (!$task_id) wp_die(__('Thiếu task_id', 'company-attendance'));
        $this->save_assignees($task_id, $assignees);
        $redir = !empty($_POST['_redirect']) ? esc_url_raw($_POST['_redirect'])
            : add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'));
        wp_safe_redirect($redir); exit;
    }

    public function handle_status_change() {
        $current = get_current_user_id();
        check_admin_referer('ca_task_nonce');

        $task_id = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        $new     = isset($_POST['new_status']) ? sanitize_key($_POST['new_status']) : '';
        if (!$task_id || !$new) wp_die(__('Thiếu tham số.', 'company-attendance'));

        global $wpdb; $t = $this->table_names();
        $pk   = $this->pk_name($t['tasks']);
        $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['tasks']} WHERE {$pk}=%d", $task_id));
        if (!$task) wp_die(__('Không tìm thấy công việc.', 'company-attendance'));

        $is_manager  = $this->can_manage();
        $is_assignee = (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t['assign']} WHERE task_id=%d AND user_id=%d", $task_id, $current));
        $is_creator  = ((int)$task->created_by === $current);

        $allowed = ['todo','in_progress','done','on_hold','canceled'];

        if ($new === 'approve' || $new === 'reject') {
            if (!$this->can_approve()) wp_die(__('Bạn không có quyền duyệt.', 'company-attendance'));
            if ($task->status !== 'pending_approval') wp_die(__('Trạng thái không hợp lệ.', 'company-attendance'));

            $approved_status = ($new === 'approve' ? 'todo' : 'canceled');
            $wpdb->update($t['tasks'], [
                'status'      => $approved_status,
                'approved_by' => $current,
                'approved_at' => current_time('mysql'),
                'updated_at'  => current_time('mysql'),
            ], [$pk=>$task_id]);

            if ($new === 'approve') {
                $has_assignee = (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t['assign']} WHERE task_id=%d LIMIT 1", $task_id));
                if (!$has_assignee && !empty($task->created_by)) {
                    $wpdb->insert($t['assign'], [
                        'task_id'     => $task_id,
                        'user_id'     => (int)$task->created_by,
                        'assigned_by' => $current,
                        'assigned_at' => current_time('mysql'),
                    ]);
                }
            }
        } else {
            if (!in_array($new, $allowed, true)) wp_die(__('Trạng thái không hợp lệ.', 'company-attendance'));
            if ($task->status === 'pending_approval') wp_die(__('Công việc đang chờ duyệt.', 'company-attendance'));

            if (!$is_manager) {
                $permitted = $is_assignee || ($is_creator && in_array($new, ['in_progress','done','on_hold'], true));
                if (!$permitted) wp_die(__('Bạn không có quyền đổi trạng thái.', 'company-attendance'));
            }

            if ($new === 'done') {
                $total_ck = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['check']} WHERE task_id=%d", $task_id));
                if ($total_ck > 0) {
                    $undone = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['check']} WHERE task_id=%d AND (is_done=0 OR is_done IS NULL)", $task_id));
                    if ($undone > 0) wp_die(__('Không thể hoàn thành: Checklist chưa đạt 100%.', 'company-attendance'));
                }
            }

            $update = ['status'=>$new, 'updated_at'=>current_time('mysql')];
            if ($new === 'in_progress' && empty($task->actual_start_at) && $this->column_exists($t['tasks'],'actual_start_at')) {
                $update['actual_start_at'] = current_time('mysql');
            }
            if ($new === 'done' && $this->column_exists($t['tasks'],'end_at')) {
                $update['end_at'] = current_time('mysql');
            }
            $wpdb->update($t['tasks'], $update, [$pk=>$task_id]);
        }

        $redir = !empty($_POST['_redirect']) ? esc_url_raw($_POST['_redirect']) : admin_url('admin.php?page=ca-tasks');
        wp_safe_redirect($redir); exit;
    }

    public function handle_task_delete() {
        if (!current_user_can('administrator') && !current_user_can('manage_options')) wp_die(__('Bạn không có quyền xóa công việc.', 'company-attendance'));
        $task_id = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        if (!$task_id) wp_die(__('Thiếu task_id', 'company-attendance'));
        check_admin_referer('ca_task_delete_'.$task_id);

        global $wpdb; $t = $this->table_names();
        $pk = $this->pk_name($t['tasks']);
        $wpdb->delete($t['comments'], ['task_id'=>$task_id]);
        $wpdb->delete($t['check'],    ['task_id'=>$task_id]);
        $wpdb->delete($t['assign'],   ['task_id'=>$task_id]);
        $wpdb->delete($t['activity'], ['task_id'=>$task_id]);
        $wpdb->delete($t['tasks'],    [$pk=>$task_id]);

        wp_safe_redirect(admin_url('admin.php?page=ca-tasks&view=list')); exit;
    }

    /* ===================== CHECKLIST & COMMENTS ===================== */

    public function handle_comment_add() {
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'ca_task_nonce')) wp_die(__('Nonce không hợp lệ.', 'company-attendance'));
        $task_id = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        $content = isset($_POST['comment']) ? wp_kses_post($_POST['comment']) : '';
        if (!$task_id || $content==='') wp_die(__('Thiếu dữ liệu.', 'company-attendance'));

        global $wpdb; $t = $this->table_names();
        $task = $this->get_task($task_id);
        if (!$task) wp_die(__('Không tìm thấy công việc.', 'company-attendance'));

        $current = get_current_user_id();
        $is_manager  = $this->can_manage();
        $is_assignee = (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t['assign']} WHERE task_id=%d AND user_id=%d", $task_id, $current));
        $is_creator  = ((int)$task->created_by === $current);
        if (!$is_manager && !$is_assignee && !$is_creator) wp_die(__('Bạn không có quyền bình luận.', 'company-attendance'));

        $wpdb->insert($t['comments'], ['task_id'=>$task_id,'user_id'=>$current,'content'=>$content,'created_at'=>current_time('mysql')]);

        $redir = !empty($_POST['_redirect']) ? esc_url_raw($_POST['_redirect'])
            : add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'));
        wp_safe_redirect($redir); exit;
    }

    public function handle_check_add() {
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'ca_task_nonce')) wp_die(__('Nonce không hợp lệ.', 'company-attendance'));
        $task_id = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        $label   = isset($_POST['label']) ? wp_strip_all_tags($_POST['label']) : '';
        if (!$task_id || $label==='') wp_die(__('Thiếu dữ liệu.', 'company-attendance'));

        global $wpdb; $t = $this->table_names();
        $task = $this->get_task($task_id);
        if (!$task) wp_die(__('Không tìm thấy công việc.', 'company-attendance'));

        $current = get_current_user_id();
        $is_manager  = $this->can_manage();
        $is_assignee = (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t['assign']} WHERE task_id=%d AND user_id=%d", $task_id, $current));
        $is_creator  = ((int)$task->created_by === $current);
        if (!$is_manager && !$is_assignee && !$is_creator) wp_die(__('Bạn không có quyền thêm checklist.', 'company-attendance'));

        $max_order = (int)$wpdb->get_var($wpdb->prepare("SELECT MAX(sort_order) FROM {$t['check']} WHERE task_id=%d", $task_id));
        $wpdb->insert($t['check'], ['task_id'=>$task_id,'label'=>$label,'is_done'=>0,'sort_order'=>$max_order+10]);

        $redir = !empty($_POST['_redirect']) ? esc_url_raw($_POST['_redirect'])
            : add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'));
        wp_safe_redirect($redir); exit;
    }

    public function handle_check_toggle() {
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'ca_task_nonce')) wp_die(__('Nonce không hợp lệ.', 'company-attendance'));
        $task_id = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        $item_id = isset($_POST['item_id']) ? absint($_POST['item_id']) : 0;
        if (!$task_id || !$item_id) wp_die(__('Thiếu dữ liệu.', 'company-attendance'));

        global $wpdb; $t = $this->table_names();
        $task = $this->get_task($task_id);
        if (!$task) wp_die(__('Không tìm thấy công việc.', 'company-attendance'));

        $current    = get_current_user_id();
        $is_manager = $this->can_manage();
        $is_assignee= (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t['assign']} WHERE task_id=%d AND user_id=%d", $task_id, $current));
        $is_creator = ((int)$task->created_by === $current);
        if (!$is_manager && !$is_assignee && !$is_creator) wp_die(__('Bạn không có quyền cập nhật checklist.', 'company-attendance'));

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['check']} WHERE id=%d AND task_id=%d", $item_id, $task_id));
        if (!$row) wp_die(__('Không tìm thấy mục checklist.', 'company-attendance'));

        $new_done = $row->is_done ? 0 : 1;
        $upd = ['is_done'=>$new_done];
        if ($new_done) { $upd['done_at']=current_time('mysql'); $upd['done_by']=$current; }
        else { $upd['done_at']=null; $upd['done_by']=null; }
        $wpdb->update($t['check'], $upd, ['id'=>$item_id]);

        $redir = !empty($_POST['_redirect']) ? esc_url_raw($_POST['_redirect'])
            : add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'));
        wp_safe_redirect($redir); exit;
    }

    public function handle_check_move() {
        check_admin_referer('ca_task_nonce');
        $task_id = absint($_POST['task_id'] ?? 0);
        $item_id = absint($_POST['item_id'] ?? 0);
        $dir     = ($_POST['dir'] ?? '') === 'up' ? -15 : 15;
        if(!$task_id || !$item_id) wp_die('Thiếu dữ liệu.');

        global $wpdb; $t = $this->table_names();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['check']} WHERE id=%d AND task_id=%d", $item_id, $task_id));
        if(!$row) wp_die('Không tìm thấy mục.');

        $wpdb->update($t['check'], ['sort_order' => (int)$row->sort_order + $dir], ['id'=>$item_id]);
        wp_safe_redirect(add_query_arg(['page'=>'ca-tasks','view'=>'view','id'=>$task_id], admin_url('admin.php'))); exit;
    }

    /* ===================== AJAX ===================== */

    public function ajax_quick_status() {
        check_ajax_referer('ca_task_nonce','nonce');
        $_POST['task_id']    = isset($_POST['task_id']) ? absint($_POST['task_id']) : 0;
        $_POST['new_status'] = isset($_POST['new_status']) ? sanitize_key($_POST['new_status']) : '';
        try { $this->handle_status_change(); }
        catch (\Throwable $e) { wp_send_json_error(['message'=>$e->getMessage()]); }
    }

    /* ===================== RECURRING (list + save/toggle/delete + spawn) ===================== */

    /** Accept multiple nonce names; valid if any one matches */
    private function verify_nonce_multi(array $names): bool {
        foreach ($names as $name) {
            if (isset($_POST['_wpnonce']) && wp_verify_nonce($_POST['_wpnonce'], $name)) {
                return true;
            }
        }
        return false;
    }

    /** Lấy danh sách mẫu công việc thường xuyên */
    public function get_recurring_list(array $args = []): array {
        global $wpdb; $t = $this->table_names();

        $where  = ['1=1'];
        $params = [];
        if (isset($args['active'])) { $where[]='r.active=%d'; $params[]=(int)$args['active']; }

        $sql = "SELECT r.* FROM {$t['recurring']} r WHERE ".implode(' AND ', $where)." ORDER BY r.active DESC, r.id DESC";
        $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);

        if ($rows) {
            foreach ($rows as $row) {
                $ids = array_filter(array_map('intval', explode(',', (string)$row->assignees)));
                $names = [];
                foreach ($ids as $uid) { $u = get_user_by('id', $uid); if ($u) $names[] = $u->display_name; }
                $row->assignee_names = implode(', ', $names);
            }
        }
        return $rows ?: [];
    }

    public static function activate() {
        global $wpdb;
        $t = (new self())->table_names();
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$t['recurring']}(
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            description LONGTEXT NULL,
            priority VARCHAR(20) NOT NULL DEFAULT 'normal',
            weekdays VARCHAR(50) NOT NULL,
            start_time CHAR(5) NULL,
            due_time   CHAR(5) NULL,
            assignees TEXT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            last_spawn_date DATE NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset;";
        dbDelta($sql);

        if (!wp_next_scheduled('ca_tasks_recurring_spawn')) {
            $ts = strtotime(date('Y-m-d 00:05:00', current_time('timestamp')));
            if ($ts <= current_time('timestamp')) $ts += DAY_IN_SECONDS;
            wp_schedule_event($ts, 'daily', 'ca_tasks_recurring_spawn');
        }
    }
    public static function deactivate() {
        if ($ts = wp_next_scheduled('ca_tasks_recurring_spawn')) wp_unschedule_event($ts, 'ca_tasks_recurring_spawn');
    }

    public function cron_spawn_recurring() { $this->spawn_recurring_for_date(current_time('Y-m-d')); }
    public function handle_recurring_spawn_today() {
        if (!$this->can_manage()) wp_die('No permission');
        check_admin_referer('ca_recurring_spawn');
        $this->spawn_recurring_for_date(current_time('Y-m-d'));
        wp_safe_redirect(admin_url('admin.php?page=ca-tasks&view=recurring&spawned=1')); exit;
    }
    private function create_task_from_template($tpl, string $ymd) {
        global $wpdb; $t = $this->table_names();
        $start_at = $tpl->start_time ? "{$ymd} {$tpl->start_time}:00" : null;
        $due_at   = $tpl->due_time   ? "{$ymd} {$tpl->due_time}:00"   : null;

        $wpdb->insert($t['tasks'], [
            'title'      => $tpl->title,
            'content'    => $tpl->description,
            'priority'   => $tpl->priority ?: 'normal',
            'status'     => 'todo',
            'start_at'   => $start_at,
            'due_at'     => $due_at,
            'created_by' => (int)$tpl->created_by,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $task_id = (int)$wpdb->insert_id;

        $assignees = array_filter(array_map('intval', explode(',', (string)$tpl->assignees)));
        foreach ($assignees as $uid) {
            $wpdb->insert($t['assign'], [
                'task_id'     => $task_id,
                'user_id'     => $uid,
                'assigned_by' => (int)$tpl->created_by,
                'assigned_at' => current_time('mysql'),
            ]);
        }
    }
    public function spawn_recurring_for_date(string $date_ymd) {
        global $wpdb; $t = $this->table_names();
        $w = (int) wp_date('N', strtotime($date_ymd));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['recurring']} WHERE active=1 AND FIND_IN_SET(%d, weekdays)", $w));
        if (!$rows) return;
        foreach ($rows as $r) {
            if ($r->last_spawn_date === $date_ymd) continue;
            $this->create_task_from_template($r, $date_ymd);
            $wpdb->update($t['recurring'], ['last_spawn_date'=>$date_ymd,'updated_at'=>current_time('mysql')], ['id'=>$r->id]);
        }
    }

    /** Lưu mẫu thường xuyên */
    public function handle_recurring_save() {
        if (!$this->can_manage()) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        if (!$this->verify_nonce_multi(['ca_recurring_save','ca_task_nonce','ca_recurring_action'])) {
            wp_die(__('Nonce không hợp lệ.', 'company-attendance'));
        }

        global $wpdb; $t = $this->table_names();
        $id       = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $title    = isset($_POST['title']) ? wp_strip_all_tags($_POST['title']) : '';
        $desc     = isset($_POST['description']) ? wp_kses_post($_POST['description']) : '';
        $priority = isset($_POST['priority']) ? sanitize_key($_POST['priority']) : 'normal';

        // weekdays: 'weekdays[]' hoặc 'wd[]'
        $weekdays = [];
        if (isset($_POST['weekdays']))        $weekdays = is_array($_POST['weekdays']) ? $_POST['weekdays'] : explode(',', (string)$_POST['weekdays']);
        elseif (isset($_POST['wd']))          $weekdays = is_array($_POST['wd'])       ? $_POST['wd']       : explode(',', (string)$_POST['wd']);
        $weekdays = array_values(array_unique(array_intersect(array_map('intval', $weekdays), [1,2,3,4,5,6,7])));
        $weekdays_csv = implode(',', $weekdays);

        // time
        $start_time = isset($_POST['start_time']) ? sanitize_text_field($_POST['start_time']) : '';
        $due_time   = isset($_POST['due_time'])   ? sanitize_text_field($_POST['due_time'])   : '';
        $start_time = $start_time ? substr($start_time, 0, 5) : null;
        $due_time   = $due_time   ? substr($due_time,   0, 5) : null;

        // assignees
        $assignees = [];
        if (isset($_POST['assignees'])) $assignees = is_array($_POST['assignees']) ? $_POST['assignees'] : explode(',', (string)$_POST['assignees']);
        $assignees = array_filter(array_unique(array_map('absint', $assignees)));
        $assignees_csv = implode(',', $assignees);

        $active = isset($_POST['active']) ? 1 : 0;

        if ($id) {
            $wpdb->update($t['recurring'], [
                'title'       => $title,
                'description' => $desc,
                'priority'    => in_array($priority, ['low','normal','high','urgent'], true) ? $priority : 'normal',
                'weekdays'    => $weekdays_csv,
                'start_time'  => $start_time,
                'due_time'    => $due_time,
                'assignees'   => $assignees_csv,
                'active'      => $active,
                'updated_at'  => current_time('mysql'),
            ], ['id'=>$id]);
        } else {
            $wpdb->insert($t['recurring'], [
                'title'       => $title,
                'description' => $desc,
                'priority'    => in_array($priority, ['low','normal','high','urgent'], true) ? $priority : 'normal',
                'weekdays'    => $weekdays_csv ?: '1,2,3,4,5',
                'start_time'  => $start_time,
                'due_time'    => $due_time,
                'assignees'   => $assignees_csv,
                'active'      => $active ? 1 : 0,
                'created_by'  => get_current_user_id(),
                'created_at'  => current_time('mysql'),
                'updated_at'  => current_time('mysql'),
            ]);
        }

        wp_safe_redirect(admin_url('admin.php?page=ca-tasks&view=recurring&saved=1')); exit;
    }

    /** Bật/Tắt mẫu */
    public function handle_recurring_toggle() {
        if (!$this->can_manage()) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        if (!$this->verify_nonce_multi(['ca_recurring_toggle','ca_task_nonce','ca_recurring_action'])) {
            wp_die(__('Nonce không hợp lệ.', 'company-attendance'));
        }

        global $wpdb; $t = $this->table_names();
        $id     = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $active = isset($_POST['active']) ? (int)$_POST['active'] : 0;
        if (!$id) wp_die(__('Thiếu ID.', 'company-attendance'));

        $wpdb->update($t['recurring'], ['active'=>$active, 'updated_at'=>current_time('mysql')], ['id'=>$id]);
        wp_safe_redirect(admin_url('admin.php?page=ca-tasks&view=recurring&toggled=1')); exit;
    }

    /** Xoá mẫu */
    public function handle_recurring_delete() {
        if (!$this->can_manage()) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        if (!$this->verify_nonce_multi(['ca_recurring_delete','ca_task_nonce','ca_recurring_action'])) {
            wp_die(__('Nonce không hợp lệ.', 'company-attendance'));
        }

        global $wpdb; $t = $this->table_names();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        if (!$id) wp_die(__('Thiếu ID.', 'company-attendance'));

        $wpdb->delete($t['recurring'], ['id'=>$id]);
        wp_safe_redirect(admin_url('admin.php?page=ca-tasks&view=recurring&deleted=1')); exit;
    }
}

/* ===================== BOOTSTRAP: khởi tạo class nếu chưa có ===================== */
if (is_admin()) {
    add_action('plugins_loaded', function () {
        if (empty($GLOBALS['ca_tasks']) || !($GLOBALS['ca_tasks'] instanceof CA_Tasks)) {
            $GLOBALS['ca_tasks'] = new CA_Tasks();
        }
    }, 1);
}
