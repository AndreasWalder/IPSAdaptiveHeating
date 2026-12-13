<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/RoomProfiles.php';

class IPSAdaptiveHeating extends IPSModuleStrict
{
    public function Create(): void
    {
        parent::Create();
        foreach (['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart'] as $key) $this->RegisterPropertyInteger($key,0);
        $this->RegisterPropertyBoolean('Monitor',false);
        $this->RegisterPropertyBoolean('AutoAnalysis',false);
        $this->RegisterPropertyString('RoomProfiles','[]');
        $this->RegisterPropertyString('SchedulePoints','[]');
        $this->RegisterVariableString('Status','Status',[],10);
        $this->RegisterVariableString('Dashboard','Heizungsübersicht',['PRESENTATION'=>VARIABLE_PRESENTATION_WEB_CONTENT,'HTML_TYPE'=>0,'PADDING'=>false],15);
        $this->RegisterVariableString('Rooms','Raumzuordnung (JSON)',[],20);
        $this->RegisterVariableString('Analysis','7-Tage-Analyse (JSON)',[],30);
        $this->RegisterVariableString('SchedulePreview','Wochenplanvorschau (JSON)',[],40);
        $this->RegisterTimer('MonitorTimer',0,'IPSAH_Scan($_IPS["TARGET"]);');
        $this->RegisterTimer('AnalysisTimer',0,'IPSAH_Analyze($_IPS["TARGET"]);');
    }
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('MonitorTimer',0);
        $this->SetTimerInterval('AnalysisTimer',0);
        try {
            [$p,$s]=$this->config();
            $this->root();
            $this->SetTimerInterval('MonitorTimer',$this->ReadPropertyBoolean('Monitor')?300000:0);
            $this->SetTimerInterval('AnalysisTimer',$this->ReadPropertyBoolean('AutoAnalysis')?1800000:0);
            $this->SetValue('Status','Analysemodus – keine KNX-Schreibzugriffe');
            $this->Preview();
        } catch(Throwable $e) { $this->SetValue('Status',$e->getMessage()); }
    }
    private function root(): int
    {
        $r=$this->ReadPropertyInteger('RootID');
        if ($r<=1||!IPS_ObjectExists($r)||$r===$this->InstanceID) throw new RuntimeException('Gültigen Heizungszweig wählen.');
        foreach ([[$r,$this->InstanceID],[$this->InstanceID,$r]] as [$node,$target]) {
            $seen=[];
            while ($node>0&&IPS_ObjectExists($node)&&!isset($seen[$node])) {
                if ($node===$target) throw new RuntimeException('Modul außerhalb des Heizungszweigs anlegen.');
                $seen[$node]=true; $node=IPS_GetParent($node);
            }
        }
        return $r;
    }
    private function json($value): string
    {
        return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    }
    private function config(): array
    {
        $p=json_decode($this->ReadPropertyString('RoomProfiles'),true,512,JSON_THROW_ON_ERROR);
        $s=json_decode($this->ReadPropertyString('SchedulePoints'),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($p)||!is_array($s)) throw new RuntimeException('Konfiguration ungültig.');
        // v0.4: alte verschachtelte Wochenpläne weiterhin als Entwurf lesen.
        if (!$s) foreach ($p as $r) foreach ($r['Schedule']??[] as $point) $s[]=['Room'=>$r['Room'],'Day'=>$point['Day'],'Time'=>$point['Time'],'Mode'=>'Fixed','Target'=>$point['Target']];
        $p=array_map(static fn($r)=>array_replace(IPSAHRoomProfiles::make($r['Room']),$r),$p);
        IPSAHRoomProfiles::validate($p,$s);
        return [$p,$s];
    }
    private function now(): DateTimeImmutable { return new DateTimeImmutable('now'); }
    private function mapping(): array { return IPSAdaptiveHeatingData::candidates(IPSAdaptiveHeatingData::scan($this->root())); }
    public function Discover(): void
    {
        try {
            [$profiles,$points]=$this->config(); $map=$this->mapping(); $seen=array_column($profiles,null,'Room');
            foreach ($map['Rooms'] as $r) {
                if (isset($seen[$r['Room']])) continue;
                $p=IPSAHRoomProfiles::make($r['Room']);
                $p['Heating']=in_array($r['Strategy'],['Fussboden','Radiator','Beobachtung'],true)?$r['Strategy']:'Unbekannt';
                $effective=$r['Candidates']['solltemperatur']??[];
                if (count($effective)===1&&is_numeric($effective[0]['CurrentValue'])&&$effective[0]['CurrentValue']>=7&&$effective[0]['CurrentValue']<=28) $p['Comfort']=(float)$effective[0]['CurrentValue'];
                $profiles[]=$p;
            }
            IPSAHRoomProfiles::validate($profiles,$points);
            IPS_SetProperty($this->InstanceID,'RoomProfiles',$this->json($profiles));
            IPS_SetProperty($this->InstanceID,'SchedulePoints',$this->json($points));
            IPS_ApplyChanges($this->InstanceID);
            echo 'Raumprofile ergänzt. Konfiguration neu öffnen.';
        } catch(Throwable $e) { echo $e->getMessage(); }
    }
    public function LoadInstallationDefaults(): void
    {
        try {
            $path=__DIR__.'/../config/Anlagenkonfiguration.json';
            if (!is_file($path)||!is_readable($path)) throw new RuntimeException('Keine Anlagenkonfiguration im Modulordner vorhanden. Alternativ lokale JSON-Datei importieren.');
            $raw=file_get_contents($path);
            if ($raw===false||strlen($raw)>2000000) throw new RuntimeException('Anlagenkonfiguration nicht lesbar oder zu groß.');
            $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            $defaults=$d['RoomProfiles']??[]; $plans=$d['SchedulePoints']??[];
            if (!is_array($defaults)||!$defaults||!is_array($plans)) throw new RuntimeException('Anlagenkonfiguration ungültig.');
            IPSAHRoomProfiles::validate($defaults,$plans);
            [$profiles,$points]=$this->config();
            $root=$d['RootID']??0;
            if (!is_int($root)||$root<=1||!IPS_ObjectExists($root)||IPS_GetObject($root)['ObjectType']!==0) throw new RuntimeException('Heizungs-Elternobjekt aus der Anlagenkonfiguration nicht gefunden.');
            $current=$this->ReadPropertyInteger('RootID');
            if ($current!==0&&$current!==$root) throw new RuntimeException('Anlagenkonfiguration gehört zu einem anderen Heizungszweig.');
            foreach ([[$root,$this->InstanceID],[$this->InstanceID,$root]] as [$node,$target]) {
                $seen=[];
                while ($node>0&&IPS_ObjectExists($node)&&!isset($seen[$node])) {
                    if ($node===$target) throw new RuntimeException('Modul außerhalb des Heizungszweigs anlegen.');
                    $seen[$node]=true; $node=IPS_GetParent($node);
                }
            }
            $existing=array_column($profiles,null,'Room');
            $added=[]; $warnings=[]; $ids=[];
            foreach ($defaults as $p) {
                if (isset($existing[$p['Room']])) continue;
                foreach (['SensorID','DemandID'] as $key) {
                    $id=(int)($p[$key]??0);
                    if ($id>0&&!IPS_VariableExists($id)) {
                        $warnings[]=$p['Room'].': '.$key.' nicht gefunden, automatische Zuordnung verwenden.';
                        $p[$key]=0;
                    }
                }
                $profiles[]=$p; $added[$p['Room']]=true;
            }
            $n=0;
            foreach ($plans as $s) {
                if (!isset($added[$s['Room']])) continue;
                $points[]=$s; $n++;
            }
            if ($current===0) $ids['RootID']=$root;
            foreach (['OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID'] as $key) {
                if ($this->ReadPropertyInteger($key)!==0) continue;
                $id=$d[$key]??0;
                if (is_int($id)&&$id>1&&IPS_VariableExists($id)) $ids[$key]=$id;
                elseif ($id!==0) $warnings[]=$key.' nicht gefunden, bleibt offen.';
            }
            IPSAHRoomProfiles::validate($profiles,$points);
            $newProfiles=$this->json($profiles); $newPoints=$this->json($points);
            // Nur eigene Modul-Eigenschaften; keine Aktor-, Pumpen- oder Wochenplan-Schreibzugriffe.
            foreach ($ids as $key=>$id) IPS_SetProperty($this->InstanceID,$key,$id);
            IPS_SetProperty($this->InstanceID,'RoomProfiles',$newProfiles);
            IPS_SetProperty($this->InstanceID,'SchedulePoints',$newPoints);
            IPS_ApplyChanges($this->InstanceID);
            $this->ReloadForm();
            echo count($added).' Räume und '.$n.' Wochenplanpunkte ergänzt, '.count($ids).' zentrale Zuordnungen gesetzt. Bereits konfigurierte Räume und Wochenpläne bleiben erhalten.';
            if ($warnings) echo "\n".implode("\n",$warnings);
        } catch(Throwable $e) { echo 'Übernahme nicht möglich: '.$e->getMessage(); }
    }
    public function ImportConfiguration(string $encoded): void
    {
        try {
            $encoded=trim($encoded);
            if (strlen($encoded)>2000000) throw new RuntimeException('Importdatei zu groß.');
            $raw=str_starts_with($encoded,'{')?$encoded:base64_decode($encoded,true);
            if ($raw===false) throw new RuntimeException('Datei ist kein gültiges Base64/JSON.');
            $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            $p=$d['RoomProfiles']??[]; $s=$d['SchedulePoints']??[];
            if (!is_array($p)||!is_array($s)||!$p) throw new RuntimeException('Keine Raumprofile in der Importdatei.');
            IPSAHRoomProfiles::validate($p,$s);
            $ids=[];
            foreach (['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart'] as $key) {
                if (!array_key_exists($key,$d)) continue;
                if (!is_int($d[$key])||$d[$key]<0) throw new RuntimeException('Ungültige ID: '.$key);
                if ($key!=='LearningStart'&&$d[$key]>0&&!IPS_ObjectExists($d[$key])) throw new RuntimeException('Objekt nicht vorhanden: '.$key);
                $ids[$key]=$d[$key];
            }
            // Ausschließlich Eigenschaften der eigenen Instanz ändern; keine fremden Werte/Ereignisse.
            foreach ($ids as $key=>$value) IPS_SetProperty($this->InstanceID,$key,$value);
            IPS_SetProperty($this->InstanceID,'RoomProfiles',$this->json($p));
            IPS_SetProperty($this->InstanceID,'SchedulePoints',$this->json($s));
            IPS_ApplyChanges($this->InstanceID);
            echo 'Import als Entwurf erfolgreich. Konfiguration neu öffnen und Zuordnungen prüfen.';
        } catch(Throwable $e) { echo 'Import abgelehnt: '.$e->getMessage(); }
    }
    public function Preview(): void
    {
        try {
            [$p,$s]=$this->config(); $now=$this->now(); $rows=[];
            foreach ($p as $r) $rows[]=IPSAHRoomProfiles::preview($r,$s,$now);
            $this->SetValue('SchedulePreview',$this->json(['At'=>$now->format(DATE_ATOM),'Rooms'=>$rows,'WriteEnabled'=>false]));
        } catch(Throwable $e) { $this->SetValue('SchedulePreview','Fehler: '.$e->getMessage()); }
    }
    private function live(int $id,float $low,float $high): ?float
    {
        if ($id<=1||!IPS_VariableExists($id)) return null;
        $v=GetValue($id);
        if (!is_numeric($v)||!is_finite((float)$v)||$v<$low||$v>$high) return null;
        return (float)$v;
    }
    private function choose(array $items,int $override=0,?int $candidate=null): int
    {
        $ids=array_map('intval',array_column($items,'ID'));
        if ($override>0) return in_array($override,$ids,true)?$override:0;
        if ($candidate!==null&&in_array($candidate,$ids,true)) return $candidate;
        return count($ids)===1?$ids[0]:0;
    }
    private function central(): array
    {
        $out=[];
        foreach (['OutdoorID'=>[-60,60],'FlowID'=>[0,100],'ReturnID'=>[0,100],'FlowTargetID'=>[0,100]] as $key=>[$low,$high]) {
            $id=$this->ReadPropertyInteger($key);
            $out[$key]=['ID'=>$id,'Value'=>$this->live($id,$low,$high),'Updated'=>$id>1&&IPS_VariableExists($id)?IPS_GetVariable($id)['VariableUpdated']:null];
        }
        foreach (['PumpID','PumpRequestID'] as $key) {
            $id=$this->ReadPropertyInteger($key);
            $out[$key]=['ID'=>$id,'Value'=>$id>1&&IPS_VariableExists($id)?GetValue($id):null];
        }
        return $out;
    }
    public function Scan(): void { $this->run(false); }
    public function Analyze(): void { $this->run(true); }
    private function run(bool $history): void
    {
        $lock='IPSAH_'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,1000)) return;
        try {
            [$profiles,$points]=$this->config();
            $mapping=$this->mapping(); $now=$this->now(); $end=$now->getTimestamp();
            $start=max($end-604800,$this->ReadPropertyInteger('LearningStart'));
            if ($start>=$end) throw new RuntimeException('Lernbeginn liegt in der Zukunft.');
            $by=array_column($profiles,null,'Room'); $rows=[]; $central=$this->central();
            if (!$central['OutdoorID']['ID']&&count($mapping['OutdoorIDs'])===1) {
                $id=$mapping['OutdoorIDs'][0]; $central['OutdoorID']=['ID'=>$id,'Value'=>$this->live($id,-60,60),'Updated'=>IPS_GetVariable($id)['VariableUpdated']];
            }
            $archives=$history?IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}'):[];
            $cache=[];
            $get=static function(int $id) use (&$cache,$archives,$start,$end): array {
                if (!$id) return ['Rows'=>[],'QueryComplete'=>false];
                if (isset($cache[$id])) return $cache[$id];
                foreach ($archives as $archive) {
                    try {
                        if (AC_GetLoggingStatus($archive,$id)) return $cache[$id]=IPSAdaptiveHeatingData::history($archive,$id,$start,$end);
                    } catch(Throwable $e) { continue; }
                }
                return $cache[$id]=['Rows'=>[],'QueryComplete'=>false];
            };
            foreach ($mapping['Rooms'] as $room) {
                $name=$room['Room']; $p=$by[$name]??IPSAHRoomProfiles::make($name);
                $p=array_replace(IPSAHRoomProfiles::make($name),$p);
                if (!isset($by[$name])&&$room['Strategy']==='Beobachtung') $p['Heating']='Beobachtung';
                $plan=IPSAHRoomProfiles::preview($p,$points,$now);
                $c=$room['Candidates'];
                $sensor=$this->choose($c['isttemperatur']??[],(int)$p['SensorID'],$room['PrimarySensorID']);
                $demandID=$this->choose($c['stellgroesse']??[],(int)$p['DemandID']);
                $targetID=$this->choose($c['solltemperatur']??[]);
                $temp=$this->live($sensor,-10,60); $demand=$this->live($demandID,0,100); $target=$this->live($targetID,7,35);
                $fresh=$sensor>1&&$demandID>1&&$targetID>1;
                foreach ([$sensor,$demandID,$targetID] as $id) {
                    if ($id<=1||!IPS_VariableExists($id)||$end-(int)IPS_GetVariable($id)['VariableUpdated']>3600) $fresh=false;
                }
                $tstats=[]; $dstats=[]; $trend=null; $complete=false;
                if ($history) {
                    $th=$get($sensor); $dh=$get($demandID);
                    $tstats=IPSAdaptiveHeatingData::stats($th['Rows'],$start,$end,-10,60);
                    $dstats=IPSAdaptiveHeatingData::stats($dh['Rows'],$start,$end,0,100);
                    $recent=IPSAdaptiveHeatingData::stats($th['Rows'],$end-3600,$end,-10,60);
                    $earlier=IPSAdaptiveHeatingData::stats($th['Rows'],$end-10800,$end-7200,-10,60);
                    if ($recent['CoveragePercent']>=75&&$earlier['CoveragePercent']>=75) $trend=round(($recent['Mean']-$earlier['Mean'])/2,2);
                    $complete=$th['QueryComplete']&&$dh['QueryComplete'];
                }
                $note=IPSAHRoomProfiles::advice($p,$plan,$temp,$target,$demand,$trend,$dstats,$fresh);
                if (!$history&&$p['Heating']!=='Beobachtung'&&$fresh) $note='Aktuelle Werte – 7-Tage-Analyse separat ausführen';
                if ($history&&!$complete&&$p['Heating']!=='Beobachtung') $note.=' | Archiv fehlt oder unvollständig';
                $rows[]=['Room'=>$name,'Regulator'=>$p['Regulator'],'Floor'=>$p['Floor'],'Heating'=>$p['Heating'],'ProfileConfigured'=>isset($by[$name]),
                    'SensorID'=>$sensor,'DemandID'=>$demandID,'TargetID'=>$targetID,'CurrentTemperature'=>$temp,'CurrentTarget'=>$target,'Demand'=>$demand,
                    'TrendKPerHour'=>$trend,'TemperatureStats'=>$tstats,'DemandStats'=>$dstats,'Plan'=>$plan,'Fresh'=>$fresh,'QueryComplete'=>$complete,'Note'=>$note,'WriteEnabled'=>false];
            }
            if ($history) foreach (['OutdoorID','FlowID','ReturnID','FlowTargetID'] as $key) {
                $h=$get((int)$central[$key]['ID']);
                $central[$key]['Stats']=IPSAdaptiveHeatingData::stats($h['Rows'],$start,$end,$key==='OutdoorID'?-60:0,$key==='OutdoorID'?60:100);
                $central[$key]['QueryComplete']=$h['QueryComplete'];
            }
            $report=['At'=>$now->format(DATE_ATOM),'Start'=>$start,'End'=>$end,'Central'=>$central,'Rooms'=>$rows,'WriteEnabled'=>false];
            $this->SetValue('Rooms',$this->json($mapping));
            $this->Preview();
            if ($history) $this->SetValue('Analysis',$this->json($report));
            // Bei einem Live-Scan die letzte detaillierte Analyse nicht überschreiben.
            if ($history||$this->GetValue('Analysis')==='') $this->SetValue('Dashboard',$this->dashboard($report,$history));
            $this->SetValue('Status',date('d.m.Y H:i:s').' | '.count($rows).' Raumkandidaten | '.($history?'7-Tage-Analyse':'Live-Scan').' | Nur lesend');
        } catch(Throwable $e) {
            $this->SetValue('Status','Fehler: '.$e->getMessage());
        } finally { IPS_SemaphoreLeave($lock); }
    }
    private function dashboard(array $r,bool $history): string
    {
        $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $n=static fn($v,$unit='')=>$v===null?'–':number_format((float)$v,1,',','.').' '.$unit;
        $html='<div style="font-family:system-ui,sans-serif;padding:12px"><h2 style="margin:0">Heizungsübersicht</h2><p>'.$esc($r['At']).' · '.($history?'Archiv und Live-Werte':'Live-Werte').' · Analysemodus</p>';
        $html.='<p>Außen: <b>'.$n($r['Central']['OutdoorID']['Value'],'°C').'</b> · Vorlauf: <b>'.$n($r['Central']['FlowID']['Value'],'°C').'</b> · Rücklauf: <b>'.$n($r['Central']['ReturnID']['Value'],'°C').'</b></p>';
        $html.='<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">';
        foreach ($r['Rooms'] as $row) {
            $html.='<section style="border:1px solid #8886;border-radius:12px;padding:14px"><b>'.$esc($row['Room']).'</b><div style="font-size:26px;margin:6px 0">'.$n($row['CurrentTemperature'],'°C').'</div>';
            $html.='<div>Soll Ist-Regler: '.$n($row['CurrentTarget'],'°C').' · Stellgröße: '.$n($row['Demand'],'%').'</div>';
            $html.='<div>Planentwurf: '.$n($row['Plan']['ScheduleTarget'],'°C').' · '.($row['Plan']['DayMode']?'Tag':'Nacht').'</div>';
            if ($history) $html.='<div>Ø Stellgröße: '.$n($row['DemandStats']['Mean']??null,'%').' · längste Pause: '.$n($row['DemandStats']['LongestZeroHours']??null,'h').'</div>';
            $html.='<p style="font-size:13px">'.$esc($row['Note']).'</p></section>';
        }
        return $html.'</div><p style="font-size:12px">Bodentemperatur wird nicht gemessen. Keine automatische Ansteuerung.</p></div>';
    }
}
