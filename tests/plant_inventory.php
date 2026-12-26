<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantSchema.php';
require_once __DIR__.'/../libs/PlantDiagnostics.php';
function invCheck(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/installation.json'),true)['InstallationEvidence'];
$e=IPSAHPlantInventory::evidence($fixture);
invCheck($e['Stores']['VolumeLitres']===800&&$e['Stores']['Count']===1&&!$e['Stores']['Separate'],'configured tank');
invCheck($e['FloorProtection']['LabelC']==50.0&&!$e['WriteEnabled'],'nominal reference, no writes');
invCheck(IPSAHPlantInventory::evidence()['FloorProtection']['LabelC']===null,'no site defaults');
$now=10000;
$reading=static fn($k,$id,$v,$t)=>IPSAHPlantSchema::reading($k,['ID'=>$id,'Kind'=>'Manual','State'=>'Matched'],$v,$t,$now);
$signals=['s4'=>$reading('s4',10,50,$now),'primary_vl'=>$reading('primary_vl',11,80,$now),'primary_rl'=>$reading('primary_rl',12,35,$now-30),
    'primary_flow'=>$reading('primary_flow',13,5,$now),'store_top'=>$reading('store_top',14,60,$now),'store_bottom'=>$reading('store_bottom',15,30,$now-120)];
$x=IPSAHPlantSchema::state($signals,[],30,$now,'SVG',$fixture);
$l=$x['InstallationLive'];
invCheck($l['PrimaryDeltaK']===45.0&&$l['SolarStoreTopBottomK']===30.0&&$l['S4AtOrAboveLabel']===true&&$l['MeterFlowRange']==='BelowQi','paired and threshold live data');
invCheck(!$l['STBTripConfirmed']&&$l['StoredEnergyKWh']===null,'not a trip or energy calculation');
$signals['primary_rl']=$reading('primary_rl',12,35,$now-121);
$signals['s4']=$reading('s4',10,50,$now-301);
$signals['store_bottom']=$reading('store_bottom',14,30,$now);
$l=IPSAHPlantSchema::state($signals,[],30,$now,'SVG',$fixture)['InstallationLive'];
invCheck($l['PrimaryDeltaK']===null&&$l['S4AtOrAboveLabel']===null&&$l['SolarStoreTopBottomK']===null,'time skew, old reading, duplicate source');
$l=IPSAHPlantInventory::live([]);
invCheck($l['MeterFlowRange']==='Unavailable'&&$l['S4AtOrAboveLabel']===null,'unknown is not zero');
$segments=[['A'=>0,'B'=>10,'V'=>49.9],['A'=>10,'B'=>20,'V'=>50.0],['A'=>20,'B'=>30,'V'=>52.0],['A'=>40,'B'=>55,'V'=>51.0],['A'=>55,'B'=>60,'V'=>47.0]];
$s=IPSAHPlantInventory::stbExposure($segments,0,60,50.0);
invCheck($s['CoveredSeconds']===50&&$s['EpisodeCount']===2&&$s['SecondsAtOrAbove']===35&&$s['LongestEpisodeSeconds']===20&&$s['PeakC']===52.0&&!$s['TripConfirmed'],'equality, gap-aware counts, duration and peak');
$s=IPSAHPlantInventory::stbExposure([],0,60,50.0);
invCheck($s['EpisodeCount']===null&&$s['SecondsAtOrAbove']===null,'unknown archive');
$tz=new DateTimeZone('UTC');
$st=IPSAHPlantInventory::storeHistory(['store_top'=>[0=>60,1=>59,3=>55,4=>56],'store_mid'=>[0=>45,1=>65],'store_bottom'=>[0=>30,1=>30]],0,$tz);
invCheck($st['PairedLayerHours']===2&&$st['NonMonotonicLayerHours']===1&&$st['MeanTopBottomK']===29.5&&$st['TopRiseAtLeast1KHours']===1&&$st['NightPairs']===2&&$st['NightMeanChangeKPerHour']===0.0,'store archive no cross-gap change');
$state=IPSAHPlantSchema::state([],[],30,$now,'SVG',$fixture);
$html=IPSAHPlantSchema::render($state);
invCheck(str_contains($html,'Test meter')&&str_contains($html,'Test heat exchanger')&&str_contains($html,'STB 50 °C'),'local inventory rendered');
invCheck(isset(IPSAHPlantSchema::export($state,$now)['InstallationLive']),'new live diagnostic export');
echo "OK: inventory, nominal STB exposure, distinct comparable sources, gap-aware store diagnostics, read-only rendering\n";

if(!str_contains(IPSAHPlantInventory::render([],[]),'color:#172e3e;font-size:22px')) throw new RuntimeException('metrics must remain legible on light cards in dark visualizations');
