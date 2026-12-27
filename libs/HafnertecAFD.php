<?php
declare(strict_types=1);

/** Read the established MQTT Server Device's decoded JSON tree, never publish or control the stove. */
final class IPSAHHafnertecAFD
{
    const TOPIC = 'hafnertec/afd/snapshot';
    const DEFAULT_RELATIONS = [];
    const MEASUREMENTS = [
        'fireRoomTemperature'=>[2,-50,1500], 'softwareRevision'=>[1,0,1000*1000],
        'hardwareRevision'=>[1,0,255], 'batteryPackVoltage'=>[2,0,50],
        'burnOffStateRaw'=>[1,0,255], 'statusFlags'=>[1,0,4294967295],
        'externalRelayFlags'=>[1,0,255], 'operationCycles'=>[1,0,2147483647],
        'maxFireRoomTemperature'=>[2,0,1500], 'maxBoardTemperature'=>[2,0,200],
        'batteryVoltageApp'=>[2,0,12.5], 'batteryCritical'=>[0,null,null],
        'burnOffState'=>[3,null,null], 'burnOffPhase'=>[3,null,null]
    ];
    const META = ['automatic'=>0,'consecutiveFailures'=>1,'dataAgeSeconds'=>1,'failure'=>3,
        'gatewayUptimeSeconds'=>1,'lastAttemptOk'=>0,'pollIntervalSeconds'=>1,'quality'=>3,
        'schema'=>1,'sequence'=>1,'valid'=>0,'version'=>3];

