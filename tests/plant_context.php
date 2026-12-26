<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantContext.php';
require_once __DIR__.'/../libs/RoomProfiles.php';
require_once __DIR__.'/../libs/WeeklyDraft.php';
require_once __DIR__.'/../libs/Progress.php';
require_once __DIR__.'/../libs/AdvancedAnalysis.php';
function plantCheck(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$p=IPSAHPlantContext::installation(91001,json_decode(file_get_contents(__DIR__.'/fixtures/installation.json'),true));
plantCheck($p['InvalidFloorReturnID']===91002&&!IPSAHPlantContext::installation(1),'Installation isolation');
foreach ([[91002,19.2,false,'KnownInvalidSource'],[0,null,false,'NotConfigured'],[12345,27.0,true,'Disabled'],[91003,40.5,false,'WrongCircuit'],[12345,null,false,'InvalidReading']] as [$id,$value,$disabled,$state]) {
    $r=IPSAHPlantContext::returnState(['ID'=>$id,'Value'=>$value],$disabled,$p);
    plantCheck($r['State']===$state&&$r['EffectiveID']===0&&$r['Value']===null,'Exclude '.$state);
    $c=['ReturnID'=>$r];$old=['FlowReturnPairedHours'=>168,'MeanFlowReturnDifference'=>19.58,'ReturnConstantReview'=>true];
    $x=IPSAHPlantContext::returnDiagnostics($old,$c,false);
    plantCheck($x['FlowReturnPairedHours']===0&&$x['MeanFlowReturnDifference']===null&&!$x['ReturnConstantReview'],'Clear stale spread');
    plantCheck(IPSAHProgress::central($c,[],[],[1=>35],[1=>19.2])['MeanFlowReturnDifference']===null,'No invalid spread');
}
$r=IPSAHPlantContext::returnState(['ID'=>12345,'Value'=>30.0],false,$p);
$c=['ReturnID'=>$r];$d=IPSAHProgress::central($c,[],[],[1=>35,2=>36],[1=>30,2=>31]);
$x=IPSAHPlantContext::returnDiagnostics($d,$c,true);
plantCheck($x['MeanFlowReturnDifference']===5.0&&$x['FlowReturnState']==='Available','Valid return');
$c['ReturnID']['SensorCheck']=['State'=>'ConstantValueReview'];
$x=IPSAHPlantContext::returnDiagnostics($d,$c,true);
plantCheck($x['MeanFlowReturnDifference']===null&&$x['ReturnConstantReview'],'Generic constant return reviewed');
$t=IPSAHPlantContext::flowTracking([1=>35,2=>40,3=>39],[1=>36,2=>37,4=>20]);
plantCheck($t['PairedHours']===2&&$t['MeanErrorK']===1.0&&$t['MeanAbsoluteErrorK']===2.0&&$t['HoursMoreThan2KAbove']===1,'Only paired target tracking');
$old=[array_replace(IPSAHRoomProfiles::make('Keller Sauna'),['Heating'=>'Fussboden','MinimumEnabled'=>true,'Minimum'=>22,'Comfort'=>22])];
$new=IPSAHPlantContext::profiles($old,$p);
$w=IPSAHWeeklyDraft::build($new,new DateTimeImmutable('2026-12-20T14:30:00+01:00'))['Rooms'][0];
plantCheck($w['MinimumTarget']===21.0&&$w['DayTarget']===21.5&&$w['NightTarget']===21.5,'Sauna 21–22 preference');
$old[0]['Minimum']=23;$old[0]['Comfort']=23;
plantCheck(IPSAHPlantContext::profiles($old,$p)===$old,'Preserve custom minimum');
echo "OK: optional return, circuit separation, cached spread, flow tracking, sauna preference\n";
