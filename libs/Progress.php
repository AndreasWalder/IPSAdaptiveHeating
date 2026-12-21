<?php
declare(strict_types=1);

final class IPSAHProgress
{
    public static function comparison(array $row): array
    {
        $p=$row['AutomaticWeeklyPlan']??[];
        $planned=$p['CurrentTarget']??null;$actual=$row['CurrentTarget']??null;
        $temp=$row['CurrentTemperature']??null;$minimum=$p['MinimumTarget']??null;
        $state=$planned===null?'NoTargetProposed':(($actual===null||empty($row['Fresh']))?'Unknown':(abs($actual-$planned)>0.25?'Different':'Matches'));
        return ['State'=>$state,'PlannedTarget'=>$planned,'RegulatorTarget'=>$actual,
            'RegulatorMinusPlan'=>$planned!==null&&$actual!==null?round($actual-$planned,2):null,
            'MinimumTarget'=>$minimum,'TemperatureBelowMinimum'=>$minimum!==null&&$temp!==null?($temp<$minimum):null,
            'RegulatorBelowMinimum'=>$minimum!==null&&$actual!==null?($actual<$minimum):null,
            'Fresh'=>(bool)($row['Fresh']??false),'WriteEnabled'=>false];
    }

    public static function basement(array $rooms,int $end,int $learningStart,callable $read): array
    {
        $result=[];
        foreach ($rooms as $r) {
            if (!in_array($r['AutomaticWeeklyPlan']['Policy']??'',['NoDiscretionaryHeating','SaunaMinimum'],true)) continue;
            $begin=max(0,$end-28*86400,$learningStart);
            $series=[];
            foreach (['Temperature'=>[$r['SensorID']??0,-10,60],'Demand'=>[$r['DemandID']??0,0,100]] as $key=>[$id,$lo,$hi]) {
                $h=$read((int)$id,$begin,$end);
                foreach ([7,14,28] as $days) {
                    $a=max($begin,$end-$days*86400);
                    $s=IPSAdaptiveHeatingData::stats($h['Rows'],$a,$end,$lo,$hi);
                    $s['QueryComplete']=$h['QueryComplete'];
                    // Report against the full requested duration as well as the eligible interval.
                    $s['RequestedWindowCoveragePercent']=round(100*$s['CoverageHours']/($days*24),1);
                    $series[$days.'d'][$key]=$s;
                }
            }
            $result[]=['Room'=>$r['Room'],'Policy'=>$r['AutomaticWeeklyPlan']['Policy'],'Windows'=>$series];
        }
        return ['At'=>gmdate(DATE_ATOM,$end),'End'=>$end,'Rooms'=>$result,
            'Limitation'=>'Vergangene Messungen unter bestehender Regelung, nicht unter dem neuen Entwurf. Keine Aussage über Feuchteschutz oder sichere Abschaltung.'];
    }

    public static function snapshot(array $report,string $signature): array
    {
        $rooms=[];
        foreach ($report['Rooms'] as $r) {
            if (($r['Heating']??'')==='Beobachtung') continue;
            $horizons=[];
            foreach ($r['MultiHorizonValidation']??[] as $h) {
                if (($h['State']??'')!=='Evaluated') continue;
                $horizons[(string)$h['HorizonHours']]=['Model'=>$h['SelectedModel'],'MAE'=>$h['SelectedTestMAE'],
                    'BaselineMAE'=>$h['TestMAE']['Persistence']??null,'Samples'=>$h['TestSamples'],'CandidateMAE'=>$h['TestMAE']??[]];
            }
            $rooms[$r['Room']]=['Quality'=>$r['ThermalModel']['Quality']??'Insufficient',
                'PairedHours'=>$r['ThermalModel']['PairedHours']??0,'Horizons'=>$horizons];
        }
        return ['At'=>$report['At'],'Start'=>$report['Start'],'End'=>$report['End'],'Signature'=>$signature,'Rooms'=>$rooms];
    }

    public static function retain(array $stored,array $snapshot,DateTimeZone $tz): array
    {
        // One successful snapshot per local day, at most 56 days.
        $day=(new DateTimeImmutable('@'.$snapshot['End']))->setTimezone($tz)->format('Y-m-d');
        foreach ($stored as $key=>$v) {
            if (!is_array($v)||!isset($v['End'],$v['Start'],$v['Signature'],$v['Rooms'])||$v['End']<$snapshot['End']-56*86400||$v['End']>$snapshot['End']) unset($stored[$key]);
        }
        if (!isset($stored[$day])||$stored[$day]['Signature']!==$snapshot['Signature']) $stored[$day]=$snapshot;
        ksort($stored);
        return array_slice($stored,-56,null,true);
    }

