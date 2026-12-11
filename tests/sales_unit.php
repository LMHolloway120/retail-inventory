<?php
declare(strict_types=1);
require __DIR__.'/../src/sales.php';
$checks=0;
function check(bool $condition,string $message): void {
    global $checks; $checks++;
    if(!$condition) throw new RuntimeException($message);
}
function rejects(callable $fn,string $message): void {
    try { $fn(); } catch(InvalidArgumentException $ex) { check(true,$message); return; }
    check(false,$message);
}
check(money_cents('0.10')+money_cents('0.20')===30,'Money must not accumulate binary rounding errors.');
check(cents_decimal(1)==='0.01','Small monetary values retain leading zeroes.');
check(money_cents('99999999.99')===9999999999,'Maximum product price is preserved.');
check(cents_decimal(12345)==='123.45','Money formatting.');
check(cart_quantities([8=>'2',2=>'1',4=>'0'])===[2=>1,8=>2],'Sort locks and omit zero quantities.');
rejects(fn()=>cart_quantities([]),'Empty sale rejected.');
rejects(fn()=>cart_quantities([1=>'-1']),'Negative quantity rejected.');
rejects(fn()=>cart_quantities([1=>'1.5']),'Fractional quantity rejected.');
rejects(fn()=>cart_quantities([1=>['2']]),'Nested input rejected.');
rejects(fn()=>cart_quantities([1=>'1000001']),'Oversized quantity rejected.');
rejects(fn()=>cart_quantities([0=>'1']),'Invalid product identity rejected.');
check(report_dates('2026-12-01','2026-12-31')===['2026-12-01','2026-12-31','2027-01-01'],'Inclusive end date uses exclusive next-day boundary.');
rejects(fn()=>report_dates('2026-02-30','2026-03-01'),'Invalid calendar date rejected.');
rejects(fn()=>report_dates('2026-12-02','2026-12-01'),'Reverse date range rejected.');
rejects(fn()=>report_dates('2020-01-01','2026-12-01'),'Unbounded date range rejected.');
echo "$checks checks passed.\n";
