<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/Progress.php';
function checkPump(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$base=['PumpContinuouslyOnObserved'=>true,'ReturnConstantReview'=>true];
$c=IPSAHProgress::pumpExpectation($base,['PumpID'=>['Value'=>true]],true);
checkPump($c['PumpObservationState']==='ExpectedContinuousOperation','Expected operation');
$r=['Rooms'=>[],'CentralDiagnostics'=>$c];
$codes=array_column(IPSAHProgress::issues($r),'Code');
checkPump(!in_array('PUMP_CONTINUOUS',$codes,true)&&in_array('RETURN_REVIEW',$codes,true),'Preserve return warning only');
$r['CentralDiagnostics']=IPSAHProgress::pumpExpectation($base,['PumpID'=>['Value'=>true]],false);
checkPump(in_array('PUMP_CONTINUOUS',array_column(IPSAHProgress::issues($r),'Code'),true),'Optional review');
$r['CentralDiagnostics']=IPSAHProgress::pumpExpectation($base,['PumpID'=>['Value'=>false]],true);
checkPump(in_array('PUMP_EXPECTED_ON_REVIEW',array_column(IPSAHProgress::issues($r),'Code'),true),'Unexpected off indication');
echo "OK: expected continuous pump diagnostics\n";
