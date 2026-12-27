<?php
declare(strict_types=1);

/** Archive diagnostics only. Deterministic calculations, no IP-Symcon actions. */
final class IPSAHPlantDiagnostics
{
    // Half-open, bounded intervals. Respect documented archive durations and gaps.
    public static function intervals(array $rows,int $start,int $end,float $low,float $high,bool $coerceBoolean=false): array
    {
        usort($rows,static fn($a,$b)=>$a['TimeStamp']<=>$b['TimeStamp']);
        $out=[];
        foreach ($rows as $i=>$r) {
            $v=$r['Value']??null;
            if ($coerceBoolean&&is_bool($v)) $v=(int)$v;
            if (!is_numeric($v)||!is_finite((float)$v)||$v<$low||$v>$high) continue;
            $ts=(int)$r['TimeStamp'];$a=max($start,$ts);
            $b=min($end,$ts+max(0,(int)($r['Duration']??0)),(int)($rows[$i+1]['TimeStamp']??$end));
            if ($a<$b) $out[]=['A'=>$a,'B'=>$b,'V'=>(float)$v];
        }
        return $out;
    }

    private static function at(array $segments,int $ts): ?float
    {
        foreach ($segments as $s) {
            if ($s['A']>$ts) break;
            if ($s['A']<=$ts&&$ts<$s['B']) return $s['V'];
        }
        return null;
    }

    private static function earliestLatest(array $s,int $a,int $b): array
    {
        $v=[]; $covered=0;
        foreach ($s as $x) {
            if ($x['A']>=$b) break;
            $seconds=min($x['B'],$b)-max($x['A'],$a);
            if ($seconds>0) {$v[]=$x['V'];$covered+=$seconds;}
        }
        return ['CoveredSeconds'=>$covered,'Min'=>$v?min($v):null,'Max'=>$v?max($v):null];
    }

    public static function spikes(array $flow,array $target,array $tank,array $master,int $start,int $end,float $limit,DateTimeZone $tz,array $signals=[]): array
    {
        $runs=[];$run=null;$seconds=0;$covered=0;$peak=null;
        foreach ($flow as $x) {
            $covered+=$x['B']-$x['A'];
            if ($x['V']<=$limit) {
                if ($run!==null) {$runs[]=$run;$run=null;}
                continue;
            }
            if ($run!==null&&$run['B']!==$x['A']) {$runs[]=$run;$run=null;}
            if ($run===null) $run=['A'=>$x['A'],'B'=>$x['B'],'PeakC'=>$x['V'],'PeakAt'=>$x['A']];
            $run['B']=$x['B'];
            if ($x['V']>$run['PeakC']) {$run['PeakC']=$x['V'];$run['PeakAt']=$x['A'];}
            $seconds+=$x['B']-$x['A'];$peak=$peak===null?$x['V']:max($peak,$x['V']);
        }
        if ($run!==null) $runs[]=$run;
        $pairSeconds=0;$overSeconds=0;$maxError=null;$i=0;$j=0;$errors=[];
        while (isset($flow[$i],$target[$j])) {
            $f=$flow[$i];$t=$target[$j];$a=max($f['A'],$t['A']);$b=min($f['B'],$t['B']);
            if ($a<$b) {
                $error=$f['V']-$t['V'];$pairSeconds+=$b-$a;$errors[]=['A'=>$a,'B'=>$b,'V'=>$error];
                if ($error>2) $overSeconds+=$b-$a;
                $maxError=$maxError===null?$error:max($maxError,$error);
            }
            if ($f['B']<=$t['B']) $i++;
            if ($t['B']<=$f['B']) $j++;
        }
        $distribution=self::episodeContext($runs,$flow,$limit,$signals,$tz);
        $comparisons=self::flowContextComparison($flow,$runs,$tank,$signals,$limit);
        $oscillations=self::oscillations($errors,$tz);
        $count=count($runs);$longest=0;
        foreach ($runs as $r) $longest=max($longest,$r['B']-$r['A']);
        usort($runs,static fn($a,$b)=>($b['PeakC']<=>$a['PeakC'])?:($b['A']<=>$a['A']));
        $format=static fn($ts)=>(new DateTimeImmutable('@'.$ts))->setTimezone($tz)->format(DATE_ATOM);
        $episodes=[];
        foreach (array_slice($runs,0,20) as $r) {
            $a=$r['A'];$b=$r['B'];$p=$r['PeakAt'];
            $before=self::at($tank,$a-900);$after=self::at($tank,$b+900);
            $context=self::earliestLatest($tank,$a-900,$b+901);
            $delta=$before!==null&&$after!==null&&$context['CoveredSeconds']>=($b-$a+1801)?round($after-$before,2):null;
            $t=self::at($target,$p);$m=self::at($master,$p);
            $episodes[]=['Start'=>$format($a),'End'=>$format($b),'DurationSeconds'=>$b-$a,'PeakAt'=>$format($p),
                'PeakC'=>round($r['PeakC'],2),'TargetAtPeakC'=>$t,'ErrorAtPeakK'=>$t!==null?round($r['PeakC']-$t,2):null,
                'MasterFlowAtPeakC'=>$m,'TankChangeAroundEpisodeK'=>$delta,
                'TankContext'=>$delta===null?'Unavailable':($delta>=1?'TemperatureRiseObserved':'NoSignificantRiseObserved'),
                'BoundaryCensored'=>$a===$start||$b===$end,'CauseConfirmed'=>false,'SignalsAtPeak'=>array_map(static fn($v)=>self::at($v,$p),$signals)];
        }
        return ['State'=>$covered?'Observed':'Unavailable','LimitFromECLSnapshotC'=>$limit,'CoveredSeconds'=>$covered,
            'AboveLimitSeconds'=>$covered?$seconds:null,'EpisodeCount'=>$count,'LongestEpisodeSeconds'=>$covered?$longest:null,
            'PeakAboveLimitC'=>$peak===null?null:round($peak,2),'PairedSeconds'=>$pairSeconds,'MoreThan2KAboveTargetSeconds'=>$pairSeconds?$overSeconds:null,
            'MaxPairedErrorK'=>$maxError===null?null:round($maxError,2),'AllEpisodeDistribution'=>$distribution,'ContextComparison'=>$comparisons,'OscillationCandidates'=>$oscillations,'Episodes'=>$episodes,'EpisodeDisplayLimit'=>20,
            'Limitation'=>'Archivintervalle; Sollwertgrenze aus ECL-Export, keine unabhängige Sicherheitsgrenze. Speicheranstieg ist nur zeitlicher Zusammenhang, kein Ladenachweis.'];
    }

