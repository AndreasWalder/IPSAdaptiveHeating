<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/ControlStudy.php';
require_once __DIR__.'/../libs/PlantDiagnostics.php';
require_once __DIR__.'/../libs/PlantInventory.php';
require_once __DIR__.'/../libs/AFDArchive.php';
function cs(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
$s=static fn($id,$v,$t=100)=>['ID'=>$id,'Fresh'=>true,'Value'=>$v,'Updated'=>$t];
$x=IPSAHControlStudy::live(['HeatingSendTarget'=>$s(100,0)],['s4_target'=>$s(101,38.1),'s3_target'=>$s(102,10)],['Date'=>'2026-01-01','Values'=>['DHWSendTarget'=>1]]);
cs($x['TargetGapObserved']&&$x['FloorMinusMasterK']===28.1&&$x['HeatingSendOffLive'],'fresh target discrepancy');
cs($x['Settings']['DHWSendTarget']['LiveValue']===null&&$x['Settings']['DHWSendTarget']['SnapshotValue']===1.0,'snapshot not used as live');
$x=IPSAHControlStudy::live([],['s4_target'=>$s(101,38,100),'s3_target'=>$s(102,10,250)]);
cs($x['FloorMinusMasterK']===null&&$x['HeatingSendOffLive']===null,'time mismatch has no gap claim');
$seg=static fn($a,$b,$v)=>['A'=>$a,'B'=>$b,'V'=>(float)$v];
$f=[$seg(0,600,38),$seg(600,720,40),$seg(720,1000,42)];
$x=IPSAHControlStudy::transitions($f,['M2Position'=>[$seg(0,600,20),$seg(600,1000,26)]]);
$g=$x['Signals']['M2Position']['Directions']['Up'];
cs($g['Paired']===1&&$g['BeforeMeanK']===2.0&&$g['After5MeanK']===2.0&&!$x['CauseConfirmed'],'continuous transition response');
$x=IPSAHControlStudy::transitions([$seg(0,500,38),$seg(505,600,38),$seg(600,1000,42)],['Relay5'=>[$seg(0,600,0),$seg(600,1000,1)]]);
cs($x['Signals']['Relay5']['Directions']['Up']['Paired']===0,'five-second archive gap rejects transition');
$tz=new DateTimeZone('Europe/Vienna');$start=(new DateTimeImmutable('2026-12-24 00:00',$tz))->getTimestamp();
$x=IPSAHControlStudy::storage(['store_top'=>[0=>40,1=>41],'solar_flow'=>[0=>0.0],'p5'=>[0=>1.0]],[],$start,$tz);
$g=$x['Stores']['store_top']['Groups']['SolarNull/P5Ein'];
cs($g['RisePairs']===1&&$g['StationEnergyKWh']===null&&!$x['AttributionConfirmed'],'night context without invented kWh');
$x=IPSAHPlantInventory::stbExposure([$seg(0,30,51),$seg(30,60,52),$seg(70,80,51)],0,100,50.0);
cs($x['EpisodeCount']===2&&$x['Episodes'][1]['PeakAt']===30&&$x['Episodes'][1]['DurationSeconds']===60&&!$x['TripConfirmed'],'STB episodes and gaps');
$data=['snapshot_sequence'=>[],'fireRoomTemperature'=>[],'burnOffStateRaw'=>[]];
foreach([11,28,29,33] as $i=>$phase){foreach(['snapshot_sequence'=>$i+1,'fireRoomTemperature'=>190-$i*10,'burnOffStateRaw'=>$phase] as $k=>$v)$data[$k][]=['TimeStamp'=>$start+$i*60,'Duration'=>60,'Value'=>$v];}
$data['snapshot_valid']=[['TimeStamp'=>$start,'Duration'=>240,'Value'=>true]];$data['snapshot_lastAttemptOk']=$data['snapshot_valid'];
$x=IPSAHAFDArchive::analyze($data,$start,$start+240,60,$tz);
cs($x['PartialObservationCount']===1&&$x['ObservedStarts']===0&&$x['ObservedCompleted']===0&&$x['LastIgnition']===null,'mid-cycle partial does not invent starts');
cs($x['PartialObservations'][0]['FirstObservedAt']===$start&&!$x['PartialObservations'][0]['StartConfirmed'],'partial first observed is not start');
echo "OK: control targets, gaps, signed lead/lag, storage context, STB timeline, AFD fragments\n";

if(!str_contains(IPSAHControlStudy::render(['FloorTargetC'=>42]),'background:#ffffff;color:#172e3e')) throw new RuntimeException('control panel contrast');
