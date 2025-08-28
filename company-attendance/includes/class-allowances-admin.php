<?php
if (!defined('ABSPATH')) exit;

/**
 * Quản lý Phụ cấp:
 *  - Không đăng ký submenu (đã gộp vào tab của CA_Admin_Settings)
 *  - Vẫn giữ render_* để có thể include từ tab
 *  - Handlers redirect về ca-settings&tab=...
 */
class CA_Allowances_Admin {
    public function __construct() {
        // KHÔNG add_submenu_page nữa (đã gộp tab).
        add_action('admin_post_ca_allowance_save',   [$this, 'handle_save_type']);
        add_action('admin_post_ca_allowance_delete', [$this, 'handle_delete_type']);
        add_action('admin_post_ca_user_allow_save',  [$this, 'handle_save_user']);
    }

    /* -------- Render: dùng khi mở trực tiếp (hiếm), mặc định include trong tab -------- */
    public function render_types() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        $ca_embed = false;
        $types = function_exists('ca_get_allowance_types') ? ca_get_allowance_types(false) : [];
        include CA_PLUGIN_DIR . 'templates/admin-allowances.php';
    }

    public function render_user_allowances() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        global $wpdb; $t = ca_tables();
        $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
        $user    = $user_id ? get_userdata($user_id) : null;

        if (!$user) {
            $users = get_users(['orderby'=>'display_name','fields'=>['ID','display_name']]);
            echo '<div class="wrap"><h1>'.esc_html__('Phụ cấp nhân sự','company-attendance').'</h1>';
            echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'">';
            echo '<input type="hidden" name="page" value="ca-settings" />';
            echo '<input type="hidden" name="tab" value="user-allowances" />';
            echo '<select name="user_id" required><option value="">— '.esc_html__('Chọn nhân sự','company-attendance').' —</option>';
            foreach ($users as $u) echo '<option value="'.intval($u->ID).'">'.esc_html($u->display_name).'</option>';
            echo '</select> <button class="button button-primary">'.esc_html__('Thiết lập','company-attendance').'</button></form></div>';
            return;
        }

        $types = ca_get_allowance_types(true);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT at.id AS type_id, at.name, at.code, at.taxable, at.default_amount,
                    au.id AS map_id, au.amount, au.enabled
             FROM {$t['allow_types']} at
             LEFT JOIN {$t['allow_user']} au ON au.type_id=at.id AND au.user_id=%d
             WHERE at.is_active=1
             ORDER BY at.sort_order ASC, at.name ASC", $user_id
        ));
        $ca_embed = false;
        include CA_PLUGIN_DIR . 'templates/admin-user-allowances.php';
    }

    /* -------- Handlers: redirect về đúng tab -------- */
    public function handle_save_type() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        check_admin_referer('ca_allowance_save');

        global $wpdb; $t = ca_tables();
        $id     = intval($_POST['id'] ?? 0);
        $code   = sanitize_key($_POST['code'] ?? '');
        $name   = sanitize_text_field($_POST['name'] ?? '');
        $taxable= isset($_POST['taxable']) ? 1 : 0;
        $amount = floatval($_POST['default_amount'] ?? 0);
        $active = isset($_POST['is_active']) ? 1 : 0;
        $sort   = intval($_POST['sort_order'] ?? 0);

        $data = [
            'code'=>$code,'name'=>$name,'taxable'=>$taxable,
            'default_amount'=>$amount,'is_active'=>$active,'sort_order'=>$sort
        ];

        if ($id > 0) $wpdb->update($t['allow_types'], $data, ['id'=>$id]);
        else $wpdb->insert($t['allow_types'], $data);

        wp_safe_redirect(add_query_arg(['page'=>'ca-settings','tab'=>'allowances','saved'=>1], admin_url('admin.php'))); exit;
    }

    public function handle_delete_type() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        check_admin_referer('ca_allowance_delete');

        global $wpdb; $t = ca_tables();
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            $wpdb->delete($t['allow_types'], ['id'=>$id], ['%d']);
            $wpdb->delete($t['allow_user'],  ['type_id'=>$id], ['%d']); // dọn mapping
        }
        wp_safe_redirect(add_query_arg(['page'=>'ca-settings','tab'=>'allowances','deleted'=>1], admin_url('admin.php'))); exit;
    }

    public function handle_save_user() {
        if (!current_user_can('ca_manage_attendance')) wp_die('No permission');
        check_admin_referer('ca_user_allow_save');

        global $wpdb; $t = ca_tables();
        $user_id = intval($_POST['user_id'] ?? 0);
        $type_ids= isset($_POST['type_id']) ? (array)$_POST['type_id'] : [];
        $enabled = isset($_POST['enabled']) ? (array)$_POST['enabled'] : [];
        $amounts = isset($_POST['amount'])  ? (array)$_POST['amount']  : [];

        foreach ($type_ids as $i => $tid_raw) {
            $tid = intval($tid_raw);
            $on  = isset($enabled[$i]) ? 1 : 0;
            $amt = floatval($amounts[$i] ?? 0);

            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$t['allow_user']} WHERE user_id=%d AND type_id=%d LIMIT 1",
                $user_id, $tid
            ));
            if ($exists) {
                $wpdb->update($t['allow_user'], ['enabled'=>$on, 'amount'=>$amt], ['id'=>$exists], ['%d','%f'], ['%d']);
            } else {
                $wpdb->insert($t['allow_user'], ['user_id'=>$user_id,'type_id'=>$tid,'enabled'=>$on,'amount'=>$amt], ['%d','%d','%d','%f']);
            }
        }
        wp_safe_redirect(add_query_arg([
            'page'=>'ca-settings','tab'=>'user-allowances','user_id'=>$user_id,'saved'=>1
        ], admin_url('admin.php'))); exit;
    }
}
new CA_Allowances_Admin();
