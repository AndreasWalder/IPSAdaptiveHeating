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
$inline=IPSAHCirculationProgram::inlineWindows($p);
circCheck(str_contains($inline,'data-window-active="true" style="font-size:11px;fill:#116c51;font-weight:700">03:00–04:00')&&str_contains($inline,'data-window-active="false" style="font-size:11px;fill:#435966;font-weight:500">16:00–16:30'),'inline active window visually distinguished');
circCheck(str_contains($html,'data-circulation-windows="true"')&&!str_contains($html,'<!--CIRCULATION_WINDOWS-->'),'inline schedule integrated');
circCheck(IPSAHCirculationProgram::inlineWindows(IPSAHCirculationProgram::evaluate([],$now))==='','no invented windows');
$many=IPSAHCirculationProgram::evaluate(['ScheduleText'=>'01:00-01:30; 02:00-02:30; 03:00-03:30; 04:00-04:30; 05:00-05:30'],strtotime('2026-01-10 05:15:00'));
$inline=IPSAHCirculationProgram::inlineWindows($many);
circCheck(str_contains($inline,'05:00–05:30')&&str_contains($inline,'+2 weitere'),'active window remains visible in long schedule');
circCheck(str_contains(IPSAHCirculationProgram::render($p),'fill="#f3f8f6"')&&str_contains(IPSAHCirculationProgram::render($p),'style="fill:#173646;font-size:26px;font-weight:750"'),'bright clock and explicit high contrast even with global SVG styles');
echo "OK: circulation schedule, bounds, unknown actual run and faucet symbol\n";
