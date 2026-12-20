<?php
declare(strict_types=1);

final class IPSAHAdvancedAnalysis
{
    // Ridge regression of next-hour change on already observed hourly averages.
    // Last chronological 25% are held out; never train on the validation outcomes.
    private static function fit(array $train): ?array
    {
        $n=count($train); $width=count($train[0]['X']);
        $means=array_fill(0,$width,0.0); $scales=$means;
        foreach ($train as $r) foreach ($r['X'] as $j=>$v) $means[$j]+=$v/$n;
        foreach ($train as $r) foreach ($r['X'] as $j=>$v) $scales[$j]+=($v-$means[$j])**2/$n;
        foreach ($scales as &$s) $s=max(0.000001,sqrt($s)); unset($s);
        $size=$width+1; $a=array_fill(0,$size,array_fill(0,$size+1,0.0));
        foreach ($train as $r) {
            $x=[1.0]; foreach ($r['X'] as $j=>$v) $x[]=($v-$means[$j])/$scales[$j];
            foreach ($x as $i=>$v) {
                foreach ($x as $j=>$w) $a[$i][$j]+=$v*$w;
                $a[$i][$size]+=$v*$r['Y'];
            }
        }
        // Regularization in standardized coordinates; intercept is not penalized.
        for ($i=1;$i<$size;$i++) $a[$i][$i]+=max(1.0,0.05*$n);
        for ($i=0;$i<$size;$i++) {
            $pivot=$i;
            for ($j=$i+1;$j<$size;$j++) if (abs($a[$j][$i])>abs($a[$pivot][$i])) $pivot=$j;
            if (abs($a[$pivot][$i])<1e-10) return null;
            [$a[$i],$a[$pivot]]=[$a[$pivot],$a[$i]];
            $v=$a[$i][$i]; for ($j=$i;$j<=$size;$j++) $a[$i][$j]/=$v;
            for ($k=0;$k<$size;$k++) {
                if ($k===$i) continue;
                $v=$a[$k][$i]; for ($j=$i;$j<=$size;$j++) $a[$k][$j]-=$v*$a[$i][$j];
            }
        }
        return ['Means'=>$means,'Scales'=>$scales,'Weights'=>array_column($a,$size)];
    }

    private static function predict(array $fit,array $x): float
    {
        $v=$fit['Weights'][0];
        foreach ($x as $j=>$xj) $v+=$fit['Weights'][$j+1]*($xj-$fit['Means'][$j])/$fit['Scales'][$j];
        return $v;
    }

