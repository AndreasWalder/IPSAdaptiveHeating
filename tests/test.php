<?php
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/RoomProfiles.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$p=IPSAHRoomProfiles::make('Test');
$p['Heating']='Fussboden'; $p['WarmDay']=true; $p['MinimumEnabled']=true; $p['Minimum']=22;
$points=[['Room'=>'Test','Day'=>7,'Time'=>'22:00','Mode'=>'Standby','Target'=>7]];
IPSAHRoomProfiles::validate([$p],$points);
$tz=new DateTimeZone('Europe/Vienna');
foreach ([['04:59',false],['05:00',true],['21:59',true],['22:00',false]] as [$time,$day]) {
    $q=IPSAHRoomProfiles::preview($p,$points,new DateTimeImmutable('2026-12-14 '.$time,$tz));
    check($q['DayMode']===$day&&$q['WarmFloorRequested']===$day,'Taggrenze');
    check($q['ScheduleTarget']===22.0&&$q['MinimumClamped'],'Minimum/Wochengrenze');
    check(!$q['WriteEnabled'],'Schreibschutz');
}
$r=IPSAdaptiveHeatingData::stats([['TimeStamp'=>0,'Duration'=>3600,'Value'=>0],['TimeStamp'=>3600,'Duration'=>1800,'Value'=>20],['TimeStamp'=>5400,'Duration'=>1800,'Value'=>1638]],0,7200,0,100);
check($r['Mean']===6.67&&$r['CoveragePercent']===75.0&&$r['LongestZeroHours']===1.0&&$r['InvalidSamples']===1,'Statistik/Gültigkeit');
$empty=IPSAdaptiveHeatingData::stats([],0,604800);
check($empty['Mean']===null&&$empty['CoveragePercent']===0.0,'Fehlendes Archiv');
echo "OK: Zeitgrenzen, Minimum, Wochengrenze, Statistik und Schreibschutz\n";
