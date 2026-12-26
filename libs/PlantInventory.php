<?php
declare(strict_types=1);

/** Installation evidence (photos and owner confirmation), not electrical commissioning. */
final class IPSAHPlantInventory
{
    public static function evidence(array $configured=[]): array
    {
        $configured['WriteEnabled']=false;
        return $configured+['Components'=>[],'OpenQuestions'=>[],'Stores'=>['Count'=>1,'Separate'=>false,'Model'=>null,'VolumeLitres'=>null],
            'FloorProtection'=>['LabelC'=>null],'Meter'=>[],'DHWCirculation'=>['RunMeasured'=>false,'ActualRun'=>null],'WriteEnabled'=>false];
    }

    private static function positive($value): ?float
    {
        return is_numeric($value)&&is_finite((float)$value)&&(float)$value>0?(float)$value:null;
    }

    /** Differences only for fresh, distinct, time-comparable sources. */
    private static function pair(array $signals,string $a,string $b): ?float
    {
        $x=$signals[$a]??[];$y=$signals[$b]??[];
        if (empty($x['Fresh'])||empty($y['Fresh'])||!is_numeric($x['Value']??null)||!is_numeric($y['Value']??null)
            ||empty($x['Updated'])||empty($y['Updated'])||empty($x['ID'])||empty($y['ID'])||$x['ID']===$y['ID']
            ||abs($x['Updated']-$y['Updated'])>120) return null;
        return round($x['Value']-$y['Value'],2);
    }

    public static function live(array $signals,array $configured=[]): array
    {
        $v=static fn(string $k)=>!empty($signals[$k]['Fresh'])?$signals[$k]['Value']:null;
        $e=self::evidence($configured);$label=self::positive($e['FloorProtection']['LabelC']??null);
        $qi=self::positive($e['Meter']['Qi_Lh']??null);$qp=self::positive($e['Meter']['Qp_Lh']??null);$qs=self::positive($e['Meter']['Qs_Lh']??null);
        $limits=$qi!==null&&$qp!==null&&$qs!==null&&$qi<=$qp&&$qp<=$qs;
        $flow=$v('primary_flow');$s4=$v('s4');$max=$v('flow_max');
        $primary=self::pair($signals,'primary_vl','primary_rl');
        $store=self::pair($signals,'store_top','store_bottom');
        return ['PrimaryDeltaK'=>$primary,'SolarStoreTopBottomK'=>$store,
            'SolarStoreTopMidK'=>self::pair($signals,'store_top','store_mid'),
            'SolarStoreMidBottomK'=>self::pair($signals,'store_mid','store_bottom'),
            'S4C'=>$s4,'S4LiveLimitC'=>$max,'S4VsLiveLimitK'=>self::pair($signals,'s4','flow_max'),
            'STBLabelC'=>$label,'S4AtOrAboveLabel'=>$s4===null||$label===null?null:$s4>=$label,
            'S4MinusSTBLabelK'=>$s4===null||$label===null?null:round($s4-$label,2),
            'STBTripConfirmed'=>false,'MeterFlowLh'=>$flow,
            'MeterFlowRange'=>$flow===null?'Unavailable':($flow==0?'ZeroReported':(!$limits?'LimitsNotConfigured':($flow<$qi?'BelowQi':($flow>$qs?'AboveQs':($flow>$qp?'AboveQp':'QiToQp'))))),
            'StoredEnergyKWh'=>null,'PhysicalPumpRunConfirmed'=>false,'Limitation'=>'Vergleiche mit Typenschild / Fühlerwerten, nicht Auslösung oder Zählerdefekt. Differenzen maximal 120 s Zeitversatz.'];
    }

    /** Half-open valid archive intervals; absolute reference separate from ECL target limit. */
    public static function stbExposure(array $flow,int $start,int $end,?float $label=null): array
    {
        if($label===null||!is_finite($label)||$label<=0)return ['State'=>'LabelNotConfigured','LabelC'=>null,'EpisodeCount'=>null,'TripConfirmed'=>false,'Episodes'=>[]];
        $covered=0;$seconds=0;$count=0;$longest=0;$run=0;$prev=null;$peak=null;$episodes=[];$active=null;
        foreach ($flow as $x) {
            $a=max($start,$x['A']);$b=min($end,$x['B']);$v=$x['V'];
            if ($a>=$b) continue;
            $d=$b-$a;$covered+=$d;
            if ($v>=$label) {
                if ($prev!==$a||$run===0) {if($active!==null)$episodes[]=$active;$count++;$run=0;$active=['StartAt'=>$a,'EndAt'=>$b,'PeakC'=>$v,'PeakAt'=>$a];}
                $active['EndAt']=$b;if($v>$active['PeakC']){$active['PeakC']=$v;$active['PeakAt']=$a;}
                $run+=$d;$seconds+=$d;$longest=max($longest,$run);$peak=$peak===null?$v:max($peak,$v);
            } else {$run=0;if($active!==null){$episodes[]=$active;$active=null;}}
            $prev=$b;
        }
        if($active!==null)$episodes[]=$active;
        foreach($episodes as &$e){$e['DurationSeconds']=$e['EndAt']-$e['StartAt'];$e['BoundaryCensored']=$e['StartAt']===$start||$e['EndAt']===$end; $e['TripConfirmed']=false;}unset($e);
        return ['State'=>$covered?'Observed':'Unavailable','Episodes'=>array_slice(array_reverse($episodes),0,24),'LabelC'=>$label,'Comparison'=>'>=',
            'CoveredSeconds'=>$covered,'CoveragePercent'=>round(100*$covered/max(1,$end-$start),1),
            'SecondsAtOrAbove'=>$covered?$seconds:null,'EpisodeCount'=>$covered?$count:null,
            'LongestEpisodeSeconds'=>$covered?$longest:null,'PeakC'=>$peak,'TripConfirmed'=>false,
            'Limitation'=>'S4-Archiv, nicht STB-Kontakt. Episoden können durch Lücken oder Fensterränder getrennt/abgeschnitten sein.'];
    }

