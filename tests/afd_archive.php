<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/AFDArchive.php';
function acCheck(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
$tz=new DateTimeZone('Europe/Vienna');
$start=(new DateTimeImmutable('2026-12-22 00:00',$tz))->getTimestamp();
$row=static fn($ts,$duration,$v)=>['TimeStamp'=>$ts,'Duration'=>$duration,'Value'=>$v];
$frames=static function(array $states,array $seqs,array $temps,int $start) use($row): array {
    $out=['snapshot_sequence'=>[],'fireRoomTemperature'=>[],'burnOffStateRaw'=>[]];
    foreach ($states as $i=>$phase) {
        $at=$start+$i*60;
        $out['snapshot_sequence'][]=$row($at,60,$seqs[$i]);
        $out['fireRoomTemperature'][]=$row($at,60,$temps[$i]);
        $out['burnOffStateRaw'][]=$row($at,60,$phase);
    }
    $out['snapshot_valid']=[$row($start,count($states)*60,true)];
    $out['snapshot_lastAttemptOk']=$out['snapshot_valid'];
    return $out;
};
$states=[28,33,3,11,28,29,30,33,11,33,3,11,28,30];
$seq=[1,2,3,4,5,6,7,8,10,11,12,13,14,15];
$t=[100,90,120,240,300,180,120,100,200,90,100,200,130,100];
$d=$frames($states,$seq,$t,$start);
$end=$start+count($states)*60;
// Failure between otherwise consecutively numbered samples interrupts the second episode.
$d['snapshot_valid']=[$row($start,11*60+20,true),$row($start+11*60+20,20,false),$row($start+11*60+40,$end-($start+11*60+40),true)];
$x=IPSAHAFDArchive::analyze($d,$start,$end,60,$tz);
acCheck($x['ObservedStarts']===2&&$x['ObservedCompleted']===1,'mid-cycle, sequence skip and failed interval must not invent or complete heating');
acCheck($x['Episodes'][0]['State']==='Interrupted'&&$x['Episodes'][0]['DurationSeconds']===null,'interrupted episode has no fabricated end or duration');
acCheck($x['Episodes'][1]['StartAt']===$start+120&&$x['Episodes'][1]['DurationSeconds']===240,'actual observed start and end');
acCheck($x['Episodes'][1]['PeakC']===300.0&&$x['LastEnd']===$start+360,'peak and last observed end');
acCheck($x['Day']['ObservedStarts']===2&&$x['Week']['ObservedStarts']===2&&$x['Month']['ObservedStarts']===2,'calendar counts');
acCheck($x['Day']['CoveragePercent']<100&&$x['Month']['CoveragePercent']<1,'period coverage never equated with complete history');
acCheck(!$x['AttributionConfirmed']&&!$x['SavingsConfirmed']&&!$x['WriteEnabled'],'read-only associations only');
$missing=$d;unset($missing['snapshot_valid']);
$y=IPSAHAFDArchive::analyze($missing,$start,$end,60,$tz);
acCheck($y['State']==='Unavailable'&&$y['ObservedStarts']===null,'missing quality is unknown, not zero');
$initial=$frames([28],[4],[100],$start);
$y=IPSAHAFDArchive::analyze($initial,$start,$start+60,60,$tz);
acCheck($y['ObservedStarts']===null&&$y['LastIgnition']===null,'only one frame cannot prove observation coverage');
$reboot=$frames([33,3,11,33,3,11],[100,101,102,1,2,3],[30,100,250,30,100,250],$start);
$y=IPSAHAFDArchive::analyze($reboot,$start,$start+360,60,$tz);
acCheck($y['ObservedStarts']===2&&$y['ObservedCompleted']===0&&$y['Episodes'][1]['State']==='Interrupted','sequence reset cannot bridge active cycle');
$invalid=$frames([33,3,11],[1,2,3],[30,100,250],$start);
$invalid['snapshot_lastAttemptOk']=[$row($start,120,true),$row($start+120,60,false)];
$y=IPSAHAFDArchive::analyze($invalid,$start,$start+180,60,$tz);
acCheck($y['ObservedStarts']===0&&$y['RejectedSamples']===1,'failed capture cannot confirm heating');

// 13h continuous archive with covered room and counter context.
$states=[];$seq=[];$t=[];
for($i=0;$i<=13*60;$i++) {
    $states[]=$i===360?3:($i>360&&$i<390?11:($i===390?30:33));
    $seq[]=$i+1;$t[]=$i<360?30:($i<390?300:max(30,150-($i-390)));
}
$end=$start+count($states)*60;$d=$frames($states,$seq,$t,$start);
$rooms=['Room A'=>[['A'=>$start,'B'=>$start+7*3600,'V'=>22.0],['A'=>$start+7*3600,'B'=>$end,'V'=>23.0]]];
$counter=IPSAHPlantDiagnostics::counter([$row($start,6*3600,100),$row($start+6*3600,6*3600,106),$row($start+12*3600,3600+60,109)],$start,$end);
$x=IPSAHAFDArchive::analyze($d,$start,$end,60,$tz,$rooms,$counter,[['A'=>$start,'B'=>$end,'V'=>0.0]]);
$e=$x['LastEpisode'];
acCheck($x['ObservedStarts']===1&&$x['ObservedCompleted']===1&&$e['DurationSeconds']===1800,'one complete cycle');
acCheck($e['RoomResponse']['Room A']['Points'][1]['DeltaK']===1.0,'room heat response one hour later');
acCheck($x['ResponseSummary']['Rooms']['Room A']['Points'][1]['Episodes']===1&&$x['ResponseSummary']['Rooms']['Room A']['Points'][1]['MeanDeltaK']===1.0,'aggregate uses actual covered points only');
acCheck($e['Cooldown'][1]['TemperatureC']===90.0&&$e['Cooldown'][4]['TemperatureC']!==null&&$e['Cooldown'][5]['TemperatureC']===null,'cooldown measured points bounded by archive end');
acCheck($e['FernwaermeComparison']['Before']['EnergyKWh']===6.0&&$e['FernwaermeComparison']['After']['EnergyKWh']===3.0&&!$e['FernwaermeComparison']['SavingsConfirmed'],'meter deltas are comparison, not savings proof');
$source=['SourceID'=>99001,'SourceIDs'=>['fireRoomTemperature'=>99002],'ArchiveRecommendation'=>['fireRoomTemperature'=>99003,'burnOffStateRaw'=>99004,'snapshot_sequence'=>99005,'snapshot_valid'=>99006,'snapshot_lastAttemptOk'=>99007],'Meta'=>['version'=>'0.3.0','pollIntervalSeconds'=>60]];
$log=static fn(int $id)=>['VariableID'=>$id,'State'=>$id===99003?'Disabled':'Enabled','ArchiveID'=>$id===99003?null:99008];
$src=IPSAHAFDArchive::sources($source,$log);
acCheck($src['fireRoomTemperature']['VariableID']===99002&&$src['fireRoomTemperature']['RecommendedID']===99003&&$src['fireRoomTemperature']['Source']==='decoded_snapshot_fallback','logged fallback retains preferred source identity');
$sig=IPSAHAFDArchive::signature($source,[['Room'=>'Room A','SensorID'=>123]],'', ['Room A'=>'direct']);
acCheck($sig!==IPSAHAFDArchive::signature($source,[['Room'=>'Room A','SensorID'=>124]],'', ['Room A'=>'direct']),'changed room invalidates previous archive');
$summary=['Valid'=>false,'ArchiveHistory'=>$x];
$html=IPSAHHafnertecAFD::render($summary);
acCheck(str_contains($html,'Abkühlverlauf')&&str_contains($html,'Feuerraum-Abkühlkurve')&&str_contains($html,'Dieser Monat')&&str_contains($html,'Keine aktuellen Daten'),'history remains separate when live AFD stale');
// A mid-cycle fragment with usable room temperatures is separate from known starts.
$partialStates=array_fill(0,12,11);$partialSeq=range(1,12);$partialTemps=array_fill(0,12,250);
$partial=IPSAHAFDArchive::analyze($frames($partialStates,$partialSeq,$partialTemps,$start),$start,$start+720,60,$tz,
    ['Room B'=>[['A'=>$start,'B'=>$start+300,'V'=>22.0],['A'=>$start+300,'B'=>$start+720,'V'=>22.5]],
     'Room C'=>[['A'=>$start,'B'=>$start+720,'V'=>20.0]]],[],[],['Room B'=>'indirect','Room C'=>'conditional']);
acCheck($partial['ObservedStarts']===0&&$partial['PartialObservationCount']===1&&count($partial['PartialRoomResponse'])===1,'partial observation is not added as a start');
acCheck($partial['PartialRoomResponse'][0]['Rooms']['Room B']['DeltaK']===0.5&&$partial['PartialRoomResponse'][0]['Rooms']['Room C']['Relation']==='conditional','fragment room comparison with propagated relation');
// Counter is a separate observation, including jumps/resets; missing history is unknown.
$cc=IPSAHAFDArchive::cycleCounter([$row($start-60,120,100),$row($start+60,60,101),
    $row($start+120,60,101),$row($start+180,60,104),$row($start+240,60,1),
    $row($start+300,60,2)],$start,$start+360,$tz);
acCheck($cc['Day']['ObservedIncrements']===5&&$cc['Day']['SingleIncrementEvents']===2&&$cc['Day']['JumpEvents']===1&&$cc['Day']['ResetEvents']===1,'counter changes, no duplicate sample or reset counted');
acCheck($cc['LastValue']===2&&!$cc['Day']['ExactBurnCountConfirmed'],'counter is not verified ignition');
acCheck(IPSAHAFDArchive::cycleCounter([],$start,$start+360,$tz)['Day']['ObservedIncrements']===null,'no counter archive is unknown');
echo "OK: sequence-based archive history, gaps/restarts, calendar counts, room impact, cooldown, counter context, logging fallback, read-only rendering\n";
