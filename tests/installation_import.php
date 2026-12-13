<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/InstallationImport.php';
require_once __DIR__.'/../libs/RoomProfiles.php';
$event=['EventType'=>2,'EventActive'=>true,'ScheduleActions'=>[
 ['ID'=>8,'Name'=>'heizen','ActionID'=>'{3644F802-C152-464A-868A-242C2A3DEC5C}','ActionParameters'=>['VALUE'=>1]],
 ['ID'=>9,'Name'=>'standby','ActionID'=>'{3644F802-C152-464A-868A-242C2A3DEC5C}','ActionParameters'=>['VALUE'=>2]]
],'ScheduleGroups'=>[['Days'=>31,'Points'=>[
 ['Start'=>['Hour'=>5,'Minute'=>0,'Second'=>0],'ActionID'=>8],
 ['Start'=>['Hour'=>22,'Minute'=>0,'Second'=>0],'ActionID'=>9]
]],['Days'=>96,'Points'=>[['Start'=>['Hour'=>0,'Minute'=>0,'Second'=>0],'ActionID'=>8]]]]];
$p=IPSAHInstallationImport::schedulePoints('Test',$event);
if(count($p)!==12) throw new RuntimeException('Wochentagsmaske falsch');
IPSAHRoomProfiles::validate([IPSAHRoomProfiles::make('Test')],$p);
$bad=$event;$bad['ScheduleActions'][0]['ActionParameters']['VALUE']=3;
try{IPSAHInstallationImport::schedulePoints('Test',$bad);throw new LogicException('Unbekannte Aktion akzeptiert');}catch(RuntimeException $e){}
$profile=IPSAHRoomProfiles::make('Test');$preset=array_replace($profile,['Floor'=>'Fliesen','WarmDay'=>true,'Heating'=>'Fussboden','MinimumEnabled'=>true,'Minimum'=>22.0]);
$r=IPSAHInstallationImport::profiles([],['Rooms'=>[['Room'=>'Test','Candidates'=>['isttemperatur'=>[['ID'=>123]],'stellgroesse'=>[['ID'=>124]]],'PrimarySensorID'=>123,'Strategy'=>'Fussboden']]],[$preset],[$profile]);
$q=$r['Profiles'][0];
if($q['Floor']!=='Fliesen'||!$q['WarmDay']||$q['SensorID']!==123||$q['DemandID']!==124||$q['Minimum']!==22.0)throw new RuntimeException('Profilübernahme falsch');
echo "OK: Wochenplanmasken, Aktionszuordnung, Profilkorrektur\n";
