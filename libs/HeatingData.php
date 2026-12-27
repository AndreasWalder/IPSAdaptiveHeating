<?php
declare(strict_types=1);

/** Small per-analysis LRU cache: cache eviction changes only query reuse, not
 * the time window, completeness, duration or values returned to the caller. */
final class IPSAHHistoryCache
{
    private array $entries=[];
    private int $rows=0;
    private int $peakRows=0;
    private int $evictions=0;

    public function __construct(private int $maxRows=8*1000,private int $maxEntries=48) {}

    public function get(int $id,callable $load): array
    {
        if (isset($this->entries[$id])) {
            $entry=$this->entries[$id];unset($this->entries[$id]);
            $this->entries[$id]=$entry;
            return $entry;
        }
        $entry=$load($id);$size=count($entry['Rows']??[]);
        // Large results are consumed by the caller but never pinned to the cache.
        if ($size>$this->maxRows||$this->maxEntries<1) return $entry;
        while ($this->entries&&($this->rows+$size>$this->maxRows||count($this->entries)>=$this->maxEntries)) {
            $key=array_key_first($this->entries);
            $this->rows-=count($this->entries[$key]['Rows']??[]);
            unset($this->entries[$key]);$this->evictions++;
        }
        $this->entries[$id]=$entry;$this->rows+=$size;$this->peakRows=max($this->peakRows,$this->rows);
        return $entry;
    }

    public function metrics(): array
    {
        return ['Rows'=>$this->rows,'Entries'=>count($this->entries),'PeakRows'=>$this->peakRows,'Evictions'=>$this->evictions,'MaxRows'=>$this->maxRows];
    }

    public function clear(): void {$this->entries=[];$this->rows=0;}
}

final class IPSAdaptiveHeatingData
{
    // Parent traversal also detects links to our own variables outside the excluded branch.
    public static function isInSubtree(int $node,int $ancestor): bool
    {
        if ($ancestor<=1) return false;
        $seen=[];
        while ($node>0&&IPS_ObjectExists($node)&&!isset($seen[$node])) {
            if ($node===$ancestor) return true;
            $seen[$node]=true;
            $node=IPS_GetParent($node);
        }
        return false;
    }

    public static function validateRoot(int $root,int $exclude=0): void
    {
        if ($root<=1||!IPS_ObjectExists($root)) throw new RuntimeException('Gültigen Heizungszweig wählen.');
        // The module may be below the root, but the root itself cannot be inside the module.
        if (self::isInSubtree($root,$exclude)) throw new RuntimeException('Heizungszweig darf nicht die Modulinstanz selbst oder eines ihrer Unterobjekte sein.');
    }

    public static function scan(int $root,int $exclude=0): array
    {
        self::validateRoot($root,$exclude);
        $objects=[]; $variables=[]; $seen=[]; $pending=[$root];
        while ($pending) {
            $id=(int)array_pop($pending);
            if ($id===$exclude || isset($seen[$id]) || !IPS_ObjectExists($id)) continue;
            $seen[$id]=true;
            $o=IPS_GetObject($id);
            $row=['ID'=>$id,'ParentID'=>$o['ParentID'],'Type'=>$o['ObjectType'],'Name'=>$o['ObjectName'],
                'Path'=>IPS_GetLocation($id),'Hidden'=>$o['ObjectIsHidden']??false,'Disabled'=>$o['ObjectIsDisabled']??false];
            $target=$id;
            if ($o['ObjectType']===6) {
                $target=(int)IPS_GetLink($id)['TargetID'];
                if (self::isInSubtree($target,$exclude)) continue;
                $row['TargetID']=$target;
            }
            $objects[]=$row;
            foreach (IPS_GetChildrenIDs($id) as $child) $pending[]=$child;
            if (!IPS_ObjectExists($target) || IPS_GetObject($target)['ObjectType']!==2) continue;
            if (!isset($variables[$target])) {
                $v=IPS_GetVariable($target); $vo=IPS_GetObject($target);
                $value=GetValue($target);
                try { $formatted=GetValueFormatted($target); } catch(Throwable $e) { $formatted=is_scalar($value)?(string)$value:''; }
                $variables[$target]=['ID'=>$target,'Path'=>IPS_GetLocation($target),'Name'=>IPS_GetName($target),
                    'Type'=>$v['VariableType'],'Profile'=>($v['VariableCustomProfile']??'')?:($v['VariableProfile']??''),
                    'ActionID'=>($v['VariableCustomAction']??0)?:($v['VariableAction']??0),
                    'Updated'=>$v['VariableUpdated']??0,'CurrentValue'=>$value,'FormattedValue'=>$formatted,
                    'Hidden'=>$vo['ObjectIsHidden']??false,'Disabled'=>$vo['ObjectIsDisabled']??false,'References'=>[]];
            }
            $variables[$target]['References'][]=$row['Path'];
        }
        return ['RootID'=>$root,'RootPath'=>IPS_GetLocation($root),'Objects'=>$objects,'Variables'=>array_values($variables)];
    }

