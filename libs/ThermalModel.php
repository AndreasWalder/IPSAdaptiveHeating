<?php
declare(strict_types=1);

final class IPSAHThermalModel
{
    // Hourly time-weighted bins, only covered intervals; no extrapolation of missing samples.
    public static function bins(array $rows,int $start,int $end,float $low,float $high): array
    {
        usort($rows,static fn($a,$b)=>$a['TimeStamp']<=>$b['TimeStamp']);
        $out=[];
        foreach ($rows as $i=>$r) {
            $v=$r['Value']??null;
            if (!is_numeric($v)||!is_finite((float)$v)||$v<$low||$v>$high) continue;
            $a=max($start,(int)$r['TimeStamp']);
            $b=min($end,(int)$r['TimeStamp']+max(0,(int)($r['Duration']??0)),(int)($rows[$i+1]['TimeStamp']??$end));
            while ($a<$b) {
                $k=intdiv($a-$start,3600); $next=min($b,$start+($k+1)*3600);
                $seconds=$next-$a;
                $out[$k]['Seconds']=($out[$k]['Seconds']??0)+$seconds;
                $out[$k]['Sum']=($out[$k]['Sum']??0)+$seconds*(float)$v;
                $a=$next;
            }
        }
        foreach ($out as $k=>&$b) {
            if ($start+($k+1)*3600>$end||$b['Seconds']<3240) { unset($out[$k]); continue; }
            $b=$b['Sum']/$b['Seconds'];
        }
        unset($b); ksort($out);
        return $out;
    }

    private static function summary(array $samples): array
    {
        $n=count($samples);
        if (!$n) return ['Hours'=>0,'MeanKPerHour'=>null,'MedianKPerHour'=>null,'OutdoorMean'=>null,'FlowMean'=>null];
        $rates=array_column($samples,'Rate'); sort($rates,SORT_NUMERIC);
        $median=$n%2?$rates[intdiv($n,2)]:($rates[$n/2-1]+$rates[$n/2])/2;
        $out=array_values(array_filter(array_column($samples,'Outdoor'),static fn($x)=>$x!==null));
        $flow=array_values(array_filter(array_column($samples,'Flow'),static fn($x)=>$x!==null));
        return ['Hours'=>$n,'MeanKPerHour'=>round(array_sum($rates)/$n,3),'MedianKPerHour'=>round($median,3),
            'OutdoorMean'=>$out?round(array_sum($out)/count($out),2):null,'FlowMean'=>$flow?round(array_sum($flow)/count($flow),2):null];
    }

    public static function build(array $temp,array $demand,array $outdoor,array $flow,bool $complete): array
    {
        $groups=['HeatingDemand'=>[],'AfterDemand'=>[],'NoDemandThreeHours'=>[],'PossibleOtherHeat'=>[]];
        $pairs=0; $context=0;
        foreach ($temp as $k=>$t) {
            if (!isset($temp[$k+1],$demand[$k],$demand[$k+1])) continue;
            $pairs++;
            $rate=$temp[$k+1]-$t;
            $o=$outdoor[$k]??null; $f=$flow[$k]??null;
            if ($o!==null&&$f!==null) $context++;
            $row=['Rate'=>$rate,'Outdoor'=>$o,'Flow'=>$f];
            if ($demand[$k]>=5&&$demand[$k+1]>=5) $groups['HeatingDemand'][]=$row;
            elseif ($demand[$k]>=5&&$demand[$k+1]<0.1) $groups['AfterDemand'][]=$row;
            elseif ($demand[$k]<0.1&&$demand[$k+1]<0.1&&isset($demand[$k-1])&&$demand[$k-1]<0.1) {
                $groups['NoDemandThreeHours'][]=$row;
                if ($rate>=0.15) $groups['PossibleOtherHeat'][]=$row;
            }
        }
        $stats=[]; foreach ($groups as $key=>$samples) $stats[$key]=self::summary($samples);
        $quality='Insufficient';
        if ($complete&&$pairs>=24&&$stats['HeatingDemand']['Hours']>=5&&$stats['NoDemandThreeHours']['Hours']>=5) $quality='Indicative';
        if ($quality==='Indicative'&&$pairs>=72&&$stats['HeatingDemand']['Hours']>=12&&$stats['NoDemandThreeHours']['Hours']>=12&&$context>=0.75*$pairs) $quality='GoodObservation';
        return ['Method'=>'HourlyObservedAssociations','Quality'=>$quality,'PairedHours'=>$pairs,'WeatherAndFlowHours'=>$context,
            'Groups'=>$stats,'FloorTemperatureMeasured'=>false,'CausalModel'=>false,'WriteEnabled'=>false,
            'Limitations'=>'Stellgröße ist keine gemessene Wärmeleistung. Nachwärme und Fremdwärme sind nicht eindeutig trennbar.'];
    }

    public static function recommendation(array $profile,array $plan,?float $temp,?float $target,?float $demand,bool $fresh,array $model,bool $conflict): string
    {
        if ($profile['Heating']==='Beobachtung') return 'Nur Raumtemperatur beobachten.';
        if (!$fresh||$temp===null||$target===null||$demand===null) return 'Messwertqualität und Zuordnung prüfen.';
        if ($plan['MinimumTarget']!==null&&$temp<$plan['MinimumTarget']) return 'Mindesttemperatur unterschritten; bestehende Regelung fachlich prüfen.';
        if ($conflict) return 'Wochenplanentwurf und Betriebsstatus abgleichen; keine automatische Übernahme.';
        if ($temp>=$target+0.5) return 'Raum bereits über Regler-Soll; Bodenkomfort nicht durch zusätzliche Wärme erzwingen.';
        if (($model['Quality']??'Insufficient')==='Insufficient') return 'Noch nicht genügend vergleichbare Heiz- und Pausenstunden.';
        if (($model['Groups']['PossibleOtherHeat']['Hours']??0)>0) return 'Temperaturanstieg ohne aktuelle Heizanforderung beobachtet; Nachwärme oder Fremdwärme möglich.';
        return 'Verlauf und Komfort weiter beobachten; keine automatische Stellwertänderung.';
    }
}