    public static function forecast(array $temp,array $demand,array $outdoor,array $flow,array $target,bool $complete): array
    {
        $out=['Method'=>'ChronologicalHoldoutRidge','State'=>'Insufficient','TrainingHours'=>0,'ValidationHours'=>0,
            'TargetUsed'=>false,'TargetAvailableHours'=>0,'MAE'=>null,'RMSE'=>null,'PersistenceMAE'=>null,'TrendMAE'=>null,
            'Bias'=>null,'BeatsPersistence'=>null,'Replay'=>[],'WriteEnabled'=>false,
            'Limitations'=>'Historischer Ein-Stunden-Test mit bereits beobachteten Eingängen. Keine sichere Prognose bei verändertem Heizverhalten.'];
        if (!$complete) return $out;
        $samples=[]; $targetCount=0;
        ksort($temp);
        foreach ($temp as $k=>$t) {
            if (!isset($temp[$k-1],$temp[$k+1],$demand[$k-1],$demand[$k],$outdoor[$k],$flow[$k])) continue;
            $has=isset($target[$k]); if ($has) $targetCount++;
            $samples[]=['K'=>$k,'Temperature'=>$t,'Y'=>$temp[$k+1]-$t,'Trend'=>$t-$temp[$k-1],
                'TargetGap'=>$has?$target[$k]-$t:null,
                'X'=>[$t-$outdoor[$k],$flow[$k]-$t,$demand[$k]/100,$demand[$k-1]/100,$t-$temp[$k-1]]];
        }
        $out['TargetAvailableHours']=$targetCount;
        if (count($samples)<64) return $out;
        // Use the target feature only if complete in the selected sample set.
        $useTarget=$targetCount===count($samples);
        if ($useTarget) foreach ($samples as &$r) $r['X'][]=$r['TargetGap'];
        unset($r);
        $cut=(int)floor(count($samples)*0.75);
        $train=array_slice($samples,0,$cut); $test=array_slice($samples,$cut);
        $out['TrainingHours']=count($train); $out['ValidationHours']=count($test); $out['TargetUsed']=$useTarget;
        $fit=self::fit($train);
        if ($fit===null||count($test)<16) return $out;
        $sum=0.0;$sq=0.0;$baseline=0.0;$trendError=0.0;$bias=0.0;$replay=[];
        foreach ($test as $r) {
            $delta=self::predict($fit,$r['X']); $error=$delta-$r['Y'];
            if (!is_finite($error)) return $out;
            $sum+=abs($error);$sq+=$error*$error;$baseline+=abs($r['Y']);$trendError+=abs($r['Trend']-$r['Y']);$bias+=$error;
            $replay[]=['Hour'=>$r['K']+1,'Actual'=>round($r['Temperature']+$r['Y'],3),'Predicted'=>round($r['Temperature']+$delta,3),'Persistence'=>round($r['Temperature'],3)];
        }
        $n=count($test); $out['MAE']=round($sum/$n,4);$out['RMSE']=round(sqrt($sq/$n),4);
        $out['PersistenceMAE']=round($baseline/$n,4);$out['TrendMAE']=round($trendError/$n,4);$out['Bias']=round($bias/$n,4);
        $out['BeatsPersistence']=$sum<$baseline;$out['State']=$out['BeatsPersistence']?'BetterThanPersistence':'NotBetterThanPersistence';
        $out['Replay']=array_slice($replay,-24);
        return $out;
    }


    // Model selection and final evaluation use disjoint chronological outcomes.
    // Features are known at the origin hour; labels are embargoed across boundaries.
    public static function multiHorizon(array $temp,array $demand,array $outdoor,array $flow,array $target,bool $complete): array
    {
        $result=[];
        ksort($temp);
        $last=$temp?max(array_keys($temp)):0;
        $first=$temp?min(array_keys($temp)):0;
        $selectStart=$first+(int)floor(($last-$first+1)*0.6);
        $testStart=$first+(int)floor(($last-$first+1)*0.8);
        foreach ([1,2,4,6] as $h) {
            $r=['HorizonHours'=>$h,'State'=>'Insufficient','SelectedModel'=>null,'TrainingSamples'=>0,'SelectionSamples'=>0,'TestSamples'=>0,
                'SelectionMAE'=>[],'TestMAE'=>[],'SelectedTestMAE'=>null,'TargetUsed'=>false,'Replay'=>[],'WriteEnabled'=>false];
            if (!$complete) { $result[]=$r; continue; }
            $train=[];$select=[];$test=[];
            foreach ($temp as $k=>$t) {
                if (!isset($temp[$k-1],$temp[$k+$h],$demand[$k],$demand[$k-1],$outdoor[$k],$flow[$k])) continue;
                $sample=['K'=>$k,'Temperature'=>$t,'Y'=>$temp[$k+$h]-$t,'Trend'=>$h*($t-$temp[$k-1]),
                    'X'=>[$t-$outdoor[$k],$flow[$k]-$t,$demand[$k]/100,$demand[$k-1]/100,$t-$temp[$k-1]],
                    'TargetGap'=>isset($target[$k])?$target[$k]-$t:null];
                if ($k+$h<$selectStart) $train[]=$sample;
                elseif ($k>=$selectStart&&$k+$h<$testStart) $select[]=$sample;
                elseif ($k>=$testStart) $test[]=$sample;
            }
            $r['TrainingSamples']=count($train);$r['SelectionSamples']=count($select);$r['TestSamples']=count($test);
            if (count($train)<36||count($select)<12||count($test)<12) { $result[]=$r; continue; }
            // Decide feature availability without inspecting final test data.
            $useTarget=true;
            foreach (array_merge($train,$select) as $s) if ($s['TargetGap']===null) { $useTarget=false; break; }
            // A target-enabled model cannot be evaluated where its input is unavailable.
            if ($useTarget) $test=array_values(array_filter($test,static fn($s)=>$s['TargetGap']!==null));
            $r['TestSamples']=count($test);$r['TargetUsed']=$useTarget;
            if (count($test)<12) { $result[]=$r; continue; }
            if ($useTarget) {
                foreach ($train as &$s) $s['X'][]=$s['TargetGap'];unset($s);
                foreach ($select as &$s) $s['X'][]=$s['TargetGap'];unset($s);
                foreach ($test as &$s) $s['X'][]=$s['TargetGap'];unset($s);
            }
            $fit=self::fit($train);
            $models=['Persistence'=>static fn($s)=>0.0,'Trend'=>static fn($s)=>$s['Trend']];
            if ($fit!==null) $models['Ridge']=static fn($s)=>self::predict($fit,$s['X']);
            $errors=[];
            foreach ($models as $name=>$predict) {
                $sum=0.0;foreach ($select as $s) $sum+=abs($predict($s)-$s['Y']);
                $errors[$name]=$sum/count($select);
            }
            asort($errors,SORT_NUMERIC);$chosen=array_key_first($errors);
            $r['SelectedModel']=$chosen;$r['SelectionMAE']=array_map(static fn($v)=>round($v,4),$errors);
            foreach ($models as $name=>$predict) {
                $sum=0.0;foreach ($test as $s) $sum+=abs($predict($s)-$s['Y']);
                $r['TestMAE'][$name]=round($sum/count($test),4);
            }
            $r['SelectedTestMAE']=$r['TestMAE'][$chosen];$r['State']='Evaluated';
            $r['BeatsPersistenceOnTest']=$r['SelectedTestMAE']<$r['TestMAE']['Persistence'];
            foreach (array_slice($test,-12) as $s) $r['Replay'][]=['OriginHour'=>$s['K'],'OutcomeHour'=>$s['K']+$h,'Actual'=>round($s['Temperature']+$s['Y'],3),'Predicted'=>round($s['Temperature']+$models[$chosen]($s),3)];
            $result[]=$r;
        }
        return $result;
    }