    public static function normalizeRoom(string $s): string
    {
        $s=str_replace('_',' ',trim($s));
        $s=preg_replace('/^KG\s+/iu','Keller ',$s);
        $s=preg_replace('/\bHoppyraum\b/iu','Hobbyraum',$s);
        $s=preg_replace('/\s+Heizung$/iu','',$s);
        return preg_replace('/\s+/u',' ',trim($s));
    }

    public static function candidates(array $data): array
    {
        $rooms=[]; $outdoor=[]; $assigned=[]; $vars=[]; $objects=[];
        foreach ($data['Variables'] as $v) $vars[$v['ID']]=$v;
        foreach ($data['Objects'] as $o) $objects[$o['ID']]=$o;
        $root=$data['RootPath'].'\\';
        $add=static function(string $room,string $role,int $id,string $detail='') use (&$rooms,&$assigned,$vars,$objects) {
            if (!isset($vars[$id])) return;
            $room=self::normalizeRoom($room);
            if ($room==='') return;
            $v=$vars[$id]; $o=$objects[$id]??[];
            $rooms[$room][$role][$id]=['ID'=>$id,'Circuit'=>$detail,'CurrentValue'=>$v['CurrentValue'],
                'FormattedValue'=>$v['FormattedValue'],'Profile'=>$v['Profile']??'','ActionID'=>$v['ActionID']??0,
                'Hidden'=>$v['Hidden']??$o['Hidden']??null,'Disabled'=>$v['Disabled']??$o['Disabled']??null,
                'Path'=>$v['Path'],'Updated'=>$v['Updated']??0];
            $assigned[$id]=true;
        };
        // First pass: known room names from actual setpoint and demand objects.
        $known=[];
        foreach ($data['Objects'] as $o) {
            if (strpos($o['Path'],$root)!==0) continue;
            $parts=explode('\\',substr($o['Path'],strlen($root)));
            if (count($parts)<2) continue;
            [$branch,$name]=$parts;
            if (in_array($branch,['Soll','Basissollwert','SollwertTaster','Stellgröße'],true) &&
                preg_match('/^(.+?)\s+(?:Basissollwert|Solltemperatur|(?:Status\s+)?SollwertTaster|\([^)]+\)\s+Stellgröße)\s*$/iu',$name,$m)) {
                $room=self::normalizeRoom($m[1]); $known[$room]=$room;
            }
        }
        usort($known,static fn($a,$b)=>strlen($b)<=>strlen($a));
        foreach ($data['Objects'] as $o) {
            if (strpos($o['Path'],$root)!==0 || !in_array($o['Type'],[2,6],true)) continue;
            $parts=explode('\\',substr($o['Path'],strlen($root)));
            if (count($parts)!==3) continue;
            [$branch,$name,$leaf]=$parts;
            $id=(int)($o['TargetID']??$o['ID']);
            if (!isset($vars[$id])) continue;
            $v=$vars[$id];
            $numeric=in_array($v['Type'],[1,2],true)&&is_numeric($v['CurrentValue']);
            $temp=$numeric&&strpos((string)$v['FormattedValue'],'°C')!==false;
            switch ($branch) {
                case 'Ist':
                    if (!$temp) break;
                    if (preg_match('/^(Aussen|Außen)\s+.*Temperatur$/iu',$name)) { $outdoor[$id]=$id; $assigned[$id]=true; break; }
                    if (!preg_match('/^(.+?)\s+Ist(?:temperatur|tepmeratur)(?:\s+(.+))?$/iu',$name,$m)) break;
                    $room=self::normalizeRoom($m[1]); $sensor=$m[2]??'';
                    foreach ($known as $k) if (strpos($room,$k.' ')===0) { $sensor=trim(substr($room,strlen($k)).' '.$sensor); $room=$k; break; }
                    $add($room,'isttemperatur',$id,$sensor); break;
                case 'Soll':
                    if ($temp&&preg_match('/^(.+?)\s+Solltemperatur$/iu',$name,$m)) $add($m[1],'solltemperatur',$id);
                    break;
                case 'Basissollwert':
                    if (!preg_match('/^(.+?)\s+Basissollwert\s*$/iu',$name,$m)) break;
                    if ($leaf==='Status Wochenplan') $add($m[1],'wochenplan',$id);
                    elseif ($temp&&$o['Type']===6) $add($m[1],'sollwertvorgabe',$id);
                    elseif ($temp&&($leaf==='ValueZuKNX'||($o['Disabled']??false)||($o['Hidden']??false))) $add($m[1],'basissollwert_technisch',$id);
                    elseif ($temp) { $add($m[1],'basissollwert',$id); $add($m[1],'sollwertvorgabe',$id); }
                    break;
                case 'SollwertTaster':
                    if ($temp&&preg_match('/^(.+?)(?:\s+Status)?\s+SollwertTaster$/iu',$name,$m)) $add($m[1],'sollwerttaster',$id);
                    break;
                case 'Stellgröße':
                    if ($numeric&&strpos((string)$v['FormattedValue'],'%')!==false&&preg_match('/^(.+?)\s+\(([^)]+)\)\s+Stellgröße$/iu',$name,$m)) $add($m[1],'stellgroesse',$id,$m[2]);
                    break;
                case 'Zentral':
                    if (preg_match('/^(.+?)\s+Betriebsart$/iu',$name,$m)) {
                        $room=self::normalizeRoom($m[1]);
                        // A numbered mode object is not a separate room if the base room is known.
                        if (preg_match('/^(.+?)\s+\d+$/u',$room,$baseName)&&in_array($baseName[1],$known,true)) $room=$baseName[1];
                        $add($room,'betriebsart',$id);
                    }
                    break;
                case 'Status':
                    if (preg_match('/^(.+?)\s+Status$/iu',$name,$m)) $add($m[1],'heizstatus',$id);
                    break;
            }
        }
        $thermostat=[];
        foreach ($data['Objects'] as $o) {
            if ($o['Type']===6&&(strpos($o['Path'],$root.'Termostat\\')===0||strpos($o['Path'],$root.'Thermostat\\')===0)) $thermostat[(int)$o['TargetID']]=true;
        }
        ksort($rooms); $result=[];
        foreach ($rooms as $room=>$roles) {
            // Status-only objects (e.g. solar pump locks) are not rooms.
            if (empty($roles['isttemperatur'])&&empty($roles['solltemperatur'])&&empty($roles['stellgroesse'])) continue;
            foreach ($roles as &$items) $items=array_values($items); unset($items);
            $sensors=$roles['isttemperatur']??[];
            $linked=array_values(array_filter($sensors,static fn($x)=>isset($thermostat[$x['ID']])));
            $primary=count($linked)===1?$linked[0]['ID']:(count($sensors)===1?$sensors[0]['ID']:null);
            $targets=$roles['sollwertvorgabe']??[];
            $setpoint=count($targets)===1?$targets[0]['ID']:null;
            $circuits=$roles['stellgroesse']??[];
            $types=array_unique(array_map(static fn($x)=>$x['Circuit'],$circuits));
            $strategy=!$circuits?'Beobachtung':(count($types)>1?'Gemischt':(preg_match('/Fussboden|Fußboden/iu',reset($types))?'Fussboden':(preg_match('/Radiator/iu',reset($types))?'Radiator':'Unbekannt')));
            $issues=[];
            if (!$primary) $issues[]='Raumfühler nicht eindeutig';
            if ($circuits&&!$setpoint) $issues[]='Sollwertvorgabe nicht eindeutig';
            if (count($sensors)>1) $issues[]='Mehrere Temperaturfühler; Reglerquelle prüfen';
            if (!$circuits) $issues[]='Keine Stellgröße gefunden';
            $result[]=['Room'=>$room,'Strategy'=>$strategy,'PrimarySensorID'=>$primary,'SetpointCandidateID'=>$setpoint,
                'Candidates'=>$roles,'ReviewRequired'=>$issues,'WriteEnabled'=>false];
        }
        return ['Rooms'=>$result,'OutdoorIDs'=>array_values($outdoor),'UnassignedIDs'=>array_values(array_diff(array_keys($vars),array_keys($assigned)))];
    }

