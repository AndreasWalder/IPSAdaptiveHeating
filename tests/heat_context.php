<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatContext.php';
function heatcheck(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$t=IPSAHHeatContext::topology(json_encode([
    'Stoves'=>[['Name'=>'Testofen','Rooms'=>['EG A1','EG A2','EG A3']]],
    'OpenConnections'=>[['From'=>'EG A3','To'=>'EG A4'],['From'=>'EG A1','To'=>'OG B1']],
    'ConditionalConnections'=>[['From'=>'EG A1','To'=>'Keller C1']],
    'ComparisonRooms'=>['Keller C2']
]),false);
heatcheck($t['Stoves'][0]['Rooms']===['EG A1','EG A2','EG A3']&&$t['OpenConnections'][0]['To']==='EG A4','confirmed installation topology');
heatcheck(count(IPSAHHeatContext::affectedRooms($t))===6,'connected rooms excluded from positive curve evidence');
heatcheck(IPSAHHeatContext::topology('',false)['Stoves']===[]&&IPSAHHeatContext::topology('',true)['Stoves']===[],'no private default for any installation');
heatcheck(IPSAHHeatContext::topology('{}',true)['Stoves']===[],'explicit disable');
$failed=false; try {IPSAHHeatContext::topology('{"Stoves":[{"Name":"x","Rooms":["a","a"]}]}',false);} catch(RuntimeException $e) {$failed=true;}
heatcheck($failed,'bad topology rejected');
$tz=new DateTimeZone('Europe/Vienna');$start=1797807600;$end=$start+10*3600;
$rooms=[];$bins=[];
foreach (['EG A1','EG A2','EG A3','EG A4'] as $i=>$name) {
    $rooms[]=['Room'=>$name,'Heating'=>'Fussboden','SensorID'=>100+$i,'DemandID'=>200+$i,'TargetID'=>300+$i,'CurrentTemperature'=>24.3,'CurrentTarget'=>23,'Demand'=>0,'Fresh'=>true];
    $bins[$name]=['SensorID'=>100+$i,'Temperature'=>[22.0,22.0,22.0,22.2,22.4,22.6,22.7,22.7,22.7,22.7],
        'Demand'=>array_fill(0,10,0.0),'Target'=>array_fill(0,10,21.0)];
}
$heat=IPSAHHeatContext::archive($t,$rooms,$bins,array_fill(0,10,0),$start,$end,$tz);
$c=$heat['StoveCandidates'][0];
heatcheck($c['CandidateEpisodeCount']===1&&count($c['Episodes'][0]['Rooms'])===3&&!$c['IgnitionConfirmed']&&$c['Episodes'][0]['LowLightWindows']>0,'joint warming in dark, no ignition claim');
heatcheck($heat['RoomOverheating']['EG A1']['AboveActualTargetHalfKZeroDemandHours']===10,'actual target overheat hours');
heatcheck(!$heat['OpenConnectionAnalysis'][0]['HeatTransferConfirmed'],'connection does not imply measured heat transfer');
$live=IPSAHHeatContext::live($t,$rooms);
heatcheck($live['EG A1']['LiveState']==='WarmWithoutDemandKnownHeatContext'&&$live['EG A4']['SharedStoves']===[]&&$live['EG A4']['OpenNeighbours']===['EG A3'],'direct and indirect rooms distinguished');
$mix=$bins;$mix['EG A1']['Demand']=array_fill(0,10,20);$mix['EG A2']['Demand']=array_fill(0,10,20);
heatcheck(IPSAHHeatContext::stove($t['Stoves'][0],$mix,[],$start,$end,$tz)['CandidateEpisodeCount']===0,'FBH active in two, no stove inference');
$gap=$bins;foreach (['EG A1','EG A2','EG A3'] as $n) $gap[$n]['Demand']=[];
heatcheck(IPSAHHeatContext::stove($t['Stoves'][0],$gap,[],$start,$end,$tz)['CandidateEpisodeCount']===null,'missing archive unknown, not zero');
$day=IPSAHHeatContext::stove($t['Stoves'][0],$bins,array_fill(0,10,9000),$start,$end,$tz);
heatcheck($day['Episodes'][0]['LowLightWindows']===0&&$day['Episodes'][0]['DaylightPossibleWindows']>0,'solar heat confounding explicit');
$g=['Temperature'=>[0=>24,1=>24,3=>24,4=>24],'Demand'=>[0=>0,1=>0,3=>0,4=>0],'Target'=>[0=>22,1=>22,3=>22,4=>22]];
heatcheck(IPSAHHeatContext::overheating($g)['LongestWarmWithoutDemandHours']===2,'gaps break sustained overheating');
$same=$bins;foreach (['EG A1','EG A2','EG A3'] as $name) $same[$name]['SensorID']=100;
heatcheck(IPSAHHeatContext::stove($t['Stoves'][0],$same,[],$start,$end,$tz)['CandidateEpisodeCount']===null,'one shared sensor cannot establish two-room evidence');
$changed=$rooms;$changed[0]['SensorID']=999;
heatcheck(IPSAHHeatContext::signature($t,$rooms)!==IPSAHHeatContext::signature($t,$changed),'cache invalidated by source change');
$rel=IPSAHHeatContext::relations($t);
heatcheck($rel['OG B1']==='indirect'&&$rel['Keller C1']==='conditional'&&$rel['Keller C2']==='comparison'&&!in_array('Keller C2',IPSAHHeatContext::affectedRooms($t),true),'open floor link and unknown door distinguished');
$sample=['Stoves'=>[['Name'=>'O','Rooms'=>['EG A','EG B']]],'OpenConnections'=>[['From'=>'EG B','To'=>'OG C'],['From'=>'OG C','To'=>'OG D']],
    'ConditionalConnections'=>[['From'=>'OG D','To'=>'Keller E'],['From'=>'Keller E','To'=>'Keller F']],
    'RoomAreas'=>[['Rooms'=>['EG A'],'AreaM2'=>10],['Rooms'=>['EG B'],'AreaM2'=>30],['Rooms'=>['OG C','OG D'],'AreaM2'=>20,'ComponentAreasM2'=>[5,15]],['Rooms'=>['Keller E'],'AreaM2'=>5,'Confirmed'=>false]]];
$gt=IPSAHHeatContext::topology(json_encode($sample),false);
$r=IPSAHHeatContext::relations($gt);
heatcheck($r['OG D']==='indirect'&&$r['Keller E']==='conditional'&&!isset($r['Keller F']),'transitive open paths but no chained unknown doors');
$gr=[];
foreach (['EG A','EG B','OG C','OG D','Keller E'] as $i=>$name) $gr[]=['Room'=>$name,'SensorID'=>100+$i,'Fresh'=>true,'Heating'=>'Fussboden','CurrentTemperature'=>20+$i*4,'CurrentTarget'=>22,'Demand'=>$i===0?100:0];
$geometry=IPSAHHeatContext::geometry($gt,$gr);$g=$geometry['Scopes']['Haus'];
heatcheck($g['ConfirmedMappedAreaM2']===60.0&&$g['JointAreaM2']===20.0&&$g['TentativeAreaM2']===5.0&&$g['TemperatureCoveredAreaM2']===40.0,'group area once and tentative separate');
heatcheck($g['AreaWeightedTemperatureC']===23.0&&$g['AreaWeightedDemandPercent']===25.0&&$g['AreaWeightedActualTargetDeltaK']===1.0,'weights by covered area, not room count');
heatcheck($geometry['RoomAreas']['OG C']['AreaM2']===null,'no fabricated individual group sizes');
heatcheck($geometry['AreaGroups'][2]['PossibleWeightedRange']['TemperatureC']===['Min'=>29.0,'Max'=>31.0],'range bounds all candidate assignments');
$gb=[];
foreach ($gr as $row) $gb[$row['Room']]=['SensorID'=>$row['SensorID'],'Temperature'=>[$row['CurrentTemperature']],'Target'=>[22],'Demand'=>[$row['Demand']]];
$ga=IPSAHHeatContext::geometryArchive($gt,$gr,$gb,$start,$start+7200)['Haus'];
heatcheck($ga['TemperatureAreaHours']===40.0&&$ga['HeatingAreaHours']===40.0&&$ga['AreaTimeWeightedTemperatureC']===23.0,'archive gaps excluded from area-hours');
$gr[1]['Fresh']=false;
heatcheck(IPSAHHeatContext::geometry($gt,$gr)['Scopes']['Haus']['TemperatureCoveredAreaM2']===10.0,'stale temperature excluded');
$gr[1]['Fresh']=false;$gr[1]['SensorQuality']=['SelectedState'=>'Fresh'];$gr[1]['Heating']='Beobachtung';
$g=IPSAHHeatContext::geometry($gt,$gr)['Scopes']['Haus'];
heatcheck($g['TemperatureCoveredAreaM2']===40.0&&$g['HeatingCoveredAreaM2']===10.0,'observation-only rooms need no demand and are not in heating denominator');
$bad=$sample;$bad['RoomAreas'][]=['Rooms'=>['EG A'],'AreaM2'=>12];$failed=false;
try {IPSAHHeatContext::topology(json_encode($bad),false);}catch(RuntimeException $e){$failed=true;}
heatcheck($failed,'duplicate area rejected');
heatcheck(str_contains(IPSAHHeatContext::renderGeometry($geometry),'flächengewichtete Beobachtung'),'geometry rendered');
echo "OK: confirmed topology, inferred stove events, daylight, no false ignition, gap-aware overheating, open room context\n";
