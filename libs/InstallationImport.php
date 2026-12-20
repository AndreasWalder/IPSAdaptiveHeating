<?php
declare(strict_types=1);

final class IPSAHInstallationImport
{
    // The existing status variable uses 1=heizen, 2=standby, 3=eco.
    // Accept both runtime (capitalized) and backup (lower-case) field names.
    public static function schedulePoints(string $room,array $event): array
    {
        $e=array_change_key_case($event,CASE_LOWER);
        if ((int)($e['eventtype']??$e['type']??-1)!==2) throw new RuntimeException('Kein Wochenplan.');
        if (!empty($e['eventconditions']??$e['conditions']??[])) throw new RuntimeException('Wochenplan mit zusätzlichen Bedingungen nicht eindeutig übertragbar.');
        $modes=[]; $names=['heizen'=>'Comfort','komfort'=>'Comfort','comfort'=>'Comfort','standby'=>'Standby','eco'=>'Eco'];
        $values=[1=>'Comfort',2=>'Standby',3=>'Eco'];
        foreach ($e['scheduleactions']??[] as $action) {
            $a=array_change_key_case($action,CASE_LOWER);
            $params=$a['actionparameters']??[];
            if (!is_array($params)) continue;
            $value=$params['VALUE']??$params['value']??null;
            $name=strtolower(trim((string)($a['name']??'')));
            if (strtoupper((string)($a['actionid']??''))!=='{3644F802-C152-464A-868A-242C2A3DEC5C}') continue;
            if (isset($a['id'],$names[$name])&&is_numeric($value)&&isset($values[(int)$value])&&$values[(int)$value]===$names[$name]&&(float)$value===(float)(int)$value) $modes[(int)$a['id']]=$names[$name];
        }
        $points=[]; $usedDays=0;
        foreach ($e['schedulegroups']??[] as $group) {
            $g=array_change_key_case($group,CASE_LOWER); $days=(int)($g['days']??0);
            if ($days<1||$days>127||($usedDays&$days)) throw new RuntimeException('Ungültige oder überlappende Wochentage.');
            $usedDays|=$days;
            foreach ($g['points']??[] as $point) {
                $p=array_change_key_case($point,CASE_LOWER); $t=array_change_key_case($p['start']??[],CASE_LOWER);
                $h=(int)($t['hour']??-1); $m=(int)($t['minute']??-1); $s=(int)($t['second']??0);
                $action=(int)($p['actionid']??-1);
                if ($h<0||$h>23||$m<0||$m>59||$s!==0||!isset($modes[$action])) throw new RuntimeException('Schaltpunkt oder Aktion nicht eindeutig übertragbar.');
                $time=sprintf('%02d:%02d',$h,$m);
                for ($day=1;$day<=7;$day++) {
                    if (!($days&(1<<($day-1)))) continue;
                    $key=$day.'|'.$time;
                    if (isset($points[$key])) throw new RuntimeException('Doppelter Schaltpunkt.');
                    $points[$key]=['Room'=>$room,'Day'=>$day,'Time'=>$time,'Mode'=>$modes[$action],'Target'=>22.0];
                }
            }
        }
        if (!$points) throw new RuntimeException('Wochenplan enthält keine Schaltpunkte.');
        ksort($points);
        return array_values($points);
    }

