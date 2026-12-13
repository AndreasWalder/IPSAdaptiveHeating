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
            $e=$v['ArchiveLogging']??null;
            if ($e&&$e['State']!=='Enabled'&&$e['VariableID']>1) $list[$e['VariableID']]=array_merge($e,['Room'=>'Zentral','Role'=>$key]);
        }
        return array_values($list);
    }
}
