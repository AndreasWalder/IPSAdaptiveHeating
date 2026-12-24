<?php
declare(strict_types=1);

/** Observational diagnostics; no actuator commands, source attribution or heat balance. */
final class IPSAHHeatContext
{
    public static function topology(string $override,bool $knownInstallation): array
    {
        if (trim($override)==='') {
            return ['Source'=>'NotConfigured','Stoves'=>[],'OpenConnections'=>[],'ConditionalConnections'=>[],
                'ComparisonRooms'=>[],'RoomAreas'=>[],'UnassignedAreas'=>[]];
        }
        $v=json_decode($override,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($v)||array_diff(array_keys($v),['Stoves','OpenConnections','ConditionalConnections','ComparisonRooms','RoomAreas','UnassignedAreas'])) throw new RuntimeException('Wärmeverbund: ungültige Konfiguration.');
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
        $conditional=$v['ConditionalConnections']??[];
        if (!is_array($conditional)||!array_is_list($conditional)||count($conditional)>30) throw new RuntimeException('Wärmeverbund: ungültige Türverbindungen.');
        $doors=[];
        foreach ($conditional as $l) {
            if (!is_array($l)||!$nameOK($l['From']??null)||!$nameOK($l['To']??null)||$l['From']===$l['To']
                ||($l['Kind']??'Door')!=='Door'||($l['State']??'Unknown')!=='Unknown')
                throw new RuntimeException('Wärmeverbund: Tür ohne bestätigten Live-Zustand nur als Unknown konfigurieren.');
            $pair=[$l['From'],$l['To']];sort($pair);$key=json_encode($pair);
            if (isset($seen[$key])) throw new RuntimeException('Wärmeverbund: Verbindung doppelt.');
            $seen[$key]=true;$doors[]=['From'=>$l['From'],'To'=>$l['To'],'Kind'=>'Door','State'=>'Unknown'];
        }
        $comparison=$v['ComparisonRooms']??[];
        if (!is_array($comparison)||!array_is_list($comparison)||count($comparison)>40) throw new RuntimeException('Wärmeverbund: ungültige Vergleichsräume.');
        foreach ($comparison as $name) if (!$nameOK($name)) throw new RuntimeException('Wärmeverbund: ungültiger Vergleichsraum.');
        $comparison=array_values(array_unique($comparison));
        $areaOK=static fn($a)=>(is_int($a)||is_float($a))&&is_finite((float)$a)&&$a>0&&$a<=1000;
        $areas=$v['RoomAreas']??[];$unassigned=$v['UnassignedAreas']??[];
        if (!is_array($areas)||!array_is_list($areas)||count($areas)>60||!is_array($unassigned)||!array_is_list($unassigned)||count($unassigned)>60)
            throw new RuntimeException('Wärmeverbund: ungültige Flächenliste.');
        $mapped=[];$geometry=[];$pending=[];
        foreach ($areas as $a) {
            if (!is_array($a)||!$areaOK($a['AreaM2']??null)||!is_array($a['Rooms']??null)||!array_is_list($a['Rooms'])||count($a['Rooms'])<1||count($a['Rooms'])>10
                ||!is_bool($a['Confirmed']??true)||!is_string($a['Note']??'')||strlen($a['Note']??'')>300)
                throw new RuntimeException('Wärmeverbund: Fläche benötigt Raumliste und positive m².');
            foreach ($a['Rooms'] as $name) {
                if (!$nameOK($name)||isset($mapped[$name])) throw new RuntimeException('Wärmeverbund: Raumfläche doppelt oder ungültig.');
                $mapped[$name]=true;
            }
            $components=$a['ComponentAreasM2']??[];
            if (!is_array($components)||!array_is_list($components)) throw new RuntimeException('Wärmeverbund: ungültige Teilflächen.');
            if ($components) {
                if (count($components)!==count($a['Rooms'])) throw new RuntimeException('Wärmeverbund: Anzahl Teilflächen passt nicht.');
                foreach ($components as $component) if (!$areaOK($component)) throw new RuntimeException('Wärmeverbund: ungültige Teilfläche.');
                if (abs(array_sum($components)-$a['AreaM2'])>0.010001) throw new RuntimeException('Wärmeverbund: Summe der Teilflächen stimmt nicht.');
            }
            $geometry[]=['Rooms'=>$a['Rooms'],'AreaM2'=>round((float)$a['AreaM2'],2),'Confirmed'=>$a['Confirmed']??true,'Note'=>$a['Note']??'','ComponentAreasM2'=>$components];
        }
        foreach ($unassigned as $a) {
            if (!is_array($a)||!$nameOK($a['Name']??null)||!$areaOK($a['AreaM2']??null)||!is_string($a['Note']??'')||strlen($a['Note']??'')>300)
                throw new RuntimeException('Wärmeverbund: ungültige nicht zugeordnete Planfläche.');
            $pending[]=['Name'=>$a['Name'],'AreaM2'=>round((float)$a['AreaM2'],2),'Note'=>$a['Note']??''];
        }
        return ['Source'=>'Manual','Stoves'=>$out,'OpenConnections'=>$connections,'ConditionalConnections'=>$doors,'ComparisonRooms'=>$comparison,'RoomAreas'=>$geometry,'UnassignedAreas'=>$pending];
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

    /** Topological reachability, not a physical heat-flow model. Direct sources outrank open paths;
     * a door of unknown state never becomes an open path. */
    public static function relations(array $t): array
    {
        $relations=[];$queue=[];
        foreach ($t['Stoves']??[] as $s) foreach ($s['Rooms'] as $room) {
            $relations[$room]='direct';$queue[]=$room;
        }
        for ($i=0;$i<count($queue);$i++) {
            $room=$queue[$i];
            foreach ($t['OpenConnections']??[] as $l) {
                $next=$l['From']===$room?$l['To']:($l['To']===$room?$l['From']:null);
                if ($next!==null&&!isset($relations[$next])) {$relations[$next]='indirect';$queue[]=$next;}
            }
        }
        $open=$relations;
        foreach ($t['ConditionalConnections']??[] as $l) {
            if (isset($open[$l['From']])&&!isset($open[$l['To']])) $relations[$l['To']]='conditional';
            if (isset($open[$l['To']])&&!isset($open[$l['From']])) $relations[$l['From']]='conditional';
        }
        foreach ($t['ComparisonRooms']??[] as $name) if (!isset($relations[$name])) $relations[$name]='comparison';
        return $relations;
    }

    private static function possibleRange(array $areas,array $values): ?array
    {
        if (!$areas||count($areas)!==count($values)) return null;
        sort($areas,SORT_NUMERIC);sort($values,SORT_NUMERIC);$reverse=array_reverse($values);
        $lo=0.0;$hi=0.0;
        foreach ($areas as $i=>$a) {$lo+=$a*$reverse[$i];$hi+=$a*$values[$i];}
        $sum=array_sum($areas);
        return ['Min'=>round($lo/$sum,2),'Max'=>round($hi/$sum,2)];
    }

    /** The denominator is explicitly the matched and usable area, never assumed whole-house area.
     * Joint room areas are retained as a total but not split into invented individual areas. */
    public static function geometry(array $t,array $rows): array
    {
        $by=array_column($rows,null,'Room');$relations=self::relations($t);
        $roomMap=[];$groups=[];$unmapped=[];$scopes=['Haus'=>array_keys($by)];
        foreach ($by as $name=>$r) {
            $floor=explode(' ',$name,2)[0];$floor=in_array($floor,['EG','OG','Keller'],true)?$floor:'Weitere';
            $scopes[$floor][]=$name;
            if (isset($relations[$name])) $scopes['Kachelofen: '.$relations[$name]][]=$name;
        }
        foreach ($t['RoomAreas']??[] as $a) {
            $matched=array_values(array_intersect($a['Rooms'],array_keys($by)));
            $entry=$a+['MatchedRooms'=>$matched,'FullyMatched'=>count($matched)===count($a['Rooms'])];
            // If all individual sizes are known but the names are not, bound the possible
            // weighted mean over every assignment (rearrangement inequality), without picking one.
            if ($a['Confirmed']&&$entry['FullyMatched']&&count($matched)>1&&!empty($a['ComponentAreasM2'])) {
                $values=[];$demands=[];$deltas=[];$sensors=[];
                foreach ($matched as $name) {
                    $r=$by[$name];$id=(int)($r['SensorID']??0);
                    $fresh=($r['SensorQuality']['SelectedState']??null)==='Fresh'||(!isset($r['SensorQuality'])&&!empty($r['Fresh']));
                    if (!$fresh||!is_numeric($r['CurrentTemperature']??null)||!is_finite((float)$r['CurrentTemperature'])||$id<=1||isset($sensors[$id])) continue;
                    $sensors[$id]=true;$values[]=(float)$r['CurrentTemperature'];
                    if (($r['Heating']??'')==='Fussboden'&&!empty($r['Fresh'])&&is_numeric($r['CurrentTarget']??null)&&is_finite((float)$r['CurrentTarget'])&&is_numeric($r['Demand']??null)&&is_finite((float)$r['Demand'])&&$r['Demand']>=0&&$r['Demand']<=100) {
                        $demands[]=(float)$r['Demand'];$deltas[]=(float)$r['CurrentTemperature']-(float)$r['CurrentTarget'];
                    }
                }
                $entry['PossibleWeightedRange']=['TemperatureC'=>self::possibleRange($a['ComponentAreasM2'],$values),
                    'DemandPercent'=>self::possibleRange($a['ComponentAreasM2'],$demands),'ActualTargetDeltaK'=>self::possibleRange($a['ComponentAreasM2'],$deltas)];
            }
            $groups[]=$entry;
            foreach ($matched as $name) $roomMap[$name]=['AreaM2'=>count($a['Rooms'])===1&&$a['Confirmed']?$a['AreaM2']:null,
                'GroupAreaM2'=>$a['AreaM2'],'GroupRooms'=>$a['Rooms'],'Confirmed'=>$a['Confirmed'],'Note'=>$a['Note']];
            foreach (array_diff($a['Rooms'],$matched) as $name) $unmapped[]=$name;
        }
        $metrics=[];
        foreach ($scopes as $scope=>$names) {
            $known=0.0;$joint=0.0;$tentative=0.0;$tempArea=0.0;$temp=0.0;$demandArea=0.0;$demand=0.0;$delta=0.0;$covered=[];$seenSensors=[];
            foreach ($groups as $g) {
                if (!$g['FullyMatched']||array_diff($g['Rooms'],$names)) continue;
                if (!$g['Confirmed']) {$tentative+=$g['AreaM2'];continue;}
                $a=$g['AreaM2'];$known+=$a;
                if (count($g['Rooms'])!==1) {$joint+=$a;continue;}
                $name=$g['Rooms'][0];$r=$by[$name];$sensor=(int)($r['SensorID']??0);
                $fresh=($r['SensorQuality']['SelectedState']??null)==='Fresh'||(!isset($r['SensorQuality'])&&!empty($r['Fresh']));
                if (!$fresh||!is_numeric($r['CurrentTemperature']??null)||!is_finite((float)$r['CurrentTemperature'])||$sensor<=1||isset($seenSensors[$sensor])) continue;
                $seenSensors[$sensor]=true;$covered[]=$name;$tempArea+=$a;$temp+=$a*(float)$r['CurrentTemperature'];
                if (($r['Heating']??'')==='Fussboden'&&!empty($r['Fresh'])&&is_numeric($r['CurrentTarget']??null)&&is_finite((float)$r['CurrentTarget'])&&is_numeric($r['Demand']??null)&&is_finite((float)$r['Demand'])&&$r['Demand']>=0&&$r['Demand']<=100) {
                    $demandArea+=$a;$demand+=$a*(float)$r['Demand'];$delta+=$a*((float)$r['CurrentTemperature']-(float)$r['CurrentTarget']);
                }
            }
            $metrics[$scope]=['RoomCount'=>count($names),'ConfirmedMappedAreaM2'=>round($known,2),'JointAreaM2'=>round($joint,2),
                'TentativeAreaM2'=>round($tentative,2),'TemperatureCoveredAreaM2'=>round($tempArea,2),'HeatingCoveredAreaM2'=>round($demandArea,2),
                'AreaWeightedTemperatureC'=>$tempArea>0?round($temp/$tempArea,2):null,
                'AreaWeightedDemandPercent'=>$demandArea>0?round($demand/$demandArea,2):null,
                'AreaWeightedActualTargetDeltaK'=>$demandArea>0?round($delta/$demandArea,2):null,
                'TemperatureCoveredRooms'=>$covered,'RoomsWithoutConfirmedIndividualArea'=>array_values(array_filter($names,static fn($name)=>!isset($roomMap[$name]['AreaM2']))),
                'FullAreaConfirmed'=>false];
        }
        return ['State'=>$groups?'Configured':'NotConfigured','RoomAreas'=>$roomMap,'AreaGroups'=>$groups,'UnknownRoomMappings'=>$unmapped,
            'UnassignedAreas'=>$t['UnassignedAreas']??[],'Scopes'=>$metrics,'WriteEnabled'=>false,
            'Detail'=>'Flächengewichtete Beobachtung nur bestätigter Einzelflächen mit frischen Messwerten. Gruppenflächen zählen einmal, ohne fiktive Verteilung. Keine Heizlast, Raumvolumen, Wärmeleistung oder Einsparung daraus ableitbar.'];
    }

    /** Area-hours based on the same per-hour archive bins as the thermal model. */
    public static function geometryArchive(array $t,array $rows,array $bins,int $start,int $end): array
    {
        if (empty($t['RoomAreas'])) return [];
        $out=[];
        for ($k=0,$n=(int)floor(($end-$start)/3600);$k<$n;$k++) {
            $hour=[];
            foreach ($rows as $r) {
                $b=$bins[$r['Room']]??[];$temp=$b['Temperature']??[];$target=$b['Target']??[];$demand=$b['Demand']??[];
                $hour[]=['Room'=>$r['Room'],'SensorID'=>$b['SensorID']??0,'Heating'=>$r['Heating']??'',
                    'Fresh'=>self::has($temp,$k),'CurrentTemperature'=>$temp[$k]??null,'CurrentTarget'=>$target[$k]??null,'Demand'=>$demand[$k]??null];
            }
            foreach (self::geometry($t,$hour)['Scopes'] as $name=>$v) {
                $o=$out[$name]??['TemperatureAreaHours'=>0.0,'HeatingAreaHours'=>0.0,'TemperatureHours'=>0,'HeatingHours'=>0,'TemperatureSum'=>0.0,'DemandSum'=>0.0,'DeltaSum'=>0.0];
                $ta=$v['TemperatureCoveredAreaM2'];$ha=$v['HeatingCoveredAreaM2'];
                if ($ta>0) {$o['TemperatureAreaHours']+=$ta;$o['TemperatureHours']++;$o['TemperatureSum']+=$ta*$v['AreaWeightedTemperatureC'];}
                if ($ha>0) {$o['HeatingAreaHours']+=$ha;$o['HeatingHours']++;$o['DemandSum']+=$ha*$v['AreaWeightedDemandPercent'];$o['DeltaSum']+=$ha*$v['AreaWeightedActualTargetDeltaK'];}
                $out[$name]=$o;
            }
        }
        foreach ($out as &$o) {
            $ta=$o['TemperatureAreaHours'];$ha=$o['HeatingAreaHours'];
            $o['AreaTimeWeightedTemperatureC']=$ta>0?round($o['TemperatureSum']/$ta,2):null;
            $o['AreaTimeWeightedDemandPercent']=$ha>0?round($o['DemandSum']/$ha,2):null;
            $o['AreaTimeWeightedActualTargetDeltaK']=$ha>0?round($o['DeltaSum']/$ha,2):null;
            $o['TemperatureAreaHours']=round($ta,2);$o['HeatingAreaHours']=round($ha,2);
            unset($o['TemperatureSum'],$o['DemandSum'],$o['DeltaSum']);
        }
        unset($o);
        return $out;
    }

    public static function renderGeometry(array $g,array $archive=[]): string
    {
        if (($g['State']??'')!=='Configured') return '<p>Raumflächen noch nicht konfiguriert; Wärmeverbund wird bereits ausgewertet.</p>';
        $esc=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $n=static fn($v,$unit)=>$v===null?'–':number_format((float)$v,2,',','.').' '.$unit;
        $labels=['Kachelofen: direct'=>'Kachelofen direkt','Kachelofen: indirect'=>'Offener Wärmeverbund','Kachelofen: conditional'=>'Türverbindung (unbekannt)','Kachelofen: comparison'=>'Vergleichsräume (kein bestätigter offener Pfad)'];
        $html='<section style="margin:12px 0;padding:14px;border:1px solid #8886;border-radius:12px"><h3 style="margin:0 0 10px">Gebäude · flächengewichtete Beobachtung</h3><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px">';
        foreach ($g['Scopes']??[] as $name=>$v) {
            $a=$archive[$name]??[];
            $html.='<div style="padding:10px;border:1px solid #8885;border-radius:9px"><b>'.$esc($labels[$name]??$name).'</b><div style="font-size:21px;font-weight:bold">'.$n($v['ConfirmedMappedAreaM2'],'m²').'</div><small>Zuordnungsfläche (nicht Gesamtfläche)</small><div>Temperatur '.$n($v['AreaWeightedTemperatureC'],'°C').' · '.$n($v['TemperatureCoveredAreaM2'],'m²').' erfasst</div><div>FBH '.$n($v['AreaWeightedDemandPercent'],'%').' · '.$n($v['HeatingCoveredAreaM2'],'m²').' erfasst</div><div>Ist–Soll '.$n($v['AreaWeightedActualTargetDeltaK'],'K').'</div>';
            if ($a) $html.='<div>Archiv: '.$n($a['AreaTimeWeightedTemperatureC'],'°C').' · '.$n($a['AreaTimeWeightedDemandPercent'],'%').' FBH · '.$n($a['HeatingAreaHours'],'m²·h').'</div>';
            if ($v['JointAreaM2']>0||$v['TentativeAreaM2']>0) $html.='<small>Gruppenfläche '.$n($v['JointAreaM2'],'m²').' · ungeprüfte Zuordnung '.$n($v['TentativeAreaM2'],'m²').'</small>';
            $html.='</div>';
        }
        $html.='</div><details><summary>Planflächen und fehlende Zuordnungen</summary>';
        foreach ($g['AreaGroups']??[] as $a) { $html.='<div>'.$esc(implode(', ',$a['Rooms'])).' · '.$n($a['AreaM2'],'m²').' · '.$esc(!$a['FullyMatched']?'Raum fehlt':(!$a['Confirmed']?'Zuordnung prüfen':(count($a['Rooms'])>1?'Gruppenfläche':'Einzelfläche'))).' · ' .$esc($a['Note']).'</div>';
            $range=$a['PossibleWeightedRange']['TemperatureC']??null;
            if ($range) $html.='<div>Möglicher flächengewichteter Temperaturbereich bei unbekannter Namenszuordnung: '.$n($range['Min'],'°C').' – '.$n($range['Max'],'°C').'</div>';
        }
        foreach ($g['UnassignedAreas']??[] as $a) $html.='<div>'.$esc($a['Name']).' · '.$n($a['AreaM2'],'m²').' · '.$esc($a['Note']).'</div>';
        foreach (($g['Scopes']['Haus']['RoomsWithoutConfirmedIndividualArea']??[]) as $name) $html.='<div>'.$esc($name).' · keine bestätigte Einzelfläche</div>';
        return $html.'</details><p style="font-size:12px">'.$esc($g['Detail']??'').'</p></section>';
    }

    /** Keep known shared/connected heating context out of positive evidence
     * that the central heating curve alone provides adequate warmth. */
    public static function affectedRooms(array $t): array
    {
        $names=[];
        foreach ($t['Stoves'] as $s) foreach ($s['Rooms'] as $room) $names[$room]=true;
        foreach ($t['OpenConnections'] as $l) {$names[$l['From']]=true;$names[$l['To']]=true;}
        foreach ($t['ConditionalConnections']??[] as $l) {$names[$l['From']]=true;$names[$l['To']]=true;}
        return array_keys($names);
    }

    private static function roomLinks(array $t,string $room): array
    {
        $stoves=[];$neighbours=[];$doors=[];
        foreach ($t['Stoves'] as $s) if (in_array($room,$s['Rooms'],true)) $stoves[]=$s['Name'];
        foreach ($t['OpenConnections'] as $l) {
            if ($l['From']===$room) $neighbours[]=$l['To'];
            if ($l['To']===$room) $neighbours[]=$l['From'];
        }
        foreach ($t['ConditionalConnections']??[] as $l) {
            if ($l['From']===$room) $doors[]=$l['To'];
            if ($l['To']===$room) $doors[]=$l['From'];
        }
        return ['SharedStoves'=>$stoves,'OpenNeighbours'=>array_values(array_unique($neighbours)),'ConditionalNeighbours'=>array_values(array_unique($doors))];
    }

    public static function live(array $t,array $rows): array
    {
        $out=[];$relations=self::relations($t);
        foreach ($rows as $r) {
            $links=self::roomLinks($t,$r['Room']);
            $fresh=!empty($r['Fresh'])&&is_numeric($r['CurrentTemperature']??null)&&is_numeric($r['CurrentTarget']??null)&&is_numeric($r['Demand']??null);
            $delta=$fresh?round((float)$r['CurrentTemperature']-(float)$r['CurrentTarget'],2):null;
            $warm=$fresh&&$delta>0.5&&(float)$r['Demand']<0.1;
            $state=!$fresh?'Unavailable':($warm?($links['SharedStoves']||$links['OpenNeighbours']||$links['ConditionalNeighbours']?'WarmWithoutDemandKnownHeatContext':'WarmWithoutDemandUnexplained'):'NoCurrentIndication');
            $out[$r['Room']]=$links+['StoveRelation'=>$relations[$r['Room']]??'none','LiveState'=>$state,'RoomMinusActualTargetK'=>$delta,'AttributionConfirmed'=>false,'WriteEnabled'=>false,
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
        $rooms=[];$groups=[];$links=[];$doors=[];
        foreach ($rows as $r) if (($r['Heating']??'')!=='Beobachtung') $rooms[$r['Room']]=self::overheating($bins[$r['Room']]??[]);
        foreach ($t['Stoves'] as $s) $groups[]=self::stove($s,$bins,$light,$start,$end,$tz);
        foreach ($t['OpenConnections'] as $l) $links[]=self::connection($l,$bins);
        foreach ($t['ConditionalConnections']??[] as $l) {
            $door=$l;unset($door['State']);$d=self::connection($door,$bins);$d['DoorState']='Unknown';
            $d['Limitation']='Türzustand nicht beobachtet: Temperaturvergleich allein beweist weder geöffnete Tür noch Wärmeübertragung.';
            $doors[]=$d;
        }
        return ['RoomOverheating'=>$rooms,'StoveCandidates'=>$groups,'OpenConnectionAnalysis'=>$links,'ConditionalConnectionAnalysis'=>$doors,'AreaWeightedArchive'=>self::geometryArchive($t,$rows,$bins,$start,$end)];
    }
}