    /** Count every occurrence, not merely the 20 largest. Peak hour and time spent are different metrics. */
    private static function episodeContext(array $runs,array $flow,float $limit,array $signals,DateTimeZone $tz): array
    {
        $hours=array_fill(0,24,['Peaks'=>0,'AboveLimitSeconds'=>0,'FlowCoveredSeconds'=>0]);
        $hour=static fn(int $t)=>(int)(new DateTimeImmutable('@'.$t))->setTimezone($tz)->format('G');
        $severity=['0–<1K'=>0,'1–<3K'=>0,'3–<5K'=>0,'≥5K'=>0];$duration=['<5min'=>0,'5–<15min'=>0,'15–<30min'=>0,'≥30min'=>0];
        $switches=[];$exposure=[];$associations=[];$peakValues=[];
        foreach ($signals as $key=>$segments) {
            $prev=null;$changes=[];$covered=0;$active=0;
            foreach ($segments as $x) {
                $covered+=$x['B']-$x['A'];
                if ($x['V']===1.0) $active+=$x['B']-$x['A'];
                if ($prev!==null&&$prev['B']===$x['A']&&$prev['V']!==$x['V']) $changes[]=$x['A'];
                $prev=$x;
            }
            $exposure[$key]=['CoveredSeconds'=>$covered];
            if ($key==='Relay5') {
                $runsOn=[];$on=null;
                foreach ($segments as $x) {
                    if ($on!==null&&($x['V']!==1.0||$x['A']!==$on['B'])) {$runsOn[]=$on;$on=null;}
                    if ($x['V']===1.0) {$on=$on??['A'=>$x['A'],'B'=>$x['B']];$on['B']=$x['B'];}
                }
                if ($on!==null) $runsOn[]=$on;
                $fmt=static fn($t)=>(new DateTimeImmutable('@'.$t))->setTimezone($tz)->format(DATE_ATOM);
                $exposure[$key]+=['OutputOnSeconds'=>$covered?$active:null,'OutputOffSeconds'=>$covered?$covered-$active:null,'ObservedOnIntervals'=>$covered?count($runsOn):null,
                    'RecentOnIntervals'=>array_map(static fn($v)=>['Start'=>$fmt($v['A']),'End'=>$fmt($v['B']),'DurationSeconds'=>$v['B']-$v['A']],array_slice($runsOn,-20)),'ChargeConfirmed'=>false];
            }
            if (in_array($key,['HeatingMode','HeatingStatus','DHWMode','DHWStatus','MasterMode','MasterStatus','Relay5'],true)) {
                $switches[$key]=$changes;
                $associations[$key]=['ObservedTransitions'=>count($changes),'EpisodesWithPeakValue'=>0,'EpisodesWithin30MinAfterTransition'=>0,'EpisodesWithin30MinBeforeTransition'=>0];
            }
        }
        foreach ($flow as $x) {
            for ($a=$x['A'];$a<$x['B'];$a=$b) {
                $b=min($x['B'],(intdiv($a,3600)+1)*3600);
                $h=$hour($a);$hours[$h]['FlowCoveredSeconds']+=$b-$a;
                if ($x['V']>$limit) $hours[$h]['AboveLimitSeconds']+=$b-$a;
            }
        }
        foreach ($runs as $r) {
            $p=$r['PeakAt'];$hours[$hour($p)]['Peaks']++;
            $k=$r['PeakC']-$limit;$severity[$k<1?'0–<1K':($k<3?'1–<3K':($k<5?'3–<5K':'≥5K'))]++;
            $m=($r['B']-$r['A'])/60;$duration[$m<5?'<5min':($m<15?'5–<15min':($m<30?'15–<30min':'≥30min'))]++;
            foreach ($signals as $key=>$segments) { $v=self::at($segments,$p); if ($v!==null) $peakValues[$key][]=$v; }
            foreach ($switches as $key=>$changes) {
                if (self::at($signals[$key],$p)!==null) $associations[$key]['EpisodesWithPeakValue']++;
                $before=false;$after=false;
                foreach ($changes as $ts) {
                    if ($ts<$r['A']-1800) continue;
                    if ($ts>$r['A']+1800) break;
                    if ($ts<=$r['A']) $after=true; else $before=true;
                }
                if ($after) $associations[$key]['EpisodesWithin30MinAfterTransition']++;
                if ($before) $associations[$key]['EpisodesWithin30MinBeforeTransition']++;
            }
        }
        $peakSummary=[];
        foreach ($signals as $key=>$unused) {
            $values=$peakValues[$key]??[];$n=count($values);
            $peakSummary[$key]=['PairedPeaks'=>$n,'Min'=>$n?min($values):null,'Max'=>$n?max($values):null,'Mean'=>$n?round(array_sum($values)/$n,2):null];
            if ($key==='Relay5') $peakSummary[$key]['OutputOnAtPeaks']=$n?count(array_filter($values,static fn($v)=>$v===1.0)):null;
        }
        return ['PeakSignalSummary'=>$peakSummary,'PeakHourLocal'=>$hours,'SeverityAboveLimit'=>$severity,'Duration'=>$duration,'SignalExposure'=>$exposure,'ModeTransitionAssociations'=>$associations,
            'Limitation'=>'Stunden nach lokaler Zeit; Spitzen nach Spitzenzeit, Dauer nach tatsächlichem Intervall. Wechsel nur an lückenlos belegter Grenze; ±30 min zum Episodenbeginn, keine Kausalität. Unbelegte Signale bedeuten unbekannt, nicht aus.'];
    }

