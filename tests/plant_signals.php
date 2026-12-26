<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantSignals.php';
require_once __DIR__.'/../libs/PlantDiagnostics.php';
require_once __DIR__.'/../libs/Progress.php';
function sigcheck(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
$c=static fn($a,$id,$factor,$gateway=91005)=>['Gateway'=>$gateway,'InstanceID'=>$id+1,'ID'=>$id,'Config'=>['ReadAddress'=>$a,'ReadFunctionCode'=>4,'DataType'=>5,'ByteOrder'=>0,'Factor'=>$factor]];
$s=IPSAHPlantSignals::resolve([$c(3994,12345,0),$c(3995,23456,0.01),$c(4201,34567,0),$c(4211,34568,0),$c(4214,34569,0,9),$c(4009,45678,0.1)],91005);
sigcheck(IPSAHPlantSignals::value($s['M1Position'],3365)===33.65,'raw /100');
sigcheck(IPSAHPlantSignals::value($s['M2Position'],33.65)===33.65,'scaled value no second divisor');
sigcheck($s['Relay5']['State']==='ConfigurationReview'&&$s['MasterStatus']['State']==='MissingSource','wrong scaling/gateway excluded');
$relay=$c(4009,45678,0);$relay['Config']['DataType']=2;
sigcheck(IPSAHPlantSignals::value(IPSAHPlantSignals::resolve([$relay],91005)['Relay5'],1)===1.0,'UINT16 relay accepted');
sigcheck(IPSAHPlantSignals::value($s['DHWMode'],2)===2.0&&IPSAHPlantSignals::value($s['DHWStatus'],6)===null,'status code bounds');
sigcheck(IPSAHPlantSignals::resolve([$c(3994,12345,0),$c(3994,99999,0)],91005)['M1Position']['State']==='AmbiguousSource','duplicate sources rejected');
$tz=new DateTimeZone('Europe/Vienna');
$seg=static fn($a,$b,$v)=>['A'=>$a,'B'=>$b,'V'=>(float)$v];
$f=[];$t=[];$e=[];
for($i=0;$i<60;$i++) {$a=$i*300;$f[]=$seg($a,$a+300,$i%2===0?45:37);$t[]=$seg($a,$a+300,40);$e[]=$seg($a,$a+300,$i%2===0?3:-3);}
$x=IPSAHPlantDiagnostics::spikes($f,$t,[],[],0,18000,42,$tz,['HeatingStatus'=>[$seg(0,900,0),$seg(900,18000,2)],'Relay5'=>[$seg(0,900,1),$seg(900,18000,0)],'M1Position'=>[$seg(0,18000,33.65)]]);
$d=$x['AllEpisodeDistribution'];
$cmp=$x['ContextComparison'];
sigcheck($cmp['SignalComparisons']['Relay5']['States']['On']['AboveLimitSeconds']===600,'relative exposure on');
sigcheck($cmp['SignalComparisons']['Relay5']['States']['Off']['CoveredSeconds']===17100,'relative exposure off');
sigcheck($cmp['SignalComparisons']['Relay5']['States']['On']['SufficientExposure']===false,'short exposure flagged');
sigcheck($cmp['SignalComparisons']['M2Position']['EvidenceState']==='Unavailable'&&!$cmp['CauseConfirmed'],'missing motor context never fabricated');
sigcheck($cmp['TankEpisodeContext']['EpisodesWithoutCoverage']===30,'all episodes evaluated, not only top 20');

sigcheck($x['EpisodeCount']===30&&count($x['Episodes'])===20&&array_sum(array_column($d['PeakHourLocal'],'Peaks'))===30,'all peaks rather than top 20');
sigcheck(array_sum(array_column($d['PeakHourLocal'],'AboveLimitSeconds'))===$x['AboveLimitSeconds'],'durations sum');
sigcheck($d['ModeTransitionAssociations']['HeatingStatus']['ObservedTransitions']===1,'only real transitions');
sigcheck($d['SignalExposure']['Relay5']['OutputOnSeconds']===900&&!$d['SignalExposure']['Relay5']['ChargeConfirmed'],'relay inferred not physical feedback');
sigcheck($d['PeakSignalSummary']['M1Position']['PairedPeaks']===30&&$x['OscillationCandidates']['PatternCount']===1,'motor context and oscillation');
sigcheck(IPSAHPlantDiagnostics::oscillations(array_values(array_filter($e,static fn($v)=>$v['A']%1800!==1500)),$tz)['PatternCount']===0,'archive gaps break pattern');
$now=new DateTimeImmutable('2026-12-20 15:30',$tz);
$p=[];for($i=1;$i<=7;$i++)$p[]=['Room'=>'Room','Day'=>$i,'Time'=>'00:00','Mode'=>'Standby'];
$a=['State'=>'LiveScheduleStatusMismatch','ActualMode'=>'Comfort','LiveEvent'=>['State'=>'Imported','LastRun'=>0,'NextRun'=>0]];
$x=IPSAHPlantDiagnostics::scheduleEvidence($a,$p,['Room'=>'Room'],[],$now);
sigcheck($x['Classification']==='ConstantPlanDiffers'&&$x['LastExpectedPointAt']===null&&$x['WeeklyModeTransitions']===0,'constant plan no synthetic midnight failure');
$a['State']='Consistent';sigcheck(IPSAHPlantDiagnostics::scheduleEvidence($a,$p,['Room'=>'Room'],[],$now)['Classification']==='ConstantPlanMatches','constant consistent');
$r=IPSAHProgress::roomComfort([['Fresh'=>true,'CurrentTemperature'=>24.2,'AutomaticWeeklyPlan'=>['CurrentTarget'=>23.5]],['Fresh'=>false,'CurrentTemperature'=>21,'AutomaticWeeklyPlan'=>['CurrentTarget'=>22]],['Fresh'=>true,'CurrentTemperature'=>21.5,'AutomaticWeeklyPlan'=>['CurrentTarget'=>21.5,'MinimumTarget'=>21]]]);
sigcheck($r['AboveHalfK']===1&&$r['WithinHalfK']===1&&$r['UnknownOrStale']===1&&$r['BelowMinimum']===0,'room comfort separate');
echo "OK: optional Modbus validation, all peaks, switching/relay context, gaps, constant schedules and comfort\n";