    public static function history(int $archive,int $id,int $start,int $end,int $learningStart=0,?int $maxRows=null): array
    {
        if ($maxRows!==null&&$maxRows<1) return ['Rows'=>[],'QueryComplete'=>false,'BoundaryRecordUsed'=>false,'RowBudgetExceeded'=>true];
        $rows=[]; $complete=true; $windows=[];
        $budgetExceeded=static fn()=>['Rows'=>[],'QueryComplete'=>false,'BoundaryRecordUsed'=>false,'RowBudgetExceeded'=>true];
        for ($t=$start;$t<=$end;$t+=86400) $windows[]=[$t,min($t+86399,$end)];
        while ($windows) {
            [$a,$b]=array_pop($windows);
            // Limit the next allocation as well as the accumulated result. A bounded
            // read must never masquerade as a complete window if its budget runs out.
            $limit=$maxRows===null?10*1000:min(1000,max(1,$maxRows-count($rows)+1));
            try { $part=AC_GetLoggedValues($archive,$id,$a,$b,$limit); }
            catch(Throwable $e) { $complete=false; continue; }
            if (!is_array($part)) { $complete=false; continue; }
            if ($maxRows!==null&&count($part)>$maxRows-count($rows)) return $budgetExceeded();
            if (count($part)>=$limit&&$a<$b) { $m=intdiv($a+$b,2); $windows[]=[$a,$m]; $windows[]=[$m+1,$b]; unset($part); continue; }
            if (count($part)>=$limit) $complete=false;
            foreach ($part as $r) if ($r['TimeStamp']>=$start&&$r['TimeStamp']<=$end) $rows[]=$r;
            unset($part);
        }
        // Symcon logs changes, not repeated updates. Read one boundary record only
        // to account for its documented duration inside the requested window.
        // Never extend a record artificially or include time before LearningStart.
        $anchor=false;
        if ($complete&&$start>1&&($learningStart===0||$learningStart<$start)) {
            try {
                $prior=AC_GetLoggedValues($archive,$id,$learningStart,$start-1,1);
                if (is_array($prior)&&isset($prior[0]['TimeStamp'],$prior[0]['Duration'])) {
                    $r=$prior[0]; $ts=(int)$r['TimeStamp'];
                    if ($ts<$start&&$ts>=$learningStart&&$ts+max(0,(int)$r['Duration'])>$start) {
                        if ($maxRows!==null&&count($rows)>=$maxRows) return $budgetExceeded();
                        $rows[]=$r; $anchor=true;
                    }
                }
            } catch(Throwable $e) { $complete=false; }
        }
        return ['Rows'=>$rows,'QueryComplete'=>$complete,'BoundaryRecordUsed'=>$anchor];
    }

