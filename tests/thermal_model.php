<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/ThermalModel.php';
require_once __DIR__.'/../libs/HeatingData.php';
function ok(bool $v,string $why): void { if (!$v) throw new RuntimeException($why); }
$start=10000;
$b=IPSAHThermalModel::bins([['TimeStamp'=>$start-100,'Duration'=>3700,'Value'=>22],['TimeStamp'=>$start+3600,'Duration'=>100,'Value'=>23]],$start,$start+7200,0,60);
ok(count($b)===1&&abs($b[0]-22)<0.001,'Boundary and incomplete bin');
$t=[];$d=[];$o=[];$f=[];
for($i=0;$i<96;$i++){ $t[$i]=20+$i*0.1; $d[$i]=($i%8<4)?10.0:0.0; $o[$i]=0.0; $f[$i]=40.0; }
$r=IPSAHThermalModel::build($t,$d,$o,$f,true);
ok($r['Quality']==='GoodObservation','Quality');
ok($r['Groups']['HeatingDemand']['Hours']>0&&$r['Groups']['AfterDemand']['Hours']>0,'Groups');
ok(abs($r['Groups']['HeatingDemand']['MeanKPerHour']-0.1)<0.001,'Rate');
ok($r['Groups']['PossibleOtherHeat']['Hours']===0,'False positive');
ok(IPSAHThermalModel::build($t,$d,$o,$f,false)['Quality']==='Insufficient','Incomplete archive');
ok(IPSAHThermalModel::build([],[],[],[],true)['PairedHours']===0,'Empty archive');
echo "OK: interval coverage, observed rates, groups, quality and missing data\n";
