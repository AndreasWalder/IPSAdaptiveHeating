<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/WeeklyDraft.php';
require_once __DIR__.'/../libs/Progress.php';
function check17(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$r=['Room'=>'Example','Heating'=>'Fussboden','SensorID'=>1,'DemandID'=>2,'CurrentTemperature'=>21,'CurrentTarget'=>21,'Fresh'=>true,'AutomaticWeeklyPlan'=>['Policy'=>'SaunaMinimum','CurrentTarget'=>22,'MinimumTarget'=>22]];
$c=IPSAHProgress::comparison($r);
check17($c['RegulatorMinusPlan']===-1.0&&$c['TemperatureBelowMinimum']&&$c['RegulatorBelowMinimum'],'Minimum and comparison');
$end=30*86400;
$b=IPSAHProgress::basement([$r],$end,$end-7*86400,static fn($id,$a,$b)=>['Rows'=>[['TimeStamp'=>$a,'Duration'=>$b-$a,'Value'=>$id===1?21:0]],'QueryComplete'=>true]);
check17($b['Rooms'][0]['Windows']['28d']['Temperature']['RequestedWindowCoveragePercent']===25.0,'Do not invent earlier coverage');
$s=['At'=>'x','Start'=>0,'End'=>7*86400,'Signature'=>'same','Rooms'=>['Example'=>['Quality'=>'Indicative','PairedHours'=>100,'Horizons'=>[]]]];
$tz=new DateTimeZone('UTC');$stored=IPSAHProgress::retain([],$s,$tz);
$n=$s;$n['Start']=7*86400;$n['End']=14*86400;
$stored=IPSAHProgress::retain($stored,$n,$tz);
check17(IPSAHProgress::summarize($stored,$n)['ComparableWindows']===2,'Nonoverlapping windows');
$n['Start']=6*86400;check17(IPSAHProgress::summarize($stored,$n)['ComparableWindows']===1,'Exclude overlapping windows');
$n['Signature']='new';check17(IPSAHProgress::summarize($stored,$n)['ComparableWindows']===1,'Exclude changed configuration');
$c=IPSAHProgress::central([], [0=>1.0],[],[0=>40.0],[0=>20.0]);
check17($c['PumpOnRequestOffHours']===null&&$c['MeanFlowReturnDifference']===20.0&&!$c['FaultConfirmed'],'Missing pump request');
echo "OK: minimum, coverage, history separation and central diagnostics\n";