    public static function source(int $configured,int $root): int
    {
        if ($configured>0) return $configured;
        if ($root<=1) return 0;
        // Discover only a unique instance with the exact MQTT snapshot topic and expected topic path.
        // On ambiguity require explicit local selection. No installation-specific IDs.
        try {
            $matches=[];
            foreach (IPS_GetInstanceList() as $id) {
                if (IPS_GetName($id)!==self::TOPIC) continue;
                $parent=IPS_GetParent($id);
                if ($parent<=0||IPS_GetName($parent)!=='afd') continue;
                $category=IPS_GetParent($parent);
                if ($category>0&&IPS_GetName($category)==='hafnertec') $matches[]=$id;
            }
            return count($matches)===1?$matches[0]:0;
        } catch(Throwable $ignored) { return 0; }
    }
    private static function child(int $parent,string $name): int
    {
        $matches=[];
        foreach (IPS_GetChildrenIDs($parent) as $id) {
            if (IPS_GetName($id)===$name && IPS_GetParent($id)===$parent) $matches[]=$id;
        }
        return count($matches)===1?$matches[0]:0;
    }
    private static function value(int $parent,string $name,int $type): array
    {
        $id=self::child($parent,$name);
        if (!$id||!IPS_VariableExists($id)) throw new RuntimeException('MQTT-Feld fehlt: '.$name);
        $v=IPS_GetVariable($id);
        if (($v['VariableType']??-1)!==$type) throw new RuntimeException('MQTT-Feldtyp: '.$name);
        $value=GetValue($id);
        if ($type===2 && (!is_numeric($value)||!is_finite((float)$value))) throw new RuntimeException('Ungültiger Wert: '.$name);
        if ($type===3 && (!is_string($value)||strlen($value)>200)) throw new RuntimeException('Ungültiger Text: '.$name);
        return ['ID'=>$id,'Value'=>$value,'Updated'=>(int)($v['VariableUpdated']??0)];
    }
    public static function read(int $source,int $now): array
    {
        $base=['Schema'=>1,'At'=>$now,'SourceID'=>$source,'Valid'=>false,'Quality'=>'unavailable','WriteEnabled'=>false,
            'Measurements'=>[],'Raw'=>[],'SourceIDs'=>[],'Meta'=>[],'GatewayAvailability'=>'unknown'];
        if (!$source) return $base+['Detail'=>'AFD-MQTT-Snapshot nicht zugeordnet.'];
        try {
            if (!IPS_InstanceExists($source)||IPS_GetName($source)!==self::TOPIC) throw new RuntimeException('AFD-Snapshot-Identität prüfen.');
            $meta=[];$ids=[];$updates=[];
            $before=self::value($source,'gatewayUptimeSeconds',1);
            $seqBefore=self::value($source,'sequence',1);
            foreach (self::META as $key=>$type) {
                $v=self::value($source,$key,$type);$meta[$key]=$v['Value'];$ids[$key]=$v['ID'];$updates[$key]=$v['Updated'];
            }
            $measurements=self::child($source,'measurements');$rawRoot=self::child($source,'raw');
            if (!$measurements||!$rawRoot) throw new RuntimeException('MQTT-Snapshot benötigt dekodierte measurements/raw-Objekte.');
            $values=[];$raw=[];$sourceIds=[];$rawIds=[];
            foreach (self::MEASUREMENTS as $key=>[$type,$low,$high]) {
                $v=self::value($measurements,$key,$type);
                if (($low!==null&&($v['Value']<$low||$v['Value']>$high))) throw new RuntimeException('Messwert unplausibel: '.$key);
                $values[$key]=$v['Value'];$sourceIds[$key]=$v['ID'];
                if (in_array($key,['batteryVoltageApp','batteryCritical','burnOffState','burnOffPhase'],true)) continue;
                $r=self::value($rawRoot,$key,1);$raw[$key]=$r['Value'];$rawIds[$key]=$r['ID'];
            }
            $after=self::value($source,'gatewayUptimeSeconds',1);$seqAfter=self::value($source,'sequence',1);
            if ($before!==$after||$seqBefore!==$seqAfter||$meta['gatewayUptimeSeconds']!==$after['Value']||$meta['sequence']!==$seqAfter['Value'])
                throw new RuntimeException('MQTT-Snapshot wird aktualisiert; nächster Leseversuch.');
            $availability=self::child(IPS_GetParent($source),'hafnertec/afd/availability');
            if ($availability&&IPS_InstanceExists($availability)) {
                try {
                    $v=self::value($availability,'Value',3);
                    if ($v['Updated']>0&&in_array($v['Value'],['online','offline'],true)) $base['GatewayAvailability']=$v['Value'];
                } catch(Throwable $ignored) {}
            }
            // The independent scalar MQTT topics receive samples only on successful new polls.
            // Prefer these for archive recommendations, rather than the heartbeat-updated
            // decoded JSON fields that may retain the last reading across a failed poll.
            $archiveSources=[];
            foreach (['fireRoomTemperature','burnOffStateRaw','operationCycles','statusFlags','maxFireRoomTemperature','maxBoardTemperature'] as $key) {
                try {
                    $topic=self::child(IPS_GetParent($source),'hafnertec/afd/'.$key);
                    if (!$topic||!IPS_InstanceExists($topic)) continue;
                    $v=self::value($topic,'Value',self::MEASUREMENTS[$key][0]);
                    $archiveSources[$key]=$v['ID'];
                } catch(Throwable $ignored) {}
            }
            $received=$after['Updated'];$poll=$meta['pollIntervalSeconds'];$reportedAge=$meta['dataAgeSeconds'];
            $age=$reportedAge>=0&&$received>0&&$received<=$now?$reportedAge+$now-$received:null;
            $base=array_replace($base,['Meta'=>$meta,'Measurements'=>$values,'Raw'=>$raw,'SourceIDs'=>$sourceIds,
                'RawSourceIDs'=>$rawIds,'MetaSourceIDs'=>$ids,'ArchiveSourceIDs'=>$archiveSources,'ReceivedAt'=>$received,'AgeSeconds'=>$age,
                'SampleAt'=>$age===null?null:$now-$age]);
            $valid=$meta['schema']===1&&$meta['sequence']>0&&$meta['valid']===true&&$meta['lastAttemptOk']===true
                &&$meta['quality']==='ok'&&$poll>=60&&$poll<=3600&&$age!==null&&$age<=$poll+90
                &&$received>0&&$now-$received<=90&&$base['GatewayAvailability']!=='offline';
            // Check key decimal conversions against same payload. Symcon's display may round, underlying value is checked.
            $valid=$valid&&abs($values['fireRoomTemperature']-$raw['fireRoomTemperature']/1000)<=0.011
                &&$values['burnOffStateRaw']===$raw['burnOffStateRaw']
                &&$values['operationCycles']===$raw['operationCycles']
                &&abs($values['batteryPackVoltage']-$raw['batteryPackVoltage']/1000)<=0.011;
            return array_replace($base,['Valid'=>$valid,'Quality'=>$valid?'ok':'stale_or_invalid',
                'Detail'=>$valid?'Dekodierter MQTT-Snapshot, Statusphase des AFD-Reglers.':'AFD-Snapshot nicht aktuell, offline oder inkonsistent.']);
        } catch(Throwable $e) {return $base+['Detail'=>$e->getMessage()];}
    }

