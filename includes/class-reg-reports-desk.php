<?php
defined('ABSPATH') || exit;

final class Olama_Reg_Reports_Desk {
    public const TITLES=['age'=>'أعمار المتأخرات','daily'=>'النقد اليومي','bank'=>'مطابقة البنك والدفع الإلكتروني','paper'=>'الشيكات والتحصيل','changes'=>'العكس والتصحيحات','person'=>'كشف عائلة أو طالب'];
    private const RECEIPT=['payment_no'=>'السند','payment_date'=>'التاريخ','invoice_number'=>'الفواتير','family_uid'=>'الملف','father_first_name'=>'الدافع','amount'=>'المبلغ','method'=>'الطريقة','status'=>'الحالة','account_name'=>'الحساب','session_no'=>'الجلسة','reference'=>'المرجع','received_by_name'=>'المحاسب'];

    private static function dates(array $args,string $column): string {
        global $wpdb;
        $extra='';
        foreach (['date_from'=>'>=','date_to'=>'<='] as $key=>$op) if (!empty($args[$key])) {
            $value=sanitize_text_field($args[$key]);
            if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$value,$m)||!checkdate($m[2],$m[3],$m[1])) return ' AND 0';
            $extra.=$wpdb->prepare(" AND $column $op %s",$value);
        }
        return $extra;
    }

    public static function receipts(array $args,bool $export=false) {
        global $wpdb;
        if (!current_user_can('olama_manage_registration_payments')) return new WP_Error('denied','غير مصرح');
        $p=$wpdb->prefix.'olama_';
        $blind=Olama_Reg_Cash_Session::blind();
        $year=absint($args['year_id']??Olama_Reg_Fiscal_Year::active());
        $where=($year?"p.posting_year_id=$year":'1=1').self::dates($args,'p.payment_date');
        if ($blind) $where.=' AND p.received_by='.(int)get_current_user_id();
        foreach(['cashier'=>'received_by','account'=>'account_id','session'=>'cash_session_id'] as $key=>$field)
            if (!empty($args[$key])) $where.=" AND p.$field=".absint($args[$key]);
        if (!empty($args['reversed'])) $where.=" AND (p.status='reversed' OR p.method='reversal')";
        if (!empty($args['missing'])) $where.=" AND p.method IN ('bank_transfer','online') AND TRIM(COALESCE(p.reference,''))=''";
        if (!empty($args['method'])) $where.=$wpdb->prepare(' AND p.method=%s',sanitize_key($args['method']));
        $family=olama_core()->read_models()->table('families');
        $name="COALESCE((SELECT CONVERT(COALESCE(NULLIF(f.sponsor_full_name,''),f.father_name,f.mother_name) USING utf8mb4) COLLATE utf8mb4_unicode_ci FROM $family f WHERE BINARY f.family_uid=BINARY p.family_uid OR BINARY f.oracle_family_id=BINARY COALESCE(NULLIF(p.oracle_family_id,''),p.family_uid) ORDER BY f.id LIMIT 1),c.customer_name,'')";
        $group="SELECT COALESCE(g.root_id,x.id) root_id,SUM(x.amount) total,GROUP_CONCAT(i.invoice_number ORDER BY x.id SEPARATOR ', ') invoices
            FROM {$p}payments x JOIN {$p}invoices i ON i.id=x.invoice_id LEFT JOIN {$p}receipt_parts g ON g.payment_id=x.id GROUP BY COALESCE(g.root_id,x.id)";
        $from=" FROM ($group) gr JOIN {$p}payments p ON p.id=gr.root_id
            JOIN {$p}invoices i ON i.id=p.invoice_id LEFT JOIN {$p}customers c ON c.id=i.ext_customer_id
            LEFT JOIN {$wpdb->users} u ON u.ID=p.received_by LEFT JOIN {$p}financial_accounts a ON a.id=p.account_id
            LEFT JOIN {$p}cash_sessions cs ON cs.id=p.cash_session_id WHERE $where";
        $q=trim(sanitize_text_field($args['s']??''));
        if ($q!=='') $from.=$wpdb->prepare(" AND CONCAT_WS(' ',p.payment_no,p.family_uid,p.oracle_family_id,p.reference,gr.invoices,$name,c.customer_uid,cs.session_no,u.display_name) LIKE %s",'%'.$wpdb->esc_like($q).'%');
        $total=$blind?'':",SUM(IF(p.status IN ('posted','reversed') AND gr.total>0,gr.total,0)) gross,SUM(IF(p.status IN ('posted','reversed') AND gr.total<0,-gr.total,0)) reversed,SUM(IF(p.status IN ('posted','reversed'),gr.total,0)) net";
        $stats=$wpdb->get_row("SELECT COUNT(*) n $total $from");
        if (!$stats) return new WP_Error('read','تعذر حساب السندات');
        $pages=max(1,(int)ceil($stats->n/25));
        $page=min($pages,max(1,absint($args['pg']??1)));
        $limit=$export?'':' LIMIT 25 OFFSET '.(($page-1)*25);
        $rows=$wpdb->get_results("SELECT p.*,gr.invoices invoice_number,gr.total group_amount,$name father_first_name,'' father_family_name,u.display_name received_by_name,a.account_name,cs.session_no $from ORDER BY p.payment_date DESC,p.id DESC $limit");
        if ($wpdb->last_error) return new WP_Error('read','تعذر عرض السندات');
        foreach($rows as $row) $row->amount=$row->group_amount;
        $result=compact('rows','pages','page')+['count'=>$stats->n,'headers'=>self::RECEIPT];
        if (!$blind) $result['totals']=$stats;
        return $result;
    }

    public static function report(string $key,array $args) {
        global $wpdb;
        if (!isset(self::TITLES[$key]) || !current_user_can('olama_manage_registration_reports') || ($key!=='person' && (Olama_Reg_Cash_Session::blind() || !current_user_can('olama_view_cash_reports')))) return new WP_Error('denied','غير مصرح');
        $p=$wpdb->prefix.'olama_';
        $year=absint($args['year_id']??Olama_Reg_Fiscal_Year::active());
        if (!$year) return new WP_Error('year','اختر سنة مالية');
        $today=current_time('Y-m-d');
        switch ($key) {
            case 'person':
                $headers=['movement_date'=>'التاريخ','reference_no'=>'المرجع','entry_type'=>'القيد','debit_amount'=>'مدين','credit_amount'=>'دائن','running_balance'=>'الرصيد'];
                if (empty($args['uid'])) return ['headers'=>$headers,'rows'=>[]];
                $data=Olama_Reg_Billing_Reports::get_family_statement_report(['year_id'=>$year]+$args);
                if ($data['failed']) return new WP_Error('read','تعذر مطابقة الكشف');
                $rows=$data['rows'];
                array_unshift($rows,(object)['entry_type'=>'رصيد افتتاحي','running_balance'=>$data['summary']['opening_balance']]);
                return compact('headers','rows');
            case 'age':
                $headers=['family_uid'=>'الملف','invoice_number'=>'الفاتورة','due'=>'الاستحقاق','age_days'=>'الأيام','bucket'=>'الفئة','amount'=>'المتبقي'];
                $sql="SELECT t.*,CASE WHEN age_days>90 THEN '91+' WHEN age_days>60 THEN '61-90' WHEN age_days>30 THEN '31-60' ELSE '1-30' END bucket FROM
                    (SELECT i.family_uid,i.invoice_number,COALESCE(d.due_date,i.due_date) due,DATEDIFF('$today',COALESCE(d.due_date,i.due_date)) age_days,
                    IF(d.id IS NULL,i.balance,d.amount_due-d.amount_paid) amount FROM {$p}invoices i LEFT JOIN {$p}invoice_installments d ON d.invoice_id=i.id
                    WHERE i.academic_year_id=$year AND i.balance>0 AND i.status IN ('issued','partial','overdue') HAVING age_days>0 AND amount>0) t WHERE 1=1".self::dates($args,'due').' ORDER BY age_days DESC';
                break;
            case 'daily':
                $headers=['movement_date'=>'اليوم','account_name'=>'الحساب','session_no'=>'الجلسة','incoming'=>'وارد','outgoing'=>'صادر','net'=>'الصافي'];
                $sql="SELECT m.movement_date,a.account_name,s.session_no,SUM(IF(m.direction='in',m.amount,0)) incoming,SUM(IF(m.direction='out',m.amount,0)) outgoing,SUM(IF(m.direction='in',m.amount,-m.amount)) net
                    FROM {$p}cash_bank_movements m JOIN {$p}financial_accounts a ON a.id=m.account_id LEFT JOIN {$p}cash_sessions s ON s.id=m.cash_session_id
                    WHERE m.posting_year_id=$year AND a.type='cash' AND m.status='posted'".self::dates($args,'m.movement_date')." GROUP BY m.movement_date,a.id,a.account_name,m.cash_session_id,s.session_no ORDER BY m.movement_date DESC";
                break;
            case 'bank':
                $headers=['payment_date'=>'التاريخ','payment_no'=>'السند','account_name'=>'الحساب','reference'=>'المرجع','amount'=>'قيمة القيد','movement'=>'الحركة','variance'=>'الفرق','matches_count'=>'عدد الحركات'];
                $sql="SELECT r.payment_date,r.payment_no,a.account_name,r.reference,r.amount,COALESCE(m.net,0) movement,r.amount-COALESCE(m.net,0) variance,COALESCE(m.n,0) matches_count
                    FROM {$p}payments r JOIN {$p}financial_accounts a ON a.id=r.account_id
                    LEFT JOIN (SELECT source_id,account_id,movement_date,COUNT(*) n,SUM(IF(direction='in',amount,-amount)) net FROM {$p}cash_bank_movements WHERE posting_year_id=$year AND status='posted' AND source_type='payment' GROUP BY source_id,account_id,movement_date) m ON m.source_id=r.id AND m.account_id=r.account_id AND m.movement_date=r.payment_date
                    WHERE r.posting_year_id=$year AND r.status IN ('posted','reversed') AND a.type IN ('bank','electronic')".self::dates($args,'r.payment_date').' ORDER BY r.payment_date DESC,r.id';
                break;
            case 'paper':
                $headers=['check_no'=>'رقم الشيك','bank_name'=>'البنك','due_date'=>'الاستحقاق','status'=>'الحالة','amount'=>'قيمة الشيك','posted'=>'أثر السند','cleared_on'=>'التحصيل'];
                $sql="SELECT b.check_no,b.bank_name,b.due_date,b.status,b.amount,IF(r.status='posted',r.amount,0) posted,b.cleared_on FROM {$p}cheque_book b LEFT JOIN {$p}payments r ON r.id=b.payment_id WHERE (b.received_year=$year OR b.cleared_year=$year)".self::dates($args,'b.due_date').' ORDER BY b.due_date';
                break;
            case 'changes':
                $headers=['created_at'=>'الوقت','actor_id'=>'المستخدم','action'=>'الإجراء','entity_id'=>'معرف السند','payment_no'=>'السند','amount'=>'قيمة السند','reason'=>'السبب'];
                $sql="SELECT l.created_at,l.actor_id,l.action,l.entity_id,r.payment_no,r.amount,l.after_state FROM {$p}billing_audit l JOIN {$p}payments r ON r.id=l.entity_id WHERE l.entity_type='payment' AND l.posting_year_id=$year AND l.action IN ('payment_reversed','payment_method_corrected','cash_fix_requested')".self::dates($args,'DATE(l.created_at)').' ORDER BY l.id DESC';
                break;
        }
        $rows=$wpdb->get_results($sql);
        if ($wpdb->last_error) return new WP_Error('read','تعذر تحميل حركات التقرير');
        if ($key==='changes') foreach($rows as $r) {
            $r->reason=json_decode($r->after_state)->reason??'';
            unset($r->after_state);
        }
        return compact('headers','rows');
    }

    public static function xlsx(array $headers,array $rows): string {
        $file=tempnam(sys_get_temp_dir(),'olama-');
        $zip=new ZipArchive;
        if (!$file || $zip->open($file,ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Excel');
        $ns='http://schemas.openxmlformats.org';
        $rel=$ns.'/officeDocument/2006/relationships';
        $zip->addFromString('[Content_Types].xml','<Types xmlns="'.$ns.'/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        foreach (['_rels/.rels'=>['officeDocument','xl/workbook.xml'],'xl/_rels/workbook.xml.rels'=>['worksheet','worksheets/sheet1.xml']] as $path=>[$type,$target])
            $zip->addFromString($path,'<Relationships xmlns="'.$ns.'/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/'.$type.'" Target="'.$target.'"/></Relationships>');
        $main=$ns.'/spreadsheetml/2006/main';
        $zip->addFromString('xl/workbook.xml','<workbook xmlns="'.$main.'" xmlns:r="'.$rel.'"><sheets><sheet name="المالية" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $xml='<worksheet xmlns="'.$main.'"><sheetViews><sheetView workbookViewId="0" rightToLeft="1"/></sheetViews><sheetData>';
        array_unshift($rows,(object)$headers);
        foreach($rows as $i=>$r) {
            $xml.='<row>';
            foreach($headers as $field=>$label) {
                $v=(string)($r->$field??'');
                $numeric=$i && is_numeric($v) && in_array($field,['amount','posted','movement','variance','net','incoming','outgoing','age_days','debit_amount','credit_amount','running_balance','matches_count'],true);
                $xml.=$numeric?'<c><v>'.$v.'</v></c>':'<c t="inlineStr"><is><t>'.htmlspecialchars(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/','',$v),ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</t></is></c>';
            }
            $xml.='</row>';
        }
        $zip->addFromString('xl/worksheets/sheet1.xml',$xml.'</sheetData></worksheet>');
        if (!$zip->close()) throw new RuntimeException('Excel');
        return $file;
    }

    public static function export(): void {
        check_admin_referer('of_excel');
        $key=sanitize_key($_GET['of_excel']??'');
        $result=$key==='receipts'?self::receipts($_GET,true):self::report($key,$_GET);
        if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
        $file=self::xlsx($result['headers'],$result['rows']);
        nocache_headers();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="olama-'.$key.'.xlsx"');
        readfile($file);
        unlink($file);
        exit;
    }
}
