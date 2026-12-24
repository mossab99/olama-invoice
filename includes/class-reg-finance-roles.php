<?php
defined('ABSPATH') || exit;

final class Olama_Reg_Finance_Roles {
    private const OPTION='olama_invoice_role_matrix_v1';
    private const MODULE='olama_invoice';

    private static function grants(string $role,array $catalogue): array {
        $r=get_role($role);
        if (!$r || in_array($role,['administrator','subscriber'],true) || !empty($r->capabilities['manage_options'])) {
            throw new RuntimeException('Use two approved non-administrator finance roles');
        }
        $caps=array_keys(array_intersect_key(array_filter($r->capabilities),$catalogue));
        sort($caps,SORT_STRING);
        return $caps;
    }

    public static function run(string $accountant,string $manager,string $mode='preview'): array {
        global $wpdb;
        if (PHP_SAPI!=='cli' || !current_user_can('manage_options') || !get_current_user_id()
            || $accountant===$manager || !in_array($mode,['preview','apply','rollback'],true)) {
            throw new RuntimeException('Invalid operator or roles');
        }
        if (!get_users(['role'=>$manager,'number'=>1,'fields'=>'ID'])) throw new RuntimeException('Assign a finance manager first');
        $catalogue=Olama_Users_Registry::module_capabilities(self::MODULE);
        $base=['access_registration','manage_registration_families','manage_registration_students',
            'manage_registration_agreements','manage_registration_invoices','manage_registration_reports',
            'manage_registration_payments','record_payments','confirm_bank_payments','manage_cheques',
            'create_agreement_amendment','open_cash_session','close_cash_session'];
        $restricted=['approve_agreement_amendment','post_agreement_amendment','cancel_financial_agreement',
            'review_cash_session','reverse_payments','manage_financial_settings','manage_financial_accounts',
            'transfer_cash_bank','close_financial_year','correct_payment_method','approve_payment_correction','view_cash_reports'];
        $base=preg_filter('/^/','olama_',$base);
        $restricted=preg_filter('/^/','olama_',$restricted);
        if (array_diff(array_merge($base,$restricted),array_keys($catalogue))) throw new RuntimeException('Incomplete capability registry');
        $write=$mode!=='preview';
        if ($write && false===$wpdb->query('START TRANSACTION')) throw new RuntimeException('Transaction failed');
        try {
            if ($write && !$wpdb->get_var("SELECT option_id FROM {$wpdb->prefix}options WHERE option_name='{$wpdb->prefix}user_roles' FOR UPDATE")) throw new RuntimeException('Role lock failed');
            $before=[$manager=>self::grants($manager,$catalogue),$accountant=>self::grants($accountant,$catalogue)];
            $after=[
                $manager=>array_values(array_unique(array_merge($before[$manager],$base,$restricted))),
                $accountant=>array_values(array_diff(array_unique(array_merge($before[$accountant],$base)),$restricted))
            ];
            $saved=get_option(self::OPTION,[]);
            if ($mode==='rollback') {
                if (!$saved || $saved['after']!=$before) throw new RuntimeException('Role drift or missing snapshot');
                $after=$saved['before'];
            } elseif ($write && $saved) throw new RuntimeException('Migration already applied');
            $matrix=compact('before','after');
            if (!$write) return $matrix;
            foreach ($after as $key=>$caps) {
                $result=Olama_Users_Roles::save_plugin_capabilities($key,self::MODULE,$caps);
                $actual=self::grants($key,$catalogue);
                if (is_wp_error($result)||array_diff($actual,$caps)||array_diff($caps,$actual)) throw new RuntimeException('Role verification failed');
                $matrix['after'][$key]=$actual;
            }
            if (!update_option(self::OPTION,$mode==='rollback'?[]:$matrix,false) ||
                1!==$wpdb->insert($wpdb->prefix.'olama_billing_audit',[
                    'posting_year_id'=>Olama_Reg_Fiscal_Year::active(),'entity_type'=>'finance_roles','entity_id'=>0,
                    'actor_id'=>get_current_user_id(),'action'=>'roles_'.$mode,'created_at'=>current_time('mysql'),
                    'before_state'=>wp_json_encode($before),'after_state'=>wp_json_encode($matrix['after'])
                ]) || false===$wpdb->query('COMMIT')) throw new RuntimeException('Role audit failed');
            return $matrix;
        } catch(Throwable $e) {
            if ($write) {
                $wpdb->query('ROLLBACK');
                if (function_exists('wp_cache_delete')) {
                    foreach (['alloptions','notoptions',self::OPTION,$wpdb->prefix.'user_roles',Olama_Users_Roles::GRANTS_OPTION] as $key) wp_cache_delete($key,'options');
                }
            }
            throw $e;
        }
    }
}
