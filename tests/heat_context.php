<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatContext.php';
function heatcheck(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$t=IPSAHHeatContext::topology('',true);
heatcheck($t['Stoves'][0]['Rooms']===['EG Gang','EG Wohnzimmer','EG Küche']&&$t['OpenConnections'][0]['To']==='EG Wintergarten','confirmed installation topology');
heatcheck(count(IPSAHHeatContext::affectedRooms($t))===4,'connected rooms excluded from positive curve evidence');
heatcheck(IPSAHHeatContext::topology('',false)['Stoves']===[],'no assumption for another installation');
heatcheck(IPSAHHeatContext::topology('{}',true)['Stoves']===[],'explicit disable');
$failed=false; try {IPSAHHeatContext::topology('{"Stoves":[{"Name":"x","Rooms":["a","a"]}]}',false);} catch(RuntimeException $e) {$failed=true;}
heatcheck($failed,'bad topology rejected');
$tz=new DateTimeZone('Europe/Vienna');$start=1797807600;$end=$start+10*3600;
$rooms=[];$bins=[];
foreach (['EG Gang','EG Wohnzimmer','EG Küche','EG Wintergarten'] as $i=>$name) {
    $rooms[]=['Room'=>$name,'Heating'=>'Fussboden','SensorID'=>100+$i,'DemandID'=>200+$i,'TargetID'=>300+$i,'CurrentTemperature'=>24.3,'CurrentTarget'=>23,'Demand'=>0,'Fresh'=>true];
    $bins[$name]=['SensorID'=>100+$i,'Temperature'=>[22.0,22.0,22.0,22.2,22.4,22.6,22.7,22.7,22.7,22.7],
        'Demand'=>array_fill(0,10,0.0),'Target'=>array_fill(0,10,21.0)];
}
$heat=IPSAHHeatContext::archive($t,$rooms,$bins,array_fill(0,10,0),$start,$end,$tz);
$c=$heat['StoveCandidates'][0];
heatcheck($c['CandidateEpisodeCount']===1&&count($c['Episodes'][0]['Rooms'])===3&&!$c['IgnitionConfirmed']&&$c['Episodes'][0]['LowLightWindows']>0,'joint warming in dark, no ignition claim');
heatcheck($heat['RoomOverheating']['EG Gang']['AboveActualTargetHalfKZeroDemandHours']===10,'actual target overheat hours');
heatcheck(!$heat['OpenConnectionAnalysis'][0]['HeatTransferConfirmed'],'connection does not imply measured heat transfer');
$live=IPSAHHeatContext::live($t,$rooms);
heatcheck($live['EG Gang']['LiveState']==='WarmWithoutDemandKnownHeatContext'&&$live['EG Wintergarten']['SharedStoves']===[]&&$live['EG Wintergarten']['OpenNeighbours']===['EG Küche'],'direct and indirect rooms distinguished');
$mix=$bins;$mix['EG Gang']['Demand']=array_fill(0,10,20);$mix['EG Wohnzimmer']['Demand']=array_fill(0,10,20);
heatcheck(IPSAHHeatContext::stove($t['Stoves'][0],$mix,[],$start,$end,$tz)['CandidateEpisodeCount']===0,'FBH active in two, no stove inference');
$gap=$bins;foreach (['EG Gang','EG Wohnzimmer','EG Küche'] as $n) $gap[$n]['Demand']=[];
heatcheck(IPSAHHeatContext::stove($t['Stoves'][0],$gap,[],$start,$end,$tz)['CandidateEpisodeCount']===null,'missing archive unknown, not zero');
$day=IPSAHHeatContext::stove($t['Stoves'][0],$bins,array_fill(0,10,9000),$start,$end,$tz);
heatcheck($day['Episodes'][0]['LowLightWindows']===0&&$day['Episodes'][0]['DaylightPossibleWindows']>0,'solar heat confounding explicit');
$g=['Temperature'=>[0=>24,1=>24,3=>24,4=>24],'Demand'=>[0=>0,1=>0,3=>0,4=>0],'Target'=>[0=>22,1=>22,3=>22,4=>22]];
heatcheck(IPSAHHeatContext::overheating($g)['LongestWarmWithoutDemandHours']===2,'gaps break sustained overheating');
$same=$bins;foreach (['EG Gang','EG Wohnzimmer','EG Küche'] as $name) $same[$name]['SensorID']=100;
heatcheck(IPSAHHeatContext::stove($t['Stoves'][0],$same,[],$start,$end,$tz)['CandidateEpisodeCount']===null,'one shared sensor cannot establish two-room evidence');
$changed=$rooms;$changed[0]['SensorID']=999;
heatcheck(IPSAHHeatContext::signature($t,$rooms)!==IPSAHHeatContext::signature($t,$changed),'cache invalidated by source change');
echo "OK: confirmed topology, inferred stove events, daylight, no false ignition, gap-aware overheating, open room context\n";