    public static function stats(array $rows,int $start,int $end,float $low=-60,float $high=150): array
    {
        usort($rows,static fn($a,$b)=>$a['TimeStamp']<=>$b['TimeStamp']);
        $duration=0; $weighted=0; $zero=0; $longest=0; $run=0; $min=null; $max=null; $prevEnd=null; $invalid=0;
        foreach ($rows as $i=>$r) {
            $x=$r['Value']??null;
            if (!is_numeric($x)||!is_finite((float)$x)||(float)$x<$low||(float)$x>$high) { $invalid++; $run=0; continue; }
            $a=max($start,(int)$r['TimeStamp']);
            $b=min($end,(int)$r['TimeStamp']+max(0,(int)($r['Duration']??0)),(int)($rows[$i+1]['TimeStamp']??$end));
            if ($b<=$a) continue;
            $d=$b-$a; $x=(float)$x;
            if ($prevEnd!==$a) $run=0;
            $duration+=$d; $weighted+=$d*$x; $min=$min===null?$x:min($min,$x); $max=$max===null?$x:max($max,$x);
            if ($x==0) { $zero+=$d; $run+=$d; $longest=max($longest,$run); } else $run=0;
            $prevEnd=$b;
        }
        return ['CoverageHours'=>round($duration/3600,2),'CoveragePercent'=>round(100*$duration/max(1,$end-$start),1),
            'Mean'=>$duration?round($weighted/$duration,2):null,'Min'=>$min,'Max'=>$max,'InvalidSamples'=>$invalid,
            'ZeroPercent'=>$duration?round(100*$zero/$duration,1):null,'LongestZeroHours'=>$duration?round($longest/3600,2):null,
            'CurrentZeroHours'=>$prevEnd!==null&&$end-$prevEnd<=300?round($run/3600,2):null];
    }
}

