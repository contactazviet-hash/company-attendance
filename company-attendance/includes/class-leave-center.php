<?php
if (!defined('ABSPATH')) exit;

/**
 * Trang trung tâm "Xin nghỉ" (1 trang, 3 tab):
 * - Tạo đơn (nhân sự)
 * - Duyệt đơn (admin)
 * - Danh sách đơn (admin: toàn bộ, nhân sự: của tôi)
 */
class CA_Leave_Center {
    public function __construct(){
        add_action('admin_menu', [$this,'menu']);
    }

    public function menu(){
        add_submenu_page(
            'ca-attendance',
            __('Xin nghỉ', 'company-attendance'),
            __('Xin nghỉ', 'company-attendance'),
            'ca_attend',
            'ca-leave-center',
            [$this, 'render']
        );
    }

    public function render(){
        if (!current_user_can('ca_attend')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        $is_admin = current_user_can('ca_manage_attendance');
        $active = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'create';
        if (!in_array($active, ['create','approve','list'], true)) $active = 'create';

        echo '<div class="wrap"><h1>'.esc_html__('Xin nghỉ','company-attendance').'</h1>';
        echo '<h2 class="nav-tab-wrapper ca-tabs">';
        echo '<a href="#" class="nav-tab '.($active==='create'?'nav-tab-active':'').'" data-tab="create">'.esc_html__('Tạo đơn','company-attendance').'</a>';
        if ($is_admin) {
            echo '<a href="#" class="nav-tab '.($active==='approve'?'nav-tab-active':'').'" data-tab="approve">'.esc_html__('Duyệt đơn','company-attendance').'</a>';
            echo '<a href="#" class="nav-tab '.($active==='list'?'nav-tab-active':'').'" data-tab="list">'.esc_html__('Danh sách đơn','company-attendance').'</a>';
        } else {
            echo '<a href="#" class="nav-tab '.($active==='list'?'nav-tab-active':'').'" data-tab="list">'.esc_html__('Đơn của tôi','company-attendance').'</a>';
        }
        echo '</h2>';

        global $wpdb;
        $req_table = $wpdb->prefix.'attendance_leave_request';
        $ca_embed = true;

        // --- TẠO ĐƠN (Form + danh sách 30 đơn gần nhất của tôi)
        echo '<div class="ca-tab-panel" data-tab="create" style="'.($active==='create'?'':'display:none').'">';
        $user_id = get_current_user_id();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$req_table} WHERE user_id=%d ORDER BY created_at DESC LIMIT 30", $user_id
        ));
        include CA_PLUGIN_DIR.'templates/employee-leave.php';
        echo '</div>';

        // --- DUYỆT ĐƠN (admin)
        if ($is_admin) {
            echo '<div class="ca-tab-panel" data-tab="approve" style="'.($active==='approve'?'':'display:none').'">';
            $status = 'pending';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.*, u.display_name FROM {$req_table} r
                 JOIN {$wpdb->users} u ON u.ID = r.user_id
                 WHERE r.status=%s ORDER BY r.created_at DESC", $status
            ));
            include CA_PLUGIN_DIR.'templates/admin-leave-requests.php';
            echo '</div>';
        }

        // --- DANH SÁCH ĐƠN
        echo '<div class="ca-tab-panel" data-tab="list" style="'.($active==='list'?'':'display:none').'">';
        if ($is_admin) {
            $status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : 'approved';
            if (!in_array($status, ['pending','approved','rejected','cancelled'], true)) $status = 'approved';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.*, u.display_name FROM {$req_table} r
                 JOIN {$wpdb->users} u ON u.ID = r.user_id
                 WHERE r.status=%s ORDER BY r.created_at DESC", $status
            ));
            include CA_PLUGIN_DIR.'templates/admin-leave-requests.php';
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$req_table} WHERE user_id=%d ORDER BY created_at DESC LIMIT 50", $user_id
            ));
            // Có thể dùng template riêng `employee-leave-list.php` nếu bạn có,
            // tạm dùng lại employee-leave.php để hiển thị bảng.
            include CA_PLUGIN_DIR.'templates/employee-leave.php';
        }
        echo '</div>'; ?>

        <script>
        jQuery(function($){
            function openTab(tab){
                $('.ca-tab-panel').hide();
                $('.ca-tab-panel[data-tab="'+tab+'"]').show();
                $('.ca-tabs .nav-tab').removeClass('nav-tab-active');
                $('.ca-tabs .nav-tab[data-tab="'+tab+'"]').addClass('nav-tab-active');
                const url = new URL(location.href); url.searchParams.set('tab', tab);
                history.replaceState(null,'',url);
            }
            $('.ca-tabs .nav-tab').on('click', function(e){ e.preventDefault(); openTab($(this).data('tab')); });
        });
        </script>
        <?php
        echo '</div>';
    }
}
new CA_Leave_Center();
