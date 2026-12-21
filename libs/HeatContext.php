<?php
declare(strict_types=1);

/** Observational diagnostics; no actuator commands, source attribution or heat balance. */
final class IPSAHHeatContext
{
    public static function topology(string $override,bool $knownInstallation): array
    {
        if (trim($override)==='') {
            return ['Source'=>$knownInstallation?'InstallationKnowledge':'NotConfigured',
                'Stoves'=>$knownInstallation?[['Name'=>'Gemeinsamer Kachelofen EG','Rooms'=>['EG Gang','EG Wohnzimmer','EG Küche']]]:[],
                'OpenConnections'=>$knownInstallation?[['From'=>'EG Küche','To'=>'EG Wintergarten']]:[]];
        }
        $v=json_decode($override,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($v)||array_diff(array_keys($v),['Stoves','OpenConnections'])) throw new RuntimeException('Wärmeverbund: ungültige Konfiguration.');
        $stoves=$v['Stoves']??[];$links=$v['OpenConnections']??[];
        if (!is_array($stoves)||!array_is_list($stoves)||count($stoves)>10||!is_array($links)||!array_is_list($links)||count($links)>30)
            throw new RuntimeException('Wärmeverbund: ungültige Gruppen oder Verbindungen.');
        $nameOK=static fn($n)=>is_string($n)&&trim($n)!==''&&strlen($n)<=120;
        $names=[];$out=[];$connections=[];$seen=[];
        foreach ($stoves as $g) {
            if (!is_array($g)||!$nameOK($g['Name']??null)||isset($names[$g['Name']])||!is_array($g['Rooms']??null)||!array_is_list($g['Rooms'])||count($g['Rooms'])<2||count($g['Rooms'])>10)
                throw new RuntimeException('Wärmeverbund: pro Kachelofen eindeutiger Name und mindestens zwei Räume erforderlich.');
            foreach ($g['Rooms'] as $r) if (!$nameOK($r)) throw new RuntimeException('Wärmeverbund: ungültiger Raum.');
            if (count(array_unique($g['Rooms']))!==count($g['Rooms'])) throw new RuntimeException('Wärmeverbund: Raum doppelt.');
            $names[$g['Name']]=true;$out[]=['Name'=>$g['Name'],'Rooms'=>$g['Rooms']];
        }
        foreach ($links as $l) {
            if (!is_array($l)||!$nameOK($l['From']??null)||!$nameOK($l['To']??null)||$l['From']===$l['To'])
                throw new RuntimeException('Wärmeverbund: ungültige offene Verbindung.');
            $pair=[$l['From'],$l['To']];sort($pair);$key=json_encode($pair);
            if (isset($seen[$key])) throw new RuntimeException('Wärmeverbund: offene Verbindung doppelt.');
            $seen[$key]=true;$connections[]=['From'=>$l['From'],'To'=>$l['To']];
        }
        return ['Source'=>'Manual','Stoves'=>$out,'OpenConnections'=>$connections];
    }

    private static function has(array $bins,int ...$ks): bool
    {
        foreach ($ks as $k) if (!isset($bins[$k])||!is_numeric($bins[$k])||!is_finite((float)$bins[$k])) return false;
        return true;
    }

    public static function signature(array $topology,array $rows): string
    {
        return hash('sha256',json_encode([$topology,array_map(static fn($r)=>array_intersect_key($r,array_fill_keys(['Room','SensorID','DemandID','TargetID'],true)),$rows)],JSON_THROW_ON_ERROR));
    }

    /** Keep known shared/connected heating context out of positive evidence
     * that the central heating curve alone provides adequate warmth. */
    public static function affectedRooms(array $t): array
    {
        $names=[];
        foreach ($t['Stoves'] as $s) foreach ($s['Rooms'] as $room) $names[$room]=true;
        foreach ($t['OpenConnections'] as $l) {$names[$l['From']]=true;$names[$l['To']]=true;}
        return array_keys($names);
    }

    private static function roomLinks(array $t,string $room): array
    {
        $stoves=[];$neighbours=[];
        foreach ($t['Stoves'] as $s) if (in_array($room,$s['Rooms'],true)) $stoves[]=$s['Name'];
        foreach ($t['OpenConnections'] as $l) {
            if ($l['From']===$room) $neighbours[]=$l['To'];
            if ($l['To']===$room) $neighbours[]=$l['From'];
        }
        return ['SharedStoves'=>$stoves,'OpenNeighbours'=>array_values(array_unique($neighbours))];
    }