    /** Compare spike exposure against ALL simultaneous covered time, not just
     * peaks. Sparse or unobserved states remain unknown. No causal inference. */
    private static function flowContextComparison(array $flow,array $runs,array $tank,array $signals,float $limit): array
    {
        $covered=array_sum(array_map(static fn($v)=>$v['B']-$v['A'],$flow));
        $groups=[];
        $categories=[
            'Relay5'=>static fn($v)=>$v===1.0?'On':'Off',
            'Relay1'=>static fn($v)=>$v===1.0?'On':'Off',
            'Relay2'=>static fn($v)=>$v===1.0?'On':'Off',
            'M1Position'=>static fn($v)=>$v<25?'0–<25%':($v<50?'25–<50%':($v<75?'50–<75%':'75–100%')),
            'M2Position'=>static fn($v)=>$v<25?'0–<25%':($v<50?'25–<50%':($v<75?'50–<75%':'75–100%'))
        ];
        foreach ($categories as $key=>$category) {
            $segments=$signals[$key]??[];$paired=0;$groups[$key]=['PairedSeconds'=>0,'FlowCoveragePercent'=>null,'States'=>[]];
            $i=0;$j=0;
            while (isset($flow[$i],$segments[$j])) {
                $f=$flow[$i];$s=$segments[$j];$a=max($f['A'],$s['A']);$b=min($f['B'],$s['B']);
                if ($a<$b) {
                    $dt=$b-$a;$state=$category($s['V']);$paired+=$dt;
                    $v=$groups[$key]['States'][$state]??['CoveredSeconds'=>0,'AboveLimitSeconds'=>0,'FlowSum'=>0.0];
                    $v['CoveredSeconds']+=$dt;$v['AboveLimitSeconds']+=$f['V']>$limit?$dt:0;$v['FlowSum']+=$f['V']*$dt;
                    $groups[$key]['States'][$state]=$v;
                }
                if ($f['B']<=$s['B']) $i++;
                if ($s['B']<=$f['B']) $j++;
            }
            $groups[$key]['PairedSeconds']=$paired;
            $groups[$key]['FlowCoveragePercent']=$covered?round(100*$paired/$covered,2):null;
            $groups[$key]['EvidenceState']=$paired===0?'Unavailable':($paired<3600||$paired<0.5*$covered?'LimitedCoverage':'Observed');
            foreach ($groups[$key]['States'] as &$v) {
                $v['AboveLimitPercent']=round(100*$v['AboveLimitSeconds']/$v['CoveredSeconds'],2);
                $v['MeanFlowC']=round($v['FlowSum']/$v['CoveredSeconds'],2);unset($v['FlowSum']);
                $v['SufficientExposure']=$v['CoveredSeconds']>=3600;
            }
            unset($v);
        }
        // Joint exposure: compare the same M2 position bands with P5 on/off.
        // Match all three intervals; missing signals never count as "off".
        $m2=$signals['M2Position']??[];$p5=$signals['Relay5']??[];
        $joint=['PairedSeconds'=>0,'FlowCoveragePercent'=>null,'States'=>[],'EvidenceState'=>'Unavailable','CauseConfirmed'=>false];
        $i=0;$j=0;$k=0;
        while (isset($flow[$i],$m2[$j],$p5[$k])) {
            $f=$flow[$i];$m=$m2[$j];$p=$p5[$k];
            $a=max($f['A'],$m['A'],$p['A']);$b=min($f['B'],$m['B'],$p['B']);
            if ($a<$b&&in_array($p['V'],[0.0,1.0],true)) {
                $dt=$b-$a;$joint['PairedSeconds']+=$dt;
                $band=$categories['M2Position']($m['V']);$state=$p['V']===1.0?'P5 on':'P5 off';
                $v=$joint['States'][$band][$state]??['CoveredSeconds'=>0,'AboveLimitSeconds'=>0,'FlowSum'=>0.0];
                $v['CoveredSeconds']+=$dt;$v['AboveLimitSeconds']+=$f['V']>$limit?$dt:0;$v['FlowSum']+=$f['V']*$dt;
                $joint['States'][$band][$state]=$v;
            }
            if ($f['B']===$b) $i++;
            if ($m['B']===$b) $j++;
            if ($p['B']===$b) $k++;
        }
        foreach ($joint['States'] as &$band) foreach ($band as &$v) {
            $v['AboveLimitPercent']=round(100*$v['AboveLimitSeconds']/$v['CoveredSeconds'],2);
            $v['MeanFlowC']=round($v['FlowSum']/$v['CoveredSeconds'],2);unset($v['FlowSum']);
            $v['SufficientExposure']=$v['CoveredSeconds']>=3600;
        }
        unset($band,$v);
        $joint['FlowCoveragePercent']=$covered?round(100*$joint['PairedSeconds']/$covered,2):null;
        $joint['EvidenceState']=$joint['PairedSeconds']===0?'Unavailable':($joint['PairedSeconds']<3600||$joint['PairedSeconds']<0.5*$covered?'LimitedCoverage':'Observed');
        $joint['Limitation']='Zeitgleich belegte FBH-Vorlaufwerte, geschätzte M2-Position und P5-Reglerausgang; kein belegter Pumpenlauf oder Ladezustand.';
        // All episodes, including those outside the display's highest 20.
        $rise=0;$noRise=0;$unknown=0;
        foreach ($runs as $r) {
            $a=$r['A']-900;$b=$r['B']+900;
            $first=self::at($tank,$a);$last=self::at($tank,$b);
            $context=self::earliestLatest($tank,$a,$b+1);
            if ($first===null||$last===null||$context['CoveredSeconds']<($b-$a+1)) {$unknown++;continue;}
            if ($last-$first>=1.0) $rise++;else $noRise++;
        }
        return ['SignalComparisons'=>$groups,'JointM2Relay5'=>$joint,'TankEpisodeContext'=>['EpisodesWithRiseAtLeast1K'=>$rise,'EpisodesWithoutSignificantRise'=>$noRise,'EpisodesWithoutCoverage'=>$unknown,'TotalEpisodes'=>count($runs)],
            'CauseConfirmed'=>false,'Limitation'=>'Vergleich belegter Zeitanteile mit und ohne Vorlaufüberschreitung. Relais melden Ausgänge, M1/M2 geschätzte Positionen; Speicheranstieg und zeitliche Nähe sind kein Lade- oder Ursachennachweis. Kurze Abdeckung nicht verallgemeinern.'];
    }

