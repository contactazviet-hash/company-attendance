<?php
class CA_Attendance_Calculator {

    /** Boundaries theo Settings */
    public static function get_boundaries($date, $shift) {
        $cfg = ca_shift_options()[$shift];
        $tz = wp_timezone();
        $base = new DateTimeImmutable("$date 00:00:00", $tz);
        $start_ts = $base->getTimestamp() + $cfg['start']*60;
        $end_ts   = $base->getTimestamp() + $cfg['end']*60;
        $grace_ts = $end_ts + $cfg['grace']*60;
        return [$start_ts, $end_ts, $grace_ts];
    }

    public static function to_ts($mysql) {
        if (empty($mysql)) return null;
        try { $dt = date_create_immutable($mysql, wp_timezone()); return $dt? $dt->getTimestamp(): null; }
        catch (\Throwable $e) { return null; }
    }

    /** Hợp lệ: in trong ca (cho phép sớm 30') & out từ end→grace */
    public static function evaluate_log_validity($work_date, $shift, $checkin_mysql, $checkout_mysql) {
        if (!$checkin_mysql || !$checkout_mysql) return 0;
        [$start_ts, $end_ts, $grace_ts] = self::get_boundaries($work_date, $shift);
        $in  = self::to_ts($checkin_mysql);
        $out = self::to_ts($checkout_mysql);
        if (!$in || !$out) return 0;
        $in_ok  = ($in >= ($start_ts - 30*60) && $in <= $end_ts);
        $out_ok = ($out >= $end_ts && $out <= $grace_ts);
        return ($in_ok && $out_ok) ? 1 : 0;
    }

    /** Upsert summary cho 1 user + 1 ngày (gộp log hợp lệ + nghỉ/phép) */
    public static function update_summary_for($user_id, $work_date) {
        global $wpdb; $t = ca_tables();

        // Log hợp lệ
        $logs = $wpdb->get_results($wpdb->prepare(
            "SELECT shift, is_valid FROM {$t['logs']} WHERE user_id=%d AND work_date=%s",
            $user_id, $work_date
        ));
        $valid_m = 0; $valid_a = 0;
        foreach ($logs as $l) {
            if ($l->shift === 'morning')   $valid_m = max($valid_m, intval($l->is_valid));
            if ($l->shift === 'afternoon') $valid_a = max($valid_a, intval($l->is_valid));
        }

        // Nghỉ/Phép (0.5 cho nửa ngày trừ loại 'unpaid')
        $leaves = $wpdb->get_results($wpdb->prepare(
            "SELECT part, type FROM {$t['leave']} WHERE user_id=%d AND work_date=%s",
            $user_id, $work_date
        ));
        $leave_m = 0; $leave_a = 0;
        foreach ($leaves as $lv) {
            $unit = ($lv->type === 'unpaid') ? 0 : 1; // 1 nửa-ngày = 0.5 công
            if ($lv->part === 'morning') { $leave_m = max($leave_m, $unit); }
            elseif ($lv->part === 'afternoon') { $leave_a = max($leave_a, $unit); }
            else { $leave_m = max($leave_m, $unit); $leave_a = max($leave_a, $unit); }
        }

        // Tổng nửa-ngày = max(log hợp lệ, nghỉ có lương)
        $half_m = max($valid_m, $leave_m);
        $half_a = max($valid_a, $leave_a);

        $units = 0.5 * ($half_m + $half_a);

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$t['summary']} WHERE user_id=%d AND work_date=%s LIMIT 1",
            $user_id, $work_date
        ));
        if ($exists) {
            $wpdb->update($t['summary'], ['work_units' => $units], ['id' => $exists], ['%f'], ['%d']);
        } else {
            $wpdb->insert($t['summary'], [
                'user_id' => $user_id, 'work_date' => $work_date, 'work_units' => $units
            ], ['%d','%s','%f']);
        }
        return $units;
    }

    public static function rebuild_summary_for_date($work_date) {
        global $wpdb; $t = ca_tables();
        $user_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT user_id FROM {$t['logs']} WHERE work_date=%s
             UNION
             SELECT DISTINCT user_id FROM {$t['leave']} WHERE work_date=%s",
            $work_date, $work_date
        ));
        foreach ($user_ids as $uid) { self::update_summary_for(intval($uid), $work_date); }
    }

    public static function recalc_logs_for_user_range($user_id, $start_date, $end_date) {
        global $wpdb; $t = ca_tables();
        $logs = $wpdb->get_results($wpdb->prepare(
            "SELECT id, work_date, shift, checkin, checkout, is_valid
             FROM {$t['logs']}
             WHERE user_id=%d AND work_date BETWEEN %s AND %s AND checkout IS NOT NULL",
            $user_id, $start_date, $end_date
        ));
        foreach ($logs as $l) {
            $valid = self::evaluate_log_validity($l->work_date, $l->shift, $l->checkin, $l->checkout);
            if (intval($l->is_valid) !== $valid) {
                $wpdb->update($t['logs'], ['is_valid' => $valid], ['id' => $l->id], ['%d'], ['%d']);
            }
        }
    }

    public static function rebuild_summary_for_user_range($user_id, $start_date, $end_date) {
        global $wpdb; $t = ca_tables();
        $dates = $wpdb->get_col($wpdb->prepare(
            "SELECT work_date FROM (
                SELECT DISTINCT work_date FROM {$t['logs']}  WHERE user_id=%d AND work_date BETWEEN %s AND %s
                UNION
                SELECT DISTINCT work_date FROM {$t['leave']} WHERE user_id=%d AND work_date BETWEEN %s AND %s
            ) d ORDER BY work_date ASC",
            $user_id, $start_date, $end_date, $user_id, $start_date, $end_date
        ));
        foreach ($dates as $d) { self::update_summary_for($user_id, $d); }
    }
}