    public static function periods(array $temp,array $demand,array $profile,int $start,DateTimeZone $tz): array
    {
        $groups=['Day'=>[],'Night'=>[]];$warming=['Day'=>0,'Night'=>0];$eligible=['Day'=>0,'Night'=>0];
        foreach ($temp as $k=>$t) {
            $clock=(new DateTimeImmutable('@'.($start+$k*3600+1800)))->setTimezone($tz)->format('H:i');
            $a=$profile['DayStart'];$b=$profile['DayEnd'];
            $key=($a<$b?($clock>=$a&&$clock<$b):($clock>=$a||$clock<$b))?'Day':'Night';
            $groups[$key][]=['T'=>$t,'D'=>$demand[$k]??null];
            if (isset($temp[$k+1],$demand[$k-1],$demand[$k],$demand[$k+1])&&max($demand[$k-1],$demand[$k],$demand[$k+1])<0.1) {
                $eligible[$key]++;if ($temp[$k+1]-$t>=0.15) $warming[$key]++;
            }
        }
        $out=[];
        foreach ($groups as $key=>$rows) {
            $t=array_column($rows,'T');$d=array_values(array_filter(array_column($rows,'D'),static fn($v)=>$v!==null));
            $out[$key]=['TemperatureHours'=>count($t),'MeanTemperature'=>$t?round(array_sum($t)/count($t),2):null,
                'DemandHours'=>count($d),'MeanDemand'=>$d?round(array_sum($d)/count($d),2):null,
                'ZeroDemandHours'=>count(array_filter($d,static fn($v)=>$v<0.1)),
                'WarmingWithoutDemandHours'=>$warming[$key],'ComparablePauseHours'=>$eligible[$key]];
        }
        return ['Periods'=>$out,'Interpretation'=>'Temperaturanstieg ohne Anforderung kann Nachwärme, Sonne oder andere Wärme sein; keine eindeutige Ursachenerkennung.'];
    }

