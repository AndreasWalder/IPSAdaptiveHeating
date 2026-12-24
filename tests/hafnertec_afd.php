<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HafnertecAFD.php';
function c(bool $b,string $msg):void {if(!$b)throw new RuntimeException($msg);}
function IPS_InstanceExists($id):bool{return in_array($id,[99013,99014,99015,99016,99012]);}
function IPS_GetInstanceList():array{return [99013,99014,99015,99016,99012];}
function IPS_ObjectExists($id):bool{return isset($GLOBALS['o'][$id]);}
function IPS_GetName($id):string{return $GLOBALS['o'][$id]['name'];}
function IPS_GetParent($id):int{return $GLOBALS['o'][$id]['parent'];}
function IPS_GetChildrenIDs($id):array{return array_keys(array_filter($GLOBALS['o'],static fn($o)=>$o['parent']===$id));}
function IPS_VariableExists($id):bool{return isset($GLOBALS['v'][$id]);}
function IPS_GetVariable($id):array{return $GLOBALS['v'][$id];}
function GetValue($id){return $GLOBALS['v'][$id]['value'];}
function SetValue(...$args):void{throw new RuntimeException('external write');}
function RequestAction(...$args):void{throw new RuntimeException('external action');}
$now=time();$o=[99010=>['parent'=>0,'name'=>'hafnertec'],99011=>['parent'=>99010,'name'=>'afd'],99012=>['parent'=>99011,'name'=>'hafnertec/afd/fireRoomTemperature'],99013=>['parent'=>99011,'name'=>'hafnertec/afd/snapshot'],99014=>['parent'=>99013,'name'=>'measurements'],99015=>['parent'=>99013,'name'=>'raw'],99016=>['parent'=>99011,'name'=>'hafnertec/afd/availability']];$v=[];$next=100;
function addField($p,$n,$type,$val,$now):int {global $o,$v,$next;$id=$next++;$o[$id]=['parent'=>$p,'name'=>$n];$v[$id]=['VariableType'=>$type,'VariableUpdated'=>$now,'value'=>$val];return $id;}
$meta=['automatic'=>true,'consecutiveFailures'=>0,'dataAgeSeconds'=>30,'failure'=>'none','gatewayUptimeSeconds'=>191,'lastAttemptOk'=>true,'pollIntervalSeconds'=>60,'quality'=>'ok','schema'=>1,'sequence'=>3,'valid'=>true,'version'=>'0.3.0'];
$ids=[];foreach(IPSAHHafnertecAFD::META as $key=>$type)$ids[$key]=addField(99013,$key,$type,$meta[$key],$now);
$m=['fireRoomTemperature'=>120.5,'softwareRevision'=>1000,'hardwareRevision'=>0,'batteryPackVoltage'=>4.8,'burnOffStateRaw'=>28,'statusFlags'=>1234,'externalRelayFlags'=>0,'operationCycles'=>45,'maxFireRoomTemperature'=>500.0,'maxBoardTemperature'=>70.0,'batteryVoltageApp'=>1.2,'batteryCritical'=>false,'burnOffState'=>'Abbrand Schliessphase','burnOffPhase'=>'closing'];
foreach(IPSAHHafnertecAFD::MEASUREMENTS as $key=>[$type])addField(99014,$key,$type,$m[$key],$now);
foreach(array_slice($m,0,10,true) as $key=>$val)addField(99015,$key,1,(int)round($val*(in_array($key,['fireRoomTemperature','batteryPackVoltage','maxFireRoomTemperature','maxBoardTemperature'])?1000:1)),$now);
$avail=addField(99016,'Value',3,'',0);
$o[99017]=['parent'=>99012,'name'=>'Value'];$v[99017]=['VariableType'=>2,'VariableUpdated'=>$now,'value'=>120.5];
c(IPSAHHafnertecAFD::source(0,99020)===99013,'verified installation snapshot');
c(IPSAHHafnertecAFD::source(0,0)===0,'need configured root');
c(IPSAHHafnertecAFD::source(99013,99998)===99013,'manual mapping');
$r=IPSAHHafnertecAFD::read(99013,$now);
c($r['Valid']&&$r['Measurements']['hardwareRevision']===0&&$r['Measurements']['batteryCritical']===false,'real decoded MQTT shape incl false/zero');
c(($r['ArchiveSourceIDs']['fireRoomTemperature']??null)===99017,'archive uses successful scalar topic');
c($r['GatewayAvailability']==='unknown','never updated availability is not proof of offline');
c(!IPSAHHafnertecAFD::read(99013,$now+91)['Valid'],'heartbeat expires');
$v[$avail]['value']='offline';$v[$avail]['VariableUpdated']=$now;
c(!IPSAHHafnertecAFD::read(99013,$now)['Valid'],'offline will overrides stale retained measurements');
$v[$avail]['value']='online';
$h=IPSAHHafnertecAFD::advance([],$r,[],$now);
c($h['LastIgnition']===null,'first closing measurement is not ignition');
function sample($r,$seq,$at,$phase,$temp):array{$r['Meta']['sequence']=$seq;$r['Meta']['gatewayUptimeSeconds']+=60*($seq-3);$r['SampleAt']=$at;$r['Measurements']['burnOffPhase']=$phase;$r['Measurements']['fireRoomTemperature']=$temp;return $r;}
$room=['Test Room A'=>['Temperature'=>22.0,'ID'=>777,'Updated'=>$now,'Relation'=>'direct']];
$h=IPSAHHafnertecAFD::advance($h,sample($r,4,$now+30,'idle',100),[], $now+30);
$h=IPSAHHafnertecAFD::advance($h,sample($r,5,$now+90,'ignition',120),$room,$now+90);
c($h['LastIgnition']===null,'ignition candidate not yet confirmed');
$h=IPSAHHafnertecAFD::advance($h,sample($r,6,$now+150,'burning',220),$room,$now+150);
c($h['LastIgnition']===$now+90&&count($h['Events'])===1,'observed ignition confirmed by burning');
$room['Test Room A']['Temperature']=23.2;
$x=sample($r,7,$now+210,'glow',320);
$h=IPSAHHafnertecAFD::advance($h,$x,$room,$now+210);
c($h['Active']['RoomDelta']['Test Room A']['DeltaK']===1.2&&$h['Active']['PeakC']===320,'room delta and peak observed');
c(IPSAHHafnertecAFD::advance($h,$x,$room,$now+211)===$h,'same sequence does not count again');
$h=IPSAHHafnertecAFD::advance($h,sample($r,8,$now+270,'ended',100),$room,$now+270);
c($h['LastEpisode']['DurationSeconds']===180&&$h['LastEnd']===$now+270,'complete observed interval');
$gap=IPSAHHafnertecAFD::advance($h,sample($r,10,$now+390,'burning',200),$room,$now+390);
c(count($gap['Events'])===1&&$gap['Active']===null,'missed sequence does not invent a start');
$summary=IPSAHHafnertecAFD::summary($r,$h,$room,$now);
c($summary['ArchiveRecommendation']['fireRoomTemperature']===99017&&$summary['ArchiveRecommendation']['snapshot_valid']===$ids['valid'],'one archive recommendation plus validity');
c(str_contains(IPSAHHafnertecAFD::render($summary),'Kachelofen')&&str_contains(IPSAHHafnertecAFD::render($summary),'120,5 °C'),'webfront shows valid temperature');
c(!IPSAHHafnertecAFD::current($summary,$now+91)['Valid'],'bridge expiry');
echo "OK: AFD snapshot identity, raw values, freshness, observed transitions, room delta, no writes\n";