    public static function live(array $t,array $rows): array
    {
        $out=[];
        foreach ($rows as $r) {
            $links=self::roomLinks($t,$r['Room']);
            $fresh=!empty($r['Fresh'])&&is_numeric($r['CurrentTemperature']??null)&&is_numeric($r['CurrentTarget']??null)&&is_numeric($r['Demand']??null);
            $delta=$fresh?round((float)$r['CurrentTemperature']-(float)$r['CurrentTarget'],2):null;
            $warm=$fresh&&$delta>0.5&&(float)$r['Demand']<0.1;
            $state=!$fresh?'Unavailable':($warm?($links['SharedStoves']||$links['OpenNeighbours']?'WarmWithoutDemandKnownHeatContext':'WarmWithoutDemandUnexplained'):'NoCurrentIndication');
            $out[$r['Room']]=$links+['LiveState'=>$state,'RoomMinusActualTargetK'=>$delta,'AttributionConfirmed'=>false,'WriteEnabled'=>false,
                'Detail'=>$warm?'Raum wärmer als tatsächlicher Sollwert bei 0 % Anforderung; Fremdwärme, Restwärme, Leitungen, Ventil oder Messquelle möglich.':'Keine eindeutige aktuelle Fremdwärme-Indikation.'];
        }
        return $out;
    }

    /** Count paired hours against archived actual regulator target, not a draft. */
    public static function overheating(array $b): array
    {
        $t=$b['Temperature']??[];$d=$b['Demand']??[];$z=$b['Target']??[];
        $paired=0;$zero=0;$warm=0;$above2=0;$max=null;$run=0;$longest=0;$previous=null;
        foreach ($t as $k=>$v) {
            if (!self::has($d,(int)$k)||!self::has($z,(int)$k)) {$run=0;$previous=null;continue;}
            $paired++;$delta=$v-$z[$k];
            if ($d[$k]<0.1) {
                $zero++;
                $max=$max===null?$delta:max($max,$delta);
                if ($delta>0.5) {
                    $warm++;if ($delta>2) $above2++;
                    $run=$previous!==null&&$k===$previous+1?$run+1:1;
                    $previous=$k;$longest=max($longest,$run);continue;
                }
            }
            $run=0;$previous=null;
        }
        return ['State'=>$paired?'Observed':'Unavailable','PairedHours'=>$paired,'ZeroDemandHours'=>$paired?$zero:null,
            'AboveActualTargetHalfKZeroDemandHours'=>$paired?$warm:null,'AboveActualTarget2KZeroDemandHours'=>$paired?$above2:null,
            'LongestWarmWithoutDemandHours'=>$paired?$longest:null,'MaxRoomMinusActualTargetAtZeroDemandK'=>$max===null?null:round($max,2),
            'PersistentIndication'=>$paired>=12&&$warm>=12,'AttributionConfirmed'=>false,'WriteEnabled'=>false];
    }

