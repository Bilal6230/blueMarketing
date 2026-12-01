<?php
require __DIR__.'/../../app/Services/Correspondence/NoticeBalanceCalculator.php';

use App\Services\Correspondence\NoticeBalanceCalculator;

$c = new NoticeBalanceCalculator();
$s = [
    ['id'=>1,'due_date'=>'2026-09-01','amount'=>'300000'],
    ['id'=>2,'due_date'=>'2026-10-01','amount'=>'300000'],
    ['id'=>3,'due_date'=>'2026-12-08','amount'=>'100000'],
    ['id'=>4,'due_date'=>'2027-01-01','amount'=>'1300000'],
];
$r = [
    ['id'=>1,'effective_date'=>'2026-09-01','amount'=>'450000','state'=>'verified'],
    ['id'=>2,'effective_date'=>'2026-10-01','amount'=>'50000','state'=>'pending'],
    ['id'=>3,'effective_date'=>'2026-10-02','amount'=>'100000','state'=>'reversed'],
    ['id'=>4,'effective_date'=>'2026-10-03','amount'=>'50000','state'=>'rejected'],
    ['id'=>5,'effective_date'=>'2026-12-02','amount'=>'10000','state'=>'verified'],
];
$f = [['id'=>1,'kind'=>'fine','charged'=>'10000','paid'=>'3000'],
      ['id'=>2,'kind'=>'other','charged'=>'2000','paid'=>'500']];
$checks = 0;
$check = function ($actual, $expected, $label) use (&$checks) {
    if ($actual !== $expected) throw new RuntimeException($label.' expected '.json_encode($expected).' got '.json_encode($actual));
    echo "PASS $label\n"; $checks++;
};
$x = $c->calculate('2000000',$s,$r,$f,'2026-12-01');
foreach (['paid_cents'=>45000000,'pending_cents'=>5000000,'due_cents'=>60000000,
          'short_cents'=>15000000,'remaining_cents'=>155000000,'upcoming_cents'=>10000000,
          'oldest_unpaid_date'=>'2026-10-01','overdue_days'=>61,'fine_cents'=>1000000,
          'fine_outstanding_cents'=>700000,'other_outstanding_cents'=>150000,
          'combined_due_cents'=>15850000] as $key=>$value) $check($x[$key],$value,$key);
$advance = $c->calculate('2000000',$s,[['id'=>8,'effective_date'=>'2026-11-01','amount'=>'650000','state'=>'verified']],[],'2026-12-01');
$check($advance['short_cents'],0,'advance covers due');
$check($advance['upcoming_cents'],5000000,'advance covers part of upcoming');
$check($c->calculate('2000000',$s,[],[],'2026-12-01',6)['upcoming_cents'],0,'upcoming boundary');
foreach ([
    ['duplicate', $s, [$r[0],$r[0]], [], 'NOTICE_DUPLICATE_RECEIPT'],
    ['unresolved', $s, [array_replace($r[0],['state'=>'unresolved'])], [], 'NOTICE_UNRESOLVED_RECEIPT'],
    ['schedule mismatch', array_slice($s,0,3), [], [], 'NOTICE_SCHEDULE_TOTAL_MISMATCH'],
    ['unclassified fine', $s, [], [array_replace($f[0],['kind'=>'unknown'])], 'NOTICE_UNCLASSIFIED_CHARGE'],
    ['overpaid fine', $s, [], [array_replace($f[0],['paid'=>'10001'])], 'NOTICE_CHARGE_OVERPAID'],
] as [$label,$schedule,$receipts,$charges,$error]) {
    try { $c->calculate('2000000',$schedule,$receipts,$charges,'2026-12-01'); }
    catch (DomainException $e) { $check($e->getMessage(),$error,$label); continue; }
    throw new RuntimeException('Expected failure: '.$label);
}
echo "TOTAL PASS: $checks\n";