    /** Hourly means with >=90% coverage are supplied by IPSAHThermalModel::bins. */
    public static function storeHistory(array $bins,int $start,DateTimeZone $tz): array
    {
        $top=$bins['store_top']??[];$mid=$bins['store_mid']??[];$bottom=$bins['store_bottom']??[];
        $spread=[];$inversion=0;$night=[];$rises=0;$pairs=0;
        foreach ($top as $k=>$t) {
            if (isset($mid[$k],$bottom[$k])) {
                $spread[]=$t-$bottom[$k];
                if ($t<$mid[$k]||$mid[$k]<$bottom[$k]) $inversion++;
            }
            if (!isset($top[$k+1])) continue;
            $d=$top[$k+1]-$t;$pairs++;if ($d>=1) $rises++;
            $h=(int)(new DateTimeImmutable('@'.($start+$k*3600)))->setTimezone($tz)->format('G');
            if ($h>=22||$h<5) $night[]=$d;
        }
        return ['PairedLayerHours'=>count($spread),'MeanTopBottomK'=>$spread?round(array_sum($spread)/count($spread),2):null,
            'NonMonotonicLayerHours'=>$spread?$inversion:null,'TopConsecutiveHourPairs'=>$pairs,'TopRiseAtLeast1KHours'=>$pairs?$rises:null,
            'NightPairs'=>count($night),'NightMeanChangeKPerHour'=>$night?round(array_sum($night)/count($night),2):null,
            'StoredEnergyKWh'=>null,'Limitation'=>'Beobachtete Temperaturänderung; keine Verlust-, Ladeursachen- oder Energiezuordnung; Zeitmittel, keine vollständige Speicherschichtung.'];
    }

    public static function render(array $data,array $live): string
    {
        $esc=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $num=static fn($x,$unit)=>$x===null?'–':number_format((float)$x,1,',','.').' '.$unit;
        $meter=$data['Meter']??[];$protection=$data['FloorProtection']??[];
        $html='<div class="ha-metrics" style="margin-top:14px;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;color:#172e3e"><div class="ha-metric" style="background:#fff;color:#172e3e;border:1px solid #dce4eb;border-radius:10px;padding:12px"><small style="display:block;color:#435966;font-size:12px">Primär-Spreizung</small><strong style="display:block;color:#172e3e;font-size:22px">'.$num($live['PrimaryDeltaK']??null,'K').'</strong><span style="display:block;color:#435966;font-size:12px">Gesamtstation, nicht FBH</span></div>'
            .'<div class="ha-metric" style="background:#fff;color:#172e3e;border:1px solid #dce4eb;border-radius:10px;padding:12px"><small style="display:block;color:#435966;font-size:12px">Solar oben – unten</small><strong style="display:block;color:#172e3e;font-size:22px">'.$num($live['SolarStoreTopBottomK']??null,'K').'</strong><span style="display:block;color:#435966;font-size:12px">Speicher-Messstellen</span></div>'
            .'<div class="ha-metric" style="background:#fff;color:#172e3e;border:1px solid #dce4eb;border-radius:10px;padding:12px"><small style="display:block;color:#435966;font-size:12px">S4 / STB-Aufschrift</small><strong style="display:block;color:#172e3e;font-size:22px">'.$num($live['S4C']??null,'°C').' / '.$num($protection['LabelC']??null,'°C').'</strong><span style="display:block;color:#435966;font-size:12px">'.(($live['S4AtOrAboveLabel']??null)===true?'S4 erreicht / überschreitet Aufschrift – fachlich prüfen':'Keine Auslöse-Rückmeldung').'</span></div>'
            .'<div class="ha-metric" style="background:#fff;color:#172e3e;border:1px solid #dce4eb;border-radius:10px;padding:12px"><small style="display:block;color:#435966;font-size:12px">'.$esc($meter['Model']??'Wärmezähler').'</small><strong style="display:block;color:#172e3e;font-size:22px">'.$num($live['MeterFlowLh']??null,'l/h').'</strong><span style="display:block;color:#435966;font-size:12px">qi '.$num($meter['Qi_Lh']??null,'l/h').' · qp '.$num($meter['Qp_Lh']??null,'l/h').' · qs '.$num($meter['Qs_Lh']??null,'l/h').'</span></div></div>';
        $html.='<details class="ha-note" style="background:#fff7e6;color:#604711;border:1px solid #ead8af;border-radius:8px;padding:10px"><summary><b>Anlagenbestand · lokale Dokumentation</b></summary>';
        foreach ($data['Components']??[] as $c) if(is_array($c)&&count($c)===4)$html.='<div style="padding:4px 0"><b>'.$esc($c[0]).' · '.$esc($c[1]).'</b> · '.$esc($c[2]).' – '.$esc($c[3]).'</div>';
        $html.='<p><b>Offen:</b> '.$esc(implode('; ',$data['OpenQuestions']??[])).'</p></details>';
        return $html;
    }
}