    public static function pauseStats(array $demand): array
    {
        ksort($demand);$runs=[];$run=0;$prev=null;
        foreach ($demand as $k=>$v) {
            if ($prev!==null&&$k!==$prev+1) { if ($run) $runs[]=$run;$run=0; }
            if ($v<0.1) $run++; else { if ($run) $runs[]=$run;$run=0; }
            $prev=$k;
        }
        if ($run) $runs[]=$run;
        return ['CoveredHours'=>count($demand),'PauseSegments'=>count($runs),'SegmentsAtLeast4h'=>count(array_filter($runs,static fn($v)=>$v>=4)),
            'SegmentsAtLeast12h'=>count(array_filter($runs,static fn($v)=>$v>=12)),'LongestObservedHours'=>$runs?max($runs):($demand?0:null),
            'BoundaryCensored'=>true,'FloorTemperatureMeasured'=>false];
    }

    public static function sensorCheck(array $stats): array
    {
        $constant=($stats['CoverageHours']??0)>=24&&isset($stats['Min'],$stats['Max'])&&abs($stats['Max']-$stats['Min'])<0.000001;
        return ['State'=>$constant?'ConstantValueReview':'NoConstantValueFlag','CoveredHours'=>$stats['CoverageHours']??0,'Range'=>isset($stats['Min'],$stats['Max'])?round($stats['Max']-$stats['Min'],3):null,'FaultConfirmed'=>false];
    }

    public static function pumpStats(array $rows,int $start,int $end): array
    {
        // Accept actual boolean values or numeric 0/1 only.
        foreach ($rows as &$row) if (is_bool($row['Value']??null)) $row['Value']=(int)$row['Value'];
        unset($row);
        $stats=IPSAdaptiveHeatingData::stats($rows,$start,$end,0,1);
        $stats['OnHours']=$stats['CoverageHours']>0&&$stats['ZeroPercent']!==null?round($stats['CoverageHours']*(1-$stats['ZeroPercent']/100),2):null;
        $stats['OffHours']=$stats['CoverageHours']>0&&$stats['ZeroPercent']!==null?round($stats['CoverageHours']*$stats['ZeroPercent']/100,2):null;
        return $stats;
    }

    public static function scheduleDetails(array $audit,array $modeItems,array $modeCandidates,int $now): array
    {
        $audit['StatusVariableID']=count($modeItems)===1?$modeItems[0]['ID']:null;
        $audit['StatusUpdatedAt']=count($modeItems)===1?($modeItems[0]['Updated']??null):null;
        $audit['StatusAgeHours']=$audit['StatusUpdatedAt']!==null?round(max(0,$now-$audit['StatusUpdatedAt'])/3600,1):null;
        $audit['OtherModeCandidates']=array_map(static fn($v)=>array_intersect_key($v,array_fill_keys(['ID','CurrentValue','FormattedValue','Updated','Profile'],true)),$modeCandidates);
        $audit['DiagnosticHint']=($audit['State']??'')==='LiveScheduleStatusMismatch'?'Originalereignis und Status unterscheiden sich. Skript-/manuelle Übersteuerung oder ausstehende Statusaktualisierung prüfen; Ursache nicht bestätigt.':null;
        return $audit;
    }

    public static function comfort(array $p,array $plan,?float $temp,?float $target,?float $demand,array $stats,bool $fresh): array
    {
        $pause=$stats['CurrentZeroHours']??null;
        $state='NotRequested';
        if ($p['Heating']==='Beobachtung') $state='MonitoringOnly';
        elseif (!$fresh||$temp===null||$target===null||$demand===null) $state='DataMissing';
        elseif ($plan['MinimumTarget']!==null&&$temp<$plan['MinimumTarget']) $state='BelowMinimum';
        elseif ($plan['WarmFloorRequested']) {
            if ($temp>=min((float)$p['Comfort'],$target)+0.5) $state='RoomAlreadyWarm';
            elseif ($demand<=0&&$pause!==null&&$pause>=2) $state='LongDemandPause';
            elseif ($demand>0) $state='DemandPresent';
            else $state='Observe';
        }
        return ['State'=>$state,'Floor'=>$p['Floor'],'Requested'=>$plan['WarmFloorRequested'],'RoomComfortTarget'=>$p['Comfort'],
            'CurrentZeroHours'=>$pause,'FloorTemperature'=>null,'FloorTemperatureMeasured'=>false,'WriteEnabled'=>false];
    }

