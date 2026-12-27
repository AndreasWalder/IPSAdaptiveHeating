<?php
declare(strict_types=1);
require_once __DIR__.'/PlantDiagnostics.php';
require_once __DIR__.'/HafnertecAFD.php';

/** Read-only, bounded reconstruction using archived successful AFD sequence changes. */
final class IPSAHAFDArchive
{
    private const REQUIRED=['fireRoomTemperature','burnOffStateRaw','snapshot_sequence','snapshot_valid','snapshot_lastAttemptOk'];
    private const NUMERIC=['fireRoomTemperature'=>[-50,1500],'burnOffStateRaw'=>[0,255],
        'snapshot_valid'=>[0,1],'snapshot_lastAttemptOk'=>[0,1]];
    private const OFFSETS=[0,1,2,4,6,8];
    private const MAX_EPISODES=24;
    private const MAX_ROWS=60*1000;

    public static function phase(int $code): string
    {
        // Same protocol grouping as ESP32 AFD 0.3.0; unknown/special states break observation.
        if ($code===1||($code>=3&&$code<=9)) return 'ignition';
        if ($code===2||$code===33) return 'idle';
        if ($code===10) return 'no_ignition';
        if (($code>=11&&$code<=13)||($code>=15&&$code<=24)) return 'burning';
        if ($code>=25&&$code<=28) return 'closing';
        if ($code===29) return 'glow';
        if ($code===30) return 'ended';
        if ($code===14||$code===31||$code===32||($code>=34&&$code<=40)) return 'transition';
        if ($code>=101&&$code<=110) return 'special';
        return $code===127?'fault':'unknown';
    }

    /** Source fingerprint declines to reuse an archive when a different snapshot or room mapping is selected. */
    public static function signature(array $afd,array $profiles,string $context='',?array $relations=null): string
    {
        $rooms=[];$relations=$relations??IPSAHHafnertecAFD::DEFAULT_RELATIONS;
        foreach ($profiles as $p) if (isset($relations[$p['Room']??'']))
            $rooms[$p['Room']]=(int)($p['SensorID']??0);
        ksort($rooms);
        return hash('sha256',serialize(['v34',$afd['SourceID']??0,$afd['ArchiveRecommendation']??[],$afd['SourceIDs']??[],
            $afd['Meta']['version']??null,$afd['Meta']['pollIntervalSeconds']??null,$rooms,$relations,$context]));
    }

    /** Check existing archive states, do not enable anything. Prefer the successful scalar topic;
     * if it is not logged, a logged decoded measurement may be used, still gated by sequence and validity.
     */
    public static function sources(array $afd,callable $check): array
    {
        $result=[];
        foreach ($afd['ArchiveRecommendation']??[] as $key=>$id) {
            if ($key==='operationCycles'&&(int)$id!==(int)($afd['ArchiveSourceIDs']['operationCycles']??0)) continue;
            $log=$check((int)$id);
            $result[$key]=$log+['RecommendedID'=>(int)$id,'Required'=>in_array($key,self::REQUIRED,true),'Source'=>'recommended'];
            if (in_array($key,['fireRoomTemperature','burnOffStateRaw'],true)&&$log['State']!=='Enabled') {
                $fallback=(int)($afd['SourceIDs'][$key]??0);
                if ($fallback>1&&$fallback!==(int)$id) {
                    $alt=$check($fallback);
                    if ($alt['State']==='Enabled') $result[$key]=$alt+['RecommendedID'=>(int)$id,'RecommendedState'=>$log['State'],'Required'=>true,'Source'=>'decoded_snapshot_fallback'];
                }
            }
        }
        foreach (self::REQUIRED as $key) if (!isset($result[$key])) $result[$key]=['VariableID'=>0,'ArchiveID'=>null,'State'=>'NotConfigured','Required'=>true,'Source'=>'missing'];
        return $result;
    }

    public static function readHistories(array $sources,callable $load): array
    {
        $data=[];
        foreach (array_merge(self::REQUIRED,['operationCycles']) as $key) {
            $log=$sources[$key]??[];
            if (($log['State']??null)!=='Enabled') continue;
            try {
                $h=$load((int)$log['ArchiveID'],(int)$log['VariableID']);
                if (!is_array($h)||empty($h['QueryComplete'])||count($h['Rows']??[])>self::MAX_ROWS) continue;
                $data[$key]=$h['Rows'];
            } catch (Throwable $e) { /* unavailable, never pretend zero observations */ }
        }
        return $data;
    }

