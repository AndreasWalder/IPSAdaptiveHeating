<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/AdvancedAnalysis.php';
require_once __DIR__.'/../libs/HeatingData.php';
function check14(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$t=[];$d=[];$o=[];$f=[];
for ($i=0;$i<168;$i++) { $t[$i]=22+sin($i/10);$d[$i]=($i%8<4)?10.0:0.0;$o[$i]=2.0;$f[$i]=35.0; }
$r=IPSAHAdvancedAnalysis::multiHorizon($t,$d,$o,$f,[],true);
check14(array_column($r,'HorizonHours')===[1,2,4,6],'Horizons');
foreach ($r as $v) {
    check14($v['State']==='Evaluated'&&$v['TestSamples']>=12,'Test samples');
    check14($v['SelectedModel']===array_key_first($v['SelectionMAE']),'Selection only');
    check14($v['SelectedTestMAE']===$v['TestMAE'][$v['SelectedModel']],'Independent error');
}
check14(IPSAHAdvancedAnalysis::multiHorizon($t,$d,$o,$f,[],false)[0]['State']==='Insufficient','Incomplete archive');
$p=IPSAHAdvancedAnalysis::pauseStats([0=>0,1=>0,5=>0,6=>0,7=>0,8=>0]);
check14($p['LongestObservedHours']===4&&$p['PauseSegments']===2,'Gaps break pauses');
check14(IPSAHAdvancedAnalysis::sensorCheck(['CoverageHours'=>168,'Min'=>19.2,'Max'=>19.2])['State']==='ConstantValueReview','Constant');
$s=IPSAHAdvancedAnalysis::pumpStats([['TimeStamp'=>100,'Duration'=>3600,'Value'=>true],['TimeStamp'=>3700,'Duration'=>3600,'Value'=>false]],100,7300);
check14(abs($s['OnHours']-1)<0.001&&abs($s['OffHours']-1)<0.001,'Boolean pump');
echo "OK: horizons, selection, missing data, pause segments, constant sensor and pump\n";
