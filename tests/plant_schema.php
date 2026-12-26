<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantSchema.php';
function schemaCheck(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
$now=1797795600;
$sample=static fn(string $key,$v,int $age=0,array $cfg=[])=>IPSAHPlantSchema::reading($key,$cfg+['ID'=>100,'State'=>'Matched','Kind'=>'Manual'],$v,$now-$age,$now);
$state=static fn(array $signals,array $dirs=[])=>IPSAHPlantSchema::state($signals,$dirs,30,$now);
$anim=static fn(array $signals,array $dirs=[])=>$state($signals,$dirs)['Animation'];

$x=$state([]);
schemaCheck(!$x['SeparateStores']&&!$x['WriteEnabled']&&!$x['RotationMeasured'],'single shared store / read-only');
schemaCheck($x['ValidSignals']===0&&$x['Animation']['p1']==='unknown cw'&&$x['Animation']['pri_flow']==='','missing data != flowing');
$signals=['p1'=>$sample('p1',true),'p2'=>$sample('p2',1),'p5'=>$sample('p5',false),'p8'=>$sample('p8',true),
    'primary_flow'=>$sample('primary_flow',0),'a1'=>$sample('a1',true),'a2'=>$sample('a2',true),
    'solar_flow'=>$sample('solar_flow',0),'v3'=>$sample('v3',true),'v4'=>$sample('v4',false)];
$a=$anim($signals,['p2'=>'CCW','a1'=>'CCW']);
schemaCheck($a['p2']==='running ccw'&&$a['p5']==='stopped cw'&&$a['a1']==='running ccw','independent spin directions');
schemaCheck($a['circ_flow']===''&&str_starts_with($a['p8'],'unknown'),'independent recirculation ignores legacy P8');
schemaCheck($a['pri_flow']===''&&$a['fbh_flow']==='expected'&&$a['sec_flow']==='expected','0 primary flow does not falsify expected secondary circulation');
schemaCheck($a['solar_common']===''&&$a['bal_flow']===''&&$a['east_flow']===''&&$a['roof_flow']===''&&$a['west_flow']==='','measured solar zero suppresses flow animation even with ON output');
$signals['solar_flow']=$sample('solar_flow',240);
$signals['primary_flow']=$sample('primary_flow',0.1);
$a=$anim($signals);
schemaCheck($a['solar_common']==='measured'&&$a['pri_flow']==='measured','measured positive total only');
schemaCheck($a['east_flow']==='expected'&&$a['west_flow']===''&&$a['bal_flow']==='expected'&&$a['roof_flow']==='expected','only eligible branch expected');
unset($signals['solar_flow'],$signals['v3']);
$a=$anim($signals);
schemaCheck($a['solar_common']==='expected'&&$a['east_flow']===''&&$a['roof_flow']==='','missing measured flow / ambiguous roof valve');
$signals['meter_status']=$sample('meter_status',2);
$x=$state($signals);
schemaCheck($x['Animation']['pri_flow']===''&&$x['Signals']['primary_flow']['State']==='MeterStatusReview','bad meter status invalidates measured animation');
schemaCheck($sample('s4',999)['State']==='InvalidValue'&&$sample('s4',true)['State']==='InvalidValue'&&$sample('p1',0.5)['State']==='InvalidValue','invalid readings rejected');
schemaCheck($sample('a2',true,301)['State']==='Stale'&&$sample('p2',true,86401)['State']==='Stale'&&$sample('s3',35,-1)['State']==='Stale','stale/future data');
schemaCheck($sample('p2',true,86399)['Fresh'],'event driven P2 remains known within defined horizon');

$c=static fn(int $address,int $id,int $type,float $factor,int $gateway=91003,int $write=0,int $fc=4,int $byteOrder=0,bool $active=true)=>[
    'Gateway'=>$gateway,'Active'=>$active,'ID'=>$id,'Config'=>['ReadAddress'=>$address,'ReadFunctionCode'=>$fc,'WriteFunctionCode'=>$write,'ByteOrder'=>$byteOrder,'DataType'=>$type,'Factor'=>$factor]];
$r=IPSAHPlantSchema::resolveModbus([$c(6007,101,3,0.0),$c(6009,102,3,0.1),$c(4005,103,2,0.0),$c(4009,104,5,0.01),$c(3995,105,5,0.01),$c(6005,106,5,0.01,12345)],91003);
schemaCheck(IPSAHPlantSchema::reading('primary_flow',$r['primary_flow'],3030,$now,$now)['Value']===303.0,'meter raw / 10');
schemaCheck(IPSAHPlantSchema::reading('primary_power',$r['primary_power'],18.3,$now,$now)['Value']===18.3,'already scaled value');
schemaCheck($r['p1']['State']==='Matched'&&$r['p5']['State']==='ConfigurationReview'&&$r['primary_vl']['State']==='MissingSource','wrong scaling/gateway excluded');
schemaCheck(IPSAHPlantSchema::resolveModbus([$c(6007,101,3,0.1),$c(6007,102,3,0.1)],91003)['primary_flow']['State']==='AmbiguousSource','duplicate register refused');
$native=['primary_flow'=>$sample('primary_flow',38,0,['Kind'=>'Modbus']),'meter_address'=>$sample('meter_address',1),'meter_type'=>$sample('meter_type',0)];
schemaCheck($anim($native)['pri_flow']==='measured','verified type 0 and address 1 permit meter flow');
$native['meter_type']=$sample('meter_type',4);
schemaCheck($state($native)['Signals']['primary_flow']['State']==='MeterLayoutReview','unknown meter layout cannot animate');
unset($native['meter_type']);
schemaCheck($anim($native)['pri_flow']==='','missing layout cannot animate');
schemaCheck(IPSAHPlantSchema::resolveModbus([$c(4005,103,4,0.0)],91003)['p1']['State']==='ConfigurationReview','unsupported datatype refused');
schemaCheck(IPSAHPlantSchema::resolveModbus([$c(6007,101,5,0.1)],91003)['primary_flow']['State']==='ConfigurationReview','wrong datatype refused');
schemaCheck(IPSAHPlantSchema::resolveModbus([$c(4005,103,2,0.0,91003,6)],91003)['p1']['State']==='ConfigurationReview','writable register not taken automatically');
schemaCheck(IPSAHPlantSchema::resolveModbus([$c(4005,103,2,0.0,91003,0,4,1)],91003)['p1']['State']==='ConfigurationReview','byte order rejected');
schemaCheck(IPSAHPlantSchema::resolveModbus([$c(4005,103,2,0.0,91003,0,3)],91003)['p1']['State']==='ConfigurationReview','FC03 not assumed FC04');
schemaCheck(IPSAHPlantSchema::resolveModbus([$c(4005,103,2,0.0,91003,0,4,0,false)],91003)['p1']['State']==='ConfigurationReview','inactive instance');
schemaCheck(IPSAHPlantSchema::overrides('[{"Signal":"p8","VariableID":12345},{"Signal":"p1","VariableID":0}]')===['p8'=>12345,'p1'=>0],'explicit mapping/disable');
foreach (['[{"Signal":"s4","VariableID":91002}]','[{"Signal":"p8","VariableID":123},{"Signal":"p8","VariableID":456}]','[{"Signal":"p8","VariableID":123},{"Signal":"p1","VariableID":123}]','[{"Signal":"unknown","VariableID":123}]','{}','[{"Signal":"p8","VariableID":"123"}]'] as $bad) {
    $rejected=false;try {IPSAHPlantSchema::overrides($bad,91002);} catch(Throwable $e) {$rejected=true;}
    schemaCheck($rejected,'bad mappings rejected: '.$bad);
}
$x=$state(['p1'=>$sample('p1',true),'p2'=>$sample('p2',true),'p5'=>$sample('p5',false),'solar_flow'=>$sample('solar_flow',12),'a1'=>$sample('a1',true)],['p2'=>'CCW']);
$html=IPSAHPlantSchema::render($x);
schemaCheck(!preg_match('/\{\{[a-z0-9_]+\}\}/i',$html)&&!str_contains($html,'<script'),'template complete / no script injection');
schemaCheck(str_contains($html,'data-class="p2" class="running ccw"')&&str_contains($html,'class="rotation-arrow arrow-ccw"')&&str_contains($html,'animation-direction:reverse'),'reverse rotor and curved arrow in markup');
schemaCheck(str_contains($html,'data-class="solar_common" class="measured"')&&str_contains($html,'stroke-dashoffset:-24'),'moving dots along paths');
schemaCheck(str_contains($html,'<animateTransform attributeName="transform" type="rotate" from="0 0 0" to="-360 0 0"')&&str_contains($html,'<animate attributeName="stroke-dashoffset"'),'native SVG rotor and flow animation');
$static=IPSAHPlantSchema::render(IPSAHPlantSchema::state(['p1'=>$sample('p1',true)],[],30,$now,'Static'));
schemaCheck(!str_contains($static,'<animateTransform'),'static mode omits SMIL');
schemaCheck(substr_count($html,'id="ha-shared-store"')===1&&str_contains($html,'Sphärentauscher')&&str_contains($html,'Trinkwasser-Wärmetauscher'),'one shared store and separated exchangers');
schemaCheck(count(IPSAHPlantSchema::formRows($x))===count(IPSAHPlantSchema::specs()),'every mapped/missing source shown');
schemaCheck(IPSAHPlantSchema::export($x,$now)['State']==='LiveSnapshot'&&IPSAHPlantSchema::export($x,$now+121)['State']==='Unavailable','separate timestamp / stale export');
schemaCheck(IPSAHPlantSchema::installation(99999)===[]&&!IPSAHPlantSchema::installation(91001,json_decode(file_get_contents(__DIR__.'/fixtures/installation.json'),true))['SeparateStores'],'site layout scoped');
echo "OK: live schema sources, measured/expected/zero flow, six directions, unknown states, one store, safe rendering and compact export\n";

$previous=IPSAHPlantSchema::state(['m2_position'=>$sample('m2_position',20,5)],[],5,$now-5);
$next=IPSAHPlantSchema::state(['m2_position'=>$sample('m2_position',55)],[],5,$now,'SVG',[],$previous);
schemaCheck($next['IndicatorMotion']['m2_position']['IndicatorChanged']&&!$next['IndicatorMotion']['m2_position']['PhysicalMovementConfirmed'],'observed position change only');
schemaCheck(str_contains(IPSAHPlantSchema::render($next),'dur="0.65s" fill="freeze"'),'native transition on estimate');
$missing=IPSAHPlantSchema::state([],[],5,$now,'SVG',[],$previous);
schemaCheck(!$missing['IndicatorMotion']['m2_position']['IndicatorChanged'],'missing position never moves');
