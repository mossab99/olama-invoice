<?php
defined('ABSPATH') || exit;

/** The Core year is the fiscal period. Document ownership and posting are separate axes. */
final class Olama_Reg_Fiscal_Year {
    private const OPTION = 'olama_invoice_fiscal_schema_v1';
    private const LEGACY = '2026-2027';
    private static bool $locked = false;
    private static string $failure = '';

    private static function lock(): bool {
        global $wpdb;
        if (self::$locked) return true;
        $name = 'olama_period_' . substr(md5(DB_NAME . $wpdb->prefix), 0, 24);
        if (1 !== (int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $name))) return false;
        self::$locked = true;
        register_shutdown_function(static function () use ($wpdb, $name) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
            self::$locked = false;
        });
        return true;
    }

    private static function run(string $sql): void {
        global $wpdb;
        if (false === $wpdb->query($sql)) throw new RuntimeException($wpdb->last_error);
    }

    private static function preserve_timestamp(string $table): string {
        global $wpdb;
        $columns = $wpdb->get_col("SHOW COLUMNS FROM $table");
        if (!$columns) throw new RuntimeException('تعذر قراءة أعمدة الترحيل.');
        return in_array('updated_at',$columns,true) ? ', updated_at=updated_at' : '';
    }

    public static function install(): void {
        global $wpdb;
        if (get_option(self::OPTION)) return;
        $p = $wpdb->prefix . 'olama_';
        try {
            if (!self::lock()) throw new RuntimeException('تعذر حجز قفل الترحيل.');
            if (get_option(self::OPTION)) return;
            $years = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM {$p}academic_years WHERE code=%s OR year_name=%s", self::LEGACY, self::LEGACY
            ));
            if ($wpdb->last_error || count($years) > 1) throw new RuntimeException('تعذر تحديد السنة 2026-2027 بصورة فريدة.');
            $base = (int)($years[0] ?? 0);
            $tables = ['payments','invoice_adjustments','cash_bank_movements','cash_sessions','settlement_receipts','billing_audit','financial_accounts'];
            if ($wpdb->get_var("SHOW TABLES LIKE '{$p}account_transfers'") === $p.'account_transfers') $tables[] = 'account_transfers';
            foreach ($tables as $suffix) {
                $table = $p.$suffix;
                $columns = $wpdb->get_col("SHOW COLUMNS FROM $table");
                if (!$columns) throw new RuntimeException("تعذر قراءة $table");
                if (!in_array('posting_year_id',$columns,true)) {
                    self::run("ALTER TABLE $table ADD posting_year_id BIGINT UNSIGNED NULL, ADD KEY posting_year_id (posting_year_id)");
                }
            }
            self::run("CREATE TABLE IF NOT EXISTS {$p}fiscal_events (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, year_id BIGINT UNSIGNED NOT NULL,
                action VARCHAR(24) NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
                reason TEXT NOT NULL, snapshot LONGTEXT NOT NULL, created_at DATETIME NOT NULL,
                KEY year_action(year_id,action)
            ) ENGINE=InnoDB " . $wpdb->get_charset_collate());
            self::run('START TRANSACTION');
            foreach (['agreements','invoices'] as $source) {
                $other = $wpdb->get_var("SELECT COUNT(*) FROM {$p}$source WHERE COALESCE(academic_year_id,0) NOT IN (0,$base)
                    OR (COALESCE(study_year,'')!='' AND REPLACE(study_year,'/','-')!='2026-2027')");
                if ($other === null || (int)$other) throw new RuntimeException('توجد مستندات لسنة أخرى. أوقف الترحيل لحماية ارتباطاتها.');
                if (!$base && $wpdb->get_var("SELECT id FROM {$p}$source LIMIT 1")) throw new RuntimeException('السنة 2026-2027 غير معرفة.');
                $keep = self::preserve_timestamp($p.$source);
                if ($base) self::run("UPDATE {$p}$source SET academic_year_id=$base,study_year='2026-2027'{$keep}
                    WHERE COALESCE(academic_year_id,0)=0 OR COALESCE(study_year,'')=''");
            }
            if ($wpdb->get_var("SHOW TABLES LIKE '{$p}reg_financial'") === $p.'reg_financial') {
                $conflicts = $wpdb->get_var("SELECT COUNT(*) FROM {$p}reg_financial WHERE COALESCE(academic_year_id,0) NOT IN (0,$base)");
                if ($conflicts === null || $conflicts || (!$base && $wpdb->get_var("SELECT id FROM {$p}reg_financial LIMIT 1"))) {
                    throw new RuntimeException('تعذر تحديد سنة الاستحقاقات السابقة.');
                }
                $keep = self::preserve_timestamp($p.'reg_financial');
                if ($base) self::run("UPDATE {$p}reg_financial SET academic_year_id=$base{$keep} WHERE COALESCE(academic_year_id,0)=0");
            }
            if ($wpdb->get_var("SHOW TABLES LIKE '{$p}family_financial_snapshots'") === $p.'family_financial_snapshots') {
                self::run("DELETE FROM {$p}family_financial_snapshots");
            }
            $counts = [];
            foreach ($tables as $suffix) {
                if (!$base && $suffix === 'financial_accounts') continue;
                if (!$base && $wpdb->get_var("SELECT id FROM {$p}$suffix LIMIT 1")) throw new RuntimeException('السنة 2026-2027 غير معرفة.');
                $keep = self::preserve_timestamp($p.$suffix);
                self::run("UPDATE {$p}$suffix SET posting_year_id=$base{$keep} WHERE COALESCE(posting_year_id,0)=0");
                $counts[$suffix] = $wpdb->rows_affected;
            }
            if ($base) self::event($base,'migration','إسناد العمليات السابقة إلى السنة 2026-2027', $counts);
            self::run('COMMIT');
            update_option(self::OPTION, ['legacy_year'=>$base, 'rows'=>$counts],false);
            self::$failure = '';
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            self::$failure = $e->getMessage();
            add_action('admin_notices', static function () {
                if (current_user_can('manage_options')) echo '<div class="notice notice-error"><p>تعذر ترحيل السنة المالية. '.esc_html(self::$failure).'</p></div>';
            });
        }
    }

    public static function active(): int {
        global $wpdb;
        $p = $wpdb->prefix.'olama_';
        return (int)$wpdb->get_var("SELECT y.id FROM {$p}core_academic_context c
            JOIN {$p}academic_years y ON y.id=c.academic_year_id
            WHERE c.id=1 AND c.semester_id>0 AND y.lifecycle_status='open' AND y.is_active=1");
    }

    public static function closed(int $year): bool {
        global $wpdb;
        $action = $wpdb->get_var($wpdb->prepare("SELECT action FROM {$wpdb->prefix}olama_fiscal_events
            WHERE year_id=%d AND action IN ('close','reopen') ORDER BY id DESC LIMIT 1", $year));
        return $wpdb->last_error || $action === 'close';
    }

    /** Writes acquire the same request-scoped lock as year closing. */
    public static function posting(string $date = ''): int|WP_Error {
        global $wpdb;
        if (!get_option(self::OPTION) || !self::lock()) {
            return new WP_Error('period_unavailable','تعذر تأكيد السنة المالية. أعد المحاولة بعد اكتمال الترحيل.');
        }
        $id = self::active();
        if (!$id || self::closed($id)) return new WP_Error('period_closed','لا توجد سنة مالية مفتوحة للترحيل.');
        $check = Olama_Reg_Academic_Year_Context::assert_writable($id);
        if (is_wp_error($check)) return $check;
        if ($date !== '') {
            $p = $wpdb->prefix.'olama_';
            // Registration can start before the first school day. Never backdate into a prior period.
            $valid = $wpdb->get_var($wpdb->prepare("SELECT y.id FROM {$p}academic_years y WHERE y.id=%d
                AND %s > COALESCE((SELECT MAX(prev.end_date) FROM {$p}academic_years prev
                    WHERE prev.start_date < y.start_date), MAKEDATE(YEAR(y.start_date),1) - INTERVAL 1 DAY)
                AND %s < COALESCE((SELECT MIN(nxt.start_date) FROM {$p}academic_years nxt
                    WHERE nxt.start_date > y.start_date), DATE_ADD(y.start_date, INTERVAL 1 YEAR))", $id,$date,$date));
            if (!$valid || $date > current_time('Y-m-d')) return new WP_Error('period_date','تاريخ الحركة خارج السنة المفتوحة أو في المستقبل.');
        }
        return $id;
    }

    /** Whole-database utilities must not mutate history in a different period. */
    public static function allow_bulk_changes(): true|WP_Error {
        global $wpdb;
        $year = self::posting();
        if (is_wp_error($year)) return $year;
        foreach (['agreements','invoices','reg_financial','payments','cash_sessions','cash_bank_movements','settlement_receipts','financial_accounts','billing_audit'] as $table) {
            $field = in_array($table,['agreements','invoices','reg_financial'],true) ? 'academic_year_id' : 'posting_year_id';
            $count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}olama_$table WHERE COALESCE($field,0)<>$year");
            if ($count === null || $count) return new WP_Error('history_locked','تتعذر العملية الشاملة لوجود بيانات خارج السنة المفتوحة أو تعذر التحقق منها.');
        }
        return true;
    }

    public static function collectible(int $documentYear,int $postingYear): bool {
        global $wpdb;
        return (bool)$wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}olama_academic_years d JOIN {$wpdb->prefix}olama_academic_years p
             ON p.id=%d WHERE d.id=%d AND (d.id=p.id OR d.start_date<p.start_date)", $postingYear,$documentYear
        ));
    }

    public static function selector(int $selected, string $name='year_id'): void {
        global $wpdb;
        echo '<label>السنة المالية <select name="'.esc_attr($name).'"><option value="0">جميع السنوات</option>';
        foreach ($wpdb->get_results("SELECT id,year_name FROM {$wpdb->prefix}olama_academic_years ORDER BY start_date DESC") as $year) {
            echo '<option value="'.(int)$year->id.'" '.selected($selected,$year->id,false).'>'.esc_html($year->year_name).'</option>';
        }
        echo '</select></label>';
    }

    public static function guard(string $kind, int $id, string $date = ''): true|WP_Error {
        global $wpdb;
        $year = self::posting($date);
        if (is_wp_error($year)) return $year;
        $p = $wpdb->prefix.'olama_';
        $sql = match ($kind) {
            'agreement'=>'SELECT academic_year_id FROM '.$p.'agreements WHERE id=%d',
            'invoice'=>'SELECT academic_year_id FROM '.$p.'invoices WHERE id=%d',
            'fee','clause','amendment'=>"SELECT a.academic_year_id FROM {$p}agreement_{$kind}s x INNER JOIN {$p}agreements a ON a.id=x.agreement_id WHERE x.id=%d",
            'payment','cash_session','settlement_receipt','invoice_adjustment'=>"SELECT posting_year_id FROM {$p}{$kind}s WHERE id=%d",
            'financial'=>"SELECT academic_year_id FROM {$p}reg_financial WHERE id=%d",
            'year'=>null,
        };
        $owner = $sql ? (int)$wpdb->get_var($wpdb->prepare($sql,$id)) : $id;
        if (!$owner || $owner !== $year) return new WP_Error('document_locked','المستند خارج السنة المالية المفتوحة. يمكن تحصيل الذمم السابقة بسند جديد فقط.');
        return true;
    }

    private static function event(int $year,string $action,string $reason,array $snapshot): void {
        global $wpdb;
        if (!$wpdb->insert($wpdb->prefix.'olama_fiscal_events',[
            'year_id'=>$year,'action'=>$action,'actor_id'=>get_current_user_id(),'reason'=>$reason,
            'snapshot'=>wp_json_encode($snapshot),'created_at'=>current_time('mysql'),
        ])) throw new RuntimeException('تعذر حفظ سجل الإقفال.');
    }


    /** Per invoice, reconstruct the closing position without today's mutable balance or paid status. */
    public static function debts(int $year, string $family = '', int $customer = 0, string $student = ''): array {
        global $wpdb;
        $p = $wpdb->prefix.'olama_';
        $scope = $family !== '' ? ' AND (i.family_uid=%s OR i.oracle_family_id=%s)' : '';
        $params = [$year,$year];
        if ($family !== '') {
            $params[] = $family;
            $params[] = $family;
        }
        if ($customer) {
            $scope = ' AND (i.ext_customer_id=%d OR i.family_uid=%s)';
            $params = [$year,$year,$customer,$family];
        }
        $invoiceShare=$student===''?'i.total':Olama_Reg_Finance::share($student);
        $paidShare=$student===''?'p.amount':Olama_Reg_Finance::share($student,true);
        $adjusted=$student===''||$student==='__unassigned__'?'COALESCE(adj.net,0)':'0';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT i.id,i.invoice_number,i.family_uid,i.oracle_family_id,i.payer_name_snapshot,i.academic_year_id,
                y.year_name, y.start_date < target.start_date AS prior_year,
                $invoiceShare + $adjusted AS billed, COALESCE(pay.past,0) AS past,
                COALESCE(pay.collected,0) AS collected
             FROM {$p}invoices i JOIN {$p}academic_years y ON y.id=i.academic_year_id
             JOIN {$p}academic_years target ON target.id=%d
             LEFT JOIN (SELECT invoice_id,SUM(IF(type='credit',-amount,amount)) net
                FROM {$p}invoice_adjustments WHERE status='issued' GROUP BY invoice_id) adj ON adj.invoice_id=i.id
             LEFT JOIN (SELECT p.invoice_id,SUM(IF(py.start_date<t.start_date,$paidShare,0)) past,
                    SUM(IF(p.posting_year_id=t.id,$paidShare,0)) collected
                FROM {$p}payments p JOIN {$p}academic_years py ON py.id=p.posting_year_id
                JOIN {$p}academic_years t ON t.id=%d
                WHERE COALESCE(p.status,'') IN ('','posted','reversed') GROUP BY p.invoice_id) pay ON pay.invoice_id=i.id
             WHERE i.status NOT IN ('draft','cancelled') AND (y.start_date<target.start_date OR y.id=target.id) {$scope}
             ORDER BY y.start_date,i.id", ...$params
        ),ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('تعذر مطابقة أرصدة الفواتير.');
        foreach ($rows as &$row) {
            $row['opening'] = $row['prior_year'] ? round($row['billed']-$row['past'],2) : 0;
            $row['current'] = $row['prior_year'] ? 0 : (float)$row['billed'];
            $row['closing'] = round($row['opening']+$row['current']-$row['collected'],2);
        }
        return $rows;
    }

    public static function accounts(int $year): array {
        global $wpdb;
        $p = $wpdb->prefix.'olama_';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT a.id,a.account_name,a.currency,a.opening_balance + COALESCE(m.previous,0) opening,
                COALESCE(m.incoming,0) incoming,COALESCE(m.outgoing,0) outgoing
             FROM {$p}financial_accounts a JOIN {$p}academic_years t ON t.id=%d
             LEFT JOIN {$p}academic_years ay ON ay.id=a.posting_year_id
             LEFT JOIN (SELECT m.account_id,
                SUM(IF(y.start_date<t.start_date,IF(direction='in',amount,-amount),0)) previous,
                SUM(IF(y.id=t.id AND direction='in',amount,0)) incoming,
                SUM(IF(y.id=t.id AND direction='out',amount,0)) outgoing
                FROM {$p}cash_bank_movements m JOIN {$p}academic_years y ON y.id=m.posting_year_id
                JOIN {$p}academic_years t ON t.id=%d WHERE m.status='posted' GROUP BY m.account_id) m ON m.account_id=a.id
             WHERE ay.start_date IS NULL OR ay.start_date<=t.start_date ORDER BY a.id", $year,$year
        ),ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('تعذر مطابقة حسابات الصندوق والبنك.');
        foreach ($rows as &$row) $row['closing'] = round($row['opening']+$row['incoming']-$row['outgoing'],2);
        return $rows;
    }

    public static function summary(int $year, bool $validate = true): array {
        global $wpdb;
        $p = $wpdb->prefix.'olama_';
        $rows = self::debts($year);
        $totals = [];
        foreach (['opening','current','collected','closing'] as $key) {
            $totals[$key] = round(array_sum(array_column($rows,$key)),2);
        }
        $totals['prior_collections'] = round(array_sum(array_column(array_filter($rows,fn($r)=>$r['prior_year']),'collected')),2);
        if (!$validate) return $totals;
        $totals['accounts'] = self::accounts($year);
        $checks = [
            'جلسات الصندوق المفتوحة أو بانتظار المراجعة أو إعادة الجرد'=>"SELECT COUNT(*) FROM {$p}cash_sessions WHERE posting_year_id=$year AND status IN ('open','pending_review','rejected')",
            'سندات غير مرحّلة'=>"SELECT COUNT(*) FROM {$p}payments WHERE posting_year_id=$year AND status IN ('draft','pending_review')",
            'إيصالات تسوية معلقة'=>"SELECT COUNT(*) FROM {$p}settlement_receipts WHERE posting_year_id=$year AND status='pending_settlement'",
            'تعديلات عقود لم تُحسم'=>"SELECT COUNT(*) FROM {$p}agreement_amendments m JOIN {$p}agreements a ON a.id=m.agreement_id WHERE a.academic_year_id=$year AND m.status IN ('draft','pending_approval','approved')",
            'سندات تختلف عن التوزيع أو حركة الحساب'=>"SELECT COUNT(*) FROM {$p}payments p
                LEFT JOIN {$p}invoices i ON i.id=p.invoice_id
                LEFT JOIN (SELECT payment_id,SUM(amount) amount FROM {$p}payment_allocations GROUP BY payment_id) al ON al.payment_id=p.id
                LEFT JOIN (SELECT source_id,account_id,COUNT(*) n,SUM(IF(direction='in',amount,-amount)) amount
                   FROM {$p}cash_bank_movements WHERE posting_year_id=$year AND source_type='payment' AND status='posted'
                   GROUP BY source_id,account_id) m ON m.source_id=p.id AND m.account_id=p.account_id
                WHERE p.posting_year_id=$year AND COALESCE(p.status,'') IN ('','posted','reversed')
                AND (i.id IS NULL OR i.status='draft' OR (i.status='cancelled' AND NOT EXISTS (
                    SELECT 1 FROM {$p}payments opposite WHERE opposite.invoice_id=p.invoice_id AND opposite.account_id=p.account_id
                      AND opposite.amount=-p.amount AND ((p.status='reversed' AND opposite.status='posted' AND opposite.reversed_payment_id=p.id)
                      OR (opposite.status='reversed' AND p.status='posted' AND p.reversed_payment_id=opposite.id)))) OR m.n IS NULL OR m.n!=1 OR m.amount!=p.amount OR al.amount IS NULL OR al.amount!=p.amount)",
        ];
        foreach ($checks as $label=>$sql) {
            $count = $wpdb->get_var($sql);
            if ($count === null) throw new RuntimeException('تعذر إجراء فحوصات الإقفال.');
            $totals['checks'][$label] = (int)$count;
        }
        $previous = (int)$wpdb->get_var("SELECT y.id FROM {$p}academic_years y JOIN {$p}academic_years t ON t.id=$year
            WHERE y.start_date<t.start_date ORDER BY y.start_date DESC LIMIT 1");
        if ($wpdb->last_error) throw new RuntimeException('تعذر تحديد السنة السابقة.');
        foreach ([$previous=>'opening',$year=>'closing'] as $source=>$field) {
            if (!$source || !self::closed($source)) continue;
            $record = $wpdb->get_var("SELECT snapshot FROM {$p}fiscal_events WHERE year_id=$source AND action='close' ORDER BY id DESC LIMIT 1");
            $snapshot = json_decode((string)$record,true);
            if (!isset($snapshot['closing'],$snapshot['accounts'])) throw new RuntimeException('تعذر قراءة أرصدة الإقفال المعتمدة.');
            $diff = (int)(abs($snapshot['closing']-$totals[$field])>0.005);
            $accounts = array_column($totals['accounts'],null,'id');
            foreach ($snapshot['accounts'] as $account) {
                $current = $accounts[$account['id']] ?? null;
                if (!$current || $current['currency']!==$account['currency'] || abs($current[$field]-$account['closing'])>0.005) ++$diff;
            }
            $totals['checks'][$field==='opening'?'فروق الافتتاح عن إقفال السنة السابقة':'فروق عن أرصدة الإقفال المعتمدة'] = $diff;
        }
        return $totals;
    }

    public static function transition(int $year, string $action, string $reason): void {
        global $wpdb;
        if (!current_user_can('manage_options') && !current_user_can('olama_close_financial_year')) {
            throw new RuntimeException('لا تملك صلاحية إقفال السنة المالية.');
        }
        if (!get_option(self::OPTION) || !$year || !self::lock() || trim($reason)==='' || !in_array($action,['close','reopen'],true)) {
            throw new RuntimeException('تعذر تثبيت السنة أو لم يُسجّل سبب الإجراء.');
        }
        self::run('START TRANSACTION');
        try {
            $wpdb->get_var("SELECT id FROM {$wpdb->prefix}olama_core_academic_context WHERE id=1 FOR UPDATE");
            if ($year !== self::active() || self::closed($year) !== ($action==='reopen')) {
                throw new RuntimeException('تغيّرت حالة السنة. يجب أن تكون السنة نفسها مفتوحة في Olama Core.');
            }
            $summary = self::summary($year);
            if ($action==='close' && array_sum($summary['checks'])) throw new RuntimeException('عالج بنود المطابقة المعلقة أولاً.');
            self::event($year,$action,$reason,$summary);
            self::run('COMMIT');
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            throw $e;
        }
    }

    public static function switched($new,$previous): void {
        $old = (int)($previous->academic_year_id ?? 0);
        $year = (int)($new->academic_year_id ?? 0);
        if (!$old || !$year || $old===$year || !get_option(self::OPTION) || !self::lock()) return;
        try {
            self::event($old,'switch','تغيير السنة النشطة في Olama Core', ['next'=>$year]+self::summary($old));
        } catch (Throwable $e) {
            error_log('Olama Invoice: fiscal transition could not be recorded.');
        }
    }
}