    /** Conservative budget for all simultaneously retained raw rows, interval rows and
     * derived sequence samples. Leave 16 MiB for the remainder of the heating report.
     * The global PHP limit is never changed. */
    public static function memoryBudget(string $configuredLimit,int $allocated): array
    {
        $limit=trim($configuredLimit);
        if ($limit==='-1') $bytes=null;
        elseif (preg_match('/^(\d+)\s*([KMG]?)$/iD',$limit,$m)) {
            $factor=match(strtoupper($m[2])){'K'=>1024,'M'=>1024*1024,'G'=>1024*1024*1024,default=>1};
            $bytes=(int)min(PHP_INT_MAX,(float)$m[1]*$factor);
        } else $bytes=64*1024*1024; // conservative fallback for an unknown format
        $reserve=16*1024*1024;
        $rowBudget=$bytes===null?self::MAX_ROWS:min(self::MAX_ROWS,intdiv(max(0,$bytes-$allocated-$reserve),2048));
        return ['LimitBytes'=>$bytes,'AllocatedBytes'=>$allocated,'ReservedBytes'=>$reserve,'MaxTotalRows'=>$rowBudget];
    }

    /** Try the original window first; retry only on a proven budget limit, not a
     * missing or faulty archive. Every accepted series covers the same query window.
     * A rejected attempt releases all of its rows before the next attempt. */
    public static function boundedHistories(array $sources,callable $load,int $requestedStart,int $end,int $budget): array
    {
        $starts=array_values(array_unique(array_map(static fn($seconds)=>max($requestedStart,$end-$seconds),[$end-$requestedStart,7*24*3600,3*24*3600,24*3600,6*3600])));
        $attempts=[];
        if ($budget<1||$end<=$requestedStart) return ['Data'=>[],'Start'=>$requestedStart,'Rows'=>0,'State'=>'MemoryBudgetExceeded','Attempts'=>[]];
        foreach ($starts as $start) {
            $data=[];$rows=0;$exceeded=false;$missing=[];
            foreach (array_merge(self::REQUIRED,['operationCycles']) as $key) {
                $log=$sources[$key]??[];
                if (($log['State']??null)!=='Enabled') {if(in_array($key,self::REQUIRED,true))$missing[]=$key;continue;}
                $remaining=$budget-$rows;
                if ($remaining<1) {$exceeded=true;break;}
                try {$h=$load((int)$log['ArchiveID'],(int)$log['VariableID'],$start,$remaining);}
                catch(Throwable $e){$h=null;}
                if (!empty($h['RowBudgetExceeded'])||count($h['Rows']??[])>$remaining) {$exceeded=true;unset($h);break;}
                if (!is_array($h)||empty($h['QueryComplete'])) {if(in_array($key,self::REQUIRED,true))$missing[]=$key;unset($h);continue;}
                $data[$key]=$h['Rows'];$rows+=count($h['Rows']);unset($h);
            }
            $attempts[]=['Start'=>$start,'Rows'=>$rows,'BudgetExceeded'=>$exceeded,'MissingSeries'=>$missing];
            if (!$exceeded) return ['Data'=>$data,'Start'=>$start,'Rows'=>$rows,'State'=>$missing?'IncompleteArchive':($start===$requestedStart?'RequestedWindow':'ReducedWindow'),'Attempts'=>$attempts];
            unset($data);
        }
        // Never reconstruct from arbitrarily truncated individual signal histories.
        return ['Data'=>[],'Start'=>$requestedStart,'Rows'=>0,'State'=>'MemoryBudgetExceeded','Attempts'=>$attempts];
    }

    private static function segments(array $rows,int $start,int $end,float $low,float $high): array
    {
        // Convert only the scalar currently being inspected. Do not copy every archive row.
        return IPSAHPlantDiagnostics::intervals($rows,$start,$end,$low,$high,true);
    }

    private static function at(array $segments,int $ts): ?float
    {
        $lo=0;$hi=count($segments)-1;
        while ($lo<=$hi) {
            $mid=intdiv($lo+$hi,2);$s=$segments[$mid];
            if ($ts<$s['A']) $hi=$mid-1;
            elseif ($ts>=$s['B']) $lo=$mid+1;
            else return (float)$s['V'];
        }
        return null;
    }

