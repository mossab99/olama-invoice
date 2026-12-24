<?php
/**
 * Cashier cash session workflow.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Olama_Reg_Cash_Session {

    public const VALUES=[5000,2000,1000,500,100,50,25];

    public static function countCash(array $pieces): ?int {
        if (count($pieces)!==count(self::VALUES)) return null;
        $sum=0;
        foreach(self::VALUES as $value) {
            $qty=$pieces[$value]??null;
            if ((!is_int($qty)&&!is_string($qty)) || !preg_match('/^[0-9]{1,6}$/D',(string)$qty)) return null;
            $sum+=$value*(int)$qty;
        }
        return $sum;
    }

    public static function blind(): bool {
        global $wpdb;
        $id=(int)get_current_user_id();
        if (!$id || !current_user_can('olama_review_cash_session') || Olama_Reg_Custody::account($id) || $wpdb->last_error) return true;
        return !!$wpdb->get_var("SELECT 1 FROM {$wpdb->prefix}olama_cash_sessions WHERE (cashier_id=$id OR closed_by=$id) AND status<>'closed' LIMIT 1") || !!$wpdb->last_error;
    }

    private static function t( string $name ): string {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    /** Record the release hold once, without modifying session history. */
    public static function install_hold(): void {
        global $wpdb;
        if (get_option('olama_invoice_hold_v1') || !get_option('olama_invoice_fiscal_schema_v1')) return;
        $p=$wpdb->prefix.'olama_';
        if (false===$wpdb->query('START TRANSACTION')) return;
        try {
            $session=$wpdb->get_row("SELECT * FROM {$p}cash_sessions WHERE session_no='CSH-2026-00001' FOR UPDATE");
            if ($wpdb->last_error) return;
            if ($session && $session->status!=='closed') {
                $id=(int)$session->id;
                $existing=$wpdb->get_var("SELECT id FROM {$p}billing_audit WHERE entity_type='cash_session' AND entity_id=$id AND action='cash_session_held' LIMIT 1");
                if ($wpdb->last_error) return;
                if (!$existing && 1!==$wpdb->insert($p.'billing_audit',[
                    'posting_year_id'=>$session->posting_year_id,'actor_id'=>0,'entity_type'=>'cash_session',
                    'entity_id'=>$id,'action'=>'cash_session_held','created_at'=>current_time('mysql'),
                    'after_state'=>wp_json_encode(['session_no'=>$session->session_no,'held'=>true,'reason'=>'unlinked_cash_movements'])
                ])) return;
            }
            if (false===$wpdb->query('COMMIT')) return;
            $committed=true;
        } finally {
            if (empty($committed)) $wpdb->query('ROLLBACK');
        }
        update_option('olama_invoice_hold_v1','1',false);
    }

    public static function open( array $data ): int|\WP_Error {
        $period = Olama_Reg_Fiscal_Year::posting( (string) ( $data['session_date'] ?? current_time( 'Y-m-d' ) ) );
        if ( is_wp_error( $period ) ) return $period;

        global $wpdb;

        $account_id = absint( $data['account_id'] ?? 0 );
        $cashier_id = absint( $data['cashier_id'] ?? get_current_user_id() );
        $date = self::sanitize_date( $data['session_date'] ?? current_time( 'Y-m-d' ) );
        $opening_raw = isset( $data['opening_balance'] ) ? trim( (string) $data['opening_balance'] ) : '';
        $opening = preg_match('/^\d+(?:\.\d{1,2})?$/D',$opening_raw) ? round( (float) $opening_raw, 2 ) : null;
        $notes = sanitize_textarea_field( $data['notes'] ?? '' );

        if ( ! $account_id || ! $cashier_id ) {
            return new \WP_Error( 'missing_session_data', __( 'Cash account and cashier are required.', 'olama-registration' ) );
        }
        if ( $opening === null ) {
            return new \WP_Error( 'opening_count_required', __( 'Enter the physical cash counted before opening the session.', 'olama-registration' ) );
        }
        if ( $opening < 0 ) {
            return new \WP_Error( 'invalid_opening_balance', __( 'Opening balance cannot be negative.', 'olama-registration' ) );
        }

        if (Olama_Reg_Custody::account($cashier_id)!==$account_id) return new WP_Error('cash_owner','اختر الحساب المخصص لك.');
        $account = self::get_account( $account_id );
        if ( ! $account || (string) $account->type !== 'cash' ) {
            return new \WP_Error( 'invalid_cash_account', __( 'Please select an active cash account.', 'olama-registration' ) );
        }

        $policy = Olama_Reg_Payment_Policy::can_open_cash_session( $account_id, $cashier_id );
        if ( is_wp_error( $policy ) ) {
            return $policy;
        }

        $failure=new \WP_Error('opening_failed','تعذر حفظ افتتاح الصندوق.');
        if (false===$wpdb->query('START TRANSACTION')) return $failure;
        try {
            $claim=Olama_Reg_Request::claim('open_session');
            if (is_wp_error($claim)) return $claim;
            $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}olama_financial_accounts WHERE id=%d AND type='cash' AND is_active=1 FOR UPDATE",$account_id));
            if (!$locked) return $failure;
            $existing = self::get_unsettled_account_session( $account_id );
            if ($wpdb->last_error) return $failure;
            if ( $existing ) {
                return new \WP_Error( 'session_not_settled', __( 'The previous session for this cash account must be closed and reviewed before opening another session.', 'olama-registration' ) );
            }

            $reference = self::get_opening_reference_balance( $account_id, $date );
            $opening_difference = round( $opening - $reference, 2 );

            if ( ! self::acquire_number_lock() ) {
                return new \WP_Error( 'number_lock_failed', __( 'Could not reserve a cash session number. Please try again.', 'olama-registration' ) );
            }

            $number_locked=true;
            $payload = [
                'session_no'               => self::generate_session_no(),
                'account_id'               => $account_id,
                'cashier_id'               => $cashier_id,
                'posting_year_id'          => $period,
                'session_date'             => $date,
                'opened_at'                => current_time( 'mysql' ),
                'opening_balance'          => $opening,
                'opening_reference_balance'=> $reference,
                'opening_difference_amount'=> $opening_difference,
                'expected_closing_balance' => $opening,
                'status'                   => 'open',
                'opening_notes'            => $notes ?: null,
                'notes'                    => $notes ?: null,
            ];

            if (1!==$wpdb->insert(self::t('olama_cash_sessions'),$payload)) return $failure;
            $id=(int)$wpdb->insert_id;
            if (!self::log_audit('cash_session',$id,'cash_session_opened',null,self::get($id))
                || false===$wpdb->query('COMMIT')) return $failure;
            $committed=true;
            return $id;
        } finally {
            if (empty($committed)) $wpdb->query('ROLLBACK');
            if (!empty($number_locked)) self::release_number_lock();
        }
    }

    public static function close( int $session_id, $actual_closing_balance, string $notes = '' ): true|\WP_Error {
        return self::submit_count( $session_id, $actual_closing_balance, $notes, 'open' );
    }

    public static function resubmit_count( int $session_id, $actual, string $notes = '' ): true|\WP_Error {
        return self::submit_count( $session_id, $actual, $notes, 'rejected' );
    }

    private static function transition( int $session_id, string $status, callable $apply ): true|\WP_Error {
        global $wpdb;
        $period = Olama_Reg_Fiscal_Year::guard( 'cash_session', $session_id );
        if ( is_wp_error( $period ) ) return $period;
        $failure = new \WP_Error( 'session_failed', 'تعذر حفظ الجلسة وسجل التدقيق.' );
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) return $failure;
        try {
            if (isset($_POST['cash_action'])) {
                $claim=Olama_Reg_Request::claim('session_'.$status);
                if (is_wp_error($claim)) {
                    $wpdb->query('ROLLBACK');
                    return $claim;
                }
            }
            $session = $wpdb->get_row( $wpdb->prepare(
                'SELECT * FROM ' . self::t( 'olama_cash_sessions' ) . ' WHERE id=%d AND status=%s FOR UPDATE',
                $session_id, $status
            ) );
            $result = $session ? $apply( $session ) : new \WP_Error( 'session_changed', 'تغيرت حالة الجلسة. حدّث الصفحة.' );
            if ( is_wp_error( $result ) ) {
                $wpdb->query( 'ROLLBACK' );
                return $result;
            }
            $after=self::get($session_id);
            if (is_array($result)) {
                [$result,$after->denominations]=$result;
            }
            if ( $after && self::log_audit( 'cash_session', $session_id, $result, $session, $after )
                && false !== $wpdb->query( 'COMMIT' ) ) return true;
        } catch ( \Throwable $e ) {
            error_log( 'Cash session transition failed: ' . $e->getMessage() );
        }
        $wpdb->query( 'ROLLBACK' );
        return $failure;
    }

    private static function submit_count( int $session_id, $actual_closing_balance, string $notes, string $status ): true|\WP_Error {
        return self::transition( $session_id, $status, static function ( $session ) use ( $session_id, $actual_closing_balance, $notes, $status ) {
            global $wpdb;
            $policy = Olama_Reg_Payment_Policy::can_close_cash_session( $session );
            if ( is_wp_error( $policy ) ) return $policy;
            $pieces=is_array($actual_closing_balance)?$actual_closing_balance:null;
            if ($pieces!==null || PHP_SAPI!=='cli') {
                $cents=self::countCash($pieces??[]);
                if ($cents===null) return new WP_Error('count','أدخل عدداً صحيحاً لكل فئة.');
                $actual_closing_balance=$cents/100;
            }
            $actual_raw = trim( (string) $actual_closing_balance );
            if ( $actual_raw === '' || ! is_numeric( $actual_raw ) ) {
                return new \WP_Error( 'actual_count_required', __( 'Enter the physical cash counted before closing the session.', 'olama-registration' ) );
            }

            $actual = round( (float) $actual_raw, 2 );
            if ( $actual < 0 ) {
                return new \WP_Error( 'invalid_actual_balance', __( 'Actual closing balance cannot be negative.', 'olama-registration' ) );
            }
            $totals = self::calculate_totals( $session_id );
            if ( $wpdb->last_error ) {
                return new \WP_Error( 'session_totals_failed', __( 'تعذر حساب رصيد الصندوق.', 'olama-registration' ) );
            }
            $difference = round( $actual - $totals['expected'], 2 );
            $notes = sanitize_textarea_field( $notes );

            $updated = $wpdb->update(
                self::t( 'olama_cash_sessions' ),
                [
                    'cash_in_total'            => $totals['cash_in'],
                    'cash_out_total'           => $totals['cash_out'],
                    'expected_closing_balance' => $totals['expected'],
                    'actual_closing_balance'   => $actual,
                    'difference_amount'        => $difference,
                    'closed_at'                => current_time( 'mysql' ),
                    'closed_by' => get_current_user_id(),
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_notes' => null,
                    'status'                   => 'pending_review',
                    'closing_notes'            => $notes ?: null,
                    'notes'                    => $notes ?: $session->notes,
                ],
                [ 'id' => $session_id, 'status' => $status ]
            );
            if ( $updated !== 1 ) return new \WP_Error( 'db_error', 'تعذر حفظ الجرد.' );
            return [$status === 'open' ? 'cash_session_closed' : 'cash_session_recounted',$pieces];
        } );
    }

    public static function review( int $session_id, string $decision, string $notes = '', ?int $count_id = null ): true|\WP_Error {
        if ( ! in_array( $decision, [ 'approve', 'reject' ], true ) ) {
            return new \WP_Error( 'invalid_review', 'حدد قرار المراجعة.' );
        }
        return self::transition( $session_id, 'pending_review', static function ( $session ) use ( $session_id, $decision, $notes, $count_id ) {
            global $wpdb;
            if ( $count_id !== null ) {
                $latest = $wpdb->get_var( $wpdb->prepare(
                    "SELECT MAX(id) FROM " . self::t( 'olama_billing_audit' ) . "
                     WHERE entity_type='cash_session' AND entity_id=%d AND action IN ('cash_session_closed','cash_session_recounted')",
                    $session_id
                ) );
                if ( ! $latest || (int) $latest !== $count_id ) {
                    return new \WP_Error( 'stale_count', 'تغير الجرد. حدّث الصفحة وراجع الجرد الجديد.' );
                }
            }
            if ( $decision === 'reject' && trim( sanitize_textarea_field( $notes ) ) === '' ) {
                return new \WP_Error( 'reject_reason', 'أدخل سبب طلب إعادة الجرد.' );
            }
            $policy = Olama_Reg_Payment_Policy::can_review_cash_session( $session );
            if ( is_wp_error( $policy ) ) {
                return $policy;
            }

            $notes = sanitize_textarea_field( $notes );
            if ( (abs((float)$session->difference_amount)>=0.01 || abs((float)($session->opening_difference_amount??0))>=0.01) && $notes === '' ) {
                return new \WP_Error( 'review_notes_required', __( 'Add a review note for a session with a cash difference.', 'olama-registration' ) );
            }

            $status = $decision === 'reject' ? 'rejected' : 'closed';
            $updated = $wpdb->update(
                self::t( 'olama_cash_sessions' ),
                [
                    'status'      => $status,
                    'reviewed_by' => get_current_user_id(),
                    'reviewed_at' => current_time( 'mysql' ),
                    'review_notes'=> $notes ?: null,
                    'notes'       => $notes ?: $session->notes,
                ],
                [ 'id' => $session_id, 'status' => 'pending_review' ]
            );
            if ( $updated !== 1 ) return new \WP_Error( 'db_error', 'تعذر حفظ المراجعة.' );

            if ( $status === 'closed' ) {
                $opening_variance = round( (float) ( $session->opening_difference_amount ?? 0 ), 2 );
                $closing_variance = round( (float) ( $session->difference_amount ?? 0 ), 2 );

                foreach ( [
                    [ 'phase' => 'opening', 'difference' => $opening_variance, 'notes' => $notes ],
                    [ 'phase' => 'closing', 'difference' => $closing_variance, 'notes' => $notes ?: (string) ( $session->closing_notes ?? '' ) ],
                ] as $variance ) {
                    if ( abs( $variance['difference'] ) < 0.01 ) {
                        continue;
                    }

                    $movement = Olama_Reg_Cash_Bank_Movement::record_cash_session_variance(
                        $session_id,
                        (int) $session->account_id,
                        (float) $variance['difference'],
                        (string) $variance['phase'],
                        (string) $session->session_date,
                        (string) $variance['notes']
                    );
                    if ( is_wp_error( $movement ) ) {
                        return $movement;
                    }
                }
            }

            return $status === 'closed' ? 'cash_session_reviewed' : 'cash_session_rejected';
        } );
    }

    public static function attach_payment_to_open_session( int $payment_id ): true|\WP_Error {
        global $wpdb;

        $allowed = Olama_Reg_Fiscal_Year::guard('payment',$payment_id);
        if (is_wp_error($allowed)) return $allowed;
        $payment = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::t( 'olama_payments' ) . " WHERE id = %d",
            $payment_id
        ) );
        if ( ! $payment || (string) $payment->method !== 'cash' || ! empty( $payment->cash_session_id ) ) {
            return true;
        }

        $account_id = (int) ( $payment->account_id ?: Olama_Reg_Cash_Bank_Movement::get_default_account_id( 'cash' ) );
        $payment_date = self::sanitize_date( (string) ( $payment->payment_date ?? current_time( 'Y-m-d' ) ) );
        $session = self::get_open_session_for_receipt( $account_id, (int) $payment->received_by, $payment_date );

        if ( ! $session ) {
            if ( get_option( 'olama_require_cash_session', '0' ) === '1' ) {
                return new \WP_Error( 'missing_cash_session', __( 'يتطلب القبض النقدي وجود جلسة صندوق مفتوحة وقت تسجيل السند.', 'olama-registration' ) );
            }
            return true;
        }

        $updated = $wpdb->update(
            self::t( 'olama_payments' ),
            [ 'cash_session_id' => (int) $session->id ],
            [ 'id' => $payment_id ]
        );

        if ( $updated === false ) {
            return new \WP_Error( 'db_error', $wpdb->last_error );
        }

        return true;
    }

    public static function refresh_totals( int $session_id ): array {
        global $wpdb;

        $totals = self::calculate_totals( $session_id );
        if (is_wp_error(Olama_Reg_Fiscal_Year::guard('cash_session',$session_id))) return $totals;
        $wpdb->update(
            self::t( 'olama_cash_sessions' ),
            [
                'cash_in_total'            => $totals['cash_in'],
                'cash_out_total'           => $totals['cash_out'],
                'expected_closing_balance' => $totals['expected'],
                'difference_amount'        => isset( $totals['actual'] ) ? round( $totals['actual'] - $totals['expected'], 2 ) : null,
            ],
            [ 'id' => $session_id ]
        );

        return $totals;
    }

    public static function calculate_totals( int $session_id ): array {
        global $wpdb;

        $session = self::get( $session_id );
        if ( ! $session ) {
            return [ 'cash_in' => 0.0, 'cash_out' => 0.0, 'expected' => 0.0 ];
        }

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) AS cash_in,
                COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS cash_out
             FROM " . self::t( 'olama_cash_bank_movements' ) . "
             WHERE cash_session_id = %d AND status = 'posted'",
            $session_id
        ) );

        $cash_in = round( (float) ( $row->cash_in ?? 0 ), 2 );
        $cash_out = round( (float) ( $row->cash_out ?? 0 ), 2 );
        $expected = round( (float) $session->opening_balance + $cash_in - $cash_out, 2 );

        $totals = [
            'cash_in'  => $cash_in,
            'cash_out' => $cash_out,
            'expected' => $expected,
        ];
        if ( $session->actual_closing_balance !== null ) {
            $totals['actual'] = (float) $session->actual_closing_balance;
        }

        return $totals;
    }

    public static function get( int $session_id ): ?object {
        global $wpdb;

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT s.*, a.account_name, a.account_code, u.display_name AS cashier_name
             FROM " . self::t( 'olama_cash_sessions' ) . " s
             LEFT JOIN " . self::t( 'olama_financial_accounts' ) . " a ON a.id = s.account_id
             LEFT JOIN {$wpdb->users} u ON u.ID = s.cashier_id
             WHERE s.id = %d",
            $session_id
        ) ) ?: null;
    }

    public static function get_open_session( int $account_id, int $cashier_id, ?string $date = null ): ?object {
        global $wpdb;

        if ( $date === null ) {
            return $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM " . self::t( 'olama_cash_sessions' ) . "
                 WHERE account_id = %d AND cashier_id = %d AND status = 'open'
                 ORDER BY id DESC LIMIT 1",
                $account_id,
                $cashier_id
            ) ) ?: null;
        }

        $date = self::sanitize_date( $date );
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::t( 'olama_cash_sessions' ) . "
             WHERE account_id = %d AND cashier_id = %d AND session_date = %s AND status = 'open'
             ORDER BY id DESC LIMIT 1",
            $account_id,
            $cashier_id,
            $date
        ) ) ?: null;
    }

    public static function get_sessions( array $filters = [] ): array {
        global $wpdb;

        $where = [ '1=1' ];
        $params = [];
        if (!empty($filters['year_id'])) {
            $where[] = 's.posting_year_id=%d';
            $params[] = absint($filters['year_id']);
        }
        if ( ! empty( $filters['status'] ) ) {
            $where[] = 's.status = %s';
            $params[] = sanitize_key( $filters['status'] );
        }
        if ( ! empty( $filters['account_id'] ) ) {
            $where[] = 's.account_id = %d';
            $params[] = absint( $filters['account_id'] );
        }

        $sql = "SELECT s.*, a.account_name, u.display_name AS cashier_name,
                    (SELECT MAX(log.id) FROM " . self::t( 'olama_billing_audit' ) . " log
                     WHERE log.entity_type='cash_session' AND log.entity_id=s.id
                     AND log.action IN ('cash_session_closed','cash_session_recounted')) AS count_id
                FROM " . self::t( 'olama_cash_sessions' ) . " s
                LEFT JOIN " . self::t( 'olama_financial_accounts' ) . " a ON a.id = s.account_id
                LEFT JOIN {$wpdb->users} u ON u.ID = s.cashier_id
                WHERE " . implode( ' AND ', $where ) . "
                ORDER BY s.session_date DESC, s.id DESC";

        return $params ? ( $wpdb->get_results( $wpdb->prepare( $sql, ...$params ) ) ?: [] ) : ( $wpdb->get_results( $sql ) ?: [] );
    }

    public static function get_cash_accounts(): array {
        global $wpdb;

        $accounts = $wpdb->get_results(
            "SELECT id, account_code, account_name
             FROM " . self::t( 'olama_financial_accounts' ) . "
             WHERE type = 'cash' AND is_active = 1
             ORDER BY is_default DESC, account_name ASC"
        ) ?: [];

        $today = current_time( 'Y-m-d' );
        foreach ( $accounts as $account ) {
            $account->reference_balance = self::get_opening_reference_balance( (int) $account->id, $today );
        }

        return $accounts;
    }

    public static function get_opening_reference_balance( int $account_id, ?string $session_date = null ): float {
        if ( ! $account_id ) {
            return 0.0;
        }

        $date = self::sanitize_date( $session_date ?? current_time( 'Y-m-d' ) );
        return Olama_Reg_Cash_Bank_Movement::get_account_balance( $account_id, $date );
    }

    private static function get_account( int $account_id ): ?object {
        global $wpdb;

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::t( 'olama_financial_accounts' ) . " WHERE id = %d AND is_active = 1",
            $account_id
        ) ) ?: null;
    }

    private static function get_unsettled_account_session( int $account_id ): ?object {
        global $wpdb;

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM " . self::t( 'olama_cash_sessions' ) . "
             WHERE account_id = %d AND status IN ('open', 'pending_review', 'rejected')
             ORDER BY id DESC LIMIT 1",
            $account_id
        ) ) ?: null;
    }

    /**
     * The receipt date is its accounting date and may be backdated. The cash
     * session requirement applies at recording time, not to the receipt date.
     */
    public static function get_open_session_for_receipt( int $account_id, int $cashier_id, string $receipt_date ): ?object {
        $session = self::get_open_session( $account_id, $cashier_id );
        return $session && (int)$session->posting_year_id === Olama_Reg_Fiscal_Year::active() ? $session : null;
    }

    private static function sanitize_date( string $date ): string {
        $date = sanitize_text_field( $date );
        return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : current_time( 'Y-m-d' );
    }

    private static function acquire_number_lock(): bool {
        global $wpdb;
        $locked = $wpdb->get_var( "SELECT GET_LOCK('olama_reg_cash_session_number', 5)" );

        return (string) $locked === '1';
    }

    private static function release_number_lock(): void {
        global $wpdb;
        $wpdb->get_var( "SELECT RELEASE_LOCK('olama_reg_cash_session_number')" );
    }

    private static function generate_session_no(): string {
        global $wpdb;

        $year = current_time( 'Y' );
        $base = 'CSH-' . $year . '-';
        $latest = (string) $wpdb->get_var( $wpdb->prepare(
            "SELECT session_no
             FROM " . self::t( 'olama_cash_sessions' ) . "
             WHERE session_no LIKE %s
             ORDER BY session_no DESC
             LIMIT 1",
            $wpdb->esc_like( $base ) . '%'
        ) );

        // Reserve the historical reconciliation hold identifier on new installations.
        $next = $base==='CSH-2026-' ? 2 : 1;
        if ( preg_match( '/^' . preg_quote( $base, '/' ) . '(\d+)$/', $latest, $matches ) ) {
            $next = (int) $matches[1] + 1;
        }

        return $base . str_pad( (string) $next, 5, '0', STR_PAD_LEFT );
    }

    private static function log_audit( string $entity_type, int $entity_id, string $action, ?object $before, ?object $after ): bool {
        global $wpdb;

        return $after && 1 === $wpdb->insert( self::t( 'olama_billing_audit' ), [
            'posting_year_id' => Olama_Reg_Fiscal_Year::active(),
            'entity_type'  => $entity_type,
            'entity_id'    => $entity_id,
            'action'       => $action,
            'actor_id'     => get_current_user_id(),
            'before_state' => $before ? wp_json_encode( $before ) : null,
            'after_state'  => $after ? wp_json_encode( $after ) : null,
            'ip_address'   => sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' ),
        ] );
    }
}
