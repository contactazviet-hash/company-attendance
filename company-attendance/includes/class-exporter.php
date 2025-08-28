<?php
class CA_Exporter {
    public function __construct() {
        add_action('admin_post_ca_export_payroll', [$this, 'export_monthly']);
        add_action('admin_post_ca_export_payslip', [$this, 'export_payslip']); // optional
    }

    /** Tính & xuất bảng lương tháng (HTML/XLS) */
    public function export_monthly() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_export_payroll');

        $m = max(1, min(12, intval($_POST['m'] ?? wp_date('n'))));
        $y = max(1970, intval($_POST['y'] ?? wp_date('Y')));

        global $wpdb; $t = ca_tables();

        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));
        $std_days = ca_get_standard_workdays();

        // Tổng đơn vị công của tháng theo user
        $units = $wpdb->get_results($wpdb->prepare("
            SELECT user_id, SUM(work_units) AS units
            FROM {$t['summary']}
            WHERE work_date BETWEEN %s AND %s
            GROUP BY user_id
        ", $start, $end), OBJECT_K);

        // Lấy cấu hình lương
        $salaries = $wpdb->get_results("SELECT * FROM {$t['salary']}", OBJECT_K); // key by user_id

        // Users có công hoặc có config
        $user_ids = array_unique(array_map('intval', array_merge(array_keys((array)$units), array_keys((array)$salaries))));
        if (empty($user_ids)) wp_die('Không có dữ liệu để xuất.');

        $rows = [];
        foreach ($user_ids as $uid) {
            $u = get_userdata($uid);
            if (!$u) continue;

            $unit = isset($units[$uid]) ? floatval($units[$uid]->units) : 0.0;
            $cfg  = isset($salaries[$uid]) ? (array)$salaries[$uid] : [];

            $base   = floatval($cfg['base_salary'] ?? 0);
            $insure = floatval($cfg['insurance_base'] ?? 0);
            if ($insure <= 0) $insure = $base;
            $coeff  = floatval($cfg['salary_coeff'] ?? 1.0);
            $bhxh   = floatval($cfg['bhxh_rate'] ?? 8);
            $bhyt   = floatval($cfg['bhyt_rate'] ?? 1.5);
            $bhtn   = floatval($cfg['bhtn_rate'] ?? 1);
            $taxr   = floatval($cfg['tax_rate'] ?? 0);
            $allow_json = $cfg['allowances'] ?? '';

            // Allowances
            $allow_sum_taxable = 0; $allow_sum_nontax = 0;
            if (!empty($allow_json)) {
                $al = json_decode($allow_json, true);
                if (is_array($al)) {
                    if (!empty($al['taxable']) && is_array($al['taxable'])) {
                        foreach ($al['taxable'] as $v) if (is_numeric($v)) $allow_sum_taxable += floatval($v);
                    }
                    if (!empty($al['nontaxable']) && is_array($al['nontaxable'])) {
                        foreach ($al['nontaxable'] as $v) if (is_numeric($v)) $allow_sum_nontax += floatval($v);
                    }
                }
            }
            $allow_total = $allow_sum_taxable + $allow_sum_nontax;

            // Lương theo công
            $daily_base = $base * $coeff / max(1, $std_days);
            $salary_days = $daily_base * $unit;

            // BH trích theo lương đóng BH (không prorate ở bản đơn giản)
            $bhxh_amt = $insure * $bhxh / 100.0;
            $bhyt_amt = $insure * $bhyt / 100.0;
            $bhtn_amt = $insure * $bhtn / 100.0;

            // Thuế TNCN (đơn giản: % trên (lương theo công + phụ cấp chịu thuế))
            $tax_base = max(0, $salary_days + $allow_sum_taxable);
            $tax_amt  = $tax_base * $taxr / 100.0;

            $total_income = $salary_days + $allow_total;
            $total_deduct = $bhxh_amt + $bhyt_amt + $bhtn_amt + $tax_amt;
            $take_home    = $total_income - $total_deduct;

            $rows[] = [
                'user' => $u->display_name . ' (#'.$uid.')',
                'units'=> $unit,
                'base' => $base,
                'coeff'=> $coeff,
                'insure'=> $insure,
                'salary_days'=> $salary_days,
                'allow_tax'=> $allow_sum_taxable,
                'allow_nontax'=> $allow_sum_nontax,
                'bhxh'=>$bhxh_amt, 'bhyt'=>$bhyt_amt, 'bhtn'=>$bhtn_amt, 'tax'=>$tax_amt,
                'income'=>$total_income, 'deduct'=>$total_deduct, 'takehome'=>$take_home
            ];
        }

        // Xuất Excel kiểu HTML (mở được bằng Excel)
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="bang-luong-'.$m.'-'.$y.'.xls"');
        echo "<meta charset='UTF-8'>";
        echo "<table border='1' cellspacing='0' cellpadding='4'>";
        echo "<tr><th colspan='15' style='font-size:16px'>BẢNG LƯƠNG THÁNG {$m}/{$y}</th></tr>";
        echo "<tr>
          <th>Nhân sự</th><th>Ngày công</th><th>Lương cơ bản</th><th>Hệ số</th><th>Lương đóng BH</th>
          <th>Lương theo công</th><th>PC chịu thuế</th><th>PC không chịu thuế</th>
          <th>BHXH</th><th>BHYT</th><th>BHTN</th><th>Thuế TNCN</th>
          <th>Tổng thu nhập</th><th>Tổng khấu trừ</th><th>Thực lĩnh</th>
        </tr>";
        foreach ($rows as $r) {
            echo "<tr>";
            echo "<td>{$r['user']}</td>";
            echo "<td>".number_format($r['units'],1)."</td>";
            echo "<td>".number_format($r['base'],0,'.',',')."</td>";
            echo "<td>".number_format($r['coeff'],3,'.',',')."</td>";
            echo "<td>".number_format($r['insure'],0,'.',',')."</td>";
            echo "<td>".number_format($r['salary_days'],0,'.',',')."</td>";
            echo "<td>".number_format($r['allow_tax'],0,'.',',')."</td>";
            echo "<td>".number_format($r['allow_nontax'],0,'.',',')."</td>";
            echo "<td>".number_format($r['bhxh'],0,'.',',')."</td>";
            echo "<td>".number_format($r['bhyt'],0,'.',',')."</td>";
            echo "<td>".number_format($r['bhtn'],0,'.',',')."</td>";
            echo "<td>".number_format($r['tax'],0,'.',',')."</td>";
            echo "<td>".number_format($r['income'],0,'.',',')."</td>";
            echo "<td>".number_format($r['deduct'],0,'.',',')."</td>";
            echo "<td>".number_format($r['takehome'],0,'.',',')."</td>";
            echo "</tr>";
        }
        echo "</table>";
        exit;
    }

    /** Phiếu lương một nhân sự (HTML đơn giản mở bằng trình duyệt / in PDF) */
    public function export_payslip() {
        if (!current_user_can('ca_manage_attendance')) wp_die(__('Bạn không có quyền.', 'company-attendance'));
        check_admin_referer('ca_export_payslip');

        $user_id = intval($_POST['user_id'] ?? 0);
        $m = max(1, min(12, intval($_POST['m'] ?? wp_date('n'))));
        $y = max(1970, intval($_POST['y'] ?? wp_date('Y')));

        global $wpdb; $t = ca_tables();
        $start = sprintf('%04d-%02d-01', $y, $m);
        $end   = wp_date('Y-m-t', strtotime($start));
        $std_days = ca_get_standard_workdays();

        $unit = floatval($wpdb->get_var($wpdb->prepare("
            SELECT COALESCE(SUM(work_units),0) FROM {$t['summary']}
            WHERE user_id=%d AND work_date BETWEEN %s AND %s
        ", $user_id, $start, $end)));

        $cfg = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['salary']} WHERE user_id=%d", $user_id), ARRAY_A) ?: [];
        $base   = floatval($cfg['base_salary'] ?? 0);
        $insure = floatval($cfg['insurance_base'] ?? 0); if ($insure <= 0) $insure = $base;
        $coeff  = floatval($cfg['salary_coeff'] ?? 1.0);
        $bhxh   = floatval($cfg['bhxh_rate'] ?? 8);
        $bhyt   = floatval($cfg['bhyt_rate'] ?? 1.5);
        $bhtn   = floatval($cfg['bhtn_rate'] ?? 1);
        $taxr   = floatval($cfg['tax_rate'] ?? 0);
        $allow_json = $cfg['allowances'] ?? '';

        $allow_tax=0; $allow_nt=0;
        if (!empty($allow_json)) {
            $al = json_decode($allow_json, true);
            if (!empty($al['taxable'])) foreach ($al['taxable'] as $v) if (is_numeric($v)) $allow_tax+=floatval($v);
            if (!empty($al['nontaxable'])) foreach ($al['nontaxable'] as $v) if (is_numeric($v)) $allow_nt +=floatval($v);
        }

        $daily_base = $base * $coeff / max(1, $std_days);
        $salary_days = $daily_base * $unit;

        $bhxh_amt = $insure * $bhxh / 100.0;
        $bhyt_amt = $insure * $bhyt / 100.0;
        $bhtn_amt = $insure * $bhtn / 100.0;

        $tax_base = max(0, $salary_days + $allow_tax);
        $tax_amt  = $tax_base * $taxr / 100.0;

        $income = $salary_days + $allow_tax + $allow_nt;
        $deduct = $bhxh_amt + $bhyt_amt + $bhtn_amt + $tax_amt;
        $take   = $income - $deduct;

        $u = get_userdata($user_id);
        header('Content-Type: text/html; charset=UTF-8');
        echo "<html><head><meta charset='utf-8'><title>Phiếu lương {$m}-{$y}</title></head><body>";
        echo "<h2>PHIẾU LƯƠNG — {$u->display_name} (#{$user_id}) — Tháng {$m}/{$y}</h2>";
        echo "<p>Ngày công: ".number_format($unit,1)." / Chuẩn: {$std_days}</p>";
        echo "<table border='1' cellspacing='0' cellpadding='6'>
        <tr><th colspan='2'>Tổng quan</th></tr>
        <tr><td>Lương cơ bản × Hệ số</td><td>".number_format($base,0,'.',',')." × ".number_format($coeff,3,'.',',')."</td></tr>
        <tr><td>Lương theo công</td><td>".number_format($salary_days,0,'.',',')."</td></tr>
        <tr><td>Phụ cấp (chịu thuế)</td><td>".number_format($allow_tax,0,'.',',')."</td></tr>
        <tr><td>Phụ cấp (không chịu thuế)</td><td>".number_format($allow_nt,0,'.',',')."</td></tr>
        <tr><td>BHXH/BHYT/BHTN (trên ".$insure.")</td><td>"
          .number_format($bhxh_amt,0,'.',',')." / "
          .number_format($bhyt_amt,0,'.',',')." / "
          .number_format($bhtn_amt,0,'.',',')."</td></tr>
        <tr><td>Thuế TNCN</td><td>".number_format($tax_amt,0,'.',',')."</td></tr>
        <tr><td><strong>Thực lĩnh</strong></td><td><strong>".number_format($take,0,'.',',')."</strong></td></tr>
        </table>";
        echo "</body></html>";
        exit;
    }
}
new CA_Exporter();

