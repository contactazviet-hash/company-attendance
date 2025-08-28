<?php
if (!defined('ABSPATH')) exit;

/**
 * Trang Cài đặt hợp nhất (1 trang, 4 tab nội bộ):
 * - Cài đặt chung
 * - Cấu hình lương
 * - Phụ cấp
 * - Phụ cấp nhân sự
 *
 * Lưu ý:
 *  - Các template admin-settings.php, admin-salary.php, admin-allowances.php, admin-user-allowances.php
 *    sẽ nhận biến $ca_embed=true để ẩn khung wrap/h1 khi được nhúng vào tab.
 *  - Các handler redirect về đúng tab qua query ?tab=
 */
class CA_Admin_Settings {
    public function __construct() {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_post_ca_save_settings', [$this, 'handle_save_settings']);
        add_action('admin_post_ca_save_salary',   [$this, 'handle_save_salary']);
        add_action('admin_post_ca_save_std',      [$this, 'handle_save_std']);
        add_action('admin_post_ca_lock_month',    [$this, 'handle_lock_month']);
        add_action('admin_post_ca_unlock_month',  [$this, 'handle_unlock_month']);
    }

    public function menu() {
        add_submenu_page(
            'ca-attendance',
            __('Cài đặt chấm công', 'company-attendance'),
            __('Cài đặt', 'company-attendance'),
            'ca_manage_attendance',
            'ca-settings',
            [$this, 'render']
        );
    }

    /** ========== Render: 4 tab hiển thị nội tuyến (không điều hướng trang) ========== */
    public function render() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        $active  = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'general';
        if (!in_array($active, ['general','salary','allowances','user-allowances'], true)) $active = 'general';

        global $wpdb; $t = function_exists('ca_tables') ? ca_tables() : [];

        // Chuẩn bị dữ liệu cho các tab
        // Tab Salary
        $salary_rows = $wpdb->get_results("
            SELECT u.ID as user_id, u.display_name,
                   s.base_salary, s.insurance_base, s.salary_coeff, s.dependents,
                   s.bhxh_rate, s.bhyt_rate, s.bhtn_rate, s.tax_rate,
                   s.allowances as allowances_json
            FROM {$wpdb->users} u
            LEFT JOIN {$wpdb->prefix}salary_config s ON s.user_id = u.ID
            ORDER BY u.display_name ASC
        ");

        // Tab Allowances
        $allow_types = function_exists('ca_get_allowance_types') ? ca_get_allowance_types(false) : [];

        // Tab User Allowances
        $ua_user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
        $ua_user    = $ua_user_id ? get_userdata($ua_user_id) : null;
        $ua_types   = function_exists('ca_get_allowance_types') ? ca_get_allowance_types(true) : [];
        $ua_rows    = [];
        if ($ua_user && !empty($t['allow_types']) && !empty($t['allow_user'])) {
            $ua_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT at.id AS type_id, at.name, at.code, at.taxable, at.default_amount,
                        au.id AS map_id, au.amount, au.enabled
                 FROM {$t['allow_types']} at
                 LEFT JOIN {$t['allow_user']} au 
                        ON au.type_id = at.id AND au.user_id = %d
                 WHERE at.is_active = 1
                 ORDER BY at.sort_order ASC, at.name ASC",
                $ua_user_id
            ));
        }

        $ca_embed = true; // báo cho template biết đang render trong tab (ẩn khung wrap/h1)

        echo '<div class="wrap"><h1>'.esc_html__('Cài đặt chấm công','company-attendance').'</h1>'; ?>

        <h2 class="nav-tab-wrapper ca-tabs" style="margin-top:12px;">
            <a href="#" class="nav-tab <?php echo $active==='general'?'nav-tab-active':''; ?>" data-tab="general"><?php _e('Cài đặt', 'company-attendance'); ?></a>
            <a href="#" class="nav-tab <?php echo $active==='salary'?'nav-tab-active':''; ?>" data-tab="salary"><?php _e('Cấu hình lương', 'company-attendance'); ?></a>
            <a href="#" class="nav-tab <?php echo $active==='allowances'?'nav-tab-active':''; ?>" data-tab="allowances"><?php _e('Phụ cấp', 'company-attendance'); ?></a>
            <a href="#" class="nav-tab <?php echo $active==='user-allowances'?'nav-tab-active':''; ?>" data-tab="user-allowances"><?php _e('Phụ cấp nhân sự', 'company-attendance'); ?></a>
        </h2>

        <div class="ca-tab-panels">
            <div class="ca-tab-panel" data-tab="general" style="<?php echo $active==='general'?'':'display:none'; ?>">
                <?php include CA_PLUGIN_DIR.'templates/admin-settings.php'; ?>
            </div>

            <div class="ca-tab-panel" data-tab="salary" style="<?php echo $active==='salary'?'':'display:none'; ?>">
                <?php $rows = $salary_rows; include CA_PLUGIN_DIR.'templates/admin-salary.php'; ?>
            </div>

            <div class="ca-tab-panel" data-tab="allowances" style="<?php echo $active==='allowances'?'':'display:none'; ?>">
                <?php $types = $allow_types;  include CA_PLUGIN_DIR.'templates/admin-allowances.php'; ?>
            </div>

            <div class="ca-tab-panel" data-tab="user-allowances" style="<?php echo $active==='user-allowances'?'':'display:none'; ?>">
                <?php
                if (!$ua_user) {
                    $users = get_users(['orderby'=>'display_name','fields'=>['ID','display_name']]);
                    echo '<p>'.esc_html__('Chọn nhân sự để thiết lập phụ cấp.', 'company-attendance').'</p>';
                    echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'" style="display:flex;gap:8px;align-items:center">';
                    echo '<input type="hidden" name="page" value="ca-settings" />';
                    echo '<input type="hidden" name="tab" value="user-allowances" />';
                    echo '<select name="user_id" required><option value="">— '.esc_html__('Chọn nhân sự','company-attendance').' —</option>';
                    foreach ($users as $u) echo '<option value="'.intval($u->ID).'">'.esc_html($u->display_name).' (#'.intval($u->ID).')</option>';
                    echo '</select> <button class="button button-primary">'.esc_html__('Thiết lập','company-attendance').'</button></form>';
                } else {
                    $user  = $ua_user; $rows = $ua_rows; $types = $ua_types;
                    include CA_PLUGIN_DIR.'templates/admin-user-allowances.php';
                }
                ?>
            </div>
        </div>

        <script>
        jQuery(function($){
            function openTab(tab){
                $('.ca-tab-panel').hide();
                $('.ca-tab-panel[data-tab="'+tab+'"]').show();
                $('.ca-tabs .nav-tab').removeClass('nav-tab-active');
                $('.ca-tabs .nav-tab[data-tab="'+tab+'"]').addClass('nav-tab-active');
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                history.replaceState(null, '', url.toString());
            }
            $('.ca-tabs .nav-tab').on('click', function(e){ e.preventDefault(); openTab($(this).data('tab')); });
        });
        </script>
        <?php
        echo '</div>';
    }

    /* ================== Handlers: chỉ đổi hướng về đúng tab ================== */
