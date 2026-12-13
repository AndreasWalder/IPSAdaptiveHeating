<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/RoomProfiles.php';
require_once __DIR__.'/../libs/InstallationImport.php';
require_once __DIR__.'/../libs/DiagnosticReport.php';
require_once __DIR__.'/../libs/ThermalModel.php';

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
        $this->RegisterVariableString('DiagnosticReport','Gesamtanalyse für ChatGPT (JSON)',[],50);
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
        IPSAdaptiveHeatingData::validateRoot($r,$this->InstanceID);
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
    private function mapping(): array { return IPSAdaptiveHeatingData::candidates(IPSAdaptiveHeatingData::scan($this->root(),$this->InstanceID)); }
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
            $raw=is_readable($path)?file_get_contents($path):false;
            if ($raw===false||strlen($raw)>2000000) throw new RuntimeException('Anlagenkonfiguration fehlt oder ist nicht lesbar.');
            $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            $defaults=$d['RoomProfiles']??[];
            if (!is_array($defaults)||!$defaults) throw new RuntimeException('Anlagenkonfiguration ungültig.');
            IPSAHRoomProfiles::validate($defaults,[]);
            [$existing,$oldPoints]=$this->config();
            $root=$this->ReadPropertyInteger('RootID');
            if (!$root) $root=(int)($d['RootID']??0);
            if ($root!==(int)($d['RootID']??0)) throw new RuntimeException('Anlagenkonfiguration gehört zu einem anderen Heizungszweig.');
            IPSAdaptiveHeatingData::validateRoot($root,$this->InstanceID);
            $scan=IPSAdaptiveHeatingData::scan($root,$this->InstanceID);
            $mapping=IPSAdaptiveHeatingData::candidates($scan);
            if (!$mapping['Rooms']) throw new RuntimeException('Keine Raumdaten im Heizungszweig gefunden.');
            $result=IPSAHInstallationImport::profiles($scan,$mapping,$defaults,$existing);
            $profiles=$result['Profiles'];
            $schedules=IPSAHInstallationImport::readSchedules($scan,$profiles,$oldPoints);
            $points=$schedules['Points'];
            IPSAHRoomProfiles::validate($profiles,$points);
            $warnings=array_merge($result['Warnings'],$schedules['Warnings']);
            $ids=['RootID'=>$root];
            foreach (['OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID'] as $key) {
                $id=$this->ReadPropertyInteger($key);
                if ($id>1&&IPS_VariableExists($id)&&!IPSAdaptiveHeatingData::isInSubtree($id,$this->InstanceID)) continue;
                $id=(int)($d[$key]??0);
                if ($id>1&&IPS_VariableExists($id)&&!IPSAdaptiveHeatingData::isInSubtree($id,$this->InstanceID)) $ids[$key]=$id;
                else $warnings[]=$key.' nicht gefunden.';
            }
            $newProfiles=$this->json($profiles); $newPoints=$this->json($points);
            // Changes affect only this analysis module; existing heating events are read, never modified.
            foreach ($ids as $key=>$id) IPS_SetProperty($this->InstanceID,$key,$id);
            IPS_SetProperty($this->InstanceID,'RoomProfiles',$newProfiles);
            IPS_SetProperty($this->InstanceID,'SchedulePoints',$newPoints);
            IPS_ApplyChanges($this->InstanceID);
            // A new import invalidates the old report; update it from the new profiles.
            $this->Analyze();
            $this->ReloadForm();
            echo count($profiles).' Raumprofile übernommen; '.$schedules['Imported'].' Wochenpläne live gelesen, '.count($points).' Schaltpunkte als Entwurf gespeichert.';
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

    public function RefreshDiagnosticReport(): void
    {
        // Only download a report freshly generated by this call, never a stale cached export.
        $json=$this->run(true);
        if ($json===null) {
            echo 'Keine neue Gesamtanalyse erstellt. Analyse läuft bereits oder ist fehlgeschlagen. Status prüfen und erneut versuchen.';
            return;
        }
        echo IPSAHDiagnosticReport::dataUrl($json);
    }

    private function run(bool $history): ?string
    {
        $lock='IPSAH_'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,1000)) return null;
        try {
            [$profiles,$points]=$this->config();
            $mapping=$this->mapping(); $now=$this->now(); $end=$now->getTimestamp();
            $learningStart=$this->ReadPropertyInteger('LearningStart');
            $start=max($end-604800,$learningStart);
            if ($start>=$end) throw new RuntimeException('Lernbeginn liegt in der Zukunft.');
            $by=array_column($profiles,null,'Room'); $rows=[]; $central=$this->central();
            if (!$central['OutdoorID']['ID']&&count($mapping['OutdoorIDs'])===1) {
                $id=$mapping['OutdoorIDs'][0]; $central['OutdoorID']=['ID'=>$id,'Value'=>$this->live($id,-60,60),'Updated'=>IPS_GetVariable($id)['VariableUpdated']];
            }
            $archives=$history?IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}'):[];
            $previous=$history?[]:(json_decode($this->GetValue('Analysis'),true)?:[]);
            $archiveAt=$history?$now->format(DATE_ATOM):($previous['At']??null);
            $previousRows=array_column($previous['Rooms']??[],null,'Room');
            $cache=[]; $logging=[];
            $checkLogging=static function(int $id) use (&$logging,$archives): array {
                if (isset($logging[$id])) return $logging[$id];
                $state='NotConfigured'; $selected=null;
                if ($id>1&&IPS_VariableExists($id)) {
                    $state=$archives?'Disabled':'ArchiveUnavailable'; $error=false;
                    foreach ($archives as $archive) {
                        try {
                            if (AC_GetLoggingStatus($archive,$id)) { $state='Enabled'; $selected=$archive; break; }
                        } catch(Throwable $e) { $error=true; }
                    }
                    if ($state!=='Enabled'&&$error) $state='Unknown';
                }
                return $logging[$id]=['VariableID'=>$id,'State'=>$state,'ArchiveID'=>$selected];
            };
            $get=static function(int $id) use (&$cache,$checkLogging,$start,$end,$learningStart): array {
                if (!$id) return ['Rows'=>[],'QueryComplete'=>false];
                if (isset($cache[$id])) return $cache[$id];
                $state=$checkLogging($id);
                if ($state['State']==='Enabled') {
                    try { return $cache[$id]=IPSAdaptiveHeatingData::history($state['ArchiveID'],$id,$start,$end,$learningStart); }
                    catch(Throwable $e) {}
                }
                return $cache[$id]=['Rows'=>[],'QueryComplete'=>false,'BoundaryRecordUsed'=>false];
            };
            $outBins=[]; $flowBins=[];
            if ($history) {
                $outHistory=$get((int)$central['OutdoorID']['ID']);
                $flowHistory=$get((int)$central['FlowID']['ID']);
                if ($outHistory['QueryComplete']) $outBins=IPSAHThermalModel::bins($outHistory['Rows'],$start,$end,-60,60);
                if ($flowHistory['QueryComplete']) $flowBins=IPSAHThermalModel::bins($flowHistory['Rows'],$start,$end,0,100);
            }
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
                $tstats=[]; $dstats=[]; $trend=null; $complete=false; $model=[]; $roomLogging=[];
                if ($history) {
                    $th=$get($sensor); $dh=$get($demandID);
                    $tstats=IPSAdaptiveHeatingData::stats($th['Rows'],$start,$end,-10,60);
                    $dstats=IPSAdaptiveHeatingData::stats($dh['Rows'],$start,$end,0,100);
                    $recent=IPSAdaptiveHeatingData::stats($th['Rows'],$end-3600,$end,-10,60);
                    $earlier=IPSAdaptiveHeatingData::stats($th['Rows'],$end-10800,$end-7200,-10,60);
                    if ($recent['CoveragePercent']>=75&&$earlier['CoveragePercent']>=75) $trend=round(($recent['Mean']-$earlier['Mean'])/2,2);
                    $complete=$th['QueryComplete']&&($p['Heating']==='Beobachtung'||$dh['QueryComplete']);
                    $tstats['BoundaryRecordUsed']=$th['BoundaryRecordUsed']??false;
                    $dstats['BoundaryRecordUsed']=$dh['BoundaryRecordUsed']??false;
                    foreach (['isttemperatur','stellgroesse','solltemperatur','basissollwert','basissollwert_technisch','sollwertvorgabe','sollwerttaster','wochenplan','betriebsart','heizstatus'] as $role) {
                        foreach ($c[$role]??[] as $candidate) $roomLogging[$role][]=$checkLogging((int)$candidate['ID']);
                    }
                    if ($p['Heating']!=='Beobachtung') {
                        $model=IPSAHThermalModel::build(
                            IPSAHThermalModel::bins($th['Rows'],$start,$end,-10,60),
                            IPSAHThermalModel::bins($dh['Rows'],$start,$end,0,100),
                            $outBins,$flowBins,$complete);
                    }
                } elseif (isset($previousRows[$name])) {
                    $old=$previousRows[$name];
                    if ((int)($old['SensorID']??0)===$sensor) $tstats=$old['TemperatureStats']??[];
                    if ((int)($old['DemandID']??0)===$demandID) $dstats=$old['DemandStats']??[];
                    if ((int)($old['SensorID']??0)===$sensor&&(int)($old['DemandID']??0)===$demandID) {
                        $model=$old['ThermalModel']??[]; $roomLogging=$old['ArchiveLogging']??[];
                        $trend=$old['TrendKPerHour']??null; $complete=$old['QueryComplete']??false;
                    }
                }
                $modeItems=$c['wochenplan']??[];
                $actualMode=count($modeItems)===1?([1=>'Comfort',2=>'Standby',3=>'Eco'][(int)$modeItems[0]['CurrentValue']]??null):null;
                $modeConflict=$actualMode!==null&&$plan['ScheduleMode']!==null&&$actualMode!==$plan['ScheduleMode'];
                $note=IPSAHRoomProfiles::advice($p,$plan,$temp,$target,$demand,$trend,$dstats,$fresh);
                if ($modeConflict) $note.=' | Wochenplanentwurf weicht vom aktuellen Betriebsstatus ab';
                if ($p['Heating']!=='Beobachtung'&&($dstats['CoveragePercent']??0)<60) $note.=' | Stellgrößenarchiv: geringe oder keine Abdeckung';
                if ($history&&!$complete&&$p['Heating']!=='Beobachtung') $note.=' | Archivabfrage fehlt oder unvollständig';
                $recommendation=IPSAHThermalModel::recommendation($p,$plan,$temp,$target,$demand,$fresh,$model,$modeConflict);
                $rows[]=['Room'=>$name,'Regulator'=>$p['Regulator'],'Floor'=>$p['Floor'],'Heating'=>$p['Heating'],'ProfileConfigured'=>isset($by[$name]),
                    'SensorID'=>$sensor,'DemandID'=>$demandID,'TargetID'=>$targetID,'CurrentTemperature'=>$temp,'CurrentTarget'=>$target,'Demand'=>$demand,
                    'ThermalModel'=>$model,'ComfortRecommendation'=>$recommendation,'ArchiveLogging'=>$roomLogging,'ActualScheduleMode'=>$actualMode,'ScheduleModeConflict'=>$modeConflict,'TrendKPerHour'=>$trend,'TemperatureStats'=>$tstats,'DemandStats'=>$dstats,'Plan'=>$plan,'Fresh'=>$fresh,'QueryComplete'=>$complete,'Note'=>$note,'WriteEnabled'=>false];
            }
            if ($history) foreach (['OutdoorID','FlowID','ReturnID','FlowTargetID'] as $key) {
                $h=$get((int)$central[$key]['ID']);
                $central[$key]['Stats']=IPSAdaptiveHeatingData::stats($h['Rows'],$start,$end,$key==='OutdoorID'?-60:0,$key==='OutdoorID'?60:100);
                $central[$key]['QueryComplete']=$h['QueryComplete'];
                $central[$key]['Stats']['BoundaryRecordUsed']=$h['BoundaryRecordUsed']??false;
            }
            if ($history) foreach ($central as $key=>&$value) $value['ArchiveLogging']=$checkLogging((int)$value['ID']);
            unset($value);
            $report=['At'=>$now->format(DATE_ATOM),'ArchiveAt'=>$archiveAt,'Start'=>$start,'End'=>$end,'Central'=>$central,'Rooms'=>$rows,'WriteEnabled'=>false];
            $previewRows=[];
            foreach ($profiles as $p) $previewRows[]=IPSAHRoomProfiles::preview($p,$points,$now);
            $preview=['At'=>$report['At'],'Rooms'=>$previewRows,'WriteEnabled'=>false];
            $status=$now->format('d.m.Y H:i:s').' | '.count($rows).' Raumkandidaten | '.($history?'7-Tage-Analyse':'Live-Scan').' | Nur lesend';
            $export=null;
            if ($history) {
                $settings=[];
                foreach (['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart'] as $key) $settings[$key]=$this->ReadPropertyInteger($key);
                foreach (['Monitor','AutoAnalysis'] as $key) $settings[$key]=$this->ReadPropertyBoolean($key);
                $export=$this->json(IPSAHDiagnosticReport::build($report,$mapping,$profiles,$points,$preview,$settings,$status));
            }
            // All outputs originate from one scan and one configuration snapshot.
            $this->SetValue('Rooms',$this->json($mapping));
            $this->SetValue('SchedulePreview',$this->json($preview));
            if ($history) $this->SetValue('Analysis',$this->json($report));
            $this->SetValue('Dashboard',$this->dashboard($report,$history));
            if ($export!==null) $this->SetValue('DiagnosticReport',$export);
            $this->SetValue('Status',$status);
            return $export;
        } catch(Throwable $e) {
            $this->SetValue('Status','Fehler: '.$e->getMessage());
            return null;
        } finally { IPS_SemaphoreLeave($lock); }
    }
    private function dashboard(array $r,bool $history): string
    {
        $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $n=static fn($v,$unit='')=>$v===null?'–':number_format((float)$v,1,',','.').' '.$unit;
        $html='<div style="font-family:system-ui,sans-serif;padding:12px"><h2 style="margin:0">Heizungsübersicht</h2><p>'.$esc($r['At']).' · '.($history?'Archiv und Live-Werte':'Live-Werte').' · Analysemodus</p>';
        if ($r['ArchiveAt']??null) $html.='<p>Archivstand: '.$esc($r['ArchiveAt']).'</p>';
        $html.='<p>Außen: <b>'.$n($r['Central']['OutdoorID']['Value'],'°C').'</b> · Vorlauf: <b>'.$n($r['Central']['FlowID']['Value'],'°C').'</b> · Rücklauf: <b>'.$n($r['Central']['ReturnID']['Value'],'°C').'</b></p>';
        $html.='<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">';
        foreach ($r['Rooms'] as $row) {
            $html.='<section style="border:1px solid #8886;border-radius:12px;padding:14px"><b>'.$esc($row['Room']).'</b><div style="font-size:26px;margin:6px 0">'.$n($row['CurrentTemperature'],'°C').'</div>';
            $html.='<div>Soll Ist-Regler: '.$n($row['CurrentTarget'],'°C').' · Stellgröße: '.$n($row['Demand'],'%').'</div>';
            $html.='<div>Planentwurf: '.$n($row['Plan']['ScheduleTarget'],'°C').' · '.($row['Plan']['DayMode']?'Tag':'Nacht').'</div>';
            $html.='<div>Boden: '.$esc($row['Floor']).' · Bodenkomfort: '.($row['Plan']['WarmFloorRequested']?'gewünscht':'aus').'</div>';
            if ($row['ActualScheduleMode']!==null) $html.='<div>Betriebsstatus: '.$esc($row['ActualScheduleMode']).($row['ScheduleModeConflict']?' · Abweichung vom Entwurf':'').'</div>';
            if ($row['DemandStats']) {
                $covered=($row['DemandStats']['CoveragePercent']??0)>0;
                $html.='<div>Ø Stellgröße: '.$n($row['DemandStats']['Mean']??null,'%').' · längste Pause: '.$n($covered?($row['DemandStats']['LongestZeroHours']??null):null,'h').' · Abdeckung: '.$n($row['DemandStats']['CoveragePercent']??null,'%').'</div>';
            }
            if (!empty($row['ThermalModel'])) {
                $model=$row['ThermalModel']; $g=$model['Groups'];
                $quality=['Insufficient'=>'Zu wenig Daten','Indicative'=>'Erste Beobachtungen','GoodObservation'=>'Gute Beobachtungsbasis'][$model['Quality']]??'Unbekannt';
                $html.='<div style="border-top:1px solid #8885;margin-top:8px;padding-top:8px"><b>Raummodell: '.$esc($quality).'</b> · '.$esc($model['PairedHours']).' h<br>Bei Heizanforderung: '.$n($g['HeatingDemand']['MeanKPerHour'],'K/h').' · ohne Anforderung: '.$n($g['NoDemandThreeHours']['MeanKPerHour'],'K/h').'<br>Nach Heizanforderung: '.$n($g['AfterDemand']['MeanKPerHour'],'K/h').'</div>';
            }
            $html.='<p style="font-size:13px">'.$esc($row['Note']).'</p><p style="font-size:13px;border-left:3px solid #789;padding-left:8px">'.$esc($row['ComfortRecommendation']).'</p></section>';
        }
        return $html.'</div><p style="font-size:12px">Bodentemperatur wird nicht gemessen. Keine automatische Ansteuerung.</p></div>';
    }
}