    /** All archived seconds between successful frames must remain valid. */
    private static function validBetween(array $segments,int $a,int $b): bool
    {
        $lo=0;$hi=count($segments)-1;
        while ($lo<=$hi) {
            $m=intdiv($lo+$hi,2);
            if ($segments[$m]['B']<=$a) $lo=$m+1; else $hi=$m-1;
        }
        for ($i=$lo;isset($segments[$i])&&$a<$b;$i++) {
            $s=$segments[$i];if ($s['A']>$a||$s['V']!==1.0) return false;
            $a=min($b,$s['B']);
        }
        return $a===$b;
    }

    private static function date(int $ts,DateTimeZone $tz): DateTimeImmutable
    { return (new DateTimeImmutable('@'.$ts))->setTimezone($tz); }

    /** Monotonic counter observations, independent of phase reconstruction.
     * Timestamp is receipt of a changed counter, not ignition. Jumps and resets
     * are explicit; no allocation of cycles to intervening unobserved days.
     */
    public static function cycleCounter(array $rows,int $start,int $end,DateTimeZone $tz): array
    {
        $points=[];
        foreach ($rows as $r) {
            $t=(int)($r['TimeStamp']??0);$v=$r['Value']??null;
            if ($t<=0||$t>$end) continue;
            $value=is_numeric($v)&&is_finite((float)$v)&&$v>=0&&$v<=2147483647&&(float)(int)$v===(float)$v?(int)$v:null;
            if (isset($points[$t])&&$points[$t]['Value']!==$value) $value=null;
            $points[$t]=['Value'=>$value,'Until'=>$t+max(0,(int)($r['Duration']??0))];
        }
        ksort($points);$previous=null;$events=[];$intervals=[];$last=null;
        foreach ($points as $t=>$p) {
            $v=$p['Value'];
            if ($v===null) {$previous=null;$last=null;continue;}
            if ($previous!==null&&$t>$previous['At']) {
                // A valid held counter value is evidence until the recorded duration ends.
                $a=max($start,$previous['At']);$b=min($end,$previous['Until'],$t);
                if ($b>$a) $intervals[]=['A'=>$a,'B'=>$b];
                if ($v!==$previous['Value']&&$t>=$start) $events[]=['At'=>$t,'PreviousAt'=>$previous['At'],'Delta'=>$v-$previous['Value']];
            }
            $previous=['At'=>$t,'Value'=>$v,'Until'=>$p['Until']];$last=$previous;
        }
        if ($last!==null) {
            $a=max($start,$last['At']);$b=min($end,$last['Until']);
            if ($b>$a) $intervals[]=['A'=>$a,'B'=>$b];
        }
        $period=static function(int $a,int $b) use($events,$intervals): array {
            $n=0;$single=0;$jumps=0;$resets=0;$seconds=0;$lastAt=null;
            foreach ($intervals as $i) $seconds+=max(0,min($b,$i['B'])-max($a,$i['A']));
            foreach ($events as $e) {
                if ($e['At']<$a||$e['At']>$b) continue;
                $d=$e['Delta'];
                if ($d>0) {$n+=$d;$lastAt=$e['At'];if($d===1)$single++;else $jumps++;}
                else $resets++;
            }
            return ['ObservedIncrements'=>$seconds||$n||$resets?$n:null,'SingleIncrementEvents'=>$single,'JumpEvents'=>$jumps,'ResetEvents'=>$resets,
                'CounterCoveredSeconds'=>$seconds,'LatestIncreaseAt'=>$lastAt,'ExactBurnCountConfirmed'=>false];
        };
        $today=self::date($end,$tz)->setTime(0,0);
        $daily=[];
        for ($d=self::date($start,$tz)->setTime(0,0);$d->getTimestamp()<=$end;$d=$d->modify('+1 day')) {
            // Period excludes next midnight, so a change belongs to only one calendar day.
            $daily[]=['Date'=>$d->format('Y-m-d')]+$period($d->getTimestamp(),min($end,$d->modify('+1 day')->getTimestamp()-1));
        }
        return ['State'=>$points&&$last!==null?'Observed':'Unavailable','LastValue'=>$last['Value']??null,'LastValueAt'=>$last['At']??null,
            'Day'=>$period($today->getTimestamp(),$end),'Week'=>$period($today->modify('monday this week')->getTimestamp(),$end),
            'Month'=>$period($today->modify('first day of this month')->getTimestamp(),$end),'Daily'=>$daily,
            'Total'=>$period($start,$end),'Events'=>array_slice(array_reverse($events),0,24),
            'Detail'=>'Änderungen des AFD-Betriebszählers zum Empfangszeitpunkt; keine bestätigten Heizstarts, keine exakten Abbrandzeiten. Sprünge über mehrere Zählerschritte und Rücksetzungen werden separat ausgewiesen.'];
    }

