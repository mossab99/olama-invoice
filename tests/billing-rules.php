<?php
if (PHP_SAPI!=='cli'||!isset($created)||DB_NAME!=='olama_audit_test') exit;
require_once dirname(__DIR__).'/includes/class-reg-agreement-policy.php';

sql("INSERT INTO @agreements(id,payer_type,payer_id,status,academic_year_id) VALUES(201,'family','GROUP','completed',1)");
sql("UPDATE @invoices SET agreement_id=201 WHERE id=201");
sql("UPDATE @payments SET status='cancelled' WHERE id=201");
check(Olama_Reg_Agreement_Policy::fully_reversed(201),'matching reversal allows cancellation');
sql("UPDATE @payments SET amount=-14 WHERE id=402");
check(!Olama_Reg_Agreement_Policy::fully_reversed(201),'partial reversal blocks cancellation');
sql("UPDATE @payments SET amount=-15 WHERE id=402");
check(!Olama_Reg_Finance::due([]) && !Olama_Reg_Finance::due(['due_date'=>'2027-02-29']) && Olama_Reg_Finance::due(['due_date'=>'2027-02-28']),'service due date required and valid');