    /** Bound room data to the existing configured sensor IDs; no fresh value means no delta. */
    public static function rooms(array $profiles,int $now,?array $relations=null): array
    {
        $out=[];$relations=$relations??self::DEFAULT_RELATIONS;
        foreach ($profiles as $p) {
            $name=$p['Room']??''; $id=(int)($p['SensorID']??0);
            if (!isset($relations[$name])||!$id||!IPS_VariableExists($id)) continue;
            try {
                $v=IPS_GetVariable($id);$u=(int)($v['VariableUpdated']??0);$t=GetValue($id);
                if (!in_array($v['VariableType']??-1,[1,2],true)||!is_numeric($t)||!is_finite((float)$t)||$t<0||$t>45||$u<=$now-1800||$u>$now) continue;
                $out[$name]=['Temperature'=>round((float)$t,2),'ID'=>$id,'Updated'=>$u,'Relation'=>$relations[$name]];
            } catch(Throwable $ignored) {}
        }
        return $out;
    }

    /** A transition is only counted with continuous, newly acquired valid samples. A mid-cycle first sample never invents ignition. */
    public static function advance(array $history,array $read,array $rooms,int $now): array
    {
        $h=$history+['Last'=>null,'Gap'=>true,'Pending'=>null,'Active'=>null,'LastIgnition'=>null,'LastEnd'=>null,'LastEpisode'=>null,'Events'=>[],'ObservedSince'=>null];
        if (($h['Last']['SourceID']??$read['SourceID'])!==$read['SourceID']) $h=['Last'=>null,'Gap'=>true,'Pending'=>null,'Active'=>null,'LastIgnition'=>null,'LastEnd'=>null,'LastEpisode'=>null,'Events'=>[],'ObservedSince'=>null];
        if (!$read['Valid']) {$h['Gap']=true;return $h;}
        $m=$read['Measurements'];$meta=$read['Meta'];$at=(int)$read['SampleAt'];$phase=$m['burnOffPhase'];$previous=$h['Last'];
        $seq=$meta['sequence'];$uptime=$meta['gatewayUptimeSeconds'];
        if ($previous&&$previous['Sequence']===$seq&&$uptime>=$previous['Uptime']) return $h;
        $continuous=$previous&&!$h['Gap']&&$seq===$previous['Sequence']+1&&$uptime>=$previous['Uptime']
            &&$at>$previous['At']&&$at-$previous['At']<=max(180,2*$meta['pollIntervalSeconds']+90);
        $h['ObservedSince']=$h['ObservedSince']??$at;
        $h['Last']=['At'=>$at,'Sequence'=>$seq,'Uptime'=>$uptime,'Phase'=>$phase,'SourceID'=>$read['SourceID']];
        $h['Gap']=false;
        $idle=['idle','ended','no_ignition'];
        if (!$continuous) {
            if ($h['Active']) {$e=$h['Active'];$e['Interrupted']=true;$e['EndedAt']=null;$h['LastEpisode']=$e;}
            $h['Active']=null;$h['Pending']=null;
            return $h;
        }
        $old=$previous['Phase'];
        if (in_array($phase,['ignition','burning'],true)&&in_array($old,$idle,true)) {
            $h['Pending']=['StartAt'=>$at,'PreviousAt'=>$previous['At'],'RoomStart'=>$rooms];
        } elseif ($phase==='ignition'&&in_array($old,['closing','glow'],true)&&!$h['Active']) {
            $h['Pending']=['StartAt'=>$at,'PreviousAt'=>$previous['At'],'RoomStart'=>$rooms];
        }
        if ($phase==='burning'&&$h['Pending']&&!$h['Active']) {
            $p=$h['Pending'];$h['Active']=$p+['ConfirmedAt'=>$at,'PeakC'=>$m['fireRoomTemperature'],'LastAt'=>$at,'RoomDelta'=>[],'Interrupted'=>false];
            $h['LastIgnition']=$p['StartAt'];
            $h['Events'][]=['At'=>$p['StartAt'],'PreviousAt'=>$p['PreviousAt'],'Type'=>'observed_ignition'];
            $h['Events']=array_slice($h['Events'],-128);$h['Pending']=null;
        } elseif (in_array($phase,array_merge($idle,['fault','special','unknown']),true)) $h['Pending']=null;
        if ($h['Active']) {
            $a=$h['Active'];$a['PeakC']=max($a['PeakC'],$m['fireRoomTemperature']);$a['LastAt']=$at;
            foreach ($rooms as $name=>$r) {
                $start=$a['RoomStart'][$name]??null;
                if ($start&&$start['ID']===$r['ID']&&$start['Relation']===$r['Relation']) $a['RoomDelta'][$name]=['DeltaK'=>round($r['Temperature']-$start['Temperature'],2),'Temperature'=>$r['Temperature'],'Relation'=>$r['Relation']];
            }
            if (in_array($phase,$idle,true)) {
                $a['EndedAt']=$at;$a['DurationSeconds']=$at-$a['StartAt'];$h['LastEnd']=$at;$h['LastEpisode']=$a;$h['Active']=null;
            } elseif (in_array($phase,['unknown','special','fault'],true)) {
                $a['Interrupted']=true;$a['EndedAt']=null;$h['LastEpisode']=$a;$h['Active']=null;$h['Pending']=null;
            } else $h['Active']=$a;
        }
        return $h;
    }
    public static function summary(array $read,array $h,array $rooms,int $now,?array $relations=null): array
    {
        $today=strtotime('today',$now);
        $events=$h['Events']??[];
        $read['History']=['ObservedSince'=>$h['ObservedSince']??null,'LastIgnition'=>$h['LastIgnition']??null,
            'LastEnd'=>$h['LastEnd']??null,'ObservedIgnitionsToday'=>count(array_filter($events,static fn($e)=>$e['At']>=$today&&$e['At']<=$now)),
            'Active'=>$h['Active']??null,'LastEpisode'=>$h['LastEpisode']??null,'RecentEvents'=>array_slice($events,-20),
            'Detail'=>'Nur beobachtete, aufeinanderfolgende AFD-Phasenwechsel; kein exakt gemessener Zündzeitpunkt und keine lückenlose Historie vor Installation.'];
        $read['Rooms']=$rooms;
        $relations=$relations??array_map(static fn($r)=>$r['Relation']??'unclassified',$rooms);
        $read['RoomContext']=['Direct'=>array_keys($relations,'direct',true),'Indirect'=>array_keys($relations,'indirect',true),
            'Conditional'=>array_keys($relations,'conditional',true),'Comparison'=>array_keys($relations,'comparison',true),'Relations'=>$relations,'AttributionConfirmed'=>false];
        $fallback=array_intersect_key($read['SourceIDs'],array_flip(['fireRoomTemperature','burnOffStateRaw','operationCycles','statusFlags','maxFireRoomTemperature','maxBoardTemperature']));
        $read['ArchiveRecommendation']=array_replace($fallback,$read['ArchiveSourceIDs']??[]);
        foreach (['valid','sequence','quality','lastAttemptOk'] as $key) {
            if (isset($read['MetaSourceIDs'][$key])) $read['ArchiveRecommendation']['snapshot_'.$key]=$read['MetaSourceIDs'][$key];
        }
        $read['ArchiveRecommendationDetail']='Ein Archiv je Messsignal; bevorzugt Einzel-Topic (nur erfolgreiche Abfragen), Snapshot-Felder nur als Fallback. Snapshot-Qualität/Sequenz ergänzen. Keine automatische Archivierung.';
        return $read;
    }

