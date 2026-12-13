<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/AdvancedAnalysis.php';
require_once __DIR__.'/../libs/RoomProfiles.php';
function verify(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$t=[];$d=[];$o=[];$f=[];$target=[];
for($i=0;$i<120;$i++){
    $t[$i]=22+sin($i/10);$d[$i]=($i%8<4)?10.0:0.0;$o[$i]=2.0;$f[$i]=35.0;$target[$i]=22.0;
}
$r=IPSAHAdvancedAnalysis::forecast($t,$d,$o,$f,$target,true);
verify($r['TrainingHours']>=48&&$r['ValidationHours']>=16&&$r['TargetUsed'],'Chronological split and target');
verify(is_numeric($r['MAE'])&&is_numeric($r['PersistenceMAE'])&&$r['WriteEnabled']===false,'Metrics');
verify(IPSAHAdvancedAnalysis::forecast($t,$d,$o,$f,[],true)['TargetUsed']===false,'Missing target');
verify(IPSAHAdvancedAnalysis::forecast($t,$d,$o,$f,$target,false)['State']==='Insufficient','Incomplete archive');
$p=IPSAHRoomProfiles::make('Example');$p['Heating']='Fussboden';$p['WarmDay']=true;
$now=new DateTimeImmutable('2026-01-05T12:00:00+01:00');
$point=['Room'=>'Example','Day'=>1,'Time'=>'00:00','Mode'=>'Standby','Target'=>22];
$draft=IPSAHRoomProfiles::preview($p,[$point],$now);
$s=IPSAHAdvancedAnalysis::schedule($p,$draft,[$point],['State'=>'Imported'],'Comfort',$now);
verify($s['State']==='LiveScheduleStatusMismatch'&&!$s['CauseConfirmed'],'Schedule mismatch');
verify(IPSAHAdvancedAnalysis::comfort($p,$draft,24,22,0,['CurrentZeroHours'=>3],true)['State']==='RoomAlreadyWarm','No inferred floor temperature');
$replay=IPSAHAdvancedAnalysis::comfortReplay($t,$target,$p,0,new DateTimeZone('UTC'));
verify($replay['DayHours']>0&&!$replay['CounterfactualHeatingResponse'],'Replay only');
echo "OK: chronological model, target fallback, baseline metrics, schedule and comfort replay\n";