    /** Repeating positive/negative 2 K residual excursions; gaps reset the sequence. */
    public static function oscillations(array $errors,DateTimeZone $tz): array
    {
        $patterns=[];$sequence=[];$previousEnd=null;$lastSign=0;$count=0;$covered=0;
        $flush=static function() use (&$patterns,&$sequence,&$count,$tz): void {
            if (count($sequence)>=6) {
                $count++;$gaps=[];
                for ($i=1;$i<count($sequence);$i++) $gaps[]=($sequence[$i]['At']-$sequence[$i-1]['At'])/60;
                if (count($patterns)<20) $patterns[]=['Start'=>(new DateTimeImmutable('@'.$sequence[0]['At']))->setTimezone($tz)->format(DATE_ATOM),
                    'End'=>(new DateTimeImmutable('@'.$sequence[count($sequence)-1]['At']))->setTimezone($tz)->format(DATE_ATOM),
                    'AlternatingExcursions'=>count($sequence),'MeanMinutesBetweenExcursions'=>round(array_sum($gaps)/count($gaps),1)];
            }
            $sequence=[];
        };
        foreach ($errors as $x) {
            $covered+=$x['B']-$x['A'];
            if ($previousEnd!==null&&$previousEnd!==$x['A']) {$flush();$lastSign=0;}
            $previousEnd=$x['B'];
            $sign=$x['V']>=2?1:($x['V']<=-2?-1:0);
            if ($sequence&&$x['A']-end($sequence)['At']>1800) {$flush();$lastSign=0;}
            if ($sign===0||$sign===$lastSign) continue;
            $lastSign=$sign;
            if ($sequence) {
                $gap=$x['A']-end($sequence)['At'];
                if ($gap<120||$gap>1800||end($sequence)['Sign']===$sign) $flush();
            }
            $sequence[]=['At'=>$x['A'],'Sign'=>$sign];
        }
        $flush();
        return ['State'=>$covered?'Observed':'Unavailable','PairedSeconds'=>$covered,'PatternCount'=>$count,'Patterns'=>$patterns,
            'Limitation'=>'Mindestens sechs alternierende Ist-Soll-Abweichungen von ±2 K, Beginn im Abstand 2–30 Minuten, lückenlose Archive. Heuristischer Prüfhinweis, kein Nachweis einer instabilen Regelung oder eines Defekts.'];
    }