    public static function current(array $s,int $now): array
    {
        if (!$s) return ['Valid'=>false,'Quality'=>'unavailable','Detail'=>'AFD noch nicht ausgewertet.'];
        if (($s['Valid']??false)!==true) return $s;
        if (!isset($s['At'])||$s['At']>$now||$now-$s['At']>90||!isset($s['ReceivedAt'])||$s['ReceivedAt']>$now||$now-$s['ReceivedAt']>90||!isset($s['SampleAt'])||
            $s['SampleAt']>$now||$now-$s['SampleAt']>($s['Meta']['pollIntervalSeconds']??60)+90) {
            $s['Valid']=false;$s['Quality']='stale_or_invalid';$s['Detail']='Keine aktuelle AFD-Messung.';
        }
        return $s;
    }
    /** A compact static diagram; missing sampled offsets break the line rather than interpolating across a gap. */
    private static function cooldownChart(array $points): string
    {
        $vs=[];
        foreach ($points as $p) {
            $v=$p['TemperatureC']??null;
            if (is_numeric($v)&&is_finite((float)$v)) $vs[]=(float)$v;
        }
        if (!$vs) return '';
        $low=min($vs);$high=max($vs);$range=max(1.0,$high-$low);$coords=[];$paths=[];$dots='';
        foreach ($points as $p) {
            $v=$p['TemperatureC']??null;$h=$p['Hours']??null;
            if (!is_numeric($v)||!is_finite((float)$v)||!is_numeric($h)||$h<0||$h>8) {
                if ($coords) {$paths[]=$coords;$coords=[];}
                continue;
            }
            $x=38+($h/8)*248;$y=76-(($v-$low)/$range)*55;
            $x=number_format($x,2,'.','');$y=number_format($y,2,'.','');
            $coords[]=$x.','.$y;
            $dots.='<circle cx="'.$x.'" cy="'.$y.'" r="3" fill="#c56b25"><title>+'.(int)$h.' h: '.number_format((float)$v,1,',','.').' °C</title></circle>';
        }
        if ($coords) $paths[]=$coords;
        $svg='<svg role="img" aria-label="Beobachtete Feuerraum-Abkühlkurve" viewBox="0 0 310 104" style="width:100%;max-width:480px;height:auto;display:block;margin:6px 0;background:#f7f9fa;border-radius:8px" xmlns="http://www.w3.org/2000/svg"><path d="M38 20V76H286 M38 48H286" fill="none" stroke="#cad6df" stroke-width="1"/>';
        $svg.='<g font-size="9" fill="#536b79" font-family="system-ui"><text x="34" y="24" text-anchor="end">'.number_format($high,0,',','.').'°</text><text x="34" y="79" text-anchor="end">'.number_format($low,0,',','.').'°</text>';
        foreach ([0,2,4,6,8] as $h) $svg.='<text x="'.(38+$h*31).'" y="91" text-anchor="middle">'.$h.'h</text>';
        $svg.='</g>';
        foreach ($paths as $path) if (count($path)>1) $svg.='<polyline points="'.implode(' ',$path).'" fill="none" stroke="#c56b25" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>';
        return $svg.$dots.'</svg>';
    }

