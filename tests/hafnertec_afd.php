<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HafnertecAFD.php';
function c(bool $b,string $msg):void {if(!$b)throw new RuntimeException($msg);}
function IPS_InstanceExists($id):bool{return in_array($id,[18485,27637,24991,44886,50635]);}
function IPS_ObjectExists($id):bool{return isset($GLOBALS['o'][$id]);}
function IPS_GetName($id):string{return $GLOBALS['o'][$id]['name'];}
function IPS_GetParent($id):int{return $GLOBALS['o'][$id]['parent'];}
function IPS_GetChildrenIDs($id):array{return array_keys(array_filter($GLOBALS['o'],static fn($o)=>$o['parent']===$id));}
function IPS_VariableExists($id):bool{return isset($GLOBALS['v'][$id]);}
function IPS_GetVariable($id):array{return $GLOBALS['v'][$id];}
function GetValue($id){return $GLOBALS['v'][$id]['value'];}
function SetValue(...$args):void{throw new RuntimeException('external write');}
function RequestAction(...$args):void{throw new RuntimeException('external action');}
$now=time();$o=[10254=>['parent'=>0,'name'=>'hafnertec'],18760=>['parent'=>10254,'name'=>'afd'],50635=>['parent'=>18760,'name'=>'hafnertec/afd/fireRoomTemperature'],18485=>['parent'=>18760,'name'=>'hafnertec/afd/snapshot'],27637=>['parent'=>18485,'name'=>'measurements'],24991=>['parent'=>18485,'name'=>'raw'],44886=>['parent'=>18760,'name'=>'hafnertec/afd/availability']];$v=[];$next=100;
function addField($p,$n,$type,$val,$now):int {global $o,$v,$next;$id=$next++;$o[$id]=['parent'=>$p,'name'=>$n];$v[$id]=['VariableType'=>$type,'VariableUpdated'=>$now,'value'=>$val];return $id;}
$meta=['automatic'=>true,'consecutiveFailures'=>0,'dataAgeSeconds'=>30,'failure'=>'none','gatewayUptimeSeconds'=>191,'lastAttemptOk'=>true,'pollIntervalSeconds'=>60,'quality'=>'ok','schema'=>1,'sequence'=>3,'valid'=>true,'version'=>'0.3.0'];
$ids=[];foreach(IPSAHHafnertecAFD::META as $key=>$type)$ids[$key]=addField(18485,$key,$type,$meta[$key],$now);
$m=['fireRoomTemperature'=>110.246,'softwareRevision'=>3317,'hardwareRevision'=>0,'batteryPackVoltage'=>4.884,'burnOffStateRaw'=>28,'statusFlags'=>6324738,'externalRelayFlags'=>0,'operationCycles'=>1033,'maxFireRoomTemperature'=>529.909,'maxBoardTemperature'=>78.366,'batteryVoltageApp'=>1.221,'batteryCritical'=>false,'burnOffState'=>'Abbrand Schliessphase','burnOffPhase'=>'closing'];
foreach(IPSAHHafnertecAFD::MEASUREMENTS as $key=>[$type])addField(27637,$key,$type,$m[$key],$now);
foreach(array_slice($m,0,10,true) as $key=>$val)addField(24991,$key,1,(int)round($val*(in_array($key,['fireRoomTemperature','batteryPackVoltage','maxFireRoomTemperature','maxBoardTemperature'])?1000:1)),$now);
$avail=addField(44886,'Value',3,'',0);
$o[41194]=['parent'=>50635,'name'=>'Value'];$v[41194]=['VariableType'=>2,'VariableUpdated'=>$now,'value'=>110.246];
c(IPSAHHafnertecAFD::source(0,22841)===18485,'verified installation snapshot');
c(IPSAHHafnertecAFD::source(0,99998)===0,'other installation not auto mapped');
c(IPSAHHafnertecAFD::source(18485,99998)===18485,'manual mapping');
$r=IPSAHHafnertecAFD::read(18485,$now);
c($r['Valid']&&$r['Measurements']['hardwareRevision']===0&&$r['Measurements']['batteryCritical']===false,'real decoded MQTT shape incl false/zero');
c(($r['ArchiveSourceIDs']['fireRoomTemperature']??null)===41194,'archive uses successful scalar topic');
c($r['GatewayAvailability']==='unknown','never updated availability is not proof of offline');
c(!IPSAHHafnertecAFD::read(18485,$now+91)['Valid'],'heartbeat expires');
$v[$avail]['value']='offline';$v[$avail]['VariableUpdated']=$now;
c(!IPSAHHafnertecAFD::read(18485,$now)['Valid'],'offline will overrides stale retained measurements');
$v[$avail]['value']='online';
$h=IPSAHHafnertecAFD::advance([],$r,[],$now);
c($h['LastIgnition']===null,'first closing measurement is not ignition');
function sample($r,$seq,$at,$phase,$temp):array{$r['Meta']['sequence']=$seq;$r['Meta']['gatewayUptimeSeconds']+=60*($seq-3);$r['SampleAt']=$at;$r['Measurements']['burnOffPhase']=$phase;$r['Measurements']['fireRoomTemperature']=$temp;return $r;}
$room=['EG Küche'=>['Temperature'=>22.0,'ID'=>777,'Updated'=>$now,'Relation'=>'direct']];
$h=IPSAHHafnertecAFD::advance($h,sample($r,4,$now+30,'idle',100),[], $now+30);
$h=IPSAHHafnertecAFD::advance($h,sample($r,5,$now+90,'ignition',120),$room,$now+90);
c($h['LastIgnition']===null,'ignition candidate not yet confirmed');
$h=IPSAHHafnertecAFD::advance($h,sample($r,6,$now+150,'burning',220),$room,$now+150);
c($h['LastIgnition']===$now+90&&count($h['Events'])===1,'observed ignition confirmed by burning');
$room['EG Küche']['Temperature']=23.2;
$x=sample($r,7,$now+210,'glow',320);
$h=IPSAHHafnertecAFD::advance($h,$x,$room,$now+210);
c($h['Active']['RoomDelta']['EG Küche']['DeltaK']===1.2&&$h['Active']['PeakC']===320,'room delta and peak observed');
c(IPSAHHafnertecAFD::advance($h,$x,$room,$now+211)===$h,'same sequence does not count again');
$h=IPSAHHafnertecAFD::advance($h,sample($r,8,$now+270,'ended',100),$room,$now+270);
c($h['LastEpisode']['DurationSeconds']===180&&$h['LastEnd']===$now+270,'complete observed interval');
$gap=IPSAHHafnertecAFD::advance($h,sample($r,10,$now+390,'burning',200),$room,$now+390);
c(count($gap['Events'])===1&&$gap['Active']===null,'missed sequence does not invent a start');
$summary=IPSAHHafnertecAFD::summary($r,$h,$room,$now);
c($summary['ArchiveRecommendation']['fireRoomTemperature']===41194&&$summary['ArchiveRecommendation']['snapshot_valid']===$ids['valid'],'one archive recommendation plus validity');
c(str_contains(IPSAHHafnertecAFD::render($summary),'Kachelofen')&&str_contains(IPSAHHafnertecAFD::render($summary),'110,2 °C'),'webfront shows valid temperature');
c(!IPSAHHafnertecAFD::current($summary,$now+91)['Valid'],'bridge expiry');
echo "OK: AFD snapshot identity, raw values, freshness, observed transitions, room delta, no writes\n";