    /** Total-station counter: difference of recorded boundary values, never power integration. */
    public static function counter(array $rows,int $start,int $end): array
    {
        $segments=self::intervals($rows,$start,$end,0,1000000000);
        $samples=[];
        foreach ($rows as $r) {
            $ts=(int)$r['TimeStamp'];$v=$r['Value']??null;
            if ($ts>=$start&&$ts<=$end) {
                $value=is_numeric($v)&&is_finite((float)$v)&&$v>=0&&$v<=1000000000?(float)$v:null;
                if (array_key_exists($ts,$samples)&&$samples[$ts]!==$value) $value=null;
                $samples[$ts]=$value;
            }
        }
        ksort($samples);
        return ['Segments'=>$segments,'Samples'=>$samples];
    }

    public static function counterWindow(array $counter,int $a,int $b): array
    {
        $covered=0;$first=null;$last=null;$reset=false;$invalid=false;
        foreach ($counter['Segments']??[] as $s) {
            if ($s['A']>=$b) break;
            $seconds=min($s['B'],$b)-max($s['A'],$a);
            if ($seconds<=0) continue;
            if ($first===null) $first=$s['V'];
            if ($last!==null&&$s['V']<$last-0.000001) $reset=true;
            $last=$s['V'];$covered+=$seconds;
        }
        // Reject even zero-duration invalid readings or counter corrections.
        $prev=$first;
        foreach ($counter['Samples']??[] as $ts=>$v) {
            if ($ts<$a) continue;
            if ($ts>$b) break;
            if ($v===null) {$invalid=true;continue;}
            if ($prev!==null&&$v<$prev-0.000001) $reset=true;
            $prev=$v;
        }
        // An exact reading at the right boundary belongs to the ending period.
        if (array_key_exists($b,$counter['Samples']??[])) {
            $v=$counter['Samples'][$b];if ($v===null) $invalid=true;
            elseif ($last!==null) {if ($v<$last-0.000001) $reset=true;$last=$v;}
        }
        $duration=max(0,$b-$a);
        $state=$invalid?'InvalidReading':($reset?'CounterResetOrCorrection':($duration>0&&$covered===$duration&&$first!==null&&$last!==null?'RecordedDelta':'InsufficientCoverage'));
        return ['Start'=>$a,'End'=>$b,'CoveragePercent'=>round(100*$covered/max(1,$duration),1),
            'State'=>$state,'EnergyKWh'=>$state==='RecordedDelta'?round(max(0,$last-$first),3):null];
    }