    public static function render(array $s): string
    {
        $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $valid=($s['Valid']??false)===true;$m=$s['Measurements']??[];$h=$s['History']??[];
        $fmt=static fn($key,$unit='',$digits=1)=>$valid&&isset($m[$key])?number_format((float)$m[$key],$digits,',','.').' '.$unit:'–';
        $at=static fn($ts)=>is_int($ts)&&$ts>0?date('d.m. H:i',$ts):'Noch nicht beobachtet';
        $phase=$valid?($m['burnOffState']??'Unbekannt'):'Keine aktuellen Daten';
        $metrics=['Feuerraum'=>$fmt('fireRoomTemperature','°C'),'Abbrandstatus'=>$phase,'Letztes beobachtetes Einheizen'=>$at(max((int)($h['LastIgnition']??0),(int)($s['ArchiveHistory']['LastIgnition']??0))),
            'Live erkannte Phasenstarts'=>(string)($h['ObservedIgnitionsToday']??'–'),'Betriebszyklen'=>$fmt('operationCycles','',0),
            'Max. Feuerraum (AFD)'=>$fmt('maxFireRoomTemperature','°C'),'Max. Platine'=>$fmt('maxBoardTemperature','°C'),'Versorgung'=>$fmt('batteryPackVoltage','V',3)];
        $html='<div class="ha-panel" style="margin:12px 0;background:#fff;border:1px solid #dce4eb;border-radius:13px;padding:16px;color:#172e3e;font-family:system-ui"><div style="display:flex;align-items:center;gap:12px"><span aria-hidden="true" style="font-size:30px">'.($valid&&in_array($m['burnOffPhase']??'',['ignition','burning','glow'],true)?'🔥':'○').'</span><div><h2 style="margin:0">Kachelofen · Hafnertec AFD</h2><small>'.$esc($valid?'AFD-Messung aktuell':'AFD nicht aktuell').' · nur lesend</small></div></div><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:10px;margin-top:12px">';
        foreach ($metrics as $label=>$value) $html.='<div style="padding:10px;border:1px solid #e1e9ee;border-radius:9px;background:#f7f9fa"><small>'.$esc($label).'</small><strong style="display:block;font-size:19px">'.$esc($value).'</strong></div>';
        $html.='</div><div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px">';
        $comparison=[];
        foreach (($s['RoomContext']['Relations']??self::DEFAULT_RELATIONS) as $room=>$relation) {
            if ($relation==='comparison') {$comparison[]=$room;continue;}
            $r=$s['Rooms'][$room]??null;$delta=$valid?($h['Active']['RoomDelta'][$room]['DeltaK']??null):null;
            $html.='<div style="padding:8px 11px;background:#fff4e8;border-radius:8px"><b>'.$esc($room).'</b> · '.$esc(['direct'=>'direkt','indirect'=>'indirekt offen','conditional'=>'Türzustand unbekannt'][$relation]??$relation).'<br>'.$esc($r?number_format($r['Temperature'],1,',','.').' °C':'Raumwert fehlt').($delta!==null?' · Δ '.$esc(number_format($delta,1,',','.')).' K':'').'</div>';
        }
        $html.='</div>';
        if ($comparison) {
            $html.='<details><summary>Weitere Räume als Vergleich (kein bestätigter offener Pfad)</summary>';
            foreach ($comparison as $room) {
                $v=$s['Rooms'][$room]['Temperature']??null;
                $html.='<div>'.$esc($room).' · '.$esc($v!==null?number_format($v,1,',','.').' °C':'Raumwert fehlt').'</div>';
            }
            $html.='</details>';
        }
        $archive=$s['ArchiveHistory']??[];
        $cycles=$s['CounterHistory']??$archive['CycleCounter']??[];
        if ($archive||$cycles) {
            $num=static fn($v,$digits=1)=>$v===null?'–':number_format((float)$v,$digits,',','.');
            $html.='<section style="margin-top:16px;border-top:1px solid #dce4eb;padding-top:12px"><h3 style="margin:0 0 8px">Abbrandarchiv · Betriebszähler &amp; Phasen</h3><small>Zählerstand Archiv: '.$esc($cycles['ArchiveAt']??$archive['ArchiveAt']??'–').' · Phasenarchiv: '.$esc($archive['ArchiveAt']??'–').' · Phasenabdeckung '.$num($archive['CoveragePercent']??null).'%</small><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px;margin:10px 0">';
            foreach (['Day'=>'Heute','Week'=>'Diese Kalenderwoche','Month'=>'Dieser Monat'] as $key=>$label) {
                $period=$archive[$key]??[];$cp=$cycles[$key]??[];
                $html.='<div style="padding:8px;background:#fff4e8;border-radius:8px"><small>'.$esc($label).'</small><strong style="display:block;font-size:21px">'.$esc($cp['ObservedIncrements']??'–').'</strong><small>Zählerschritte beobachtet</small><br><small>'.$esc($period['ObservedStarts']??'–').' Phasenstarts · '.$num($period['CoveragePercent']??null).'% Abdeckung</small></div>';
            }
            $html.='</div>';
            $memory=$archive['HistoryMemory']??[];
            if ($memory) {
                if (($memory['State']??'')==='MemoryBudgetExceeded')
                    $html.='<p style="color:#a05a20"><b>Phasenarchiv vorübergehend nicht ausgewertet:</b> PHP-Speicherbudget erreicht. Übrige Heizungsanalyse unabhängig.</p>';
                elseif (is_int($memory['ActualStart']??null))
                    $html.='<p><b>Ausgewertetes Phasenfenster:</b> '.$esc($at($memory['ActualStart'])).' bis '.$esc($at($archive['End']??null)).($memory['ActualStart']>($memory['RequestedStart']??$memory['ActualStart'])?' · speicherbedingt verkürzt; keine vollständige Monatsstatistik':'').'</p>';
            }
            $latest=$cycles['Total']['LatestIncreaseAt']??null;
            $html.='<p>Letzte Zählererhöhung: <b>'.$esc($at($latest)).'</b> · Zählersprünge: '.$esc($cycles['Total']['JumpEvents']??'–').' · Rücksetzungen: '.$esc($cycles['Total']['ResetEvents']??'–').'</p>';
            if ($valid&&isset($m['operationCycles'],$cycles['LastValue'])&&$m['operationCycles']>$cycles['LastValue'])
                $html.='<p><b>Live seit letztem Archivwert: +'.$esc($m['operationCycles']-$cycles['LastValue']).' Zählerschritte</b> (nicht zusätzlich zu den historischen Perioden addiert).</p>';
            $html.='<p>Der Betriebszähler ist kein verifizierter Start-/Endzeitpunkt. '.$esc($cycles['Detail']??'Zählerarchiv noch nicht verfügbar.').'</p><p>Letzter archivisch beobachteter Start: <b>'.$esc($at($archive['LastIgnition']??null)).'</b> · Ende: '.$esc($at($archive['LastEnd']??null)).'</p>';
            if (isset($archive['PartialObservationCount'])) {
                $html.='<details><summary>Rohfragmente (keine Abbrände): '.$esc($archive['PartialObservationCount']).'</summary>';
                foreach(array_slice($archive['PartialObservations']??[],0,12) as $f)
                    $html.='<div>'.$esc($at($f['FirstObservedAt'])).' – '.$esc($at($f['LastObservedAt'])).' · '.$esc(implode(', ',$f['Phases'])).' · Spitze '.$num($f['PeakC']).' °C</div>';
                foreach ($archive['PartialRoomResponse']??[] as $f) {
                    $html.='<div style="margin-top:8px"><b>'.$esc($at($f['FirstObservedAt'])).' · Raumänderung innerhalb beobachteter Teilphase</b>';
                    foreach ($f['Rooms'] as $name=>$v) $html.='<div>'.$esc($name).' ('.$esc($v['Relation']).') · '.$num($v['DeltaK'],2).' K / '.$num($f['ObservedMinutes'],0).' min</div>';
                    $html.='</div>';
                }
                $html.='<p>Keine zusätzlichen Heizstarts: mehrere Fragmente können zum selben Abbrand gehören.</p></details>';
            }
            if (!empty($cycles['Daily'])) {
                $html.='<div style="display:flex;align-items:end;gap:4px;overflow-x:auto;min-height:80px" aria-label="Beobachtete Zählerschritte der letzten Tage">';
                $days=array_slice($cycles['Daily'],-14);$max=max(1,...array_map(static fn($v)=>(int)($v['ObservedIncrements']??0),$days));
                foreach ($days as $day) {
                    $count=$day['ObservedIncrements']??null;$height=$count===null?4:max(3,round(46*$count/$max));
                    $html.='<div style="min-width:30px;text-align:center" title="'.$esc($day['Date'].' · '.($count??'nicht belegt').' Zählerschritte').'"><small>'.$esc($count??'–').'</small><div style="height:'.$esc($height).'px;background:'.($count===null?'#c2cbd1':'#d78336').';border-radius:3px"></div><small>'.$esc(substr($day['Date'],8,2)).'.</small></div>';
                }
                $html.='</div>';
            }
            if (!empty($archive['ResponseSummary']['Rooms'])) {
                $html.='<details><summary>Mittlere beobachtete Raumtemperaturänderung</summary>';
                foreach ($archive['ResponseSummary']['Rooms'] as $name=>$v) {
                    $html.='<div><b>'.$esc($name).'</b>';
                    foreach ($v['Points'] as $p) if ($p['Hours']>0) $html.=' · +'.$esc($p['Hours']).'h: '.$num($p['MeanDeltaK'],2).' K (n='.$esc($p['Episodes']).')';
                    $html.='</div>';
                }
                $html.='<p>'.$esc($archive['ResponseSummary']['Detail']).'</p></details>';
            }
            foreach (array_slice($archive['Episodes']??[],0,8) as $e) {
                $html.='<details style="margin-top:10px"><summary><b>'.$esc($at($e['StartAt'])).'</b> · '.$esc($e['State']).' · Spitze '.$num($e['PeakC']).' °C · Dauer '.$num(isset($e['DurationSeconds'])?$e['DurationSeconds']/60:null,0).' min</summary>';
                if (!empty($e['Cooldown'])) {
                    $html.='<p>Abkühlverlauf nach beobachtetem Ende:</p>'.self::cooldownChart($e['Cooldown']).'<p>';
                    foreach ($e['Cooldown'] as $p) $html.=$esc('+'.$p['Hours'].'h: '.$num($p['TemperatureC']).' °C').' · ';
                    $html.='</p>';
                }
                foreach ($e['RoomResponse']??[] as $name=>$room) {
                    $html.='<div><b>'.$esc($name).'</b> ('.$esc($room['Relation']).') · Start '.$num($room['BaselineC']).' °C';
                    foreach ($room['Points'] as $p) if ($p['Hours']>0) $html.=' · +'.$esc($p['Hours']).'h: '.$num($p['DeltaK'],2).' K';
                    $html.='</div>';
                }
                $energy=$e['FernwaermeComparison']??[];
                $html.='<p>Fernwärme Gesamtstation: 6 h vorher '.$num($energy['Before']['EnergyKWh']??null).' kWh / nachher '.$num($energy['After']['EnergyKWh']??null).' kWh (kein Einsparungsnachweis).</p></details>';
            }
            $html.='<details><summary>Archivquellen und Loggingstatus</summary>';
            foreach ($archive['ArchiveLogging']??[] as $key=>$log)
                $html.='<div>'.$esc($key).' #'.$esc($log['VariableID']).' · '.$esc($log['State']).(isset($log['HistoryReadState'])?' · '.$esc($log['HistoryReadState']):'').(!empty($log['Required'])?' · erforderlich':'').'</div>';
            $html.='</details><p style="font-size:12px;color:#607486">'.$esc($archive['Detail']??'').'</p></section>';
        }
        return $html.'<p style="font-size:12px;color:#607486;margin:10px 0 0">Wärmeverbund und beobachtete Temperaturänderung; keine gemessene Ofenleistung oder Fernwärmeeinsparung. Statusphase ist keine Sicherheitsfreigabe.</p></div>';
    }
}