    public static function summarize(array $stored,array $current): array
    {
        // Keep only fully separated windows for comparisons; do not treat rolling windows as independent weeks.
        $chosen=[$current];$before=$current['Start'];
        $candidates=array_values($stored);
        usort($candidates,static fn($a,$b)=>$b['End']<=>$a['End']);
        foreach ($candidates as $s) {
            if ($s['Signature']!==$current['Signature']||$s['End']>$before||$s['End']-$s['Start']<6*86400) continue;
            $chosen[]=$s;$before=$s['Start'];
            if (count($chosen)>=8) break;
        }
        $out=[];
        foreach ($current['Rooms'] as $name=>$r) {
            $weeks=[];
            foreach (array_reverse($chosen) as $s) {
                if (!isset($s['Rooms'][$name])) continue;
                $v=$s['Rooms'][$name];
                $weeks[]=['At'=>$s['At'],'Start'=>$s['Start'],'End'=>$s['End'],'Quality'=>$v['Quality'],'PairedHours'=>$v['PairedHours'],'Horizons'=>$v['Horizons']];
            }
            $out[]=['Room'=>$name,'ComparisonWindows'=>count($weeks),'Windows'=>$weeks];
        }
        return ['StoredDays'=>count($stored),'ComparableWindows'=>count($chosen),'Rooms'=>$out,
            'Method'=>'NonOverlappingArchiveWindows','Limitation'=>'Historische Rücktests; keine fortlaufende Online-Prognose. Vergleichshistorie beginnt mit Version 0.17.'];
    }

    public static function central(array $central,array $pump,array $request,array $flow,array $return): array
    {
        $both=0;$onOff=0;$offOn=0;$spread=[];
        foreach ($pump as $k=>$p) {
            if (!isset($request[$k])) continue;
            $both++;
            if ($p>=0.999&&$request[$k]<=0.001) $onOff++;
            if ($p<=0.001&&$request[$k]>=0.999) $offOn++;
        }
        if (($central['ReturnID']['UsableForAnalysis']??true)&&($central['ReturnID']['SensorCheck']['State']??'')!=='ConstantValueReview') foreach ($flow as $k=>$v) if (isset($return[$k])) $spread[]=$v-$return[$k];
        $on=$central['PumpID']['Stats']['OnHours']??null;
        $covered=$central['PumpID']['Stats']['CoverageHours']??0;
        return ['PumpContinuouslyOnObserved'=>$on!==null&&$covered>=24&&abs($on-$covered)<0.02,
            'PumpRequestPairedHours'=>$both,'PumpOnRequestOffHours'=>$both?$onOff:null,'PumpOffRequestOnHours'=>$both?$offOn:null,
            'FlowReturnPairedHours'=>count($spread),'MeanFlowReturnDifference'=>$spread?round(array_sum($spread)/count($spread),2):null,
            'ReturnConstantReview'=>($central['ReturnID']['SensorCheck']['State']??'')==='ConstantValueReview',
            'FaultConfirmed'=>false,'Limitation'=>'Stündliche Mittelwerte, keine synchronen Momentanwerte; keine Aussage über Durchfluss oder Pumpendefekt.'];
    }

    public static function pumpExpectation(array $diagnostics,array $central,bool $expected): array
    {
        $diagnostics['PumpContinuousExpected']=$expected;
        $actual=$central['PumpID']['Value']??null;
        $off=$actual===false||$actual===0||$actual===0.0;
        $diagnostics['PumpLiveState']=$actual===null?'Unknown':($off?'Off':(($actual===true||$actual===1||$actual===1.0)?'On':'Unknown'));
        $diagnostics['PumpObservationState']=!empty($diagnostics['PumpContinuouslyOnObserved'])?
            ($expected?'ExpectedContinuousOperation':'ContinuousOperationReview'):'ContinuousOperationNotEstablished';
        return $diagnostics;
    }

    public static function booleanRows(array $rows): array
    {
        foreach ($rows as &$r) {
            $v=$r['Value']??null;
            $r['Value']=is_bool($v)?(int)$v:((is_numeric($v)&&((float)$v===0.0||(float)$v===1.0))?(float)$v:null);
        }
        unset($r);return $rows;
    }