    public static function readSchedules(array $scan,array $profiles,array $oldPoints): array
    {
        $root=$scan['RootPath'].'\\';
        $known=array_column($profiles,null,'Room'); $events=[]; $warnings=[]; $points=[]; $imported=0; $audit=[];
        foreach ($scan['Objects'] as $o) {
            if ($o['Type']!==4||strpos($o['Path'],$root)!==0) continue;
            $parts=explode('\\',substr($o['Path'],strlen($root)));
            if (count($parts)!==4||$parts[0]!=='Basissollwert'||$parts[2]!=='Status Wochenplan') continue;
            if (!preg_match('/^(.+?)\s+Basissollwert\s*$/iu',$parts[1],$m)) continue;
            $room=IPSAdaptiveHeatingData::normalizeRoom($m[1]);
            if (!isset($known[$room])) continue;
            try {
                $e=IPS_GetEvent($o['ID']);
                if ((int)($e['EventType']??-1)!==2) continue;
                $events[$room][]=['ID'=>$o['ID'],'Event'=>$e];
            } catch(Throwable $e) { $warnings[]=$room.': Wochenplan konnte nicht gelesen werden.'; }
        }
        $old=[];
        foreach ($oldPoints as $p) $old[$p['Room']][]=$p;
        foreach ($profiles as $p) {
            $room=$p['Room']; $list=$events[$room]??[];
            if (!$list&&$p['Heating']==='Beobachtung') continue;
            $audit[$room]=['State'=>'MissingOrAmbiguous','EventCount'=>count($list),'EventIDs'=>array_column($list,'ID')];
            try {
                if (count($list)!==1) throw new RuntimeException('Kein eindeutiger Wochenplan im Objektbaum.');
                $e=$list[0]['Event'];
                $audit[$room]['Active']=(bool)($e['EventActive']??false);
                foreach (['LastRun','NextRun','LastActionID','NextActionID'] as $field) if (isset($e[$field])&&is_numeric($e[$field])) $audit[$room][$field]=(int)$e[$field];
                if (empty($e['EventActive'])) { $audit[$room]['State']='Inactive'; throw new RuntimeException('Vorhandener Wochenplan ist deaktiviert.'); }
                $audit[$room]['State']='Unsupported';
                $roomPoints=self::schedulePoints($room,$e);
                foreach ($roomPoints as $point) $points[]=$point;
                $imported++; $audit[$room]['State']='Imported'; $audit[$room]['PointCount']=count($roomPoints);
            } catch(Throwable $e) {
                $audit[$room]['Reason']=$e->getMessage();
                $warnings[]=$room.': '.$e->getMessage().' Bestehender Entwurf bleibt erhalten, falls vorhanden.';
                foreach ($old[$room]??[] as $point) $points[]=$point;
            }
        }
        return ['Points'=>$points,'Imported'=>$imported,'Warnings'=>$warnings,'Audit'=>$audit];
    }

    public static function profiles(array $scan,array $map,array $defaults,array $existing): array
    {
        $preset=array_column($defaults,null,'Room');
        $old=array_column($existing,null,'Room');
        $by=array_column($map['Rooms'],null,'Room');
        $out=[]; $warnings=[];
        $names=array_unique(array_merge(array_keys($preset),array_keys($by)));
        sort($names,SORT_NATURAL|SORT_FLAG_CASE);
        foreach ($names as $room) {
            $r=$by[$room]??null;
            $c=$r['Candidates']??[];
            if (!isset($preset[$room])&&!isset($c['isttemperatur'])&&!isset($c['stellgroesse'])&&!isset($c['solltemperatur'])) continue;
            if (!$r) $warnings[]=$room.': Im Objektbaum nicht erkannt; Zuordnung prüfen.';
            // Anlage bewusst neu übernehmen: bekannte Boden-/Regler-/Komfortvorgaben
            // korrigieren die zuvor automatisch erzeugten leeren Profile.
            $p=array_replace(IPSAHRoomProfiles::make($room),$old[$room]??[],$preset[$room]??[]);
            if (!isset($preset[$room])) {
                $p['Heating']=in_array($r['Strategy']??'',['Fussboden','Radiator','Beobachtung'],true)?$r['Strategy']:'Unbekannt';
            }
            foreach (['SensorID'=>'isttemperatur','DemandID'=>'stellgroesse'] as $key=>$role) {
                $ids=array_map('intval',array_column($c[$role]??[],'ID'));
                $preferred=(int)($p[$key]??0);
                if (in_array($preferred,$ids,true)) continue;
                $primary=$key==='SensorID'?(int)($r['PrimarySensorID']??0):0;
                $p[$key]=in_array($primary,$ids,true)?$primary:(count($ids)===1?$ids[0]:0);
                if (!$p[$key]&&$p['Heating']!=='Beobachtung') $warnings[]=$room.': '.$key.' nicht eindeutig erkannt.';
            }
            // Saved comfort setpoint (not the currently reduced effective temperature).
            $base=[];
            foreach ($c['basissollwert_technisch']??[] as $v) {
                $name=basename(str_replace('\\','/',$v['Path']));
                if (in_array($name,['Wert','ValueZuKNX'],true)&&is_numeric($v['CurrentValue'])&&$v['CurrentValue']>15&&$v['CurrentValue']<=28) $base[]=(float)$v['CurrentValue'];
            }
            foreach ($c['basissollwert']??[] as $v) if (is_numeric($v['CurrentValue'])&&$v['CurrentValue']>15&&$v['CurrentValue']<=28) $base[]=(float)$v['CurrentValue'];
            if (count(array_unique($base))===1) $p['Comfort']=$base[0];
            if ($p['MinimumEnabled']) $p['Comfort']=max((float)$p['Comfort'],(float)$p['Minimum']);
            unset($p['Schedule']); // prevent legacy nested points from reappearing
            $out[]=$p;
        }
        return ['Profiles'=>$out,'Warnings'=>$warnings];
    }
}