    public static function calendarEnergy(array $counter,int $start,int $end,DateTimeZone $tz): array
    {
        $daily=[];$hourly=[];$d=(new DateTimeImmutable('@'.$start))->setTimezone($tz)->setTime(0,0);
        while ($d->getTimestamp()<$end) {
            $next=$d->modify('+1 day');$a=max($start,$d->getTimestamp());$b=min($end,$next->getTimestamp());
            if ($a<$b) $daily[]=['Date'=>$d->format('Y-m-d'),'Partial'=>$a!==$d->getTimestamp()||$b!==$next->getTimestamp()]+self::counterWindow($counter,$a,$b);
            $d=$next;
        }
        $h=max($start,(intdiv($end,3600)-24)*3600);
        while ($h<$end) {
            $b=min($end,(intdiv($h,3600)+1)*3600);
            $hourly[]=['At'=>(new DateTimeImmutable('@'.$h))->setTimezone($tz)->format(DATE_ATOM),'Partial'=>$b-$h!==3600]+self::counterWindow($counter,$h,$b);
            $h=$b;
        }
        return ['Scope'=>'Fernwärme Gesamtstation inkl. Warmwasser und weiterer Teilkreise; keine FBH-Energie.',
            'Method'=>'Differenz belegter Zählerstände an Periodengrenzen; protokollierte Zähleränderungen, keine unterstellte gleichmäßige Leistung; archivierte Dauer ist kein Nachweis unterbrechungsfreier Zählerkommunikation.',
            'Period'=>self::counterWindow($counter,$start,$end),'Daily'=>$daily,'RecentHourly'=>$hourly];
    }

    public static function demand(array $roomBins,int $expected): array
    {
        if ($expected<1||count($roomBins)!==$expected) return [];
        $out=[];
        foreach (reset($roomBins) as $k=>$unused) {
            $values=[];
            foreach ($roomBins as $bins) if (isset($bins[$k])) $values[]=$bins[$k];
            if (count($values)!==$expected) continue;
            $out[$k]=['Mean'=>(float)(array_sum($values)/$expected),'Zero'=>count(array_filter($values,static fn($v)=>$v<=0.01)),
                'Max'=>max($values),'AllZero'=>max($values)<=0.01];
        }
        return $out;
    }

    private static function energyGroup(array $rows): array
    {
        $energy=array_column($rows,'Energy');$energy=array_values(array_filter($energy,static fn($v)=>$v!==null));
        return ['Hours'=>count($rows),'EnergyCoveredHours'=>count($energy),'RecordedStationEnergyKWh'=>$energy?round(array_sum($energy),3):null,
            'MeanStationKWhPerCoveredHour'=>$energy?round(array_sum($energy)/count($energy),3):null];
    }

    public static function associations(array $demand,int $expected,array $weather,array $flow,array $pump,array $tank,array $counter,int $start): array
    {
        $groups=['AllNoDemand'=>[],'MeanBelow5Percent'=>[],'MeanAtLeast5Percent'=>[]];
        $water=['TankRising'=>[],'TankNotRising'=>[]];$bands=[];$noDemandWarm=0;$pumpPairs=0;$noDemand=0;
        foreach ($demand as $k=>$d) {
            $e=self::counterWindow($counter,$start+$k*3600,$start+($k+1)*3600)['EnergyKWh'];
            $record=['Energy'=>$e];
            $group=$d['AllZero']?'AllNoDemand':($d['Mean']<5?'MeanBelow5Percent':'MeanAtLeast5Percent');
            $groups[$group][]=$record;
            if ($d['AllZero']) {
                $noDemand++;
                if (isset($flow[$k],$pump[$k])) {
                    $pumpPairs++;
                    if ($flow[$k]>=30&&$pump[$k]>=0.999) $noDemandWarm++;
                }
            }
            if (isset($weather[$k])) {
                $band=(int)floor($weather[$k]/5)*5;
                $bands[$band][]=['Energy'=>$e,'Demand'=>$d['Mean'],'Max'=>$d['Max'],'AllZero'=>$d['AllZero'],'Flow'=>$flow[$k]??null];
            }
        }
        // Tank rise is an association of adjacent hourly means, not a confirmed charge signal.
        foreach ($tank as $k=>$v) {
            if (!isset($tank[$k+1])) continue;
            $e=self::counterWindow($counter,$start+$k*3600,$start+($k+1)*3600)['EnergyKWh'];
            $water[$tank[$k+1]-$v>=1?'TankRising':'TankNotRising'][]=['Energy'=>$e];
        }
        foreach ($groups as &$g) $g=self::energyGroup($g);unset($g);
        foreach ($water as &$g) $g=self::energyGroup($g);unset($g);
        ksort($bands);$out=[];
        foreach ($bands as $lo=>$v) {
            $flows=array_values(array_filter(array_column($v,'Flow'),static fn($x)=>$x!==null));
            $out[]=['OutdoorFromC'=>$lo,'OutdoorBelowC'=>$lo+5,'MeanDemandPercent'=>round(array_sum(array_column($v,'Demand'))/count($v),2),
                'MaxRoomDemandPercent'=>round(max(array_column($v,'Max')),2),'AllNoDemandHours'=>count(array_filter($v,static fn($x)=>$x['AllZero'])),
                'MeanFlowC'=>$flows?round(array_sum($flows)/count($flows),2):null]+self::energyGroup($v);
        }
        return ['ExpectedFloorRooms'=>$expected,'AllRoomPairedHours'=>count($demand),'AllNoDemandHours'=>$noDemand,
            'NoDemandWithFlowAndPumpCoveredHours'=>$pumpPairs,'NoDemandWarmFlowPumpOnHours'=>$pumpPairs?$noDemandWarm:null,
            'DemandGroups'=>$groups,'WaterTemperatureAssociation'=>$water,'OutdoorBands'=>$out,
            'Limitation'=>'Alle erfassten FBH-Stellgrößen gleichzeitig; 0 % ist kein Ventilfeedback. Keine Zuordnung des Stationsverbrauchs zur FBH oder zum Warmwasser.'];
    }

