<?php
declare(strict_types=1);

final class IPSAHEnvironment
{
    // Only explicit relative-humidity labels and percent profiles/formatting.
    // Never infer a room from an ID or select between ambiguous sensors.
    public static function humidityCandidates(array $scan,array $profiles): array
    {
        $names=array_column($profiles,'Room');
        usort($names,static fn($a,$b)=>strlen($b)<=>strlen($a));
        $out=[];$unassigned=0;
        foreach ($scan['Variables']??[] as $v) {
            if (!in_array($v['Type']??null,[1,2],true)||!empty($v['Disabled'])) continue;
            $paths=array_merge([$v['Path']??''],$v['References']??[]);
            $label=implode(' ',array_merge([$v['Name']??'',$v['Profile']??''],$paths));
            if (!preg_match('/luftfeucht|relative[ _-]*feucht|humidity/iu',$label)||preg_match('/absolute[ _-]*(?:luft)?feucht|absolute[ _-]*humidity|soll(?:wert)?[ _-]*(?:luft)?feucht|humidity[ _-]*target/iu',$label)) continue;
            if (strpos((string)($v['FormattedValue']??''),'%')===false&&!preg_match('/humidity|feuchte/iu',$v['Profile']??'')) continue;
            $matches=[];
            foreach ($paths as $path) {
                $path=IPSAdaptiveHeatingData::normalizeRoom(str_replace('\\',' ',$path));
                foreach ($names as $room) {
                    if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($room,'/').'(?![\p{L}\p{N}])/iu',$path)) { $matches[$room]=true;break; }
                }
            }
            if (count($matches)!==1) { $unassigned++;continue; }
            $room=array_key_first($matches);
            $out[$room][(int)$v['ID']]=['ID'=>(int)$v['ID'],'Value'=>$v['CurrentValue']??null,'Updated'=>(int)($v['Updated']??0)];
        }
        foreach ($out as &$items) $items=array_values($items);unset($items);
        return ['Rooms'=>$out,'UnassignedCount'=>$unassigned];
    }

    public static function dewPoint(float $t,float $rh): ?float
    {
        if (!is_finite($t)||!is_finite($rh)||$t<0||$t>50||$rh<=0||$rh>100) return null;
        $g=log($rh/100)+17.62*$t/(243.12+$t);
        return round(243.12*$g/(17.62-$g),2);
    }

    public static function sensors(array $items,int $selected,int $now): array
    {
        $rows=[];$valid=[];
        foreach ($items as $v) {
            $value=$v['CurrentValue']??null;$age=max(0,$now-(int)($v['Updated']??0));
            $state=!is_numeric($value)||!is_finite((float)$value)||$value< -10||$value>60?'Invalid':($age>3600?'Stale':'Fresh');
            $rows[]=['ID'=>$v['ID'],'Temperature'=>$state==='Invalid'?null:(float)$value,'AgeSeconds'=>$age,'State'=>$state,'Selected'=>(int)$v['ID']===$selected];
            if ($state==='Fresh') $valid[]=(float)$value;
        }
        $spread=count($valid)>=2?round(max($valid)-min($valid),2):null;
        $primary=null;foreach ($rows as $v) if ($v['Selected']) $primary=$v['State'];
        return ['Sensors'=>$rows,'SelectedState'=>$primary,'FreshCount'=>count($valid),'SpreadK'=>$spread,'ReviewSpread'=>$spread!==null&&$spread>=1.0,
            'Limitation'=>'Unterschiede können durch Messort entstehen; keine automatische Sensorumschaltung.'];
    }

    public static function humidity(array $items,array $row,int $now): array
    {
        $out=['State'=>count($items)>1?'Ambiguous':'Missing','Candidates'=>$items,'RelativeHumidity'=>null,'DewPointC'=>null,
            'SurfaceTemperatureMeasured'=>false,'CondensationConfirmed'=>false,'HighHumidityObservation'=>null];
        if (count($items)!==1) return $out;
        $v=$items[0];$rh=$v['Value'];$temp=$row['CurrentTemperature']??null;
        if (!is_numeric($rh)||!is_finite((float)$rh)||$rh<=0||$rh>100) { $out['State']='Invalid';return $out; }
        if ($now-$v['Updated']>3600) { $out['State']='Stale';return $out; }
        $out['State']='HumidityAvailable';$out['RelativeHumidity']=(float)$rh;
        $out['HighHumidityObservation']=$rh>=60;
        if (($row['SensorQuality']['SelectedState']??null)==='Fresh'&&$temp!==null) $out['DewPointC']=self::dewPoint((float)$temp,(float)$rh);
        $out['Limitation']='Momentane Raumluftwerte, keine Oberflächentemperatur oder Feuchteschutzfreigabe. 60 % ist ein Prüfhinweis, kein Schimmelnachweis.';
        return $out;
    }

    public static function comfort(array $row): array
    {
        $p=$row['AutomaticWeeklyPlan']??[];$target=$p['CurrentTarget']??null;$temp=$row['CurrentTemperature']??null;
        $gap=$target!==null&&$temp!==null?round($temp-$target,2):null;
        $fresh=($row['SensorQuality']['SelectedState']??null)==='Fresh';
        $state=$target===null?'NoTargetProposed':(!$fresh||$gap===null?'Unknown':($gap>0.5?'AbovePlan':($gap< -0.5?'BelowPlan':'NearPlan')));
        $pause=$row['DemandStats']['CurrentZeroHours']??null;
        $trend=$row['TrendKPerHour']??null;
        $floor='NotRequested';
        if (!empty($p['WarmFloorRequested'])) {
            if (!$fresh||empty($row['Fresh'])||$gap===null||$pause===null||$trend===null||($row['DemandStats']['CoveragePercent']??0)<60) $floor='Unknown';
            elseif ($gap>0.5) $floor='RoomAlreadyWarm';
            elseif (($row['Demand']??null)!==null&&$row['Demand']<=0&&$pause>=4) $floor='LongDemandPause';
            else $floor='Observe';
        }
        return ['State'=>$state,'RoomMinusPlanK'=>$gap,'FloorComfortObservation'=>$floor,'DemandPauseHours'=>$pause,'RecentTrendKPerHour'=>$trend,
            'FloorTemperatureMeasured'=>false,'WriteEnabled'=>false];
    }

    public static function otherHeat(array $row): array
    {
        $o=$row['OtherHeatObservation']??[];
        $d=$o['DayComparableHours']??0;$n=$o['NightComparableHours']??0;
        $dr=$d?($o['DayHours']??0)/$d:null;$nr=$n?($o['NightHours']??0)/$n:null;
        return ['DayRatePercent'=>$dr===null?null:round(100*$dr,1),'NightRatePercent'=>$nr===null?null:round(100*$nr,1),
            'DaySamples'=>$d,'NightSamples'=>$n,'State'=>$d>=12&&$n>=12&&$dr>$nr+0.1?'MoreDaytimeWarmingObserved':'NotEstablished',
            'SolarAttributionConfirmed'=>false,'Limitation'=>'Nachwärme, solare und andere Wärmequellen sind ohne Zusatzmessungen nicht trennbar.'];
    }

    public static function stableModels(array $progress,array $report): array
    {
        $out=[];
        foreach ($progress['Rooms']??[] as $r) {
            $horizons=[];
            foreach ([1,2,4,6] as $h) {
                $sum=[];$n=[];$windows=0;
                foreach ($r['Windows'] as $w) {
                    if ($w['End']>$report['Start']) continue;
                    $v=$w['Horizons'][(string)$h]??[];
                    $scores=$v['CandidateMAE']??[];
                    if (!isset($scores['Persistence'],$scores['Trend'],$scores['Ridge'])||($v['Samples']??0)<12) continue;
                    $windows++;
                    foreach (['Persistence','Trend','Ridge'] as $model) {
                        $sum[$model]=($sum[$model]??0)+$scores[$model]*$v['Samples'];
                        $n[$model]=($n[$model]??0)+$v['Samples'];
                    }
                }
                $means=[];foreach ($sum as $model=>$v) $means[$model]=$v/$n[$model];
                asort($means,SORT_NUMERIC);
                $choice=$windows>=2?array_key_first($means):null;
                $current=null;foreach ($report['Rooms'] as $row) if ($row['Room']===$r['Room']) foreach ($row['MultiHorizonValidation']??[] as $v) if ($v['HorizonHours']===$h) $current=$v;
                $horizons[]=['HorizonHours'=>$h,'PriorWindows'=>$windows,'State'=>$choice===null?'Collecting':'HistoricalPreference',
                    'PreferredModel'=>$choice,'PriorMAE'=>array_map(static fn($v)=>round($v,4),$means),
                    'CurrentTestMAE'=>$choice!==null?($current['TestMAE'][$choice]??null):null,'WriteEnabled'=>false];
            }
            $out[]=['Room'=>$r['Room'],'Horizons'=>$horizons];
        }
        return ['Rooms'=>$out,'Method'=>'PastNonOverlappingCandidateErrors','Limitation'=>'Mindestens zwei getrennte ältere Fenster mit allen drei Modellfehlern. Aktuelles Fenster nicht zur Auswahl verwendet. Keine Online-Prognose.'];
    }
}