    /**
     * Sequence changes identify actual new captured frames, not repeated heartbeat values.
     * Validity and lastAttemptOk at the settled snapshot are mandatory. Sequence skips,
     * resets and excessive time gaps break the chain; never infer a complete cycle from a partial one.
     */
    public static function analyze(array $data,int $start,int $end,int $poll,DateTimeZone $tz,array $roomSegments=[],array $counter=[],array $outdoor=[],?array $relations=null): array
    {
        $relations=$relations??IPSAHHafnertecAFD::DEFAULT_RELATIONS;
        $base=['State'=>'Unavailable','Start'=>$start,'End'=>$end,'PollIntervalSeconds'=>$poll,'WriteEnabled'=>false,
            'ObservedStarts'=>null,'ObservedCompleted'=>null,'LastIgnition'=>null,'LastEnd'=>null,'LastEpisode'=>null,
            'PartialObservationCount'=>null,'PartialObservations'=>[],'PartialRoomResponse'=>[],'LatestActiveObservation'=>null,'AcceptedSamples'=>0,'RejectedSamples'=>0,'ContinuousSeconds'=>0,'CoveragePercent'=>0.0,
            'CycleCounter'=>self::cycleCounter($data['operationCycles']??[],$start,$end,$tz),'Day'=>null,'Week'=>null,'Month'=>null,'Daily'=>[],'Episodes'=>[],'ResponseSummary'=>[],'EpisodeDisplayLimit'=>self::MAX_EPISODES,
            'AttributionConfirmed'=>false,'SavingsConfirmed'=>false,
            'Detail'=>'Nur beobachtete, fortlaufende AFD-Sequenzen mit gültigem Status; Lücken werden nicht aufgefüllt. Teilbeobachtungen sind keine zusätzlichen Heizstarts und können zum gleichen Abbrand gehören.'];
        if ($end<=$start||$poll<60||$poll>3600||array_diff(self::REQUIRED,array_keys($data))) return $base+['MissingSeries'=>array_values(array_diff(self::REQUIRED,array_keys($data)))];
        $bins=[];
        foreach (self::NUMERIC as $key=>[$lo,$hi]) $bins[$key]=self::segments($data[$key],$start,$end,$lo,$hi);
        $sequence=[];
        foreach ($data['snapshot_sequence'] as $r) {
            $t=(int)($r['TimeStamp']??0);$v=$r['Value']??null;
            if ($t<$start||$t+2>=$end) continue;
            $seq=is_numeric($v)&&is_finite((float)$v)&&$v>0&&$v<=2147483647&&(float)(int)$v===(float)$v?(int)$v:null;
            if (array_key_exists($t,$sequence)&&$sequence[$t]!==$seq) $seq=null;
            $sequence[$t]=$seq;
        }
        ksort($sequence);
        $samples=[];$previous=null;$chain=0;$continuous=[];
        foreach ($sequence as $t=>$seq) {
            $t=(int)$t;$settled=$t+2;
            $raw=self::at($bins['burnOffStateRaw'],$settled);$temp=self::at($bins['fireRoomTemperature'],$settled);
            if ($seq===null||$raw===null||$raw!==(float)(int)$raw||$temp===null
                ||self::at($bins['snapshot_valid'],$settled)!==1.0||self::at($bins['snapshot_lastAttemptOk'],$settled)!==1.0) {
                $base['RejectedSamples']++;$previous=null;continue;
            }
            $phase=self::phase((int)$raw);
            if (in_array($phase,['fault','special','unknown'],true)) {$base['RejectedSamples']++;$previous=null;continue;}
            if ($previous&&$previous['Seq']===$seq) continue; // repeated retained sequence
            $cont=$previous&&$seq===$previous['Seq']+1&&$t>$previous['At']&&$t-$previous['At']<=max(180,2*$poll+90)
                &&self::validBetween($bins['snapshot_valid'],$previous['At']+2,$settled)
                &&self::validBetween($bins['snapshot_lastAttemptOk'],$previous['At']+2,$settled);
            if ($cont) $continuous[]=['A'=>$previous['At'],'B'=>$t];
            else $chain++;
            $s=['At'=>$t,'Seq'=>$seq,'Phase'=>$phase,'Temperature'=>$temp,'Chain'=>$chain];
            $samples[$t]=$s;$previous=$s;
        }
        $base['AcceptedSamples']=count($samples);
        if (!$samples) return $base;
        $episodes=[];$active=null;$pending=null;$last=null;
        $idle=['idle','ended','no_ignition'];
        foreach ($samples as $s) {
            if (!$last||$s['Chain']!==$last['Chain']) {
                if ($active!==null) {$active['State']='Interrupted';$episodes[]=$active;}
                $active=null;$pending=null;$last=$s;continue;
            }
            $phase=$s['Phase'];$old=$last['Phase'];
            if ($active===null&&((in_array($old,$idle,true)&&in_array($phase,['ignition','burning'],true))||
                (in_array($old,['closing','glow'],true)&&$phase==='ignition'))) {
                $pending=['StartAt'=>$s['At'],'PreviousAt'=>$last['At'],'Chain'=>$s['Chain'],'PeakC'=>$s['Temperature']];
            }
            if ($pending!==null) {
                $pending['PeakC']=max($pending['PeakC'],$s['Temperature']);
                if ($phase==='burning') {
                    $active=$pending+['ConfirmedAt'=>$s['At'],'EndAt'=>null,'DurationSeconds'=>null,'LastAt'=>$s['At'],'State'=>'InProgress'];
                    $pending=null;
                } elseif (in_array($phase,$idle,true)||$phase==='closing'||$phase==='glow') $pending=null;
            }
            if ($active!==null) {
                $active['PeakC']=max($active['PeakC'],$s['Temperature']);$active['LastAt']=$s['At'];
                if (in_array($phase,$idle,true)) {
                    $active['EndAt']=$s['At'];$active['DurationSeconds']=$s['At']-$active['StartAt'];$active['State']='Completed';
                    $episodes[]=$active;$active=null;
                }
            }
            $last=$s;
        }
        if ($active!==null) $episodes[]=$active;
        // A chain may start while the stove is running or stop before ignition is confirmed.
        // Keep these fragments separately: neither an ignition count nor a complete duration.
        $fragments=[];$fragment=null;$activePhases=['ignition','burning','closing','glow'];
        foreach ($samples as $s) {
            if ($fragment!==null&&($fragment['Chain']!==$s['Chain']||in_array($s['Phase'],$idle,true))) {
                $fragments[]=$fragment;$fragment=null;
            }
            if ($fragment===null&&in_array($s['Phase'],$activePhases,true))
                $fragment=['FirstObservedAt'=>$s['At'],'LastObservedAt'=>$s['At'],'Chain'=>$s['Chain'],'PeakC'=>$s['Temperature'],'Phases'=>[],'StartConfirmed'=>false,'EndConfirmed'=>false];
            if($fragment!==null) {
                $fragment['LastObservedAt']=$s['At'];$fragment['PeakC']=max($fragment['PeakC'],$s['Temperature']);
                $fragment['Phases'][$s['Phase']]=true;
            }
        }
        if($fragment!==null)$fragments[]=$fragment;
        $partial=[];$latest=end($samples);$episodeIndex=0;
        foreach($fragments as $f){
            $confirmed=false;
            while(isset($episodes[$episodeIndex])&&$episodes[$episodeIndex]['LastAt']<$f['FirstObservedAt'])$episodeIndex++;
            for($ei=$episodeIndex;isset($episodes[$ei])&&$episodes[$ei]['StartAt']<=$f['LastObservedAt'];$ei++){
                $e=$episodes[$ei];if($e['Chain']===$f['Chain']&&$e['LastAt']>=$f['FirstObservedAt']){$confirmed=true;break;}
            }
            $f['Phases']=array_keys($f['Phases']);$isLatest=$f['LastObservedAt']===$latest['At']&&in_array($latest['Phase'],$activePhases,true);
            unset($f['Chain']);
            if(!$confirmed)$partial[]=$f;
            if($isLatest)$base['LatestActiveObservation']=['FirstObservedAt'=>$f['FirstObservedAt'],'LastObservedAt'=>$f['LastObservedAt'],'Phase'=>$latest['Phase'],'PeakC'=>$f['PeakC'],'StartConfirmed'=>$confirmed,'LiveConfirmed'=>false];
        }
        $base['PartialObservationCount']=count($partial);$base['PartialObservations']=array_slice(array_reverse($partial),0,self::MAX_EPISODES);
        // Use the actually observed interval only; no invented ignition or extended response across gaps.
        foreach (array_slice($base['PartialObservations'],0,12) as $f) {
            $a=$f['FirstObservedAt'];$b=$f['LastObservedAt'];
            if ($b-$a<300) continue;
            $response=[];
            foreach ($roomSegments as $name=>$seg) {
                $firstTemp=self::at($seg,$a);$lastTemp=self::at($seg,$b);
                if ($firstTemp===null||$lastTemp===null) continue;
                $response[$name]=['Relation'=>$relations[$name]??'unclassified','FirstC'=>$firstTemp,'LastC'=>$lastTemp,
                    'DeltaK'=>round($lastTemp-$firstTemp,2),'AttributionConfirmed'=>false];
            }
            if ($response) $base['PartialRoomResponse'][]=['FirstObservedAt'=>$a,'LastObservedAt'=>$b,'ObservedMinutes'=>round(($b-$a)/60,1),'Rooms'=>$response,'StartConfirmed'=>false];
        }
        $base['State']=$continuous?'Observed':'InsufficientCoverage';$base['ObservedStarts']=$continuous?count($episodes):null;
        $completed=array_values(array_filter($episodes,static fn($e)=>$e['State']==='Completed'));
        $base['ObservedCompleted']=$continuous?count($completed):null;$base['LastIgnition']=$episodes?end($episodes)['StartAt']:null;
        $base['LastEnd']=$completed?end($completed)['EndAt']:null;
        $base['ContinuousSeconds']=array_sum(array_map(static fn($v)=>$v['B']-$v['A'],$continuous));
        $base['CoveragePercent']=round(100*$base['ContinuousSeconds']/($end-$start),2);
        $now=self::date($end,$tz);$today=$now->setTime(0,0);
        $period=static function(int $a,int $b) use($episodes,$continuous): array {
            $seconds=0;$starts=0;$completed=0;
            foreach ($continuous as $i) $seconds+=max(0,min($b,$i['B'])-max($a,$i['A']));
            foreach ($episodes as $e) {
                if ($e['StartAt']>=$a&&$e['StartAt']<$b) $starts++;
                if ($e['EndAt']!==null&&$e['EndAt']>=$a&&$e['EndAt']<$b) $completed++;
            }
            return ['Start'=>$a,'End'=>$b,'ContinuousSeconds'=>$seconds,'CoveragePercent'=>round(100*$seconds/max(1,$b-$a),2),
                'ObservedStarts'=>$seconds>0||$starts>0?$starts:null,'ObservedCompleted'=>$seconds>0||$completed>0?$completed:null,'CompleteHistoryConfirmed'=>false];
        };
        $base['Day']=$period($today->getTimestamp(),$end);
        $base['Week']=$period($today->modify('monday this week')->getTimestamp(),$end);
        $base['Month']=$period($today->modify('first day of this month')->getTimestamp(),$end);
        for ($d=self::date($start,$tz)->setTime(0,0);$d->getTimestamp()<$end;$d=$d->modify('+1 day')) {
            $base['Daily'][]=['Date'=>$d->format('Y-m-d')]+$period($d->getTimestamp(),min($end,$d->modify('+1 day')->getTimestamp()));
        }
        // Only recent episodes receive detailed time-series context; counts use every reconstructed episode.
        $times=array_keys($samples);
        $valueAt=static function(int $ts,int $chain) use($times,$samples,$poll): ?float {
            $lo=0;$hi=count($times)-1;$found=-1;
            while ($lo<=$hi) {$m=intdiv($lo+$hi,2);if ($times[$m]<=$ts){$found=$m;$lo=$m+1;}else $hi=$m-1;}
            if ($found<0||$ts-$times[$found]>$poll+30) return null;
            $s=$samples[$times[$found]];return $s['Chain']===$chain?$s['Temperature']:null;
        };
        $detail=[];
        $first=max(0,count($episodes)-self::MAX_EPISODES);
        for ($i=$first;$i<count($episodes);$i++) {
            $e=$episodes[$i];$a=$e['StartAt'];$next=$episodes[$i+1]['StartAt']??$end;
            $e['RoomResponse']=[];
            foreach ($roomSegments as $name=>$seg) {
                $baseline=self::at($seg,$a);$points=[];
                foreach (self::OFFSETS as $h) {
                    $ts=$a+$h*3600;
                    $v=$ts<$next&&$ts<$end?self::at($seg,$ts):null;
                    $points[]=['Hours'=>$h,'TemperatureC'=>$v,'DeltaK'=>$v!==null&&$baseline!==null?round($v-$baseline,2):null];
                }
                $e['RoomResponse'][$name]=['Relation'=>$relations[$name]??'unclassified','BaselineC'=>$baseline,'Points'=>$points,'AttributionConfirmed'=>false];
            }
            $e['Cooldown']=[];
            if ($e['EndAt']!==null) foreach (self::OFFSETS as $h) {
                $ts=$e['EndAt']+$h*3600;
                $e['Cooldown'][]=['Hours'=>$h,'TemperatureC'=>$ts<$next&&$ts<$end?$valueAt($ts,$e['Chain']):null];
            }
            $e['FernwaermeComparison']=['State'=>'Unavailable','Before'=>null,'After'=>null,'SavingsConfirmed'=>false];
            if ($counter&&$a-6*3600>=$start&&$a+6*3600<=$end&&$next>=$a+6*3600
                &&($i===0||$episodes[$i-1]['EndAt']!==null&&$episodes[$i-1]['EndAt']<=$a-6*3600)) {
                $b=IPSAHPlantDiagnostics::counterWindow($counter,$a-6*3600,$a);
                $c=IPSAHPlantDiagnostics::counterWindow($counter,$a,$a+6*3600);
                $e['FernwaermeComparison']=['State'=>$b['EnergyKWh']!==null&&$c['EnergyKWh']!==null?'Observed':'InsufficientCoverage','Before'=>$b,'After'=>$c,
                    'OutdoorBeforeC'=>self::at($outdoor,$a-3*3600),'OutdoorAfterC'=>self::at($outdoor,$a+3*3600),
                    'AFDCoverageBeforePercent'=>$period($a-6*3600,$a)['CoveragePercent'],'AFDCoverageAfterPercent'=>$period($a,$a+6*3600)['CoveragePercent'],'SavingsConfirmed'=>false,'Scope'=>'Gesamtstation inkl. Warmwasser; 6 h vorher/nachher, keine kausale Einsparung.'];
            }
            unset($e['Chain']);$detail[]=$e;
        }
        $aggregate=[];
        foreach ($roomSegments as $name=>$seg) {
            $points=[];
            foreach (self::OFFSETS as $h) {
                $values=[];
                foreach ($detail as $e) foreach ($e['RoomResponse'][$name]['Points']??[] as $p)
                    if ($p['Hours']===$h&&$p['DeltaK']!==null) $values[]=$p['DeltaK'];
                $points[]=['Hours'=>$h,'Episodes'=>count($values),'MeanDeltaK'=>$values?round(array_sum($values)/count($values),2):null];
            }
            $aggregate[$name]=['Relation'=>$relations[$name]??'unclassified','Points'=>$points,'AttributionConfirmed'=>false];
        }
        $base['ResponseSummary']=['Rooms'=>$aggregate,'DetailedEpisodes'=>count($detail),'AttributionConfirmed'=>false,
            'Detail'=>'Nur belegte Temperaturpunkte aus bis zu 24 jüngsten rekonstruierten Episoden; keine Wetter-, Sonnen- oder FBH-Kausalbereinigung.'];
        $base['Episodes']=array_reverse($detail);$base['LastEpisode']=$base['Episodes'][0]??null;
        return $base;
    }
}