    public static function scheduleEvidence(array $audit,array $points,array $profile,array $candidates,DateTimeImmutable $now): array
    {
        $last=null;$mode=null;
        $roomPoints=array_values(array_filter($points,static fn($p)=>$p['Room']===$profile['Room']));
        usort($roomPoints,static fn($a,$b)=>($a['Day']<=>$b['Day'])?:strcmp($a['Time'],$b['Time']));
        $modes=array_unique(array_column($roomPoints,'Mode'));
        $constant=($audit['LiveEvent']['State']??'')==='Imported'&&count($modes)===1;
        $transitions=[];
        foreach ($roomPoints as $i=>$p) {
            $prev=$roomPoints[($i+count($roomPoints)-1)%count($roomPoints)];
            if ($p['Mode']!==$prev['Mode']||($i===0&&!$constant&&count($modes)===1)) $transitions[]=$p;
        }
        foreach ($transitions as $p) {
            $days=((int)$now->format('N')-(int)$p['Day']+7)%7;
            [$h,$m]=array_map('intval',explode(':',$p['Time']));
            $at=$now->modify('-'.$days.' days')->setTime($h,$m,0);
            if ($at>$now) $at=$at->modify('-7 days');
            if ($last===null||$at>$last) {$last=$at;$mode=$p['Mode'];}
        }
        $lastTs=$last?->getTimestamp();$updated=$audit['StatusUpdatedAt']??null;$state=$audit['State']??'Unavailable';
        $eventLast=$audit['LiveEvent']['LastRun']??null;$eventNext=$audit['LiveEvent']['NextRun']??null;
        $other=$audit['OtherModeCandidates']??[];
        $modeMatches=count($other)===1&&isset($other[0]['CurrentValue'])&&([1=>'Comfort',2=>'Standby',3=>'Eco'][(int)$other[0]['CurrentValue']]??null)===($audit['ActualMode']??null);
        $modeUpdated=$modeMatches?(int)($other[0]['Updated']??0):null;
        $button=array_values($candidates['sollwerttaster']??[]);
        $buttonAfter=false;
        foreach ($button as $b) if ($lastTs!==null&&(int)($b['Updated']??0)>$lastTs&&(int)$b['Updated']<=$now->getTimestamp()) $buttonAfter=true;
        $classification='NoMismatch';
        if ($constant) {
            $classification=$state==='LiveScheduleStatusMismatch'?'ConstantPlanDiffers':(in_array($state,['Consistent','DraftDiffersFromLive'],true)?'ConstantPlanMatches':'ReviewScheduleAvailability');
            $mode=reset($modes);
        } elseif ($state==='LiveScheduleStatusMismatch') {
            if ($lastTs===null||!$updated) $classification='InsufficientEvidence';
            elseif ($now->getTimestamp()-$lastTs<300) $classification='RecentScheduledPointAwaitingFeedback';
            elseif (is_int($eventLast)&&$eventLast>0&&$eventLast<$lastTs) $classification='RecordedEventRunPredatesExpectedPoint';
            elseif ($updated<$lastTs) {
                if ($modeUpdated!==null&&$modeUpdated>$lastTs) $classification='StatusOlderThanPointOtherModeNewer';
                elseif (is_int($eventLast)&&$eventLast>=$lastTs) $classification='EventRunReportedButStatusPredatesPoint';
                else $classification='StatusPredatesExpectedPoint';
            } elseif ($modeUpdated!==null&&$modeUpdated>$lastTs) $classification='LaterModeFeedbackObserved';
            else $classification='StatusUpdatedAfterPointButDisagrees';
        } elseif ($state!=='Consistent') $classification='ReviewScheduleAvailability';
        $assessment=$constant?($state==='LiveScheduleStatusMismatch'?'ConstantPlanStatusDifference':'NoRecurringTransitionExpected'):
            ($state==='LiveScheduleStatusMismatch'?($classification==='RecentScheduledPointAwaitingFeedback'?'AwaitingFeedback':'TransitionReview'):'NoLiveTransitionMismatch');
        return ['Classification'=>$classification,'Assessment'=>$assessment,'ScheduleFailureConfirmed'=>false,'ConstantWeeklyPlan'=>$constant,'DistinctScheduledModes'=>count($modes),'WeeklyModeTransitions'=>count($transitions),'LastExpectedPointAt'=>$last?->format(DATE_ATOM),'LastExpectedMode'=>$mode,
            'StatusUpdatedAt'=>$updated,'EventLastRun'=>$eventLast,'EventNextRun'=>$eventNext,'LastActionID'=>$audit['LiveEvent']['LastActionID']??null,'OtherModeMatchesStoredStatus'=>$modeMatches,'OtherModeUpdatedAt'=>$modeUpdated,
            'SetpointButtonUpdatedAfterPoint'=>$buttonAfter,'ManualOverrideConfirmed'=>false,
            'Limitation'=>'Zeitstempel und Zustände sind Indizien; ohne nachgewiesenen Befehlsursprung keine sichere Unterscheidung zwischen manueller Übersteuerung und Ereignis-/Statusproblem.'];
    }

