<?php
declare(strict_types=1);

final class IPSAHLongDiagnostics
{
    // Match explicit measured quantities. Profile alone must not identify relative humidity.
    public static function classify(string $name,string $path,string $profile,string $formatted,array $rooms): ?array
    {
        $path=IPSAdaptiveHeatingData::normalizeRoom(str_replace('\\',' ',$path));
        $room=null;
        usort($rooms,static fn($a,$b)=>strlen($b)<=>strlen($a));
        foreach ($rooms as $candidate) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($candidate,'/').'(?![\p{L}\p{N}])/iu',$path)) { $room=$candidate;break; }
        }
        $outdoor=preg_match('/(?:außen|aussen|outdoor|wetterstation|weather station)/iu',$path)===1;
        $humidity=preg_match('/luftfeucht|relative[ _-]*feucht|humidity/iu',$name)===1;
        if ($humidity&&preg_match('/%|humidity/iu',$formatted.' '.$profile)&&
            !preg_match('/bodenfeucht|soil|absolute|soll|target|wifi|wlan|signal|batter|battery|regensensor|rain|feuchtegrenze/iu',$path)) {
            if ($room!==null) return ['Kind'=>'Humidity','Room'=>$room,'Unit'=>'%','High'=>100];
            if ($outdoor&&preg_match('/außen|aussen|outdoor|relative feuchte/iu',$name)) return ['Kind'=>'OutdoorHumidity','Room'=>null,'Unit'=>'%','High'=>100];
        }
        // Solar radiation may be a lux proxy in a weather station; preserve its actual unit.
        $lux=preg_match('/\blx\b|\blux\b|illumination|valuelux/iu',$formatted.' '.$profile)===1;
        $watts=preg_match('/W\s*\/\s*m(?:²|2)/iu',$formatted)===1;
        if ($outdoor&&preg_match('/solar[ _-]*(?:einstrahlung|strahlung|radiation)|globalstrahlung/iu',$name)&&($lux||$watts)) {
            return ['Kind'=>'SolarProxy','Room'=>null,'Unit'=>$watts?'W/m²':'lx','High'=>$watts?2000:250000];
        }
        if ($lux&&!preg_match('/soll|ziel|target|setpoint|schwell|threshold|dimm|nachtlicht/iu',$name)) {
            if ($room!==null) return ['Kind'=>'RoomLight','Room'=>$room,'Unit'=>'lx','High'=>250000];
            if ($outdoor) return ['Kind'=>'OutdoorLight','Room'=>null,'Unit'=>'lx','High'=>250000];
        }
        if ($outdoor&&preg_match('/windgeschwindigkeit|wind speed/iu',$name)&&preg_match('/km\/h|windspeed\.kmh/iu',$formatted.' '.$profile))
            return ['Kind'=>'Wind','Room'=>null,'Unit'=>'km/h','High'=>300];
        return null;
    }

    public static function discover(array $rooms,int $instance): array
    {
        $out=['Humidity'=>[],'RoomLight'=>[],'Weather'=>[],'Errors'=>0];
        // Inspect numeric metadata; read only plausible environmental measurements.
        foreach (IPS_GetVariableList() as $id) {
            try {
                $v=IPS_GetVariable($id);
                if (!in_array($v['VariableType'],[1,2],true)) continue;
                $name=IPS_GetName($id);$profile=($v['VariableCustomProfile']??'')?:($v['VariableProfile']??'');
                if (!preg_match('/luftfeucht|relative[ _-]*feucht|humidity|solar|globalstrahl|windgeschwindigkeit|wind speed|illumination|valuelux|\blux\b|helligkeit/iu',$name.' '.$profile)) continue;
                if (IPSAdaptiveHeatingData::isInSubtree($id,$instance)||!empty(IPS_GetObject($id)['ObjectIsDisabled'])) continue;
                $path=IPS_GetLocation($id);
                $formatted=GetValueFormatted($id);
                $c=self::classify($name,$path,$profile,$formatted,$rooms);
                if ($c===null) continue;
                $entry=['ID'=>(int)$id,'Unit'=>$c['Unit'],'High'=>$c['High']];
                if ($c['Kind']==='Humidity'||$c['Kind']==='RoomLight') $out[$c['Kind']][$c['Room']][]=$entry;
                else $out['Weather'][$c['Kind']][]=$entry;
            } catch(Throwable $e) { $out['Errors']++; }
        }
        return $out;
    }

    public static function live(array $entries,int $now): array
    {
        $out=[];
        foreach ($entries as $e) {
            $id=(int)$e['ID'];
            if (!IPS_VariableExists($id)) continue;
            $value=GetValue($id);$updated=(int)IPS_GetVariable($id)['VariableUpdated'];
            $e['Value']=is_numeric($value)&&is_finite((float)$value)&&$value>=0&&$value<=$e['High']?(float)$value:null;
            $e['Updated']=$updated;$e['Fresh']=$e['Value']!==null&&$now-$updated<=3600;
            $out[]=$e;
        }
        return $out;
    }

    public static function reference(array $temp,array $target,array $profile,array $plan,int $start,DateTimeZone $tz): array
    {
        $periods=['Day'=>['Hours'=>0,'AboveHours'=>0,'BelowHours'=>0,'AbsError'=>0.0],'Night'=>['Hours'=>0,'AboveHours'=>0,'BelowHours'=>0,'AbsError'=>0.0]];
        $minimum=$plan['MinimumTarget']??null;$belowMinimum=0;$minimumHours=0;$targetHours=0;$targetAbs=0.0;
        foreach ($temp as $k=>$t) {
            $clock=(new DateTimeImmutable('@'.($start+$k*3600+1800)))->setTimezone($tz)->format('H:i');
            $a=$profile['DayStart'];$b=$profile['DayEnd'];
            $day=$a<$b?($clock>=$a&&$clock<$b):($clock>=$a||$clock<$b);
            $key=$day?'Day':'Night';$ref=$day?($plan['DayTarget']??null):($plan['NightTarget']??null);
            if ($ref!==null) {
                $periods[$key]['Hours']++;$gap=$t-$ref;
                $periods[$key]['AboveHours']+=(int)($gap>0.5);$periods[$key]['BelowHours']+=(int)($gap< -0.5);
                $periods[$key]['AbsError']+=abs($gap);
            }
            if ($minimum!==null) {$minimumHours++;$belowMinimum+=(int)($t<$minimum);}
            if (isset($target[$k])) {$targetHours++;$targetAbs+=abs($t-$target[$k]);}
        }
        foreach ($periods as &$v) {
            $v['MAE']=$v['Hours']?round($v['AbsError']/$v['Hours'],3):null;
            $v['AbovePercent']=$v['Hours']?round(100*$v['AboveHours']/$v['Hours'],1):null;
            $v['BelowPercent']=$v['Hours']?round(100*$v['BelowHours']/$v['Hours'],1):null;
            unset($v['AbsError']);
        }
        unset($v);
        return ['TemperatureHours'=>count($temp),'Periods'=>$periods,'MinimumTarget'=>$minimum,'MinimumObservedHours'=>$minimumHours,
            'HourlyMeansBelowMinimum'=>$minimumHours?$belowMinimum:null,'HistoricalTargetPairedHours'=>$targetHours,
            'HistoricalTargetMAE'=>$targetHours?round($targetAbs/$targetHours,3):null,
            'NightReductionAssessment'=>($periods['Night']['Hours']>=12&&$periods['Day']['Hours']>=12)?'HistoricalReferenceOnly':'Insufficient',
            'CounterfactualResponseValidated'=>false];
    }

    public static function inertia(array $temp,array $demand): array
    {
        $rates=[];$episodes=[];$run=0;$prev=null;
        foreach ($demand as $k=>$d) {
            if ($prev!==null&&$k!==$prev+1) {$run=0;}
            $run=$d<0.1?$run+1:0;
            if ($run>=3&&isset($temp[$k-1],$temp[$k])) $rates[]=$temp[$k]-$temp[$k-1];
            if ($run===6&&isset($temp[$k-5],$temp[$k])) $episodes[]=$temp[$k]-$temp[$k-5];
            $prev=$k;
        }
        sort($rates,SORT_NUMERIC);$n=count($rates);
        $median=$n?($n%2?$rates[intdiv($n,2)]:($rates[$n/2-1]+$rates[$n/2])/2):null;
        return ['State'=>$n>=12?'Observed':'Insufficient','PauseRateSamples'=>$n,'MedianPauseChangeKPerHour'=>$median===null?null:round($median,3),
            'SixHourPauseEpisodes'=>count($episodes),'MeanChangeAcrossSixHourlyMeans'=>$episodes?round(array_sum($episodes)/count($episodes),3):null,
            'PhysicalTimeConstantEstimated'=>false,'Limitation'=>'Beobachtete Temperaturänderung bei geringer Stellgröße, keine isolierte thermische Zeitkonstante.'];
    }

    public static function lightAssociation(array $temp,array $demand,array $light): array
    {
        $pairs=[];
        foreach ($light as $k=>$v) {
            if (!isset($temp[$k],$temp[$k+1],$demand[$k-1],$demand[$k],$demand[$k+1])||max($demand[$k-1],$demand[$k],$demand[$k+1])>=0.1) continue;
            $pairs[]=['Light'=>$v,'Rate'=>$temp[$k+1]-$temp[$k]];
        }
        usort($pairs,static fn($a,$b)=>$a['Light']<=>$b['Light']);
        $n=count($pairs);$half=intdiv($n,2);$low=array_slice($pairs,0,$half);$high=array_slice($pairs,$n-$half);
        $mean=static fn($a,$key)=>$a?round(array_sum(array_column($a,$key))/count($a),3):null;
        $lo=$mean($low,'Light');$hi=$mean($high,'Light');
        $usable=$half>=12&&$hi>$lo;
        return ['State'=>$usable?'ObservedAssociation':'Insufficient','PairedHours'=>$n,'LowLightMean'=>$lo,'HighLightMean'=>$hi,
            'LowLightChangeKPerHour'=>$usable?$mean($low,'Rate'):null,'HighLightChangeKPerHour'=>$usable?$mean($high,'Rate'):null,
            'SolarAttributionConfirmed'=>false];
    }

    public static function historical(array $rooms,array $profiles,array $discovery,int $end,int $learningStart,DateTimeZone $tz,callable $read): array
    {
        $begin=max(0,$end-28*86400,$learningStart);$by=array_column($profiles,null,'Room');$out=[];
        foreach ($rooms as $r) {
            $name=$r['Room'];$profile=$by[$name]??null;if (!$profile) continue;
            $plan=$r['AutomaticWeeklyPlan']??[];
            $th=$read((int)$r['SensorID'],$begin,$end);$tgh=$read((int)$r['TargetID'],$begin,$end);
            $rh=$discovery['Humidity'][$name]??[];$hh=count($rh)===1?$read((int)$rh[0]['ID'],$begin,$end):['Rows'=>[],'QueryComplete'=>false];
            $windows=[];
            foreach ([7,14,28] as $days) {
                $a=max($begin,$end-$days*86400);
                $temp=$th['QueryComplete']?IPSAHThermalModel::bins($th['Rows'],$a,$end,-10,60):[];
                $target=$tgh['QueryComplete']?IPSAHThermalModel::bins($tgh['Rows'],$a,$end,7,35):[];
                $humid=$hh['QueryComplete']?IPSAHThermalModel::bins($hh['Rows'],$a,$end,0.01,100):[];
                $ref=self::reference($temp,$target,$profile,$plan,$a,$tz);
                $dew=[];$high=0;
                foreach ($humid as $k=>$v) {
                    if ($v>=60) $high++;
                    if (isset($temp[$k])) {$d=IPSAHEnvironment::dewPoint($temp[$k],$v);if ($d!==null) $dew[]=$d;}
                }
                $windows[$days.'d']=['RequestedHours'=>$days*24,'Comfort'=>$ref,'Humidity'=>[
                    'SensorID'=>count($rh)===1?$rh[0]['ID']:null,'Hours'=>count($humid),'CoveragePercent'=>round(100*count($humid)/($days*24),1),
                    'MeanRH'=>$humid?round(array_sum($humid)/count($humid),2):null,'MaxRH'=>$humid?max($humid):null,
                    'HourlyMeansAtLeast60Percent'=>$humid?$high:null,'DewPointPairedHours'=>count($dew),'MaxDewPointC'=>$dew?max($dew):null,
                    'SurfaceTemperatureMeasured'=>false,'CondensationConfirmed'=>false]];
            }
            $out[]=['Room'=>$name,'Windows'=>$windows];
        }
        return ['At'=>gmdate(DATE_ATOM,$end),'Rooms'=>$out,'Limitation'=>'Stundenmittel mit mindestens 90 % Abdeckung pro Stunde; heutige Planreferenz gegen historische Messungen, kein Test einer geänderten Regelung. Keine Feuchteschutzfreigabe.'];
    }

    public static function schedule(array $audit,array $candidates,?float $target,int $now): array
    {
        $base=array_values(array_merge($candidates['basissollwert_technisch']??[],$candidates['basissollwert']??[]));
        $base=array_column($base,null,'ID');$base=count($base)===1?reset($base):null;
        $v=$base['CurrentValue']??null;$baseValue=is_numeric($v)&&(float)$v>=7&&(float)$v<=28?(float)$v:null;
        $audit['BaseTarget']=$baseValue;$audit['EffectiveTarget']=$target;
        $audit['BaseMinusEffectiveK']=$baseValue!==null&&$target!==null?round($baseValue-$target,2):null;
        $audit['StatusOlderThan24h']=isset($audit['StatusAgeHours'])?$audit['StatusAgeHours']>24:null;
        $audit['EvidenceState']=($audit['State']??'')==='LiveScheduleStatusMismatch'?'ActiveEventAndStoredStatusDisagree':'NoAdditionalConflict';
        $audit['CauseConfirmed']=false;
        return $audit;
    }

    public static function quality(array $r): array
    {
        $t=$r['TargetStats']['CoveragePercent']??0;
        $evaluated=count(array_filter($r['MultiHorizonValidation']??[],static fn($v)=>($v['State']??'')==='Evaluated'));
        $sensor=$r['SensorQuality']['SelectedState']??'Unknown';
        return ['TemperatureCoverage'=>$r['TemperatureStats']['CoveragePercent']??0,'DemandCoverage'=>$r['Heating']==='Beobachtung'?null:($r['DemandStats']['CoveragePercent']??0),
            'TargetCoverage'=>$r['Heating']==='Beobachtung'?null:$t,'TargetHours'=>$r['Heating']==='Beobachtung'?null:($r['TargetStats']['CoverageHours']??0),
            'TargetFeatureUsed'=>array_values(array_map(static fn($h)=>['HorizonHours'=>$h['HorizonHours'],'Used'=>$h['TargetUsed']],$r['MultiHorizonValidation']??[])),
            'EvaluatedHorizons'=>$evaluated,'SensorState'=>$sensor,'ThermalObservationQuality'=>$r['ThermalModel']['Quality']??'NotApplicable',
            'State'=>$sensor!=='Fresh'?'SensorReview':($r['Heating']==='Beobachtung'?'MonitoringOnly':($t<90?'CollectingTargetHistory':($evaluated<4?'ModelDataReview':'DataAvailable')))];
    }

    public static function persistentComfort(array $ref): string
    {
        $day=$ref['Periods']['Day']??[];
        if (($day['Hours']??0)<48) return 'Insufficient';
        if (($day['AbovePercent']??0)>=75) return 'FrequentlyAboveReference';
        if (($day['BelowPercent']??0)>=75) return 'FrequentlyBelowReference';
        return 'MixedOrNearReference';
    }
}
