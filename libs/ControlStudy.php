<?php
declare(strict_types=1);

/** Read-only temporal associations. No adjustment recommendations or physical feedback inferred. */
final class IPSAHControlStudy
{
    public const CONFIG = [
        'HeatingSendTarget'=>[11500,'Heizkreis sendet Sollwert',0,1,1,null],
        'DHWSendTarget'=>[12500,'Warmwasser sendet Sollwert',0,1,1,null],
        'MasterOffset'=>[15017,'Bedarfserhöhung (K)',0,20,3,null],
        'DHWPriority'=>[15052,'Warmwasservorrang',0,1,null,null],
        'M2Travel'=>[11186,'Motorlaufzeit M2 (s)',5,250,null,null],
        'M1Travel'=>[15186,'Motorlaufzeit M1 (s)',5,250,null,null],
        'M2Xp'=>[11184,'M2 Xp (K)',5,250,null,null],
        'M2Tn'=>[11185,'M2 Tn (s)',1,999,null,null],
        'M2Nz'=>[11187,'M2 Neutralzone (K)',1,9,null,null]
    ];

    public static function live(array $signals,array $schema,array $site=[]): array
    {
        $fresh=static fn(array $s)=>!empty($s['Fresh'])&&is_numeric($s['Value']??null)&&is_finite((float)$s['Value'])?(float)$s['Value']:null;
        $settings=[];
        foreach (self::CONFIG as $key=>[$pnu,$label,$lo,$hi,$reference,$snapshot]) {
            $s=$signals[$key]??[];$v=$fresh($s);$snapshot=is_numeric($site['Values'][$key]??null)?(float)$site['Values'][$key]:null;
            $settings[$key]=['PNU'=>$pnu,'Label'=>$label,'LiveValue'=>$v,'SourceID'=>$s['ID']??0,'Updated'=>$s['Updated']??null,
                'SnapshotValue'=>$snapshot,'SnapshotDate'=>$site['Date']??null,'ManufacturerReference'=>$reference,
                'MatchesSnapshot'=>$v===null||$snapshot===null?null:abs($v-$snapshot)<0.001,'MatchesReference'=>$v===null||$reference===null?null:abs($v-$reference)<0.001];
        }
        $a=$schema['s4_target']??[];$b=$schema['s3_target']??[];$floor=$fresh($a);$master=$fresh($b);
        $delta=$floor!==null&&$master!==null&&isset($a['Updated'],$b['Updated'])&&abs($a['Updated']-$b['Updated'])<=120
            &&($a['ID']??0)!==($b['ID']??0)?round($floor-$master,2):null;
        return ['Settings'=>$settings,'FloorTargetC'=>$floor,'MasterTargetC'=>$master,'FloorMinusMasterK'=>$delta,
            'TargetGapObserved'=>$delta===null?null:$delta>2,'HeatingSendOffLive'=>$settings['HeatingSendTarget']['LiveValue']===null?null:$settings['HeatingSendTarget']['LiveValue']===0.0,
            'Reference'=>'Danfoss P330.15 S. 28: Sende T-Soll EIN, Bedarfserhöhung 3 K; keine Änderungsempfehlung ohne Anlagenprüfung.',
            'CauseConfirmed'=>false,'WriteEnabled'=>false];
    }

    private static function find(array $s,int $t): ?float
    {
        $l=0;$h=count($s)-1;
        while ($l<=$h) {$i=intdiv($l+$h,2);$x=$s[$i];if ($t<$x['A']) $h=$i-1;elseif ($t>=$x['B']) $l=$i+1;else return (float)$x['V'];}
        return null;
    }

    /** For each contiguous transition compare S4 at -5, 0, +2, +5 min.
     * Full continuous coverage is required; state changes are not causal evidence. */
    public static function transitions(array $flow,array $signals): array
    {
        $out=[];
        $thresholds=['MasterTarget'=>1,'FloorTarget'=>1,'MasterFlow'=>2,'M1Position'=>5,'M2Position'=>5,'Relay1'=>1,'Relay2'=>1,'Relay5'=>1];
        foreach ($thresholds as $key=>$threshold) {
            $prev=null;$result=['Up'=>['Count'=>0,'Paired'=>0,'BeforeSum'=>0.,'After2Sum'=>0.,'After5Sum'=>0.],
                              'Down'=>['Count'=>0,'Paired'=>0,'BeforeSum'=>0.,'After2Sum'=>0.,'After5Sum'=>0.]];
            foreach ($signals[$key]??[] as $r) {
                if ($prev&&$prev['B']===$r['A']&&abs($r['V']-$prev['V'])>=$threshold) {
                    $t=$r['A'];$direction=$r['V']>$prev['V']?'Up':'Down';$g=&$result[$direction];$g['Count']++;
                    // Check each covered interval along the comparison window, not merely endpoints.
                    $v=[];foreach ([-300,0,120,300] as $offset) $v[]=self::find($flow,$t+$offset);
                    $complete=!in_array(null,$v,true);
                    if ($complete) {
                        $cursor=$t-300;
                        // Binary search to first overlapping interval, then walk only the relevant window.
                        $lo=0;$hi=count($flow);
                        while($lo<$hi){$mid=intdiv($lo+$hi,2);if($flow[$mid]['B']<=$cursor)$lo=$mid+1;else $hi=$mid;}
                        for($i=$lo;isset($flow[$i])&&$cursor<=$t+300;$i++){
                            if($flow[$i]['A']>$cursor)break;
                            $cursor=$flow[$i]['B'];
                        }
                        $complete=$cursor>$t+300;
                    }
                    if ($complete) {$g['Paired']++;$g['BeforeSum']+=$v[1]-$v[0];$g['After2Sum']+=$v[2]-$v[1];$g['After5Sum']+=$v[3]-$v[1];}
                    unset($g);
                }
                $prev=$r;
            }
            foreach($result as &$g){$n=$g['Paired'];foreach(['Before','After2','After5'] as $k){$g[$k.'MeanK']=$n?round($g[$k.'Sum']/$n,3):null;unset($g[$k.'Sum']);}}unset($g);
            $out[$key]=['MinimumChange'=>$threshold,'Directions'=>$result,'CoverageState'=>empty($signals[$key])?'Unavailable':'Observed'];
        }
        return ['Signals'=>$out,'CauseConfirmed'=>false,'Detail'=>'S4-Änderung -5 bis 0 / 0 bis +2 / 0 bis +5 min bei belegten Signalwechseln. Mehrfachwechsel möglich; Regelreaktion und Ursache nicht getrennt. M1/M2 nur geschätzt.'];
    }

