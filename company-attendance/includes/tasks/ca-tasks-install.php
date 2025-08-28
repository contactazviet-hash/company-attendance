<?php
if (!defined('ABSPATH')) exit;

/**
 * Cài đặt/migrate bảng cho module Công việc + cấp capabilities
 */
function ca_tasks_install() {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();

    $t_tasks     = $wpdb->prefix . 'ca_tasks';
    $t_assign    = $wpdb->prefix . 'ca_task_assignees';
    $t_check     = $wpdb->prefix . 'ca_task_checklists';
    $t_comments  = $wpdb->prefix . 'ca_task_comments';
    $t_activity  = $wpdb->prefix . 'ca_task_activity';

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql_tasks = "CREATE TABLE $t_tasks (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        title VARCHAR(200) NOT NULL,
        content LONGTEXT NULL,
        priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
        status ENUM('pending_approval','todo','in_progress','done','on_hold','canceled') NOT NULL DEFAULT 'todo',
        start_at DATETIME NULL,
        actual_start_at DATETIME NULL,
        due_at DATETIME NULL,
        end_at DATETIME NULL,
        project_id BIGINT UNSIGNED NULL,
        is_employee_proposed TINYINT(1) NOT NULL DEFAULT 0,
        created_by BIGINT UNSIGNED NOT NULL,
        approved_by BIGINT UNSIGNED NULL,
        approved_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY status_due (status, due_at),
        KEY created_by (created_by)
    ) $charset;";

    $sql_assign = "CREATE TABLE $t_assign (
        task_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        assigned_by BIGINT UNSIGNED NULL,
        assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (task_id, user_id),
        KEY user_id (user_id)
    ) $charset;";

    $sql_check = "CREATE TABLE $t_check (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        task_id BIGINT UNSIGNED NOT NULL,
        label VARCHAR(255) NOT NULL,
        is_done TINYINT(1) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        done_at DATETIME NULL,
        done_by BIGINT UNSIGNED NULL,
        PRIMARY KEY (id),
        KEY task_id (task_id),
        KEY done (is_done, sort_order)
    ) $charset;";

    $sql_comments = "CREATE TABLE $t_comments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        task_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        content LONGTEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY task_id (task_id)
    ) $charset;";

    $sql_activity = "CREATE TABLE $t_activity (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        task_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NULL,
        action VARCHAR(50) NOT NULL,
        meta_json LONGTEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY task_id (task_id),
        KEY action (action)
    ) $charset;";

    dbDelta($sql_tasks);
    dbDelta($sql_assign);
    dbDelta($sql_check);
    dbDelta($sql_comments);
    dbDelta($sql_activity);

    // === Migrate: thêm cột actual_start_at nếu site cũ chưa có
    $cols = $wpdb->get_col("SHOW COLUMNS FROM $t_tasks", 0);
    if (is_array($cols) && !in_array('actual_start_at', $cols, true)) {
        $wpdb->query("ALTER TABLE $t_tasks ADD COLUMN actual_start_at DATETIME NULL AFTER start_at");
    }

    // Capabilities
    $caps = [
        'ca_tasks_manage', 'ca_tasks_assign', 'ca_tasks_view_all',
        'ca_tasks_view_own', 'ca_tasks_create_own', 'ca_tasks_approve'
    ];
    if ($r = get_role('administrator')) {
        foreach ($caps as $c) if (!$r->has_cap($c)) $r->add_cap($c);
    }
    // Quản lý (editor) – có thể điều chỉnh lại sau này
    if ($r = get_role('editor')) {
        foreach (['ca_tasks_manage','ca_tasks_assign','ca_tasks_view_all','ca_tasks_approve'] as $c) {
            if (!$r->has_cap($c)) $r->add_cap($c);
        }
    }
    // Nhân sự mặc định
    if ($r = get_role('employee')) {
        foreach (['ca_tasks_view_own','ca_tasks_create_own'] as $c) {
            if (!$r->has_cap($c)) $r->add_cap($c);
        }
    }
}

// Tự migrate khi vào admin
add_action('admin_init', function(){
    if (get_option('ca_tasks_installed_v3')) return;
    ca_tasks_install();
    update_option('ca_tasks_installed_v3', time(), false);
});
