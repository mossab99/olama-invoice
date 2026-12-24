<?php
if (!defined('WP_CLI') || !WP_CLI || PHP_SAPI!=='cli') exit;
[$mode,$cashier,$date,$drawer,$cash,$confirm,$token]=array_pad($args,7,'');
if (!in_array($mode,['correct','undo'],true)||($confirm!=='' && ($confirm!=='CONFIRM'||!$token))) WP_CLI::error('correct|undo USER DATE DRAWER CASH [CONFIRM PREVIEW_TOKEN]');
$_POST['finance_request_id']=wp_generate_uuid4();
$result=Olama_Reg_Custody::correct(absint($cashier),$date,$drawer,$cash,$token && $confirm==='CONFIRM'?$token:'',$mode==='undo');
if (is_wp_error($result)) WP_CLI::error($result->get_error_message());
WP_CLI::line(wp_json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