    /** Hourly storage rises by observed solar flow and P5 output, with independent total-meter deltas. */
    public static function storage(array $bins,array $counter,int $start,DateTimeZone $tz): array
    {
        $out=[];
        foreach(['store_top','ww'] as $key){
            $groups=[];$paired=0;$gaps=0;
            foreach($bins[$key]??[] as $h=>$v){
                if(!isset($bins[$key][$h+1]))continue;
                $at=$start+$h*3600;$hour=(int)(new DateTimeImmutable('@'.$at))->setTimezone($tz)->format('G');
                if($hour>=5&&$hour<22)continue;
                $solar=$bins['solar_flow'][$h]??null;$p5=$bins['p5'][$h]??null;
                $group=($solar===null?'SolarUnbekannt':($solar==0?'SolarNull':'SolarPositiv')).'/'.($p5===null?'P5Unbekannt':($p5==0?'P5Aus':($p5==1?'P5Ein':'P5Gemischt')));
                $groups[$group]??=['Pairs'=>0,'RisePairs'=>0,'SignedSumK'=>0.,'StationMeterPairs'=>0,'StationEnergyKWh'=>0.];
                $g=&$groups[$group];$delta=$bins[$key][$h+1]-$v;$g['Pairs']++;$g['RisePairs']+=(int)($delta>=1);$g['SignedSumK']+=$delta;$paired++;
                $meter=IPSAHPlantDiagnostics::counterWindow($counter,$at,$at+3600);
                if($meter['EnergyKWh']!==null){$g['StationMeterPairs']++;$g['StationEnergyKWh']+=$meter['EnergyKWh'];}else $gaps++;
                unset($g);
            }
            foreach($groups as &$g){$g['MeanChangeK']=round($g['SignedSumK']/$g['Pairs'],2);unset($g['SignedSumK']);$g['StationEnergyKWh']=$g['StationMeterPairs']?round($g['StationEnergyKWh'],2):null;}unset($g);
            $out[$key]=['NightPairs'=>$paired,'MeterUnavailablePairs'=>$gaps,'Groups'=>$groups];
        }
        return ['Stores'=>$out,'AttributionConfirmed'=>false,'Detail'=>'Stündliche Mittelwerte als zeitlicher Vergleich (22–05 Uhr); Solar-Null ist kein Nachweis fehlender Wärmezufuhr, P5 ist nur Ausgang. Gesamtstation, keine Speicher-kWh.'];
    }

    public static function render(array $data): string
    {
        if(!$data)return '';
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $n=static fn($v)=>$v===null?'–':number_format((float)$v,2,',','.');
        $html='<div class="ha-panel" style="padding:14px;background:#ffffff;color:#172e3e;border:1px solid #dce4eb;border-radius:12px;margin:12px 0;font-family:system-ui"><h3 style="color:#172e3e">Führungsregelkreis &amp; Heizanforderung</h3><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px">';
        foreach(['FBH Soll'=>($data['FloorTargetC']??null),'Führungs-Soll'=>($data['MasterTargetC']??null),'FBH minus Führung'=>($data['FloorMinusMasterK']??null)] as $label=>$v)
            $html.='<div style="padding:9px;background:#f1f5f7;color:#172e3e;border-radius:8px"><small style="color:#435966">'.$e($label).'</small><strong style="display:block;font-size:23px;color:#172e3e">'.$n($v).($label==='FBH minus Führung'?' K':' °C').'</strong></div>';
        $html.='</div><p style="color:#435966">'.(($data['TargetGapObserved']??null)===true?'Sollwertdifferenz über 2 K – Regelstrategie prüfen.':'Sollwerte zeitlich vergleichen; fehlende Werte bleiben unbekannt.').'</p><details style="color:#172e3e"><summary style="color:#172e3e">Reglereinstellungen · Live vs. ECL-Export 24.12.2026</summary>';
        foreach($data['Settings']??[] as $r)$html.='<div style="color:#172e3e">'.$e($r['Label']).' (PNU '.$e($r['PNU']).') · Live: '.$n($r['LiveValue']).' · Export: '.$n($r['SnapshotValue']).($r['ManufacturerReference']!==null?' · Referenz: '.$n($r['ManufacturerReference']):'').'</div>';
        return $html.'</details><small style="color:#435966">'.$e($data['Reference']??'').'</small></div>';
    }
}