    public static function roomComfort(array $rooms): array
    {
        $counts=['WithinHalfK'=>0,'AboveHalfK'=>0,'BelowHalfK'=>0,'NoProposedTarget'=>0,'UnknownOrStale'=>0,'BelowMinimum'=>0,'ConstantPlanMismatch'=>0];
        foreach ($rooms as $r) {
            $plan=$r['AutomaticWeeklyPlan']??[];$target=$plan['CurrentTarget']??null;$temp=$r['CurrentTemperature']??null;
            if (($r['ScheduleAudit']['ExecutionEvidence']['Classification']??'')==='ConstantPlanDiffers') $counts['ConstantPlanMismatch']++;
            if ($target===null) {$counts['NoProposedTarget']++;continue;}
            if (empty($r['Fresh'])||!is_numeric($temp)) {$counts['UnknownOrStale']++;continue;}
            $delta=$temp-$target;$counts[$delta>0.5?'AboveHalfK':($delta< -0.5?'BelowHalfK':'WithinHalfK')]++;
            if (isset($plan['MinimumTarget'])&&$temp<$plan['MinimumTarget']) $counts['BelowMinimum']++;
        }
        return $counts+['Reference'=>'Aktuelles Entwurfsziel bzw. Mindestziel; keine Bodentemperaturmessung.','WriteEnabled'=>false];
    }

    public static function issues(array $report): array
    {
        $out=[];
        $add=static function(string $priority,string $scope,string $code,string $detail) use (&$out): void {
            $out[]=['Priority'=>$priority,'Scope'=>$scope,'Code'=>$code,'Detail'=>$detail];
        };
        foreach ($report['Rooms'] as $r) {
            $c=$r['TargetComparison']??[];
            if (!empty($c['TemperatureBelowMinimum'])||!empty($c['RegulatorBelowMinimum'])) $add('High',$r['Room'],'MINIMUM_REVIEW','Mindestziel und bestehende Regelung prüfen; Messwertalter beachten.');
            if (($r['ScheduleAudit']['ExecutionEvidence']['Classification']??'')==='ConstantPlanDiffers') $add('Info',$r['Room'],'CONSTANT_PLAN_REVIEW','Konstanter Wochenplan und Reglerstatus unterscheiden sich. Gewünschten Modus prüfen; kein ausbleibender täglicher Schaltpunkt nachgewiesen.');
            elseif (($r['ScheduleAudit']['State']??'')==='LiveScheduleStatusMismatch') $add('Medium',$r['Room'],'SCHEDULE_REVIEW','Originalwochenplan weicht vom Status ab; '.($r['ScheduleAudit']['ExecutionEvidence']['Classification']??'Ursache offen').'. Kein Nachweis manueller Eingriffe.');
            if (($r['TemperatureSensorCheck']['State']??'')==='ConstantValueReview') $add('Medium',$r['Room'],'CONSTANT_SENSOR','Messwert unverändert; Zuordnung prüfen.');
            if (($r['Heating']??'')!=='Beobachtung'&&empty($r['Fresh'])) $add('High',$r['Room'],'LIVE_DATA_REVIEW','Aktuelle Messwerte nicht vollständig oder nicht frisch.');
        }
        foreach ($report['ArchiveChecklist']??[] as $v) $add('Medium',$v['Room'],'ARCHIVE_REVIEW',$v['Role'].' ID '.$v['VariableID'].' – '.$v['State']);
        $c=$report['CentralDiagnostics']??[];
        if (in_array($c['ReturnSensorState']??'',['InvalidReading','WrongCircuit'],true)) $add('Medium','Zentral','RETURN_SOURCE_REVIEW',$c['ReturnSensorDetail']);
        if (!empty($c['ReturnConstantReview'])) $add('High','Zentral','RETURN_REVIEW','Rücklauf unverändert; Sensorzuordnung und Messwertaktualisierung fachlich prüfen.');
        if (!empty($c['PumpContinuouslyOnObserved'])&&empty($c['PumpContinuousExpected'])) $add('Medium','Zentral','PUMP_CONTINUOUS','Pumpe im belegten Zeitraum durchgehend als aktiv gemeldet; kein Fehlernachweis.');
        if (!empty($c['PumpContinuousExpected'])&&($c['PumpLiveState']??'')==='Off') $add('Medium','Zentral','PUMP_EXPECTED_ON_REVIEW','Pumpe meldet aktuell Aus, obwohl Dauerbetrieb vorgesehen ist. Betriebszustand prüfen; kein Fehlernachweis.');
        $rank=['High'=>0,'Medium'=>1,'Info'=>2];usort($out,static fn($a,$b)=>$rank[$a['Priority']]<=>$rank[$b['Priority']]);
        return $out;
    }