    public static function study(array $stored,array $current,DateTimeZone $tz): array
    {
        $day=(new DateTimeImmutable('@'.$current['End']))->setTimezone($tz)->format('Y-m-d');
        foreach ($stored as $k=>$v) if (!is_array($v)||!isset($v['End'],$v['Start'],$v['Signature'])||$v['End']<$current['End']-56*86400||$v['End']>$current['End']) unset($stored[$k]);
        $stored[$day]=$current;ksort($stored);
        $candidates=array_values($stored);usort($candidates,static fn($a,$b)=>$b['End']<=>$a['End']);
        $selected=[];$before=$current['End']+1;
        foreach ($candidates as $v) {
            if ($v['Signature']!==$current['Signature']||$v['End']>$before||$v['End']-$v['Start']<7*86400||empty($v['CoverageOK'])) continue;
            $selected[]=$v;$before=$v['Start'];if (count($selected)>=4) break;
        }
        $qualified=count($selected)>=2;
        $shared=null;
        foreach ($selected as $v) {
            $bands=[];
            foreach ($v['WeatherBands']??[] as $band) if (($band['Hours']??0)>=24) $bands[(string)$band['OutdoorFromC']]=true;
            $shared=$shared===null?$bands:array_intersect_key($shared,$bands);
        }
        $lowDemand=$qualified&&count($shared??[])>0&&count(array_filter($selected,static fn($v)=>!empty($v['LowDemandEvidence'])&&!empty($v['ComfortEvidence'])))===count($selected);
        $state=$lowDemand?'ManualReviewCandidate':($qualified?'ObserveMixedEvidence':'CollectIndependentWeeks');
        return ['Stored'=>$stored,'Report'=>['State'=>$state,'IndependentCoveredWeeks'=>count($selected),'Weeks'=>$selected,'SharedOutdoorBandsFromC'=>array_keys($shared??[]),
            'Recommendation'=>$lowDemand?'Heizkurve fachlich auf vorsichtige Optimierung prüfen; Komfort, Schutz und kalte Wetterlagen vor einem Versuch verifizieren.':($qualified?'Keine pauschale Heizkurvenänderung ableitbar. Unterschiede zwischen Räumen und Wetterlagen prüfen.':'Mindestens zwei getrennte, ausreichend belegte Sieben-Tage-Fenster unter gleicher Zuordnung und Planung sammeln.'),
            'CounterfactualValidated'=>false,'Limitation'=>'Vergleich unter gleicher gespeicherter Zuordnung und Planung, nicht unter verifiziert identischen Live-ECL-Einstellungen. Keine Bodentemperaturmessung.','WriteEnabled'=>false]];
    }
}

