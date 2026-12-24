<?php
// CLI unit tests only. The real period implementation is exercised in fiscal-year-mysql.php.
if (PHP_SAPI !== 'cli') exit;
class Olama_Reg_Fiscal_Year {
    static function active(){return 2;}
    static function posting(...$args){return 2;}
    static function guard(...$args){return true;}
    static function collectible(...$args){return true;}
}
