<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantDetails.php';
function detailCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$config=['Version'=>1,'Revision'=>'Fixture','Manifolds'=>[['Name'=>'Test','Circuits'=>[
 ['Number'=>1,'Room'=>'A','Channel'=>'X','LengthM'=>30],
 ['Number'=>2,'Room'=>'A','Channel'=>'X','LengthM'=>40],
 ['Number'=>3,'Room'=>'B','Channel'=>null,'LengthM'=>null]
 ],'Reserves'=>[['Position'=>'4','State'=>'UnusedConfirmed']]]],
 'RoomHeights'=>[['Room'=>'A','HeightM'=>2.5],['Room'=>'B','HeightM'=>2.5]],
 'Context'=>[['Topic'=>'Test','Detail'=>'<safe>']],
 'OpenQuestions'=>[['Code'=>'x','Responsible'=>'Analysis','Detail'=>'<x>']]];
$r=IPSAHPlantDetails::report(json_encode($config),[['Room'=>'A','DemandID'=>123]],['RoomAreas'=>[['Rooms'=>['A','B'],'AreaM2'=>40,'Confirmed'=>true]]]);
detailCheck($r['State']==='Configured'&&$r['Summary']['CircuitCount']===3&&$r['Summary']['LengthKnownCount']===2&&$r['Summary']['KnownLengthM']===70.0,'length and reserves');
detailCheck($r['Summary']['UnknownRoomMappings']===['B']&&$r['Summary']['ChannelUnknownCount']===1,'unconfirmed mapping');
detailCheck($r['Volume']['ApproxVolumeM3']===100.0&&$r['RoomGroups'][0]['RoomDemandCandidateID']===123&&$r['RoomGroups'][0]['MeasuredFlowLh']===null,'volume and no false flow');
detailCheck(str_contains(IPSAHPlantDetails::render($r),'&lt;x&gt;')&&!$r['WriteEnabled'],'escaped read-only');
$config['Manifolds'][0]['Circuits'][1]['Number']=1;
detailCheck(IPSAHPlantDetails::report(json_encode($config))['State']==='InvalidConfiguration','duplicate rejected');
detailCheck(IPSAHPlantDetails::report('')['State']==='NotConfigured','optional metadata');
echo "Plant details OK\n";