    public static function formRows(array $weekly,array $analysis): array
    {
        $fmt=static fn($v)=>$v===null?'–':number_format((float)$v,1,',','.').' °C';
        $by=array_column($analysis['Rooms']??[],null,'Room');$plans=[];
        foreach ($weekly['Rooms']??[] as $p) {
            $r=$by[$p['Room']]??[];$actual=$r['CurrentTarget']??null;
            $plans[]=['Room'=>$p['Room'],'Policy'=>IPSAHWeeklyDraft::label($p),'Day'=>$p['DayStart'].'–'.$p['DayEnd'],
                'DayTarget'=>$fmt($p['DayTarget']),'NightTarget'=>$fmt($p['NightTarget']),'Actual'=>$fmt($actual),
                'Planned'=>$fmt($p['CurrentTarget']),'Delta'=>$fmt($actual!==null&&$p['CurrentTarget']!==null?$actual-$p['CurrentTarget']:null),
                'Minimum'=>$fmt($p['MinimumTarget'])];
        }
        $archives=[];
        foreach ($analysis['ArchiveChecklist']??[] as $e) $archives[]=['Room'=>$e['Room'],'Role'=>$e['Role'],'VariableID'=>(string)$e['VariableID'],'State'=>$e['State']];
        $ext=$analysis['Danfoss']['ExtendedAnalysis']??[];
        $episodes=[];
        foreach ($ext['FlowEpisodes']['Episodes']??[] as $e) $episodes[]=['At'=>$e['PeakAt'],'Peak'=>$fmt($e['PeakC']),'Target'=>$fmt($e['TargetAtPeakC']),
            'Minutes'=>number_format($e['DurationSeconds']/60,1,',','.'),
            'Tank'=>$e['TankChangeAroundEpisodeK']===null?'–':number_format($e['TankChangeAroundEpisodeK'],2,',','.').' K'];
        $energy=[];
        foreach ($ext['StationEnergy']['Daily']??[] as $d) $energy[]=['Date'=>$d['Date'].($d['Partial']?' (Teilzeitraum)':''),
            'Energy'=>$d['EnergyKWh']===null?'–':number_format($d['EnergyKWh'],2,',','.').' kWh',
            'Coverage'=>number_format($d['CoveragePercent'],1,',','.').' %','State'=>$d['State']];
        $evidence=[];
        foreach ($analysis['Rooms']??[] as $r) {
            $s=$r['ScheduleAudit']??[];$e=$s['ExecutionEvidence']??[];
            if (($s['State']??'')!=='LiveScheduleStatusMismatch') continue;
            $evidence[]=['Room'=>$r['Room'],'Expected'=>$s['LiveExpectedMode']??'–','Actual'=>$s['ActualMode']??'–',
                'Point'=>$e['LastExpectedPointAt']??'–','State'=>$e['Classification']??'Unbekannt'];
        }
        $stoveRows=[];$heatRooms=[];
        foreach ($analysis['HeatContext']['Archive']['StoveCandidates']??[] as $stove) foreach (array_reverse($stove['Episodes']??[]) as $e) {
            $rises=[];foreach ($e['Rooms'] as $room) $rises[]=$room['Room'].' +'.number_format($room['RiseOver2hK'],2,',','.').' K';
            $stoveRows[]=['Name'=>$stove['Name'],'From'=>$e['ObservedFrom'],'To'=>$e['ObservedThrough'],'Rooms'=>implode(', ',$rises),
                'Light'=>$e['LowLightWindows'].' dunkel / '.$e['DaylightPossibleWindows'].' hell / '.$e['UnknownLightWindows'].' unbekannt'];
        }
        foreach ($analysis['Rooms']??[] as $r) {
            $h=$r['HeatContext']??[];$v=$h['Archive']??[];
            if (empty($h['SharedStoves'])&&empty($h['OpenNeighbours'])&&empty($v['PersistentIndication'])&&!str_starts_with($h['LiveState']??'','WarmWithoutDemand')) continue;
            $heatRooms[]=['Room'=>$r['Room'],'Context'=>implode(', ',array_merge($h['SharedStoves']??[],$h['OpenNeighbours']??[])),
                'WarmHours'=>(string)($v['AboveActualTargetHalfKZeroDemandHours']??'–'),'Longest'=>(string)($v['LongestWarmWithoutDemandHours']??'–'),
                'State'=>$h['LiveState']??'Unavailable'];
        }
        return ['AutomaticPlanTable'=>$plans,'ArchiveReviewTable'=>$archives,'FlowEpisodeTable'=>$episodes,'StationEnergyTable'=>$energy,'ScheduleEvidenceTable'=>$evidence,'StoveCandidateTable'=>$stoveRows,'HeatRoomReviewTable'=>$heatRooms];
    }
}
