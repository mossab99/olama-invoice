<?php
if (!defined('WP_CLI') || !WP_CLI || PHP_SAPI!=='cli') exit;
require_once __DIR__.'/includes/class-reg-finance-roles.php';
[$accountant,$manager,$mode,$confirm]=array_pad($args,4,'');
if ($mode && $mode!=='preview' && $confirm!=='CONFIRM') WP_CLI::error('Supply CONFIRM for a write');
WP_CLI::line(wp_json_encode(Olama_Reg_Finance_Roles::run($accountant,$manager,$mode?:'preview'),JSON_PRETTY_PRINT));
