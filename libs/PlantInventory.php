<?php
declare(strict_types=1);

/** Installation evidence (photos and owner confirmation), not electrical commissioning. */
final class IPSAHPlantInventory
{
    public const STB_LABEL_C = 50.0;
    public const METER_QI_LH = 15.0;
    public const METER_QP_LH = 1500.0;
    public const METER_QS_LH = 3000.0;

    public static function evidence(): array
    {
        return [
            'Revision'=>'2026-12-26','Scope'=>'Bekannte Anlage; Eigentümer bestätigt Nopro → Danfoss',
            'Components'=>[
                ['ECL','Danfoss ECL Comfort 310 / P330.15','Bestätigt','Regler und ECL-Tool; Nopro ersetzt'],
                ['HX','Plattenwärmetauscher / Übergabestation','Foto','Primär- und Sekundärkreis getrennt; genaue Anschlussfolge prüfen'],
                ['M1','Danfoss Stellventil mit Membranregler','Plausibel','Foto; M1-Zuordnung und genauer Typ offen; Position nur Regler-Schätzung'],
                ['M2','Motorischer Dreiwegemischer FBH','Plausibel','Foto bestätigt Mischer; Zuordnung zum M2-Ausgang offen'],
                ['P1','Grundfos an Leitung Rücklauf Fernwärme','Offen','Foto bestätigt Pumpe; Zuordnung P1 und hydraulische Seite nicht abschließend geklärt'],
                ['P2','Grundfos FBH-Vorlauf EG / OG','Plausibel','Foto; physische Pumpe vor S4; KNX-/Reglerstatus ist keine Drehzahl'],
                ['P5','Warmwasser-Speicherladepumpe','Offen','Reglerausgang bekannt; physische Pumpe nicht identifiziert'],
                ['P8','Grundfos COMFORT Trinkwasserzirkulation','Plausibel','Foto / Schild Zirkulation; ECA32-Ausgang und Eigenregelung nicht bestätigt'],
                ['STB','Sicherheitstemperaturbegrenzer FBH','Foto','Beschriftet 50 °C; tatsächliche Auslösung und Verdrahtung unbekannt'],
                ['S4','ECL Vorlauf FBH','Foto','S4 beschrifteter Fühler am Vorlauf nach Mischgruppe/Pumpe'],
                ['S6','ECL Rücklauf FBH','Kein Istwert','ECL-Display zeigt Striche; 192 °C / ID 24303 ausgeschlossen; physischer Fühler unbekannt'],
                ['S3/S5','ECL Führungsvorlauf / -rücklauf','Regler','ECL-Tool und P330.15; Einbauorte nicht abschließend geklärt; S5 nicht FBH-Rücklauf'],
                ['S10/S2','ECL Warmwasserfühler','Regler','S10 verfügbar; S2/unterer Fühler nicht bestätigt'],
                ['WMZ','Danfoss SONOMETER 1100','Bestätigt','Seriennummer stimmt mit Leanheat überein; Einbau Niedertemperaturseite'],
                ['UVR','Technische Alternative UVR610 / C.M.I.','Bestätigt','Separater Solarregler; Balkon, Dach Ost/West'],
                ['Solar','Solarpumpe Balkon / Dach, A3/A4','Regler','Ausgänge; tatsächliche Ventilstellung und Pumpenlauf offen'],
                ['Speicher','Pro-Clean PC 1500 Schichtspeicher','Bestätigt','Ein gemeinsamer Speicher (1490 l laut Produktunterlage); hygienischer Trinkwasser-Wärmetauscher; Solar-Sphärentauscher seitlich, kein zweiter Puffer; genaue Anschlüsse und Fühlerhöhen offen'],
                ['Speicher-S3','Fühlerbeschriftung S3 am großen Speicher','Foto','Regler unbekannt; nicht automatisch ECL S3 zuordnen; weitere Beschriftungen Solar / Heizung'],
                ['AFD','Hafnertec AFD / Kachelofen','Bestätigt','EG Gang, Wohnzimmer, Küche; Wintergarten indirekt über offenen Durchgang'],
                ['Armaturen','Schmutzfänger, Absperrungen, Thermometer','Foto','Vier Thermometer an Übergabestation; keine Livequellen dafür bekannt']
            ],
            'LegacyController'=>['Name'=>'Nopro','Replaced'=>true,'Evidence'=>'Eigentümer und alter Anschlussplan',
                'Sensors'=>[
                    ['T1','Außen','S1'],
                    ['T2','Rücklauf','S5?'],
                    ['T3','Vorlauf sekundär','S3?'],
                    ['T4','Vorlauf Kreis 2','S4?'],
                    ['T5','Vorlauf Kreis 3','Offen'],
                    ['T6','Boilerfühler 1 oben','S10?'],
                    ['T7','Boilerfühler 2 unten','S2?']
                ],
                'SensorType'=>'Pt1000 laut Altplan','Actuators'=>['P1/P2/P3/P4/PB1','M1/M2/M3/M4'],
                'MeterInterface'=>'M-Bus laut Altplan','Limitation'=>'Historische Funktionsbezeichnungen, keine heutige Anschluss-/Klemmenzuordnung. Nur ein Rücklauffühler im Altplan aufgeführt.'],
            'Meter'=>['Model'=>'SONOMETER 1100','Year'=>2013,'DN'=>15,'PN'=>25,'SensorType'=>'Pt500','AccuracyClass'=>2,
                'Installation'=>'Niedertemperaturseite laut Typenschild','Qi_Lh'=>self::METER_QI_LH,'Qp_Lh'=>self::METER_QP_LH,'Qs_Lh'=>self::METER_QS_LH,
                'PhotoCounterKWh'=>139009,'PhotoDate'=>'2026-12-23','Scope'=>'Gesamtstation, nicht FBH allein'],
            'FloorProtection'=>['LabelC'=>self::STB_LABEL_C,'TripFeedbackAvailable'=>false,'PhysicalTripConfirmed'=>false,
                'Detail'=>'S4 ist nicht der Auslösekontakt. Foto-Nennwert, keine geprüfte Abschalttemperatur.'],
            'Stores'=>['Count'=>1,'Separate'=>false,'Model'=>'Pro-Clean PC 1500','NominalLitres'=>1500,'SolarSideExchanger'=>true,'DHWCoil'=>true,'LargeVisibleSensorCount'=>5,'LargeSensorLabels'=>['Heizung (in Nähe)','Solar','S3'],
                'VolumeLitres'=>1490,'HydraulicConnectionConfirmed'=>false,'EnergyContentKWh'=>null],
            'OpenQuestions'=>['Zuordnung der fünf Fühler zu ECL/UVR','P1 und P5 physische Position / Zuordnung','P8 Versorgung und Statusquelle','STB-Auslösung / Rückmeldekontakt nur fachlich prüfen','Genaue Primär-/Sekundäranschlüsse und Anschlusspositionen am Schichtspeicher'],
            'WriteEnabled'=>false
        ];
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

    public static function live(array $signals): array
    {
        $v=static fn(string $k)=>!empty($signals[$k]['Fresh'])?$signals[$k]['Value']:null;
        $flow=$v('primary_flow');$s4=$v('s4');$max=$v('flow_max');
        $primary=self::pair($signals,'primary_vl','primary_rl');
        $store=self::pair($signals,'store_top','store_bottom');
        return ['PrimaryDeltaK'=>$primary,'SolarStoreTopBottomK'=>$store,
            'SolarStoreTopMidK'=>self::pair($signals,'store_top','store_mid'),
            'SolarStoreMidBottomK'=>self::pair($signals,'store_mid','store_bottom'),
            'S4C'=>$s4,'S4LiveLimitC'=>$max,'S4VsLiveLimitK'=>self::pair($signals,'s4','flow_max'),
            'STBLabelC'=>self::STB_LABEL_C,'S4AtOrAboveLabel'=>$s4===null?null:$s4>=self::STB_LABEL_C,
            'S4MinusSTBLabelK'=>$s4===null?null:round($s4-self::STB_LABEL_C,2),
            'STBTripConfirmed'=>false,'MeterFlowLh'=>$flow,
            'MeterFlowRange'=>$flow===null?'Unavailable':($flow==0?'ZeroReported':($flow<self::METER_QI_LH?'BelowQi':($flow>self::METER_QS_LH?'AboveQs':($flow>self::METER_QP_LH?'AboveQp':'QiToQp')))),
            'StoredEnergyKWh'=>null,'PhysicalPumpRunConfirmed'=>false,'Limitation'=>'Vergleiche mit Typenschild / Fühlerwerten, nicht Auslösung oder Zählerdefekt. Differenzen maximal 120 s Zeitversatz.'];
    }

    /** Half-open valid archive intervals; absolute reference separate from ECL target limit. */
    public static function stbExposure(array $flow,int $start,int $end): array
    {
        $covered=0;$seconds=0;$count=0;$longest=0;$run=0;$prev=null;$peak=null;$episodes=[];$active=null;
        foreach ($flow as $x) {
            $a=max($start,$x['A']);$b=min($end,$x['B']);$v=$x['V'];
            if ($a>=$b) continue;
            $d=$b-$a;$covered+=$d;
            if ($v>=self::STB_LABEL_C) {
                if ($prev!==$a||$run===0) {if($active!==null)$episodes[]=$active;$count++;$run=0;$active=['StartAt'=>$a,'EndAt'=>$b,'PeakC'=>$v,'PeakAt'=>$a];}
                $active['EndAt']=$b;if($v>$active['PeakC']){$active['PeakC']=$v;$active['PeakAt']=$a;}
                $run+=$d;$seconds+=$d;$longest=max($longest,$run);$peak=$peak===null?$v:max($peak,$v);
            } else {$run=0;if($active!==null){$episodes[]=$active;$active=null;}}
            $prev=$b;
        }
        if($active!==null)$episodes[]=$active;
        foreach($episodes as &$e){$e['DurationSeconds']=$e['EndAt']-$e['StartAt'];$e['BoundaryCensored']=$e['StartAt']===$start||$e['EndAt']===$end; $e['TripConfirmed']=false;}unset($e);
        return ['State'=>$covered?'Observed':'Unavailable','Episodes'=>array_slice(array_reverse($episodes),0,24),'LabelC'=>self::STB_LABEL_C,'Comparison'=>'>=',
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
        $html='<div class="ha-metrics" style="margin-top:14px"><div class="ha-metric"><small>Primär-Spreizung</small><strong>'.$num($live['PrimaryDeltaK']??null,'K').'</strong><span>SONOMETER, nicht FBH</span></div>'
            .'<div class="ha-metric"><small>Solar oben – unten</small><strong>'.$num($live['SolarStoreTopBottomK']??null,'K').'</strong><span>UVR-Messstellen</span></div>'
            .'<div class="ha-metric"><small>S4 / STB-Aufschrift</small><strong>'.$num($live['S4C']??null,'°C').' / 50 °C</strong><span>'.(($live['S4AtOrAboveLabel']??null)===true?'S4 erreicht / überschreitet Aufschrift – fachlich prüfen':'Keine Auslöse-Rückmeldung').'</span></div>'
            .'<div class="ha-metric"><small>Wärmezähler DN15</small><strong>'.$num($live['MeterFlowLh']??null,'l/h').'</strong><span>qi 15 · qp 1500 · qs 3000 l/h</span></div></div>';
        $html.='<details class="ha-note"><summary><b>Anlagenbestand · vor Ort dokumentiert (23.12.2026)</b></summary>';
        foreach ($data['Components']??[] as [$id,$name,$status,$detail]) $html.='<div style="padding:4px 0"><b>'.$esc($id).' · '.$esc($name).'</b> · '.$esc($status).' – '.$esc($detail).'</div>';
        $html.='<p>Nopro ersetzt; alter Klemmenplan ist keine aktuelle Verdrahtungsdokumentation.</p><p><b>Offen:</b> '.$esc(implode('; ',$data['OpenQuestions']??[])).'</p></details>';
        return $html;
    }
}
