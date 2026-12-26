<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantSchema.php';
date_default_timezone_set('Europe/Vienna');
function circCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$inventory=['DHWCirculation'=>['ScheduleText'=>'03:00-04:00; 16:00-16:30','TemperatureMode'=>true]];
$now=strtotime('2026-01-10 03:30:00');
$p=IPSAHCirculationProgram::evaluate($inventory['DHWCirculation'],$now);
circCheck($p['WindowActive']===true&&$p['HoursPerDay']===1.5&&$p['ActualRun']===null&&!$p['RunMeasured']&&!$p['WriteEnabled'],'schedule only');
circCheck(IPSAHCirculationProgram::evaluate($inventory['DHWCirculation'],strtotime('2026-01-10 04:00:00'))['WindowActive']===false,'exclusive end');
circCheck(IPSAHCirculationProgram::evaluate([],$now)['WindowActive']===null,'unconfigured');
foreach(['03:00-04:00;03:30-04:30','03:15-04:00','23:30-00:00','<script>','24:00-24:30'] as $bad) circCheck(IPSAHCirculationProgram::evaluate(['ScheduleText'=>$bad],$now)['State']==='InvalidSchedule','validate input: '.$bad);
foreach(['SVG','CSS','Static'] as $mode){
 $s=IPSAHPlantSchema::state([],[],5,$now,$mode,$inventory);
 $html=IPSAHPlantSchema::render($s);
 circCheck($s['Animation']['circ_flow']==='scheduled'&&$s['CirculationProgram']['ActualRun']===null,'program active, not measured');
 circCheck(str_contains($html,'data-component="tap"')&&str_contains($html,'Zeitfenster laut Plan aktiv')&&!str_contains($html,'{{circ_'),'tap + current schedule');
}
echo "OK: circulation schedule, bounds, unknown actual run and faucet symbol\n";
