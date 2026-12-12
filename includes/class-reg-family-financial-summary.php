<?php
/**
 * Olama Registration Family Financial Summary Service.
 *
 * Provides a single source of truth for all computed financial aggregates.
 * Uses a cached snapshot pattern for performance.
 *
 * @package Olama_Registration
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olama_Reg_Family_Financial_Summary {

    /**
     * Resolve any supported family reference to Core's billing UID.
     */
    private static function canonical_family_uid( string $family_reference ): string {
        $family = Olama_Reg_Core_Gateway::family( $family_reference );
        return $family ? (string) $family->family_uid : $family_reference;
    }

    /**
     * Get the full financial summary for a family in a given academic year.
     *
     * @param string $family_uid
     * @param int $academic_year_id
     * @return object
     */
    public static function get_family_summary( string $family_uid, int $academic_year_id = 0 ): object {
        global $wpdb;
        $family_uid = self::canonical_family_uid( $family_uid );
        $table = $wpdb->prefix . 'olama_family_financial_snapshots';

        $snapshot = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE family_uid = %s AND academic_year_id = %d",
            $family_uid,
            $academic_year_id
        ) );

        if ( ! $snapshot ) {
            self::rebuild_snapshot( $family_uid, $academic_year_id );
            $snapshot = $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM {$table} WHERE family_uid = %s AND academic_year_id = %d",
                $family_uid,
                $academic_year_id
            ) );
        }

        // Return snapshot if found, otherwise return a default blank object
        return $snapshot ?: (object) [
            'family_uid'               => $family_uid,
            'academic_year_id'         => $academic_year_id,
            'total_agreements'         => 0,
            'total_fees'               => 0.0,
            'total_discounts'          => 0.0,
            'gross_invoiced'           => 0.0,
            'total_paid'               => 0.0,
            'total_settlements'        => 0.0,
            'total_credit_adjustments' => 0.0,
            'total_debit_adjustments'  => 0.0,
            'net_adjustments'          => 0.0,
            'current_balance'          => 0.0,
            'oracle_balance'           => null,
            'reconciliation_difference'=> null,
            'due_now'                  => 0.0,
            'overdue'                  => 0.0,
            'previous_balance'         => 0.0,
            'unallocated_payments'     => 0.0,
        ];
    }

    /**
     * Get per-student financial breakdown for a family.
     *
     * @param string $family_uid
     * @param int $academic_year_id
     * @return object[]
     */
    public static function get_student_breakdown( string $family_uid, int $academic_year_id = 0 ): array {
        return self::hub_summary( $family_uid, $academic_year_id )->students;
    }

    /** Live invoice totals for the card and drill-down. Never add contract fees to billed amounts. */
    public static function hub_summary( string $reference, int $year, bool $details = true ): object {
        global $wpdb;
        $summary = clone self::get_family_summary( $reference, $year );
        $uid = $summary->family_uid;
        $summary->incomplete = false;
        $scope = $wpdb->prepare(
            "i.family_uid = %s AND i.status NOT IN ('draft','cancelled') AND (%d = 0 OR i.academic_year_id = %d)",
            $uid, $year, $year
        );
        // Aggregate each ledger independently to avoid multiplying payments by item count.
        $invoices = $wpdb->get_results(
            "SELECT i.id, i.student_uid, i.agreement_id, i.total, i.discount,
                (SELECT SUM(CASE WHEN a.type='credit' THEN -a.amount WHEN a.type='debit' THEN a.amount ELSE 0 END)
                 FROM {$wpdb->prefix}olama_invoice_adjustments a WHERE a.invoice_id=i.id AND a.status='issued') adjustment,
                (SELECT SUM(p.amount) FROM {$wpdb->prefix}olama_payments p WHERE p.invoice_id=i.id
                 AND p.family_uid=i.family_uid AND (p.status IS NULL OR p.status IN ('','posted','reversed'))) paid,
                (SELECT SUM(t.amount_due-t.amount_paid) FROM {$wpdb->prefix}olama_invoice_installments t
                 WHERE t.invoice_id=i.id AND t.status!='paid' AND t.due_date < CURDATE()) overdue,
                (SELECT SUM(t.amount_due-t.amount_paid) FROM {$wpdb->prefix}olama_invoice_installments t
                 WHERE t.invoice_id=i.id AND t.status!='paid' AND t.due_date <= CURDATE()) due_now
             FROM {$wpdb->prefix}olama_invoices i WHERE {$scope} ORDER BY i.id"
        );
        if ( !empty($wpdb->last_error) ) $summary->incomplete = true;
        $fees = $wpdb->get_results(
            "SELECT f.invoice_id, f.student_uid, f.child_id, f.net_amount, f.discount
             FROM {$wpdb->prefix}olama_agreement_fees f JOIN {$wpdb->prefix}olama_invoices i ON i.id=f.invoice_id
             WHERE {$scope} AND COALESCE(f.status,'') NOT IN ('cancelled','cancelled_by_adjustment') ORDER BY f.id"
        );
        if ( !empty($wpdb->last_error) ) $summary->incomplete = true;
        $items = $wpdb->get_results(
            "SELECT d.invoice_id, d.student_uid, d.line_total, d.agreement_fee_id,
                    f.student_uid fee_student, f.child_id, f.discount fee_discount
             FROM {$wpdb->prefix}olama_invoice_items d JOIN {$wpdb->prefix}olama_invoices i ON i.id=d.invoice_id
             LEFT JOIN {$wpdb->prefix}olama_agreement_fees f ON f.id=d.agreement_fee_id
             WHERE {$scope} ORDER BY d.id"
        );
        if ( !empty($wpdb->last_error) ) $summary->incomplete = true;
        $names = $aliases = $allocated = [];
        if ( $details ) {
            foreach ( Olama_Reg_Core_Gateway::students_for_family( $uid ) as $student ) {
                $names[$student->student_uid] = $student->display_name;
                if ( !empty( $student->oracle_student_id ) ) {
                    $aliases[$student->oracle_student_id] = $student->student_uid;
                }
            }
            $allocations = $wpdb->get_results(
                "SELECT i.id, pa.student_uid, SUM(pa.amount) amount
                 FROM {$wpdb->prefix}olama_payment_allocations pa
                 JOIN {$wpdb->prefix}olama_invoices i ON i.id=pa.invoice_id
                 JOIN {$wpdb->prefix}olama_payments p ON p.id=pa.payment_id AND p.invoice_id=i.id
                 WHERE {$scope} AND p.family_uid=i.family_uid AND pa.type IN ('normal','reversal')
                   AND (p.status IS NULL OR p.status IN ('','posted','reversed'))
                 GROUP BY i.id, pa.student_uid"
            );
            if ( !empty($wpdb->last_error) ) $summary->incomplete = true;
            foreach ( $allocations as $line ) {
                $key = $aliases[$line->student_uid] ?? (string) $line->student_uid;
                $allocated[$line->id][$key] = ($allocated[$line->id][$key] ?? 0) + (float) $line->amount;
            }
        }
        $fee_lines = $item_lines = [];
        foreach ( $fees as $line ) $fee_lines[$line->invoice_id][] = $line;
        foreach ( $items as $line ) $item_lines[$line->invoice_id][] = $line;

        $empty = ['gross'=>0, 'discount'=>0, 'adjustment'=>0, 'total_invoiced'=>0, 'total_paid'=>0, 'remaining'=>0, 'overdue'=>0];
        $sources = ['contracts'=>$empty, 'extras'=>$empty];
        $students = [];
        $due = 0;
        foreach ( $invoices as $i ) {
            $linked = $fee_lines[$i->id] ?? [];
            $lines = $item_lines[$i->id] ?? [];
            $contract = $i->agreement_id || $linked || array_filter(array_column($lines, 'agreement_fee_id'));
            $source = $contract ? 'contracts' : 'extras';
            // Older contract invoices have student identities only on their fee rows.
            if ( $linked && !array_filter(array_column($lines, 'student_uid'))
                && !array_filter(array_column($lines, 'agreement_fee_id')) ) {
                $lines = $linked;
            }
            $weights = [];
            foreach ( $lines as $line ) {
                $id = ($line->student_uid ?: ($line->fee_student ?? null)) ?: (($line->child_id ?? null) ?: $i->student_uid);
                $key = $aliases[$id] ?? (string) $id;
                $weights[$key] = ($weights[$key] ?? 0) + max(0, (float) ($line->line_total ?? $line->net_amount));
            }
            if ( !array_sum($weights) ) $weights = [ (string) $i->student_uid => 1 ];
            $discount = (float) $i->discount;
            // Generated agreement items are already net of the fee discount.
            if ( $contract && !$discount ) {
                $discount = $linked ? array_sum(array_column($linked,'discount')) : array_sum(array_column($lines,'fee_discount'));
            }
            $net = round($i->total + (float) $i->adjustment, 2);
            $paid = (float) $i->paid;
            $remaining = round($net - $paid, 2);
            $late = min(max(0, $remaining), max(0, (float) $i->overdue));
            $due += min(max(0, $remaining), max(0, (float) $i->due_now));
            $row = &$sources[$source];
            $row['gross'] += $i->total + $discount;
            $row['discount'] += $discount;
            $row['adjustment'] += (float) $i->adjustment;
            $row['total_invoiced'] += $net;
            $row['total_paid'] += $paid;
            $row['remaining'] += $remaining;
            $row['overdue'] += $late;
            unset($row);
            if ( !$details ) continue;

            $shares = self::split_amount($net, $weights);
            if ( count($shares) === 1 ) {
                $payments = [array_key_first($shares) => $paid];
            } else {
                $payments = array_intersect_key($allocated[$i->id] ?? [], $shares);
                $unassigned = round($paid - array_sum($payments), 2);
                if ( $unassigned ) $payments[''] = ($payments[''] ?? 0) + $unassigned;
            }
            $open = [];
            foreach ( $shares as $key => $value ) $open[$key] = max(0, $value - ($payments[$key] ?? 0));
            $arrears = self::split_amount($late, $open);
            foreach ( $shares + $payments as $key => $_ ) {
                $students[$key] ??= (object) [
                    'student_uid' => $key ?: 'unassigned',
                    'student_name' => $key === '' ? 'خدمات ومدفوعات عامة للعائلة' : ($names[$key] ?? $key),
                    'contracts'=>0, 'extras'=>0, 'total_invoiced'=>0, 'total_paid'=>0, 'remaining'=>0, 'overdue'=>0,
                ];
                $student = $students[$key];
                $student->$source += $shares[$key] ?? 0;
                $student->total_invoiced += $shares[$key] ?? 0;
                $student->total_paid += $payments[$key] ?? 0;
                $student->remaining = round($student->total_invoiced - $student->total_paid, 2);
                $student->overdue += $arrears[$key] ?? 0;
            }
        }
        $summary->sources = $sources;
        $summary->students = array_values($students);
        $summary->net_billed = array_sum(array_column($sources,'total_invoiced'));
        $summary->total_paid = array_sum(array_column($sources,'total_paid'));
        $summary->net_adjustments = array_sum(array_column($sources,'adjustment'));
        $summary->snapshot_balance = (float) $summary->current_balance;
        $summary->current_balance = round($summary->net_billed - $summary->total_paid + $summary->previous_balance, 2);
        $summary->overdue = array_sum(array_column($sources,'overdue')) + max(0, $summary->previous_balance);
        $summary->due_now = $due + max(0, $summary->previous_balance);
        return $summary;
    }

    /** Cumulative rounding keeps the sum exact, even for a one-cent discount. */
    private static function split_amount( float $amount, array $weights ): array {
        $total = array_sum($weights);
        $result = [];
        $running = $assigned = 0;
        foreach ( $weights as $key => $weight ) {
            $running += $weight;
            $target = $total ? round($amount * $running / $total, 2) : 0;
            $result[$key] = round($target - $assigned, 2);
            $assigned = $target;
        }
        return $result;
    }

    /**
     * Get per-agreement financial breakdown for a family.
     *
     * @param string $family_uid
     * @param int $academic_year_id
     * @return object[]
     */
    public static function get_agreement_breakdown( string $family_uid, int $academic_year_id = 0 ): array {
        global $wpdb;

        $agreements = $wpdb->get_results( $wpdb->prepare(
            "SELECT a.id AS agreement_id, a.agreement_number, a.activity_type, a.status,
                   (SELECT COALESCE(SUM(net_amount), 0)
                    FROM {$wpdb->prefix}olama_agreement_fees
                    WHERE agreement_id = a.id
                      AND COALESCE(status, '') NOT IN ('cancelled', 'cancelled_by_adjustment')) AS total_fees,
                   (SELECT COALESCE(SUM(total), 0) FROM {$wpdb->prefix}olama_invoices WHERE agreement_id = a.id AND status NOT IN ('draft', 'cancelled')) AS total_invoiced,
                   (SELECT COALESCE(SUM(p.amount), 0) FROM {$wpdb->prefix}olama_payments p
                    INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = p.invoice_id
                    WHERE i.agreement_id = a.id AND (p.status IS NULL OR p.status = '' OR p.status IN ('posted', 'reversed'))) AS total_paid
            FROM {$wpdb->prefix}olama_agreements a
            WHERE a.payer_type = 'family' AND a.payer_id = %s AND a.status != 'cancelled'
              AND (%d = 0 OR a.academic_year_id = %d)
            ORDER BY a.created_at DESC",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) ) ?: [];

        foreach ( $agreements as $agr ) {
            // Fetch student names for this agreement
            $student_names = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT COALESCE(s.student_name, ap.student_uid)
                 FROM {$wpdb->prefix}olama_agreement_participants ap
                 LEFT JOIN " . olama_core()->read_models()->table( 'students' ) . " s
                    ON s.student_uid = ap.student_uid
                    OR (
                        s.oracle_student_id = COALESCE(NULLIF(ap.oracle_student_id, ''), ap.student_uid)
                        AND (
                            s.family_uid = ap.family_uid
                            OR s.oracle_family_id = COALESCE(NULLIF(ap.oracle_family_id, ''), ap.family_uid)
                        )
                    )
                 WHERE ap.agreement_id = %d AND ap.participant_type = 'student'",
                $agr->agreement_id
            ) ) ?: [];

            $agr->students = implode( ', ', $student_names );
            $agr->total_fees = (float) $agr->total_fees;
            $agr->total_invoiced = (float) $agr->total_invoiced;
            $agr->total_paid = (float) $agr->total_paid;
            $agr->remaining = round( max( 0.0, $agr->total_fees - $agr->total_paid ), 3 );
        }

        return $agreements;
    }

    /**
     * Get the total amount due right now (installments with due_date <= today).
     *
     * @param string $family_uid
     * @param int $academic_year_id
     * @return float
     */
    public static function get_due_now( string $family_uid, int $academic_year_id = 0 ): float {
        global $wpdb;

        return (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(inst.amount_due - inst.amount_paid), 0)
             FROM {$wpdb->prefix}olama_invoice_installments inst
             INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = inst.invoice_id
             WHERE i.family_uid = %s
               AND inst.due_date <= CURDATE()
               AND inst.status != 'paid'
               AND i.status NOT IN ('draft', 'cancelled')
               AND (%d = 0 OR i.academic_year_id = %d)",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );
    }

    /**
     * Get the total overdue amount (installments past due_date, not fully paid).
     *
     * @param string $family_uid
     * @param int $academic_year_id
     * @return float
     */
    public static function get_overdue( string $family_uid, int $academic_year_id = 0 ): float {
        global $wpdb;

        return (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(inst.amount_due - inst.amount_paid), 0)
             FROM {$wpdb->prefix}olama_invoice_installments inst
             INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = inst.invoice_id
             WHERE i.family_uid = %s
               AND inst.due_date < CURDATE()
               AND inst.status != 'paid'
               AND i.status NOT IN ('draft', 'cancelled')
               AND (%d = 0 OR i.academic_year_id = %d)",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );
    }

    /**
     * Get total unallocated payments.
     * (Payments where total amount > sum of allocations)
     *
     * @param string $family_uid
     * @param int $academic_year_id
     * @return float
     */
    public static function get_unallocated_payments( string $family_uid, int $academic_year_id = 0 ): float {
        global $wpdb;

        return (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(unallocated), 0) FROM (
                SELECT p.amount - COALESCE(alloc.total_allocated, 0) AS unallocated
                FROM {$wpdb->prefix}olama_payments p
                INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = p.invoice_id
                LEFT JOIN (
                    SELECT payment_id, SUM(amount) AS total_allocated
                    FROM {$wpdb->prefix}olama_payment_allocations
                    WHERE type = 'normal'
                    GROUP BY payment_id
                ) alloc ON alloc.payment_id = p.id
                WHERE p.family_uid = %s AND i.family_uid = p.family_uid
                  AND (p.status IS NULL OR p.status = '' OR p.status IN ('posted', 'reversed'))
                  AND i.status NOT IN ('draft','cancelled')
                  AND (%d = 0 OR i.academic_year_id = %d)
            ) AS subquery WHERE unallocated > 0",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );
    }

    /**
     * Rebuild the snapshot cache for a family/year.
     *
     * @param string $family_uid
     * @param int $academic_year_id
     */
    public static function rebuild_snapshot( string $family_uid, int $academic_year_id = 0 ): void {
        global $wpdb;
        $family_uid = self::canonical_family_uid( $family_uid );
        $table = $wpdb->prefix . 'olama_family_financial_snapshots';

        // 1. Calculate agreements count
        $total_agreements = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT a.id)
             FROM {$wpdb->prefix}olama_agreements a
             WHERE a.payer_type = 'family' AND a.payer_id = %s AND a.status != 'cancelled'
               AND (%d = 0 OR a.academic_year_id = %d)",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );

        // 2. Calculate fees & discounts
        $fees_row = $wpdb->get_row( $wpdb->prepare(
            "SELECT COALESCE(SUM(af.amount), 0) AS total_fees, COALESCE(SUM(af.discount), 0) AS total_discounts
             FROM {$wpdb->prefix}olama_agreement_fees af
             INNER JOIN {$wpdb->prefix}olama_agreements a ON a.id = af.agreement_id
             WHERE a.payer_type = 'family' AND a.payer_id = %s AND a.status != 'cancelled'
               AND (%d = 0 OR a.academic_year_id = %d)",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );
        $total_fees = (float) ( $fees_row->total_fees ?? 0 );
        $total_discounts = (float) ( $fees_row->total_discounts ?? 0 );

        // 3. Calculate gross invoiced
        $gross_invoiced = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(total), 0) FROM {$wpdb->prefix}olama_invoices
             WHERE family_uid = %s AND status NOT IN ('draft', 'cancelled')
               AND (%d = 0 OR academic_year_id = %d)",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );

        // 4. Calculate total paid (include posted normal payments + posted reversal counterparts)
        $total_paid = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(p.amount), 0) FROM {$wpdb->prefix}olama_payments p
             INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = p.invoice_id
             WHERE p.family_uid = %s AND i.family_uid = p.family_uid
               AND (p.status IS NULL OR p.status = '' OR p.status IN ('posted', 'reversed'))
               AND i.status NOT IN ('draft','cancelled')
               AND (%d = 0 OR i.academic_year_id = %d)",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );

        // 5. Calculate total settlements (separate, not subtracted from balance)
        $settlement_clause = '';
        $settlement_params = [$family_uid];
        if ( $academic_year_id > 0 ) {
            $year_row = $wpdb->get_row( $wpdb->prepare(
                "SELECT start_date, end_date FROM {$wpdb->prefix}olama_academic_years WHERE id = %d",
                $academic_year_id
            ) );
            if ( $year_row ) {
                $settlement_clause = " AND settlement_date BETWEEN %s AND %s";
                $settlement_params[] = $year_row->start_date;
                $settlement_params[] = $year_row->end_date;
            }
        }
        $total_settlements = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(settled_amount), 0) FROM {$wpdb->prefix}olama_settlement_receipts
             WHERE family_id = %s AND status = 'settled'{$settlement_clause}",
            ...$settlement_params
        ) );

        // 6. Calculate invoice adjustments
        $adjustments_row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN ia.type = 'credit' THEN ia.amount ELSE 0 END), 0) AS credit_total,
                COALESCE(SUM(CASE WHEN ia.type = 'debit' THEN ia.amount ELSE 0 END), 0) AS debit_total
             FROM {$wpdb->prefix}olama_invoice_adjustments ia
             INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = ia.invoice_id
             WHERE i.family_uid = %s
               AND ia.status = 'issued'
               AND i.status NOT IN ('draft','cancelled')
               AND (%d = 0 OR i.academic_year_id = %d)",
            $family_uid,
            $academic_year_id,
            $academic_year_id
        ) );
        $total_credit_adjustments = (float) ( $adjustments_row->credit_total ?? 0 );
        $total_debit_adjustments  = (float) ( $adjustments_row->debit_total ?? 0 );
        $net_adjustments          = $total_debit_adjustments - $total_credit_adjustments;

        // 6.5 Calculate previous balance
        $previous_balance = self::get_previous_balance( $family_uid, $academic_year_id );

        // 7. Calculate current balance
        $current_balance = $gross_invoiced + $net_adjustments - $total_paid + $previous_balance;

        // 8. Calculate due now & overdue
        $due_now = self::get_due_now( $family_uid, $academic_year_id ) + $previous_balance;
        $overdue = self::get_overdue( $family_uid, $academic_year_id ) + $previous_balance;

        // 9. Calculate unallocated payments
        $unallocated_payments = self::get_unallocated_payments( $family_uid, $academic_year_id );

        // Oracle is a read-only comparison ledger. It never changes the local
        // operational balance or causes local payments to be counted twice.
        $family = Olama_Reg_Core_Gateway::family( $family_uid );
        $oracle_data = Olama_Reg_Core_Gateway::oracle_financial( $family_uid, $academic_year_id );
        $oracle_summary = $oracle_data['summary'] ?? null;
        $oracle_balance = $oracle_summary
            ? (float) ( is_array( $oracle_summary ) ? ( $oracle_summary['balance'] ?? 0 ) : ( $oracle_summary->balance ?? 0 ) )
            : null;
        $reconciliation_difference = $oracle_balance !== null
            ? $current_balance - $oracle_balance
            : null;
        $study_year = (string) ( $oracle_data['study_year'] ?? '' );

        // MD5 Hash of data inputs for calculation cache integrity
        $hash_input = implode( '|', [
            $total_agreements,
            $total_fees,
            $total_discounts,
            $gross_invoiced,
            $total_paid,
            $total_settlements,
            $net_adjustments,
            $due_now,
            $overdue,
            $previous_balance,
            $unallocated_payments
        ] );
        $hash = md5( $hash_input );

        // Save snapshot to DB
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$table} (
                family_uid, oracle_family_id, academic_year_id, study_year,
                total_agreements, total_fees, total_discounts,
                gross_invoiced, total_paid, total_settlements, total_credit_adjustments,
                total_debit_adjustments, net_adjustments, current_balance, oracle_balance,
                reconciliation_difference, due_now, overdue,
                previous_balance, unallocated_payments, calculated_at, calculation_hash
            ) VALUES (
                %s, %s, %d, %s,
                %d, %f, %f,
                %f, %f, %f, %f,
                %f, %f, %f, %f,
                %f, %f, %f,
                %f, %f, NOW(), %s
            ) ON DUPLICATE KEY UPDATE
                oracle_family_id = VALUES(oracle_family_id),
                study_year = VALUES(study_year),
                total_agreements = VALUES(total_agreements),
                total_fees = VALUES(total_fees),
                total_discounts = VALUES(total_discounts),
                gross_invoiced = VALUES(gross_invoiced),
                total_paid = VALUES(total_paid),
                total_settlements = VALUES(total_settlements),
                total_credit_adjustments = VALUES(total_credit_adjustments),
                total_debit_adjustments = VALUES(total_debit_adjustments),
                net_adjustments = VALUES(net_adjustments),
                current_balance = VALUES(current_balance),
                oracle_balance = VALUES(oracle_balance),
                reconciliation_difference = VALUES(reconciliation_difference),
                due_now = VALUES(due_now),
                overdue = VALUES(overdue),
                previous_balance = VALUES(previous_balance),
                unallocated_payments = VALUES(unallocated_payments),
                calculated_at = NOW(),
                calculation_hash = VALUES(calculation_hash)",
            $family_uid,
            $family ? $family->oracle_family_id : null,
            $academic_year_id,
            $study_year,
            $total_agreements,
            $total_fees,
            $total_discounts,
            $gross_invoiced,
            $total_paid,
            $total_settlements,
            $total_credit_adjustments,
            $total_debit_adjustments,
            $net_adjustments,
            $current_balance,
            $oracle_balance,
            $reconciliation_difference,
            $due_now,
            $overdue,
            $previous_balance,
            $unallocated_payments,
            $hash
        ) );
    }

    /**
     * Get carry-forward previous balance of all academic years prior to the specified one.
     *
     * @param string $family_uid
     * @param int $academic_year_id
     * @return float
     */
    public static function get_previous_balance( string $family_uid, int $academic_year_id ): float {
        global $wpdb;

        if ( ! $academic_year_id ) {
            return 0.0;
        }

        // Get start date of the current target year
        $target_year = $wpdb->get_row( $wpdb->prepare(
            "SELECT start_date FROM {$wpdb->prefix}olama_academic_years WHERE id = %d",
            $academic_year_id
        ) );

        if ( ! $target_year ) {
            return 0.0;
        }

        // Find all academic years with start_date < target start_date
        $prior_years = $wpdb->get_col( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}olama_academic_years WHERE start_date < %s",
            $target_year->start_date
        ) );

        if ( empty( $prior_years ) ) {
            return 0.0;
        }

        $previous_balance = 0.0;

        foreach ( $prior_years as $prior_year_id ) {
            $prior_year_id = (int) $prior_year_id;

            // Compute the financial totals for this prior year specifically (non-cumulatively)
            // 1. Gross invoiced for this prior year
            $gross_invoiced = (float) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(total), 0) FROM {$wpdb->prefix}olama_invoices
                 WHERE family_uid = %s AND status NOT IN ('draft', 'cancelled')
                   AND academic_year_id = %d",
                $family_uid,
                $prior_year_id
            ) );

            // 2. Paid for this prior year
            $total_paid = (float) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(p.amount), 0) FROM {$wpdb->prefix}olama_payments p
                 INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = p.invoice_id
                 WHERE p.family_uid = %s AND i.family_uid = p.family_uid
                   AND (p.status IS NULL OR p.status = '' OR p.status IN ('posted', 'reversed'))
                   AND i.status NOT IN ('draft','cancelled')
                   AND i.academic_year_id = %d",
                $family_uid,
                $prior_year_id
            ) );

            // 3. Adjustments for this prior year
            $adjustments_row = $wpdb->get_row( $wpdb->prepare(
                "SELECT
                    COALESCE(SUM(CASE WHEN ia.type = 'credit' THEN ia.amount ELSE 0 END), 0) AS credit_total,
                    COALESCE(SUM(CASE WHEN ia.type = 'debit' THEN ia.amount ELSE 0 END), 0) AS debit_total
                 FROM {$wpdb->prefix}olama_invoice_adjustments ia
                 INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = ia.invoice_id
                 WHERE i.family_uid = %s
                   AND ia.status = 'issued'
                   AND i.status NOT IN ('draft','cancelled')
                   AND i.academic_year_id = %d",
                $family_uid,
                $prior_year_id
            ) );
            $total_credit = (float) ( $adjustments_row->credit_total ?? 0 );
            $total_debit  = (float) ( $adjustments_row->debit_total ?? 0 );
            $net_adjustments = $total_debit - $total_credit;

            // Prior year specific balance
            $prior_balance = $gross_invoiced + $net_adjustments - $total_paid;
            $previous_balance += $prior_balance;
        }

        return $previous_balance;
    }

    /**
     * Invalidate the snapshot cache for a family.
     *
     * @param string $family_uid
     * @param int $academic_year_id
     */
    public static function invalidate_snapshot( string $family_uid, int $academic_year_id = 0 ): void {
        global $wpdb;
        $family = Olama_Reg_Core_Gateway::family( $family_uid );
        $family_uid = $family ? (string) $family->family_uid : $family_uid;
        $table = $wpdb->prefix . 'olama_family_financial_snapshots';

        if ( $academic_year_id > 0 ) {
            $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$table}
                 WHERE academic_year_id = %d
                   AND (family_uid = %s OR oracle_family_id = %s)",
                $academic_year_id,
                $family_uid,
                $family ? (string) $family->oracle_family_id : ''
            ) );
        } else {
            $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$table}
                 WHERE family_uid = %s OR oracle_family_id = %s",
                $family_uid,
                $family ? (string) $family->oracle_family_id : ''
            ) );
        }
    }
}
