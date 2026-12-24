<?php
define('ABSPATH','test');
require __DIR__.'/../includes/class-reg-cash-session.php';
require __DIR__.'/../includes/class-reg-payment-correction.php';
$counts=[5000=>1,2000=>2,1000=>0,500=>1,100=>1,50=>1,25=>1];
if (!method_exists(Olama_Reg_Cash_Session::class,'countCash') || Olama_Reg_Cash_Session::countCash($counts)!==9675) exit(1);
foreach ([-1,'1.5','1e3',null] as $v) if (Olama_Reg_Cash_Session::countCash([25=>$v]+$counts)!==null) exit(2);
echo "PASS denomination validation\n";
if (preg_match('/data-expected|data-reference-balance/',file_get_contents(__DIR__.'/../admin/views/page-cash-sessions.php'))) exit(3);
echo "PASS no embedded balance\n";
if (!method_exists(Olama_Reg_Payment_Correction::class,'approve')) exit(4);
echo "PASS correction workflow present\n";