public function handle_save_settings() {
    if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
    check_admin_referer('ca_save_settings');
    // --- Ngày công chuẩn (chỉ cập nhật nếu form gửi trường này) ---
if (array_key_exists('ca_std_days', $_POST)) {
    $std_days = isset($_POST['ca_std_days']) ? (int) $_POST['ca_std_days'] : (int) get_option('ca_std_days', 22);
    // ràng buộc an toàn
    if ($std_days < 0)  $std_days = 0;
    if ($std_days > 31) $std_days = 31;
    update_option('ca_std_days', $std_days, false);
}


    /* =================== TELEGRAM =================== */
    // Đang lưu từ form Telegram? (có tg_editing=1) 
    // hoặc lần đầu chưa có token/ID (cho phép nhập lần đầu)
    $is_editing_tg = !empty($_POST['tg_editing'])
                     || (get_option('ca_tg_bot','') === '' && get_option('ca_tg_hr','') === '');

    // 1) Nếu là form Telegram → cho sửa mọi thứ, kể cả bật/tắt
    if ($is_editing_tg) {
        $tg_on     = isset($_POST['ca_tg_on']) ? 1 : 0; // checkbox: không được gửi => OFF
        $tg_preout = isset($_POST['ca_tg_preout']) ? max(1, (int)$_POST['ca_tg_preout']) : (int)get_option('ca_tg_preout', 15);
        $tg_bot    = sanitize_text_field( wp_unslash($_POST['ca_tg_bot'] ?? '') );
        $tg_hr     = sanitize_text_field( wp_unslash($_POST['ca_tg_hr']  ?? '') );

        update_option('ca_tg_on', $tg_on, false);
        update_option('ca_tg_preout', $tg_preout, false);
        update_option('ca_tg_bot', $tg_bot, false);
        update_option('ca_tg_hr',  $tg_hr,  false);

    // 2) Không phải form Telegram → KHÔNG động vào token/ID và công tắc
    } else {
        // Nếu form có gửi riêng preout (hiếm) thì mới cập nhật, còn mặc định giữ nguyên
        if (array_key_exists('ca_tg_preout', $_POST)) {
            $tg_preout = max(1, (int)$_POST['ca_tg_preout']);
            update_option('ca_tg_preout', $tg_preout, false);
        }
        // TUYỆT ĐỐI không update ca_tg_on / ca_tg_bot / ca_tg_hr ở nhánh này
    }
    /* =============== HẾT PHẦN TELEGRAM =============== */

    // TODO: phần lưu Cài đặt khác (giờ ca, ngày công chuẩn, thuế, chốt/mở kỳ...) giữ nguyên ở đây

    wp_safe_redirect(add_query_arg(['page'=>'ca-settings','tab'=>'general','saved'=>1], admin_url('admin.php')));
    exit;
}


    public function handle_save_salary() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        check_admin_referer('ca_save_salary');
        // TODO: giữ nguyên phần lưu cấu hình lương hiện tại của bạn.
        wp_safe_redirect(add_query_arg(['page'=>'ca-settings','tab'=>'salary','saved'=>1], admin_url('admin.php'))); exit;
    }

    public function handle_save_std() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        check_admin_referer('ca_save_std');
        // TODO: giữ nguyên phần lưu số ngày công chuẩn hiện tại của bạn.
        wp_safe_redirect(add_query_arg(['page'=>'ca-settings','tab'=>'salary','std_saved'=>1], admin_url('admin.php'))); exit;
    }

    public function handle_lock_month() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        check_admin_referer('ca_lock_month');
        // TODO: giữ nguyên xử lý chốt kỳ công hiện tại của bạn.
        wp_safe_redirect(add_query_arg(['page'=>'ca-settings','tab'=>'general','locked'=>1], admin_url('admin.php'))); exit;
    }

    public function handle_unlock_month() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        check_admin_referer('ca_unlock_month');
        // TODO: giữ nguyên xử lý mở khóa kỳ công hiện tại của bạn.
        wp_safe_redirect(add_query_arg(['page'=>'ca-settings','tab'=>'general','unlocked'=>1], admin_url('admin.php'))); exit;
    }
}
new CA_Admin_Settings();