    /** A two-hour measured rise in >=2 rooms, with very low demand also before the rise.
     * Each hour requires >=90% archive coverage from ThermalModel::bins. A fireplace
     * ignition time is not measured; floor inertia and other sources remain possible. */
    public static function stove(array $group,array $bins,array $light,int $start,int $end,DateTimeZone $tz): array
    {
        $fmt=static fn($ts)=>(new DateTimeImmutable('@'.$ts))->setTimezone($tz)->format(DATE_ATOM);
        $windows=0;$low=0;$positive=0;$episodes=[];$active=null;$prev=null;
        $flush=static function()use(&$episodes,&$active,$fmt,$start):void {
            if ($active===null) return;
            $active['ObservedFrom']=$fmt($start+($active['First']-2)*3600);
            $active['ObservedThrough']=$fmt($start+($active['Last']+1)*3600);
            unset($active['First'],$active['Last']);
            $active['Rooms']=array_values($active['Rooms']);
            $episodes[]=$active;$active=null;
        };
        $n=(int)floor(($end-$start)/3600);
        for ($k=3;$k<$n;$k++) {
            $covered=0;$idle=0;$warming=[];$sensorIDs=[];
            foreach ($group['Rooms'] as $name) {
                $t=$bins[$name]['Temperature']??[];$d=$bins[$name]['Demand']??[];
                $sensor=(int)($bins[$name]['SensorID']??0);
                if ($sensor<=1||isset($sensorIDs[$sensor])) continue;
                if (!self::has($t,$k-2,$k-1,$k)||!self::has($d,$k-3,$k-2,$k-1,$k)) continue;
                $covered++;$sensorIDs[$sensor]=true;
                if (max($d[$k-3],$d[$k-2],$d[$k-1],$d[$k])>1.0) continue;
                $idle++;
                $rise=$t[$k]-$t[$k-2];
                // Avoid a single transient followed by significant cooling.
                if ($rise>=0.25&&$t[$k]>=$t[$k-1]-0.05&&$t[$k-1]>=$t[$k-2]-0.05)
                    $warming[$name]=['Room'=>$name,'RiseOver2hK'=>round($rise,2),'MaxDemand4hPercent'=>round(max($d[$k-3],$d[$k-2],$d[$k-1],$d[$k]),2)];
            }
            if ($covered>=2) $windows++;
            if ($idle>=2) $low++;
            if (count($warming)<2) {$flush();$prev=null;continue;}
            $positive++;
            if ($prev!==null&&$k!==$prev+1) $flush();
            $active=$active??['First'=>$k,'Last'=>$k,'CandidateWindows'=>0,'Rooms'=>[],'LowLightWindows'=>0,'DaylightPossibleWindows'=>0,'UnknownLightWindows'=>0,'IgnitionConfirmed'=>false];
            $active['Last']=$k;$active['CandidateWindows']++;
            foreach ($warming as $name=>$v) if (!isset($active['Rooms'][$name])||$v['RiseOver2hK']>$active['Rooms'][$name]['RiseOver2hK']) $active['Rooms'][$name]=$v;
            if (!self::has($light,$k-2,$k-1,$k)) $active['UnknownLightWindows']++;
            elseif (max($light[$k-2],$light[$k-1],$light[$k])<=100) $active['LowLightWindows']++;
            else $active['DaylightPossibleWindows']++;
            $prev=$k;
        }
        $flush();
        return ['Name'=>$group['Name'],'Rooms'=>$group['Rooms'],'State'=>$windows?'Observed':'Unavailable','ComparableWindows'=>$windows,
            'LowDemandWindows'=>$windows?$low:null,'CandidateWindows'=>$windows?$positive:null,'CandidateEpisodeCount'=>$windows?count($episodes):null,
            'Episodes'=>array_slice($episodes,-24),'EpisodeDisplayLimit'=>24,'IgnitionConfirmed'=>false,'AttributionConfirmed'=>false,
            'Limitation'=>'Vermutete Aufheizphasen, keine Anzündzeit. Mindestens zwei Räume mit verschiedenen Fühlern: ≥0,25 K Anstieg über zwei Stunden bei ≤1 % mittlerer FBH-Anforderung in vier belegten Stunden. Tageslicht, Restwärme, Personen und andere Einträge bleiben möglich.'];
    }

    public static function connection(array $link,array $bins): array
    {
        $a=$bins[$link['From']]['Temperature']??[];$b=$bins[$link['To']]['Temperature']??[];
        $sa=(int)($bins[$link['From']]['SensorID']??0);$sb=(int)($bins[$link['To']]['SensorID']??0);
        if ($sa<=1||$sb<=1||$sa===$sb) {$a=[];$b=[];}
        $n=0;$sum=0;$forward=0;$reverse=0;$co=0;
        foreach ($a as $k=>$v) {
            if (!self::has($b,(int)$k)) continue;
            $diff=$v-$b[$k];$n++;$sum+=$diff;
            if ($diff>0.5) $forward++;if ($diff< -0.5) $reverse++;
            if (self::has($a,$k-1)&&self::has($b,$k-1)&&$v-$a[$k-1]>=0.1&&$b[$k]-$b[$k-1]>=0.1) $co++;
        }
        return $link+['State'=>$n?'Observed':'Unavailable','PairedHours'=>$n,'MeanFromMinusToK'=>$n?round($sum/$n,2):null,
            'FromWarmerHalfKHours'=>$n?$forward:null,'ToWarmerHalfKHours'=>$n?$reverse:null,'CoWarmingHours'=>$n?$co:null,
            'HeatTransferConfirmed'=>false,'Limitation'=>'Offene Verbindung: Temperaturgefälle und gemeinsamer Anstieg, keine Messung von Luftstrom oder Wärmeleistung.'];
    }

    public static function archive(array $t,array $rows,array $bins,array $light,int $start,int $end,DateTimeZone $tz): array
    {
        $rooms=[];$groups=[];$links=[];
        foreach ($rows as $r) if (($r['Heating']??'')!=='Beobachtung') $rooms[$r['Room']]=self::overheating($bins[$r['Room']]??[]);
        foreach ($t['Stoves'] as $s) $groups[]=self::stove($s,$bins,$light,$start,$end,$tz);
        foreach ($t['OpenConnections'] as $l) $links[]=self::connection($l,$bins);
        return ['RoomOverheating'=>$rooms,'StoveCandidates'=>$groups,'OpenConnectionAnalysis'=>$links];
    }
}