    // Only compare observed room temperatures with comfort reference windows.
    // This is a retrospective assessment, NOT a response to a changed heating strategy.
    public static function comfortReplay(array $temp,array $target,array $profile,int $start,DateTimeZone $tz): array
    {
        $n=0;$below=0;$above=0;$gap=0.0;$targetN=0;$targetGap=0.0;
        foreach ($temp as $k=>$t) {
            $clock=(new DateTimeImmutable('@'.($start+$k*3600+1800)))->setTimezone($tz)->format('H:i');
            $a=$profile['DayStart'];$b=$profile['DayEnd'];
            $day=$a<$b?($clock>=$a&&$clock<$b):($clock>=$a||$clock<$b);
            if (!$day) continue;
            $n++;$error=$t-(float)$profile['Comfort'];$gap+=abs($error);
            if ($error< -0.5) $below++; elseif ($error>0.5) $above++;
            if (isset($target[$k])) { $targetN++;$targetGap+=abs($t-$target[$k]); }
        }
        return ['Method'=>'ObservedComfortReferenceComparison','DayHours'=>$n,'BelowComfortHours'=>$below,'AboveComfortHours'=>$above,
            'MeanAbsoluteComfortDeviation'=>$n?round($gap/$n,3):null,'HistoricalTargetHours'=>$targetN,
            'MeanAbsoluteHistoricalTargetDeviation'=>$targetN?round($targetGap/$targetN,3):null,
            'CounterfactualHeatingResponse'=>false,'WriteEnabled'=>false];
    }

    public static function schedule(array $profile,array $draft,array $live,array $audit,?string $actual,DateTimeImmutable $now): array
    {
        $expected=null;
        if (($audit['State']??'Missing')==='Imported') $expected=IPSAHRoomProfiles::preview($profile,$live,$now)['ScheduleMode'];
        $state='Unavailable';
        if ($expected!==null) {
            if ($actual===null) $state='ActualUnknown';
            elseif ($actual!==$expected) $state='LiveScheduleStatusMismatch';
            elseif ($draft['ScheduleMode']!==$expected) $state='DraftDiffersFromLive';
            else $state='Consistent';
        }
        return ['State'=>$state,'LiveEvent'=>$audit,'LiveExpectedMode'=>$expected,'ActualMode'=>$actual,'DraftMode'=>$draft['ScheduleMode'],
            'CauseConfirmed'=>false,'WriteEnabled'=>false];
    }

    public static function recent(array $temp,int $start): array
    {
        if (!$temp) return [];
        ksort($temp);$last=max(array_keys($temp));$out=[];
        for ($k=max(0,$last-23);$k<=$last;$k++) $out[]=['At'=>gmdate(DATE_ATOM,$start+$k*3600+1800),'Temperature'=>isset($temp[$k])?round($temp[$k],2):null];
        return $out;
    }

    public static function archiveChecklist(array $rooms,array $central): array
    {
        $list=[];
        foreach ($rooms as $r) {
            foreach (['isttemperatur'=>'SensorID','stellgroesse'=>'DemandID','solltemperatur'=>'TargetID'] as $role=>$key) {
                foreach ($r['ArchiveLogging'][$role]??[] as $entry) {
                    if ($entry['VariableID']!==($r[$key]??0)||$entry['State']==='Enabled') continue;
                    $list[$entry['VariableID']]=array_merge($entry,['Room'=>$r['Room'],'Role'=>$role]);
                }
            }
        }
        foreach ($central as $key=>$v) {
            if ($key==='ReturnID'&&isset($v['UsableForAnalysis'])&&!$v['UsableForAnalysis']) continue;
            $e=$v['ArchiveLogging']??null;
            if ($e&&$e['State']!=='Enabled'&&$e['VariableID']>1) $list[$e['VariableID']]=array_merge($e,['Room'=>'Zentral','Role'=>$key]);
        }
        return array_values($list);
    }
}
