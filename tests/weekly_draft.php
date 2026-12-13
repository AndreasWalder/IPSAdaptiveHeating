<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/RoomProfiles.php';
require_once __DIR__.'/../libs/WeeklyDraft.php';
function check15(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$base=static fn($name)=>array_replace(IPSAHRoomProfiles::make($name),['Heating'=>'Fussboden','Comfort'=>23,'WarmDay'=>true]);
$p=[$base('Keller Gang'),$base('Keller Sauna'),$base('EG Küche'),array_replace($base('OG Gang'),['Heating'=>'Beobachtung'])];
$day=new DateTimeImmutable('2026-01-05T12:00:00+01:00');
$night=new DateTimeImmutable('2026-01-05T23:00:00+01:00');
$r=IPSAHWeeklyDraft::build($p,$day);$rows=array_column($r['Rooms'],null,'Room');
check15($rows['Keller Gang']['CurrentTarget']===null&&!$rows['Keller Gang']['WarmFloorRequested'],'Basement no discretionary heat');
check15($rows['Keller Sauna']['CurrentTarget']===22.0&&$rows['Keller Sauna']['MinimumTarget']===22.0,'Sauna minimum');
check15($rows['EG Küche']['CurrentTarget']===23.0,'Comfort');
$n=array_column(IPSAHWeeklyDraft::build($p,$night)['Rooms'],null,'Room');
check15($n['EG Küche']['CurrentTarget']===22.5&&$n['Keller Sauna']['CurrentTarget']===22.0,'Night and sauna');
check15(count($r['Points'])===28&&$r['WriteEnabled']===false,'Week points and read-only');
check15(!in_array('OG Gang',array_column($r['Points'],'Room'),true),'Monitoring only');
$p[1]['MinimumEnabled']=true;$p[1]['Minimum']=23;
check15(IPSAHWeeklyDraft::build($p,$day)['Rooms'][1]['CurrentTarget']===23.0,'Preserve higher minimum');
echo "OK: basement, sauna, day/night, monitoring and protection intent\n";
