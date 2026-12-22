<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantDiagnostics.php';
function pcheck(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$tz=new DateTimeZone('Europe/Vienna');
$rows=static fn(array $r)=>array_map(static fn($v)=>['TimeStamp'=>$v[0],'Duration'=>$v[1],'Value'=>$v[2]],$r);

// Raw flow spikes: two separate episodes; invalid sample and duration gap do not join.
$f=IPSAHPlantDiagnostics::intervals($rows([[0,100,39],[100,60,45],[160,40,52.16],[200,100,39],[300,20,45],[320,20,192],[340,20,44]]),0,400,0,100);
$t=IPSAHPlantDiagnostics::intervals($rows([[0,400,40]]),0,400,0,100);
$x=IPSAHPlantDiagnostics::spikes($f,$t,[],[],0,400,42,$tz);
pcheck($x['EpisodeCount']===3&&$x['AboveLimitSeconds']===140&&$x['LongestEpisodeSeconds']===100,'Episodes and actual durations');
pcheck($x['Episodes'][0]['PeakC']===52.16&&$x['Episodes'][0]['TargetAtPeakC']===40.0,'Peak and paired target');
pcheck($x['MoreThan2KAboveTargetSeconds']===140&&$x['Episodes'][0]['TankContext']==='Unavailable','No false warmwater attribution');
$x=IPSAHPlantDiagnostics::spikes([],[],[],[],0,400,42,$tz);
pcheck($x['State']==='Unavailable'&&$x['AboveLimitSeconds']===null,'Missing archive must not mean zero');

$c=IPSAHPlantDiagnostics::counter($rows([[0,3600,100],[3600,3600,102.5],[7200,0,105]]),0,7200);
pcheck(IPSAHPlantDiagnostics::counterWindow($c,0,7200)['EnergyKWh']===5.0,'Total exact boundary');
pcheck(IPSAHPlantDiagnostics::counterWindow($c,0,3600)['EnergyKWh']===2.5&&IPSAHPlantDiagnostics::counterWindow($c,3600,7200)['EnergyKWh']===2.5,'No double counting at period boundary');
$c=IPSAHPlantDiagnostics::counter($rows([[0,3600,100],[3600,3600,100]]),0,7200);
pcheck(IPSAHPlantDiagnostics::counterWindow($c,0,7200)['EnergyKWh']===0.0,'Covered unchanged counter');
$c=IPSAHPlantDiagnostics::counter($rows([[0,200,100],[300,100,101]]),0,400);
pcheck(IPSAHPlantDiagnostics::counterWindow($c,0,400)['EnergyKWh']===null,'Missing duration invalidates period');
$c=IPSAHPlantDiagnostics::counter($rows([[0,200,100],[200,200,5]]),0,400);
pcheck(IPSAHPlantDiagnostics::counterWindow($c,0,400)['State']==='CounterResetOrCorrection','Reset cannot become consumption');
$c=IPSAHPlantDiagnostics::counter($rows([[0,200,100],[200,0,1920000000],[200,200,101]]),0,400);
pcheck(IPSAHPlantDiagnostics::counterWindow($c,0,400)['EnergyKWh']===null,'Ambiguous same timestamp invalidates delta');
// Daylight saving: calendar days can have 23 or 25 hours, no invented 24h.
$a=(new DateTimeImmutable('2026-03-29 00:00',$tz))->getTimestamp();$b=(new DateTimeImmutable('2026-03-30 00:00',$tz))->getTimestamp();
$c=IPSAHPlantDiagnostics::counter($rows([[$a,$b-$a,100],[$b,0,123]]),$a,$b);
$x=IPSAHPlantDiagnostics::calendarEnergy($c,$a,$b,$tz);
pcheck(count($x['Daily'])===1&&$x['Daily'][0]['End']-$x['Daily'][0]['Start']===23*3600&&$x['Daily'][0]['EnergyKWh']===23.0,'Calendar DST');

$d=IPSAHPlantDiagnostics::demand([1=>[0=>0,1=>0],2=>[0=>0,1=>20]],2);
pcheck($d[0]['AllZero']&&!$d[1]['AllZero']&&$d[1]['Mean']===10.0,'All rooms paired');
pcheck(IPSAHPlantDiagnostics::demand([1=>[0=>0]],2)===[],'Missing room not counted as closed');
$x=IPSAHPlantDiagnostics::associations($d,2,[0=>0,1=>2],[0=>35,1=>36],[0=>1,1=>1],[],[],0);
pcheck($x['NoDemandWarmFlowPumpOnHours']===1&&$x['DemandGroups']['AllNoDemand']['RecordedStationEnergyKWh']===null,'No flow/power inference or fabricated energy');

$now=new DateTimeImmutable('2026-12-20 15:30',$tz);
$p=[['Room'=>'Room','Day'=>7,'Time'=>'00:00','Mode'=>'Standby']];
$a=['State'=>'LiveScheduleStatusMismatch','StatusUpdatedAt'=>$now->getTimestamp()-86400,'ActualMode'=>'Comfort',
    'LiveEvent'=>['LastRun'=>$now->getTimestamp()-12*3600,'NextRun'=>$now->getTimestamp()+86400]];
$x=IPSAHPlantDiagnostics::scheduleEvidence($a,$p,['Room'=>'Room'],[],$now);
pcheck($x['Classification']==='EventRunReportedButStatusPredatesPoint'&&!$x['ManualOverrideConfirmed'],'Status older despite recorded execution');
$a['LiveEvent']['LastRun']=$now->getTimestamp()-86400;
$x=IPSAHPlantDiagnostics::scheduleEvidence($a,$p,['Room'=>'Room'],[],$now);
pcheck($x['Classification']==='RecordedEventRunPredatesExpectedPoint','Last execution before point');

$week=['Start'=>0,'End'=>7*86400,'Signature'=>'same','CoverageOK'=>true,'LowDemandEvidence'=>true,'ComfortEvidence'=>true,'WeatherBands'=>[['OutdoorFromC'=>0,'Hours'=>100]]];
$x=IPSAHPlantDiagnostics::study([],$week,$tz);
pcheck($x['Report']['IndependentCoveredWeeks']===1&&$x['Report']['State']==='CollectIndependentWeeks','One week not enough');
$w=$week;$w['Start']=7*86400;$w['End']=14*86400;
$y=IPSAHPlantDiagnostics::study($x['Stored'],$w,$tz);
pcheck($y['Report']['IndependentCoveredWeeks']===2&&$y['Report']['State']==='ManualReviewCandidate'&&!$y['Report']['WriteEnabled'],'Independent covered weeks only');
$w['Signature']='changed';
pcheck(IPSAHPlantDiagnostics::study($x['Stored'],$w,$tz)['Report']['IndependentCoveredWeeks']===1,'Changed plan excludes older weeks');
echo "OK: spike episodes, paired tracking, heat counter gaps/reset/DST, full demand coverage, schedule evidence and independent study weeks\n";
$flow=[['A'=>0,'B'=>120,'V'=>45.0],['A'=>120,'B'=>240,'V'=>40.0],['A'=>240,'B'=>360,'V'=>44.0]];
$m2=[['A'=>0,'B'=>240,'V'=>60.0],['A'=>240,'B'=>360,'V'=>90.0]];
$p5=[['A'=>0,'B'=>120,'V'=>1.0],['A'=>120,'B'=>240,'V'=>0.0]]; // last 120s absent
$j=IPSAHPlantDiagnostics::spikes($flow,[],[],[],0,360,42,$tz,['M2Position'=>$m2,'Relay5'=>$p5])['ContextComparison']['JointM2Relay5'];
pcheck($j['PairedSeconds']===240&&$j['EvidenceState']==='LimitedCoverage','joint uses only simultaneously covered time');
pcheck($j['States']['50–<75%']['P5 on']['AboveLimitPercent']===100.0&&$j['States']['50–<75%']['P5 off']['AboveLimitPercent']===0.0,'same M2 band different P5 state');
pcheck(!isset($j['States']['75–100%'])&&!$j['CauseConfirmed'],'missing P5 not falsely off; no causal claim');
echo "OK: joint M2/P5 exposure and missing source guard\n";
