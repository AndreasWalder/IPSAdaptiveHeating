<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/RoomProfiles.php';
require_once __DIR__.'/../libs/InstallationImport.php';
require_once __DIR__.'/../libs/DiagnosticReport.php';
require_once __DIR__.'/../libs/ThermalModel.php';
require_once __DIR__.'/../libs/AdvancedAnalysis.php';
require_once __DIR__.'/../libs/WeeklyDraft.php';
require_once __DIR__.'/../libs/Progress.php';
require_once __DIR__.'/../libs/PlantContext.php';
require_once __DIR__.'/../libs/PlantDiagnostics.php';
require_once __DIR__.'/../libs/PlantSignals.php';
require_once __DIR__.'/../libs/PlantSchema.php';
require_once __DIR__.'/../libs/PlantDetails.php';
require_once __DIR__.'/../libs/PlantPortal.php';
require_once __DIR__.'/../libs/Environment.php';
require_once __DIR__.'/../libs/LongDiagnostics.php';
require_once __DIR__.'/../libs/HeatContext.php';
require_once __DIR__.'/../libs/HafnertecAFD.php';
require_once __DIR__.'/../libs/AFDArchive.php';
require_once __DIR__.'/../libs/ControlStudy.php';

class IPSAdaptiveHeating extends IPSModuleStrict
{

    public function GetConfigurationForm(): string
    {
        require_once dirname(__DIR__) . '/libs/AWFormStandard.php';
        return \AWFormStandard202701::render($this->BuildOriginalConfigurationForm(), dirname(__DIR__) . '/library.json', 'IPSAH', 'IPSAdaptiveHeating');
    }

    /** Explicit UI refresh only; do not apply settings or operate devices. */
    public function RefreshConfigurationForm(): bool
    {
        if (function_exists('IPS_HasChanges') && IPS_HasChanges($this->InstanceID)) {
            echo 'Es gibt offene Einstellungen. Bitte zuerst Übernehmen.';
            return false;
        }
        if (!method_exists($this, 'ReloadForm')) {
            echo 'Formularaktualisierung ist in dieser Symcon-Version nicht verfügbar.';
            return false;
        }
        return $this->ReloadForm() !== false;
    }

    public function Create(): void
    {
        parent::Create();
        foreach (['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart'] as $key) $this->RegisterPropertyInteger($key,0);
        $this->RegisterPropertyInteger('HumidityRootID',0);
        $this->RegisterPropertyBoolean('PumpContinuousExpected',true);
        $this->RegisterPropertyBoolean('DisableReturnSensor',false);
        $this->RegisterPropertyBoolean('Monitor',false);
        $this->RegisterPropertyBoolean('AutoAnalysis',false);
        $this->RegisterPropertyBoolean('PlantSchemaEnabled',true);
        $this->RegisterPropertyString('PlantSchemaAnimationMode','SVG');
        $this->RegisterPropertyInteger('PlantSchemaInterval',30); // legacy setting
        $this->RegisterPropertyInteger('PlantSchemaLiveInterval',5);
        $this->RegisterPropertyString('PlantSchemaOverrides','[]');
        $this->RegisterPropertyString('HeatTopology','');
        $this->RegisterPropertyString('PlantDetails','');
        $this->RegisterPropertyString('PrivateInstallation','');
        $this->RegisterPropertyBoolean('PlantPortalEnabled',false);
        $this->RegisterPropertyString('PlantDocumentationFile','');
        $this->RegisterPropertyString('CirculationSchedule','');
        $this->RegisterPropertyBoolean('CirculationTemperatureMode',true);
        $this->RegisterPropertyBoolean('AFDEnabled',true);
        $this->RegisterPropertyInteger('AFDSnapshotID',0);
        $this->RegisterAttributeString('AFDHistory','{}');
        $this->RegisterAttributeString('AFDArchiveCache','{}');
        $this->RegisterAttributeString('AFDCounterCache','{}');
        foreach (IPSAHPlantSchema::PUMPS as $pump) $this->RegisterPropertyString('PlantSchemaDirection'.strtoupper($pump),'CW');
        $this->RegisterPropertyString('RoomProfiles','[]');
        $this->RegisterPropertyString('SchedulePoints','[]');
        $this->RegisterAttributeString('LearningSnapshots','{}');
        $this->RegisterAttributeString('BasementArchiveCache','{}');
        $this->RegisterAttributeString('EnvironmentDiscovery','{}');
        $this->RegisterAttributeString('LongComfortCache','{}');
        $this->RegisterAttributeString('PlantStudySnapshots','{}');
        $this->RegisterAttributeString('PlantEnergyCache','{}');
        $this->RegisterVariableString('Status','Status',[],10);
        $this->RegisterVariableString('Dashboard','Heizungsübersicht',['PRESENTATION'=>VARIABLE_PRESENTATION_WEB_CONTENT,'HTML_TYPE'=>0,'PADDING'=>false],15);
        $this->RegisterVariableString('PlantSchema','Anlagenschema – Live',['PRESENTATION'=>VARIABLE_PRESENTATION_WEB_CONTENT,'HTML_TYPE'=>0,'PADDING'=>false],16);
        $this->RegisterVariableString('PlantSchemaData','Anlagenschema – Messquellen (JSON)',[],17);
        $this->RegisterVariableString('AFDStatus','Kachelofen – Status und Historie (JSON)',[],18);
        $this->RegisterVariableString('Rooms','Raumzuordnung (JSON)',[],20);
        $this->RegisterVariableString('Analysis','7-Tage-Analyse (JSON)',[],30);
        $this->RegisterVariableString('SchedulePreview','Wochenplanvorschau (JSON)',[],40);
        $this->RegisterVariableString('DiagnosticReport','Gesamtanalyse für ChatGPT (JSON)',[],50);
        $this->RegisterVariableString('WeeklyRecommendation','Automatischer Wochenplan (Entwurf JSON)',[],45);
        $this->RegisterTimer('MonitorTimer',0,'IPSAH_Scan($_IPS["TARGET"]);');
        $this->RegisterTimer('AnalysisTimer',0,'IPSAH_Analyze($_IPS["TARGET"]);');
        $this->RegisterTimer('PlantSchemaTimer',0,'IPSAH_RefreshPlantSchema($_IPS["TARGET"]);');
        $this->RegisterTimer('AFDTimer',0,'IPSAH_RefreshAFD($_IPS["TARGET"]);');
    }
    private function BuildOriginalConfigurationForm(): string
    {
        $form=json_decode(file_get_contents(__DIR__.'/form.json'),true,512,JSON_THROW_ON_ERROR);
        try {
            [$profiles,$points]=$this->config();
            $weekly=IPSAHWeeklyDraft::build($profiles,$this->now());
            $analysis=IPSAHDiagnosticReport::decodeStored($this->GetValue('Analysis'));
            $values=IPSAHProgress::formRows($weekly,$analysis);
            $schema=json_decode($this->GetValue('PlantSchemaData'),true)?:[];
            $values['PlantSchemaSourceTable']=IPSAHPlantSchema::formRows($schema);
            foreach ($form['actions'] as &$item) {
                if (isset($values[$item['name']??''])) $item['values']=$values[$item['name']];
                if (($item['name']??'')==='DiagnosticArchiveAt') $item['caption']='Archivstand der Tabellen: '.($analysis['At']??'Noch keine Analyse – Aktualisieren anklicken');
                if (($item['name']??'')==='PlantSchemaAt') $item['caption']='Anlagenschema: '.($schema['At']??'Noch keine Momentaufnahme').' · '.($schema['ValidSignals']??0).'/'.($schema['TotalSignals']??(count(IPSAHPlantSchema::specs())-1)).' verfügbare Signale';
            }
            unset($item);
        } catch(Throwable $e) {
            $form['actions'][]=['type'=>'Label','caption'=>'Diagnosetabellen nicht verfügbar: '.$e->getMessage()];
        }
        return $this->json($form);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        // Optional instance tile; the existing live HTML variable remains unchanged.
        try { $this->SetVisualizationType($this->ReadPropertyBoolean('PlantPortalEnabled')?1:0); } catch(Throwable $ignored) {}
        $this->SetTimerInterval('MonitorTimer',0);
        $this->SetTimerInterval('AnalysisTimer',0);
        $this->SetTimerInterval('PlantSchemaTimer',0);
        $this->SetTimerInterval('AFDTimer',0);
        try {
            [$p,$s]=$this->config();
            $this->root();
            IPSAHPrivateInstallation::read($this->ReadPropertyString('PrivateInstallation'));
            $this->heatTopology();
            $this->SetTimerInterval('MonitorTimer',$this->ReadPropertyBoolean('Monitor')?300000:0);
            $this->SetTimerInterval('AnalysisTimer',$this->ReadPropertyBoolean('AutoAnalysis')?1800000:0);
            $this->SetValue('Status','Analysemodus – keine KNX-Schreibzugriffe');
            $this->Preview();
        } catch(Throwable $e) { $this->SetValue('Status',$e->getMessage()); }
        // The small live diagram is independent of the room analysis and its archives.
        // Errors in its optional sources must never modify the regular analysis status.
        if ($this->ReadPropertyBoolean('PlantSchemaEnabled')&&$this->schemaInstallation()) {
            $this->SetTimerInterval('PlantSchemaTimer',$this->schemaInterval()*1000);
        }
        if ($this->ReadPropertyBoolean('AFDEnabled')&&IPSAHHafnertecAFD::source($this->ReadPropertyInteger('AFDSnapshotID'),$this->ReadPropertyInteger('RootID'))) {
            $this->SetTimerInterval('AFDTimer',5*1000);
        }
        $this->RefreshAFD();
        $this->RefreshPlantSchema();
    }

    private function schemaInterval(): int
    {
        return max(5,min(60,$this->ReadPropertyInteger('PlantSchemaLiveInterval')));
    }

    private function privateData(): array
    {
        try {
            return IPSAHPrivateInstallation::scoped($this->ReadPropertyInteger('RootID'),IPSAHPrivateInstallation::read($this->ReadPropertyString('PrivateInstallation')));
        } catch(Throwable $e) {return [];}
    }

    private function plantKnowledge(): array {return $this->privateData()['PlantKnowledge']??[];}
    private function inventory(): array
    {
        $data=$this->privateData()['InstallationEvidence']??[];
        $schedule=trim($this->ReadPropertyString('CirculationSchedule'));
        if($schedule!=='') {
            $data['DHWCirculation']=array_replace($data['DHWCirculation']??[],[
                'ScheduleText'=>$schedule,'TemperatureMode'=>$this->ReadPropertyBoolean('CirculationTemperatureMode'),
                'ScheduleSource'=>'ManualLocalConfiguration','ActualRun'=>null,'RunMeasured'=>false,'WriteEnabled'=>false
            ]);
        }
        return $data;
    }
    private function detailsJson(): string
    {
        $raw=$this->ReadPropertyString('PlantDetails');
        if(trim($raw)!=='')return $raw;
        $data=$this->privateData()['PlantDetails']??[];
        return $data?$this->json($data):'';
    }

    private function schemaInstallation(): array
    {
        $root=$this->ReadPropertyInteger('RootID');
        $schema=IPSAHPlantSchema::installation($root,$this->privateData());
        try {
            if (!$schema||!IPS_ObjectExists($root)||IPS_GetName($root)!==($schema['RootName']??null)
                ||IPS_GetParent($root)!==($schema['RootParentID']??null)
                ||IPSAdaptiveHeatingData::isInSubtree($root,$this->InstanceID)) return [];
        } catch(Throwable $e) { return []; }
        return $schema;
    }

    /** Same existing Modbus address instances, no creation/configuration/commands. */
    private function schemaModbus(int $gateway): array
    {
        $candidates=[];
        try {
            if ($gateway<=1||!IPS_InstanceExists($gateway)) return [];
            foreach (IPS_GetInstanceListByModuleID(IPSAHPlantSignals::MODBUS) as $iid) {
                try {
                    $instance=IPS_GetInstance($iid);
                    if (($instance['ConnectionID']??0)!==$gateway) continue;
                    $cfg=json_decode(IPS_GetConfiguration($iid),true);
                    if (!is_array($cfg)) continue;
                    $ids=[];$preferred=[];
                    foreach (IPS_GetChildrenIDs($iid) as $id) {
                        if (!IPS_VariableExists($id)||IPSAdaptiveHeatingData::isInSubtree($id,$this->InstanceID)
                            ||!in_array(IPS_GetVariable($id)['VariableType'],[1,2],true)) continue;
                        $ids[]=$id;
                        if ((IPS_GetObject($id)['ObjectIdent']??'')==='Value') $preferred[]=$id;
                    }
                    $id=count($preferred)===1?$preferred[0]:(count($ids)===1?$ids[0]:0);
                    $candidates[]=['Gateway'=>$gateway,'Active'=>($instance['InstanceStatus']??0)===102,'Config'=>$cfg,'ID'=>$id];
                } catch(Throwable $e) { /* Optional data source. */ }
            }
        } catch(Throwable $e) { /* Gateway not available. */ }
        return IPSAHPlantSchema::resolveModbus($candidates,$gateway);
    }

    private function schemaRead(string $key,array $source,int $now): array
    {
        $id=(int)($source['ID']??0);
        $raw=null;$updated=null;
        if (($source['State']??'')==='Matched') {
            try {
                if ($id<=1||$id===($this->plantKnowledge()['InvalidFloorReturnID']??0)||!IPS_VariableExists($id)||IPSAdaptiveHeatingData::isInSubtree($id,$this->InstanceID)) $source['State']='MissingVariable';
                else {
                    $parent=IPS_GetParent($id);
                    if (IPS_InstanceExists($parent)&&IPS_GetInstance($parent)['InstanceStatus']!==102) $source['State']='SourceInactive';
                    else {
                        $meta=IPS_GetVariable($id);
                        $raw=GetValue($id);$updated=(int)($meta['VariableUpdated']??0);
                    }
                }
            } catch(Throwable $e) { $source['State']='ReadError'; }
        }
        return IPSAHPlantSchema::reading($key,$source,$raw,$updated,$now);
    }

    /** Additional signals from the actual IPSDanfossECL module, not guessed from object names. */
    private function schemaDanfoss(array $schema,int $now): array
    {
        $out=[];
        try {
            $gateway=(int)($schema['GatewayID']??0);$matches=[];
            if ($gateway<=1) return [];
            foreach (IPS_GetInstanceListByModuleID('{4EBCA7A1-4111-4288-95DD-95A854D1325D}') as $candidate) {
                if (!IPS_InstanceExists($candidate)) continue;
                $inst=IPS_GetInstance($candidate);
                if (($inst['InstanceStatus']??0)!==102) continue;
                $cfg=json_decode(IPS_GetConfiguration($candidate),true);
                if (is_array($cfg)&&(int)($cfg['GatewayID']??0)===$gateway) $matches[]=$candidate;
            }
            // Only unique, active module on the same gateway; no installation-specific
            // object tree data is necessary for finding it.
            if (count($matches)!==1) return [];
            $id=$matches[0];$data=[];$cons=[];
            foreach (IPS_GetChildrenIDs($id) as $child) {
                if (!IPS_VariableExists($child)) continue;
                $ident=IPS_GetObject($child)['ObjectIdent']??'';
                if ($ident==='PlantSignals') $data=json_decode((string)GetValue($child),true)?:[];
                if ($ident==='ConsumptionReport') $cons=json_decode((string)GetValue($child),true)?:[];
            }
            $at=strtotime($data['timestamp']??'')?:0;
            if (($data['profileState']??'')==='matched'&&$at>0&&$at<=$now&&$now-$at<=300) {
                $map=['ww_target'=>['s10target',12260],'s3_target'=>['s3target',15253],'s5_target'=>['s5target',15255],
                    'heating_mode'=>['heatingMode',4201],'heating_status'=>['heatingStatus',4211],
                    'ww_mode'=>['hotWaterMode',4202],'ww_status'=>['hotWaterStatus',4212],
                    'heating_curve'=>['heatingCurve',11175],'flow_min'=>['heatingFlowMin',11177],'flow_max'=>['heatingFlowMax',11178],
                    'meter_volume'=>['meterVolume',6012]];
                foreach ($map as $key=>[$signal,$pnu]) {
                    $v=$data['signals'][$signal]??[];$sourceId=(int)($v['variableId']??0);
                    if (($v['pnu']??0)!==$pnu||($v['quality']??'')!=='ok'||$sourceId<=1||!IPS_VariableExists($sourceId)) continue;
                    $out[$key]=IPSAHPlantSchema::reading($key,['ID'=>$sourceId,'Kind'=>'DanfossReport','State'=>'Matched','Multiplier'=>1.0],
                        $v['value']??null,isset($v['updated'])?(int)$v['updated']:null,$now);
                }
                $v=$data['pumpCandidates']['P8']??[];$sourceId=(int)($v['variableId']??0);
                if (($v['candidatePnu']??0)===4013&&($v['quality']??'')==='ok'&&$sourceId>1&&IPS_VariableExists($sourceId))
                    $out['p8_output']=IPSAHPlantSchema::reading('p8_output',['ID'=>$sourceId,'Kind'=>'DanfossReport','State'=>'Matched','Multiplier'=>1.0],
                        $v['outputValue']??null,(int)(IPS_GetVariable($sourceId)['VariableUpdated']??0),$now);
            }
            $cat=strtotime($cons['at']??'')?:0;
            if (($cons['mode']??'')==='active'&&$cat>0&&$cat<=$now&&$now-$cat<=180) {
                foreach (['today','yesterday'] as $period) {
                    $p=$cons['periods'][$period]??[];$sourceId=(int)($cons['targets'][$period]['id']??0);
                    if (($p['quality']??'')!=='ok'||$sourceId<=1||!in_array($sourceId,$cons['writtenIds']??[],true)||!IPS_VariableExists($sourceId)) continue;
                    $key='consumption_'.$period;
                    $out[$key]=IPSAHPlantSchema::reading($key,['ID'=>$sourceId,'Kind'=>'DanfossReport','State'=>'Matched','Multiplier'=>1.0],$p['valueKWh']??null,$cat,$now);
                }
            }
        } catch(Throwable $e) { /* Optional data never breaks the existing schema. */ }
        return $out;
    }

    /** Own compact JSON bridge for Alexa and analysis. No MQTT writes, no external variables created. */
    public function RefreshAFD(): void
    {
        $lock='IPSAH_AFD_'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,0)) return;
        try {
            $now=time();
            if (!$this->ReadPropertyBoolean('AFDEnabled')) {
                $this->SetValue('AFDStatus',$this->json(['Schema'=>1,'At'=>$now,'Valid'=>false,'Quality'=>'disabled','Detail'=>'AFD deaktiviert.','WriteEnabled'=>false]));
                return;
            }
            $source=IPSAHHafnertecAFD::source($this->ReadPropertyInteger('AFDSnapshotID'),$this->ReadPropertyInteger('RootID'));
            $read=IPSAHHafnertecAFD::read($source,$now);
            $rooms=[];$profiles=[];$relations=[];
            try { [$profiles]=$this->config();$relations=IPSAHHeatContext::relations($this->heatTopology());$rooms=IPSAHHafnertecAFD::rooms($profiles,$now,$relations); } catch(Throwable $ignored) {}
            $history=json_decode($this->ReadAttributeString('AFDHistory'),true)?:[];
            $updated=IPSAHHafnertecAFD::advance($history,$read,$rooms,$now);
            if ($history!==$updated) $this->WriteAttributeString('AFDHistory',$this->json($updated));
            $status=IPSAHHafnertecAFD::summary($read,$updated,$rooms,$now,$relations);
            $this->refreshAFDCounter($status,$now);
            $status=$this->attachAFDArchive($status,$profiles);
            $this->SetValue('AFDStatus',IPSAHDiagnosticReport::bounded($this->json($status),'AFD Status'));
        } catch(Throwable $e) {
            $this->SetValue('AFDStatus',$this->json(['Schema'=>1,'At'=>time(),'Valid'=>false,'Quality'=>'unavailable','Detail'=>$e->getMessage(),'WriteEnabled'=>false]));
        } finally { IPS_SemaphoreLeave($lock); }
    }

    private function heatTopology(): array
    {
        $raw=$this->ReadPropertyString('HeatTopology');
        if(trim($raw)===''&&!empty($this->privateData()['HeatTopology']))$raw=$this->json($this->privateData()['HeatTopology']);
        return IPSAHHeatContext::topology($raw,false);
    }

    private function afdArchiveContext(): string
    { return $this->json($this->heatTopology()).'|'.$this->ReadPropertyInteger('LearningStart'); }

    /** Small counter-only archive query, independent of expensive room/history analysis.
     * One successful scalar topic only; no new archive setup, and no inferred starts.
     */
    private function refreshAFDCounter(array $status,int $now): void
    {
        $id=(int)($status['ArchiveRecommendation']['operationCycles']??0);
        // Only the explicit successful scalar topic (not a retained decoded snapshot).
        if ($id<=1||$id!==(int)($status['ArchiveSourceIDs']['operationCycles']??0)||empty($status['Valid'])||($status['Meta']['schema']??null)!==1||($status['Meta']['version']??null)!=='0.3.0') return;
        $learning=max(0,$this->ReadPropertyInteger('LearningStart'));
        $key=hash('sha256',serialize([$status['SourceID']??0,$id,$learning,date('Y-m-d',$now)]));
        $old=json_decode($this->ReadAttributeString('AFDCounterCache'),true)?:[];
        $live=$status['Measurements']['operationCycles']??null;
        $age=$now-(int)($old['At']??0);
        if (($old['Key']??null)===$key&&($age<60||($age<900&&($old['LiveValue']??null)===$live&&($old['Report']['State']??null)==='Observed'))) return;
        $report=['State'=>'Unavailable','Detail'=>'Betriebszähler-Archiv nicht verfügbar.'];
        try {
            $start=max($learning,strtotime('today -30 days',$now));
            foreach (IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}') as $archive) {
                if (!AC_GetLoggingStatus($archive,$id)) continue;
                $rows=AC_GetLoggedValues($archive,$id,$start,$now,1000);
                if (!is_array($rows)||count($rows)>=1000) break;
                if ($start>$learning) {
                    $prior=AC_GetLoggedValues($archive,$id,$learning,$start-1,1);
                    if (is_array($prior)&&isset($prior[0]['TimeStamp'],$prior[0]['Duration'])&&(int)$prior[0]['TimeStamp']+(int)$prior[0]['Duration']>$start) $rows[]=$prior[0];
                }
                $report=IPSAHAFDArchive::cycleCounter($rows,$start,$now,new DateTimeZone(date_default_timezone_get()));
                break;
            }
        } catch(Throwable $e) { /* unavailable, never substitute zero */ }
        $report['ArchiveAt']=date(DATE_ATOM,$now);$report['SourceID']=$id;
        $this->WriteAttributeString('AFDCounterCache',$this->json(['Key'=>$key,'At'=>$now,'LiveValue'=>$live,'Report'=>$report]));
    }

    /** Existing live bridge keeps its contract; archival observations are separate. */
    private function attachAFDArchive(array $status,array $profiles): array
    {
        unset($status['ArchiveHistory'],$status['CounterHistory']);
        if (!$this->ReadPropertyBoolean('AFDEnabled')||empty($status['SourceID'])||empty($status['SourceIDs'])) return $status;
        $counter=json_decode($this->ReadAttributeString('AFDCounterCache'),true)?:[];
        $id=(int)($status['ArchiveSourceIDs']['operationCycles']??0);
        $key=hash('sha256',serialize([$status['SourceID']??0,$id,max(0,$this->ReadPropertyInteger('LearningStart')),date('Y-m-d')]));
        if ($id>1&&($counter['Key']??null)===$key&&isset($counter['Report'])) $status['CounterHistory']=$counter['Report'];
        $saved=json_decode($this->ReadAttributeString('AFDArchiveCache'),true)?:[];
        if (($saved['Signature']??null)===IPSAHAFDArchive::signature($status,$profiles,$this->afdArchiveContext(),IPSAHHeatContext::relations($this->heatTopology()))) $status['ArchiveHistory']=$saved['Report'];
        return $status;
    }

    private function afdStatus(int $now): array
    {
        return IPSAHHafnertecAFD::current(json_decode($this->GetValue('AFDStatus'),true)?:[],$now);
    }

    /** UI-only wrapper; the existing timer continues to call RefreshPlantSchema. */
    public function RefreshPlantSchemaForm(): void
    {
        $this->RefreshPlantSchema();
        try {
            $schema=json_decode($this->GetValue('PlantSchemaData'),true)?:[];
            $this->UpdateFormField('PlantSchemaSourceTable','values',$this->json(IPSAHPlantSchema::formRows($schema)));
            $this->UpdateFormField('PlantSchemaAt','caption','Anlagenschema: '.($schema['At']??'Noch keine Momentaufnahme').' · '.($schema['ValidSignals']??0).'/'.($schema['TotalSignals']??(count(IPSAHPlantSchema::specs())-1)).' verfügbare Signale');
        } catch(Throwable $e) { /* Form may already be closed. */ }
    }

    public function RefreshPlantSchema(): void
    {
        $lock='IPSAH_SCHEMA_'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,0)) return;
        try {
            if (!$this->ReadPropertyBoolean('PlantSchemaEnabled')) throw new RuntimeException('Live-Anlagenschema deaktiviert.');
            $schema=$this->schemaInstallation();
            if (!$schema) {
                $data=IPSAHPrivateInstallation::read($this->ReadPropertyString('PrivateInstallation'));
                if (!$data) throw new RuntimeException('Anlagenschema: Private Anlagenkonfiguration fehlt. JSON im Konfigurator einfügen.');
                if (($data['RootID']??0)!==$this->ReadPropertyInteger('RootID')) throw new RuntimeException('Anlagenschema: RootID der privaten Konfiguration passt nicht zum gewählten Heizungs-Elternobjekt.');
                throw new RuntimeException('Anlagenschema: Heizungszweig oder Objektidentität nicht bestätigt. Private Anlagenkonfiguration prüfen.');
            }
            $now=time();$interval=$this->schemaInterval();
            $overrides=IPSAHPlantSchema::overrides($this->ReadPropertyString('PlantSchemaOverrides'),(int)($this->plantKnowledge()['InvalidFloorReturnID']??0));
            $gateway=(int)($schema['GatewayID']??0);
            $auto=$this->schemaModbus($gateway);
            $danfoss=$this->schemaDanfoss($schema,$now);
            $solar=(int)($schema['SolarRootID']??0);$solarConfirmed=false;
            try { $solarConfirmed=$solar>1&&IPS_ObjectExists($solar)&&IPS_GetName($solar)===($schema['SolarRootName']??null); }
            catch(Throwable $e) { /* Solar sources remain unknown. */ }
            $signals=[];
            foreach (IPSAHPlantSchema::specs() as $key=>$spec) {
                if ($key==='p8') { $signals[$key]=$this->schemaRead($key,['ID'=>0,'Kind'=>'None','State'=>'IndependentProgram'], $now); continue; }
                if (array_key_exists($key,$overrides)) {
                    $id=$overrides[$key];
                    $signals[$key]=$this->schemaRead($key,['ID'=>$id,'Kind'=>'Manual','State'=>$id>0?'Matched':'Disabled'], $now);
                    continue;
                }
                $default=$schema['Sources'][$key]??null;
                if (is_array($default)) {
                    $source=['ID'=>(int)$default['ID'],'Multiplier'=>1.0,'Kind'=>'Installation','State'=>'IdentityReview'];
                    try {
                        $id=$source['ID'];
                        if (IPS_VariableExists($id)&&IPS_GetParent($id)===(int)$default['ParentID']&&IPS_GetName($id)===$default['Name']
                            &&(empty($default['Solar'])||($solarConfirmed&&IPSAdaptiveHeatingData::isInSubtree($id,$solar)))) $source['State']='Matched';
                    } catch(Throwable $e) { /* Do not trust an ID alone. */ }
                    $signals[$key]=$this->schemaRead($key,$source,$now);
                    // KNX feedback may be event-driven. Use fresh P2 Modbus output
                    // if available as a fallback, never the KNX pump request.
                    if ($key==='p2'&&empty($signals[$key]['Fresh'])&&isset($auto[$key])) {
                        $fallback=$this->schemaRead($key,$auto[$key],$now);
                        if (!empty($fallback['Fresh'])) $signals[$key]=$fallback;
                    }
                } else $signals[$key]=$danfoss[$key]??$this->schemaRead($key,$auto[$key]??[], $now);
            }
            // Refuse ambiguous source reuse (including manual override vs default).
            $byID=[];
            foreach ($signals as $key=>$s) if (!empty($s['Fresh'])) {
                $byID[$s['ID']][]=$key;
            }
            foreach ($byID as $keys) if (count($keys)>1) foreach ($keys as $key) {
                $signals[$key]['Value']=null;$signals[$key]['Fresh']=false;$signals[$key]['State']='DuplicateSource';
            }
            $directions=[];
            foreach (IPSAHPlantSchema::PUMPS as $pump) $directions[$pump]=$this->ReadPropertyString('PlantSchemaDirection'.strtoupper($pump));
            $state=IPSAHPlantSchema::state($signals,$directions,$interval,$now,$this->ReadPropertyString('PlantSchemaAnimationMode'),$this->inventory(),json_decode($this->GetValue('PlantSchemaData'),true)?:[]);
            $detailsTopology=[];try {$detailsTopology=$this->heatTopology();} catch(Throwable $ignored) {}
            $state['PlantDetails']=IPSAHPlantDetails::report($this->detailsJson(),[],$detailsTopology);
            $state['ControlStudy']=IPSAHControlStudy::live($this->plantSignals($now),$state['Signals'],$this->privateData()['ControlSnapshot']??[]);
            $state['HafnertecAFD']=$this->afdStatus($now);
            try { [$schemaProfiles]=$this->config();$state['HafnertecAFD']=$this->attachAFDArchive($state['HafnertecAFD'],$schemaProfiles); } catch(Throwable $ignored) {}
            $geometryHTML='';
            try {
                $topology=$this->heatTopology();
                if (!empty($topology['RoomAreas'])) {
                    // Render timestamped analysis rather than presenting stored area summaries as live measurements.
                    $old=IPSAHDiagnosticReport::decodeStored($this->GetValue('Analysis'));
                    if (($old['HeatContext']['Topology']??null)===$topology) {
                        $state['HeatContext']=['At'=>$old['At'],'Geometry'=>$old['HeatContext']['Geometry']??[],'StoveRelations'=>IPSAHHeatContext::relations($topology)];
                        $geometryHTML='<p style="font-size:12px">Flächenauswertung: '.htmlspecialchars($old['At'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>'.IPSAHHeatContext::renderGeometry($state['HeatContext']['Geometry'],$old['HeatContext']['Archive']['AreaWeightedArchive']??[]);
                    }
                }
            } catch(Throwable $ignored) {}
            $state['VisualizationInstance']=$this->InstanceID;
            $html=IPSAHPlantSchema::render($state);
            $html=str_replace('<!--PLANT_EXTRAS-->',IPSAHHafnertecAFD::render($state['HafnertecAFD']).IPSAHControlStudy::render($state['ControlStudy']).$geometryHTML,$html);
            // Only own presentation and diagnostics variables are written.
            $this->SetValue('PlantSchema',IPSAHDiagnosticReport::bounded($html,'Anlagenschema'));
            unset($state['Tokens']);
            $this->SetValue('PlantSchemaData',IPSAHDiagnosticReport::bounded($this->json($state),'Anlagenschema Messquellen'));
        } catch(Throwable $e) {
            // Replace previous animated values even after errors, never retain a fake active display.
            $this->SetValue('PlantSchema','<div style="font-family:system-ui;padding:16px">'.htmlspecialchars($e->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</div>');
            $this->SetValue('PlantSchemaData',$this->json(['At'=>date(DATE_ATOM),'State'=>'Unavailable','Detail'=>$e->getMessage(),'WriteEnabled'=>false]));
        } finally { IPS_SemaphoreLeave($lock); }
        $this->publishPlantPortal();
    }

    private function portalPayload(): array
    {
        $state=json_decode($this->GetValue('PlantSchemaData'),true)?:[];
        return IPSAHPlantPortal::payload($this->GetValue('PlantSchema'),$state,time());
    }

    private function publishPlantPortal(): void
    {
        if (!$this->ReadPropertyBoolean('PlantPortalEnabled')) return;
        // Rendering cannot interrupt existing room/plant diagnostics.
        // The native SDK bridge accepts a string here, not a nested PHP array.
        try { $this->UpdateVisualizationValue($this->json($this->portalPayload())); } catch(Throwable $ignored) {}
    }

    public function GetVisualizationTile(): string
    {
        if (!$this->ReadPropertyBoolean('PlantPortalEnabled')) return '<p>Interaktive Anlagenvisu im Konfigurator aktivieren.</p>';
        try {
            $topology=[];try {$topology=$this->heatTopology();} catch(Throwable $ignored) {}
            $details=IPSAHPlantDetails::report($this->detailsJson(),[],$topology);
            return IPSAHPlantPortal::render($this->portalPayload(),IPSAHPlantPortal::document($this->ReadPropertyString('PlantDocumentationFile')),$this->inventory(),$details,$topology);
        } catch(Throwable $e) {return '<p>Interaktive Anlagenvisu: '.htmlspecialchars($e->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';}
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
        $p=IPSAHPlantContext::profiles($p,$this->plantKnowledge());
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
            $d=IPSAHPrivateInstallation::read($this->ReadPropertyString('PrivateInstallation'));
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
            // Installation preference takes precedence over the existing live sauna base in this analysis-only draft.
            foreach ($profiles as &$profile) if ($profile['Room']==='Keller Sauna'&&isset($d['PlantKnowledge']['SaunaPreference'])) {
                $profile['Minimum']=(float)$d['PlantKnowledge']['SaunaPreference']['Minimum'];
                $profile['Comfort']=(float)$d['PlantKnowledge']['SaunaPreference']['Comfort'];
            }
            unset($profile);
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
                elseif ($key!=='ReturnID') $warnings[]=$key.' nicht gefunden.';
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
            $weekly=IPSAHWeeklyDraft::build($p,$now);
            $weeklyJSON=IPSAHDiagnosticReport::bounded(IPSAHDiagnosticReport::encode($weekly),'Wochenplanentwurf');
            $previewJSON=IPSAHDiagnosticReport::bounded(IPSAHDiagnosticReport::encode(['At'=>$now->format(DATE_ATOM),'Rooms'=>$rows,'AutomaticWeeklyDraft'=>$weekly,'WriteEnabled'=>false]),'Wochenplanvorschau');
            $this->SetValue('WeeklyRecommendation',$weeklyJSON);
            $this->SetValue('SchedulePreview',$previewJSON);
        } catch(Throwable $e) { $this->SetValue('SchedulePreview','Fehler: '.$e->getMessage()); }
    }
    private function live(int $id,float $low,float $high): ?float
    {
        if ($id<=1||!IPS_VariableExists($id)) return null;
        $v=GetValue($id);
        if (!is_numeric($v)||!is_finite((float)$v)||$v<$low||$v>$high) return null;
        return (float)$v;
    }
    private function plantSignals(int $now): array
    {
        $gateway=(int)($this->schemaInstallation()['GatewayID']??0);
        $candidates=[];
        foreach (IPS_GetInstanceListByModuleID(IPSAHPlantSignals::MODBUS) as $iid) {
            try {
                if (IPS_GetInstance($iid)['ConnectionID']!==$gateway) continue;
                $cfg=json_decode(IPS_GetConfiguration($iid),true);
                if (!is_array($cfg)) continue;
                $ids=[];$preferred=[];
                foreach (IPS_GetChildrenIDs($iid) as $id) {
                    if (!IPS_VariableExists($id)) continue;
                    if (!in_array(IPS_GetVariable($id)['VariableType'],[1,2],true)) continue;
                    $ids[]=$id;
                    if (IPS_GetObject($id)['ObjectIdent']==='Value') $preferred[]=$id;
                }
                $id=count($preferred)===1?$preferred[0]:(count($ids)===1?$ids[0]:0);
                $candidates[]=['Gateway'=>$gateway,'InstanceID'=>$iid,'Config'=>$cfg,'ID'=>$id];
            } catch (Throwable $e) { /* Optional context must not block core analysis. */ }
        }
        $out=IPSAHPlantSignals::resolve($candidates,$gateway);
        foreach ($out as &$signal) {
            $id=$signal['ID'];$v=null;$updated=null;
            if ($id>1) {
                try {$v=IPSAHPlantSignals::value($signal,GetValue($id));$updated=IPS_GetVariable($id)['VariableUpdated'];} catch(Throwable $e) {}
            }
            $signal['Value']=$v;$signal['Updated']=$updated;
            $signal['Fresh']=$v!==null&&$updated!==null&&$updated<=$now&&$now-$updated<=300;
        }
        unset($signal);return $out;
    }

    private function choose(array $items,int $override=0,?int $candidate=null): int
    {
        $ids=array_map('intval',array_column($items,'ID'));
        if ($override>0) return in_array($override,$ids,true)?$override:0;
        if ($candidate!==null&&in_array($candidate,$ids,true)) return $candidate;
        return count($ids)===1?$ids[0]:0;
    }
    private function central(array $plant): array
    {
        $out=[];
        foreach (['OutdoorID'=>[-60,60],'FlowID'=>[0,100],'ReturnID'=>[0,100],'FlowTargetID'=>[0,100]] as $key=>[$low,$high]) {
            $id=$this->ReadPropertyInteger($key);
            $out[$key]=['ID'=>$id,'Value'=>$this->live($id,$low,$high),'Updated'=>$id>1&&IPS_VariableExists($id)?IPS_GetVariable($id)['VariableUpdated']:null];
        }
        $out['ReturnID']=IPSAHPlantContext::returnState($out['ReturnID'],$this->ReadPropertyBoolean('DisableReturnSensor'),$plant);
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
        try {
            // Update only the read-only tables, without reloading unsaved settings.
            try {
                $report=json_decode($json,true,512,JSON_THROW_ON_ERROR);
                foreach (IPSAHProgress::formRows($report['Analysis']['AutomaticWeeklyDraft'],$report['Analysis']) as $field=>$values) $this->UpdateFormField($field,'values',$this->json($values));
                $this->UpdateFormField('DiagnosticArchiveAt','caption','Archivstand der Tabellen: '.$report['GeneratedAt']);
            } catch(Throwable $e) { /* Download remains available even if the form has closed. */ }
            echo IPSAHDiagnosticReport::downloadUrl($json);
        } catch (LengthException $e) {
            // The complete fresh report (plain or compressed) has already been saved by run().
            echo $e->getMessage();
        }
    }

    private function run(bool $history): ?string
    {
        $lock='IPSAH_'.$this->InstanceID;
        if (!IPS_SemaphoreEnter($lock,1000)) return null;
        try {
            [$profiles,$points]=$this->config();
            $scan=IPSAdaptiveHeatingData::scan($this->root(),$this->InstanceID);
            $mapping=IPSAdaptiveHeatingData::candidates($scan); $now=$this->now(); $end=$now->getTimestamp();
            $humidityRoot=$this->ReadPropertyInteger('HumidityRootID');
            $humidity=IPSAHEnvironment::humidityCandidates($scan,$profiles);
            $humidityScope='HeatingBranch';$humidityError=null;
            if ($humidityRoot>1&&$humidityRoot!==$this->root()) {
                try {
                    $extra=IPSAHEnvironment::humidityCandidates(IPSAdaptiveHeatingData::scan($humidityRoot,$this->InstanceID),$profiles);
                    foreach ($extra['Rooms'] as $name=>$items) {
                        $merged=array_column(array_merge($humidity['Rooms'][$name]??[],$items),null,'ID');
                        $humidity['Rooms'][$name]=array_values($merged);
                    }
                    $humidity['UnassignedCount']+=$extra['UnassignedCount'];$humidityScope='HeatingAndSelectedBranch';
                } catch(Throwable $e) { $humidityError='Zusätzlicher Feuchtezweig nicht lesbar'; }
            }
            $discovery=json_decode($this->ReadAttributeString('EnvironmentDiscovery'),true)?:[];
            if ($history||!isset($discovery['Humidity'],$discovery['RoomLight'],$discovery['Weather'])) {
                $discovery=IPSAHLongDiagnostics::discover(array_column($profiles,'Room'),$this->InstanceID);
                $this->WriteAttributeString('EnvironmentDiscovery',$this->json($discovery));
            }
            foreach ($discovery['Humidity'] as $name=>$entries) {
                $combined=array_column(array_merge($humidity['Rooms'][$name]??[],IPSAHLongDiagnostics::live($entries,$end)),null,'ID');
                $humidity['Rooms'][$name]=array_values($combined);
            }
            $humidityScope='AutomaticEnvironmentalVariables';
            $mappingByRoom=array_column($mapping['Rooms'],null,'Room');
            // Read the original schedule separately; never replace the saved draft during diagnostics.
            $liveSchedules=IPSAHInstallationImport::readSchedules($scan,$profiles,[]);
            $learningStart=$this->ReadPropertyInteger('LearningStart');
            $start=max($end-604800,$learningStart);
            if ($start>=$end) throw new RuntimeException('Lernbeginn liegt in der Zukunft.');
            $weekly=IPSAHWeeklyDraft::build($profiles,$now);
            $weeklyByRoom=array_column($weekly['Rooms'],null,'Room');
            $by=array_column($profiles,null,'Room'); $rows=[]; $plant=$this->plantKnowledge(); $central=$this->central($plant);
            if (!$central['OutdoorID']['ID']&&count($mapping['OutdoorIDs'])===1) {
                $id=$mapping['OutdoorIDs'][0]; $central['OutdoorID']=['ID'=>$id,'Value'=>$this->live($id,-60,60),'Updated'=>IPS_GetVariable($id)['VariableUpdated']];
            }
            $archives=$history?IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}'):[];
            $previous=$history?[]:(IPSAHDiagnosticReport::decodeStored($this->GetValue('Analysis')));
            $archiveAt=$history?$now->format(DATE_ATOM):($previous['At']??null);
            $previousRows=array_column($previous['Rooms']??[],null,'Room');
            $cache=new IPSAHHistoryCache(); $logging=[];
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
            $get=static function(int $id) use ($cache,$checkLogging,$start,$end,$learningStart): array {
                if (!$id) return ['Rows'=>[],'QueryComplete'=>false];
                return $cache->get($id,static function(int $id) use ($checkLogging,$start,$end,$learningStart): array {
                    $state=$checkLogging($id);
                    if ($state['State']==='Enabled') {
                        try { return IPSAdaptiveHeatingData::history($state['ArchiveID'],$id,$start,$end,$learningStart); }
                        catch(Throwable $e) {}
                    }
                    return ['Rows'=>[],'QueryComplete'=>false,'BoundaryRecordUsed'=>false];
                });
            };
            $weather=[];$weatherBins=[];
            foreach ($discovery['Weather'] as $kind=>$entries) {
                $items=IPSAHLongDiagnostics::live($entries,$end);
                $weather[$kind]=['Candidates'=>$items,'State'=>count($items)===1?'Unique':(count($items)>1?'Ambiguous':'Missing')];
                if ($history&&count($items)===1) {
                    $v=$items[0];$h=$get($v['ID']);
                    $weather[$kind]['ArchiveLogging']=$checkLogging($v['ID']);
                    $weather[$kind]['Stats']=IPSAdaptiveHeatingData::stats($h['Rows'],$start,$end,0,$v['High']);
                    if ($h['QueryComplete']) $weatherBins[$kind]=IPSAHThermalModel::bins($h['Rows'],$start,$end,0,$v['High']);
                }
            }
            $outBins=[]; $flowBins=[];$plantDemandBins=[];$heatBins=[];$expectedFloorRooms=count(array_filter($profiles,static fn($p)=>($p['Heating']??'')==='Fussboden'));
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
                $inertia=[];$reference=[];$lightEvidence=[];
                $tstats=[]; $dstats=[]; $targetStats=[]; $forecast=[]; $multi=[]; $periods=[]; $pauses=[]; $replay=[]; $recentSeries=[]; $trend=null; $complete=false; $model=[]; $roomLogging=[];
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
                    $tempBins=IPSAHThermalModel::bins($th['Rows'],$start,$end,-10,60);
                    $heatBins[$name]=['SensorID'=>$sensor,'Temperature'=>$th['QueryComplete']?$tempBins:[]];
                    $recentSeries=IPSAHAdvancedAnalysis::recent($tempBins,$start);
                    if ($p['Heating']!=='Beobachtung') {
                        $targetHistory=$get($targetID);
                        $targetStats=IPSAdaptiveHeatingData::stats($targetHistory['Rows'],$start,$end,7,35);
                        $targetStats['QueryComplete']=$targetHistory['QueryComplete'];
                        $targetStats['BoundaryRecordUsed']=$targetHistory['BoundaryRecordUsed']??false;
                        $targetBins=$targetHistory['QueryComplete']?IPSAHThermalModel::bins($targetHistory['Rows'],$start,$end,7,35):[];
                        $demandBins=IPSAHThermalModel::bins($dh['Rows'],$start,$end,0,100);
                        $heatBins[$name]['Demand']=$dh['QueryComplete']?$demandBins:[];
                        $heatBins[$name]['Target']=$targetBins;
                        if ($plant&&$p['Heating']==='Fussboden'&&$demandID>1&&$dh['QueryComplete']) $plantDemandBins[$demandID]=$demandBins;
                        $model=IPSAHThermalModel::build($tempBins,$demandBins,$outBins,$flowBins,$complete);
                        $forecast=IPSAHAdvancedAnalysis::forecast($tempBins,$demandBins,$outBins,$flowBins,$targetBins,$complete);
                        $multi=IPSAHAdvancedAnalysis::multiHorizon($tempBins,$demandBins,$outBins,$flowBins,$targetBins,$complete);
                        $periods=IPSAHAdvancedAnalysis::periods($tempBins,$demandBins,$p,$start,$now->getTimezone());
                        $pauses=IPSAHAdvancedAnalysis::pauseStats($demandBins);
                        $inertia=IPSAHLongDiagnostics::inertia($tempBins,$demandBins);
                        $reference=IPSAHLongDiagnostics::reference($tempBins,$targetBins,$p,$weeklyByRoom[$name]??[],$start,$now->getTimezone());
                        foreach (['SolarProxy','OutdoorLight'] as $kind) if (isset($weatherBins[$kind])) $lightEvidence[]=['Kind'=>$kind,'ID'=>$weather[$kind]['Candidates'][0]['ID'],'Unit'=>$weather[$kind]['Candidates'][0]['Unit'],'Association'=>IPSAHLongDiagnostics::lightAssociation($tempBins,$demandBins,$weatherBins[$kind])];
                        // Compare separate room-light measurements rather than silently selecting one.
                        foreach (array_slice($discovery['RoomLight'][$name]??[],0,3) as $light) {
                            $h=$get($light['ID']);
                            $b=$h['QueryComplete']?IPSAHThermalModel::bins($h['Rows'],$start,$end,0,$light['High']):[];
                            $lightEvidence[]=['Kind'=>'RoomLight','ID'=>$light['ID'],'Unit'=>$light['Unit'],'ArchiveLogging'=>$checkLogging($light['ID']),'Association'=>IPSAHLongDiagnostics::lightAssociation($tempBins,$demandBins,$b)];
                        }
                        $replay=IPSAHAdvancedAnalysis::comfortReplay($tempBins,$targetBins,$p,$start,$now->getTimezone());
                    }
                } elseif (isset($previousRows[$name])) {
                    $old=$previousRows[$name];
                    if ((int)($old['SensorID']??0)===$sensor) {
                        $tstats=$old['TemperatureStats']??[]; $recentSeries=$old['RecentTemperatures']??[];
                    }
                    if ((int)($old['TargetID']??0)===$targetID) $targetStats=$old['TargetStats']??[];
                    if ((int)($old['DemandID']??0)===$demandID) $dstats=$old['DemandStats']??[];
                    if ((int)($old['SensorID']??0)===$sensor&&(int)($old['DemandID']??0)===$demandID) {
                        $model=$old['ThermalModel']??[]; $roomLogging=$old['ArchiveLogging']??[];
                        $trend=$old['TrendKPerHour']??null; $complete=$old['QueryComplete']??false;
                        if ((int)($old['TargetID']??0)===$targetID) {
                            $forecast=$old['ForecastValidation']??[]; $multi=$old['MultiHorizonValidation']??[];
                        }
                        $pauses=$old['PauseStatistics']??[];
                        $periods=$old['DayNightAnalysis']??[];
                        $inertia=$old['ThermalInertiaObservation']??[];
                        $lightEvidence=$old['LightAssociation']??[];
                        if (($old['AutomaticWeeklyPlan']['DayTarget']??null)===($weeklyByRoom[$name]['DayTarget']??null)&&($old['AutomaticWeeklyPlan']['NightTarget']??null)===($weeklyByRoom[$name]['NightTarget']??null)&&($old['AutomaticWeeklyPlan']['DayStart']??null)===($weeklyByRoom[$name]['DayStart']??null)&&($old['AutomaticWeeklyPlan']['DayEnd']??null)===($weeklyByRoom[$name]['DayEnd']??null)) $reference=$old['HistoricalComfortReference']??[];
                        // Replay depends on the saved comfort profile; only refresh during archive analysis.
                    }
                }
                $modeItems=$c['wochenplan']??[];
                $actualMode=count($modeItems)===1?([1=>'Comfort',2=>'Standby',3=>'Eco'][(int)$modeItems[0]['CurrentValue']]??null):null;
                $modeConflict=$actualMode!==null&&$plan['ScheduleMode']!==null&&$actualMode!==$plan['ScheduleMode'];
                $note=IPSAHRoomProfiles::advice($p,$plan,$temp,$target,$demand,$trend,$dstats,$fresh);
                if ($modeConflict) $note.=' | Wochenplanentwurf weicht vom aktuellen Betriebsstatus ab';
                if ($p['Heating']!=='Beobachtung'&&($dstats['CoveragePercent']??0)<60) $note.=' | Stellgrößenarchiv: geringe oder keine Abdeckung';
                if ($history&&!$complete&&$p['Heating']!=='Beobachtung') $note.=' | Archivabfrage fehlt oder unvollständig';
                $scheduleAudit=IPSAHAdvancedAnalysis::schedule($p,$plan,$liveSchedules['Points'],$liveSchedules['Audit'][$name]??[],$actualMode,$now);
                $scheduleAudit=IPSAHAdvancedAnalysis::scheduleDetails($scheduleAudit,$modeItems,$c['betriebsart']??[],$end);
                $scheduleAudit=IPSAHLongDiagnostics::schedule($scheduleAudit,$c,$target,$end);
                $scheduleAudit['ExecutionEvidence']=IPSAHPlantDiagnostics::scheduleEvidence($scheduleAudit,$liveSchedules['Points'],$p,$c,$now);
                $comfort=IPSAHAdvancedAnalysis::comfort($p,$plan,$temp,$target,$demand,$dstats,$fresh);
                $recommendation=IPSAHThermalModel::recommendation($p,$plan,$temp,$target,$demand,$fresh,$model,$modeConflict);
                $rows[]=['Room'=>$name,'Regulator'=>$p['Regulator'],'Floor'=>$p['Floor'],'Heating'=>$p['Heating'],'ProfileConfigured'=>isset($by[$name]),
                    'SensorID'=>$sensor,'DemandID'=>$demandID,'TargetID'=>$targetID,'CurrentTemperature'=>$temp,'CurrentTarget'=>$target,'Demand'=>$demand,
                    'AutomaticWeeklyPlan'=>$weeklyByRoom[$name]??null,
                    'ThermalInertiaObservation'=>$inertia,'HistoricalComfortReference'=>$reference,'LightAssociation'=>$lightEvidence,'MultiHorizonValidation'=>$multi,'DayNightAnalysis'=>$periods,'PauseStatistics'=>$pauses,'TemperatureSensorCheck'=>IPSAHAdvancedAnalysis::sensorCheck($tstats),'ForecastValidation'=>$forecast,'TargetStats'=>$targetStats,'ComfortReplay'=>$replay,'RecentTemperatures'=>$recentSeries,'FloorComfort'=>$comfort,'ScheduleAudit'=>$scheduleAudit,'ThermalModel'=>$model,'ComfortRecommendation'=>$recommendation,'ArchiveLogging'=>$roomLogging,'ActualScheduleMode'=>$actualMode,'ScheduleModeConflict'=>$modeConflict,'TrendKPerHour'=>$trend,'TemperatureStats'=>$tstats,'DemandStats'=>$dstats,'Plan'=>$plan,'Fresh'=>$fresh,'QueryComplete'=>$complete,'Note'=>$note,'WriteEnabled'=>false];
            }
            if ($history) foreach (['OutdoorID','FlowID','ReturnID','FlowTargetID'] as $key) {
                if ($key==='ReturnID'&&!$central[$key]['UsableForAnalysis']) continue;
                $h=$get((int)$central[$key]['ID']);
                $central[$key]['Stats']=IPSAdaptiveHeatingData::stats($h['Rows'],$start,$end,$key==='OutdoorID'?-60:0,$key==='OutdoorID'?60:100);
                $central[$key]['QueryComplete']=$h['QueryComplete'];
                $central[$key]['Stats']['BoundaryRecordUsed']=$h['BoundaryRecordUsed']??false;
            }
            if ($history) {
                foreach (['PumpID','PumpRequestID'] as $key) {
                    $h=$get((int)$central[$key]['ID']);
                    $central[$key]['Stats']=IPSAHAdvancedAnalysis::pumpStats($h['Rows'],$start,$end);
                    $central[$key]['QueryComplete']=$h['QueryComplete'];
                }
                foreach ($central as $key=>&$value) {
                    if ($key==='ReturnID'&&!$value['UsableForAnalysis']) continue;
                    $value['ArchiveLogging']=$checkLogging((int)$value['ID']);
                    if (in_array($key,['OutdoorID','FlowID','ReturnID'],true)) $value['SensorCheck']=IPSAHAdvancedAnalysis::sensorCheck($value['Stats']??[]);
                }
                unset($value);
            } else {
                foreach ($central as $key=>&$value) {
                    if ($key==='ReturnID'&&!$value['UsableForAnalysis']) continue;
                    $old=$previous['Central'][$key]??[];
                    if (($old['ID']??null)!==$value['ID']||($key==='ReturnID'&&empty($old['UsableForAnalysis']))) continue;
                    foreach (['Stats','ArchiveLogging','SensorCheck','QueryComplete'] as $field) if (isset($old[$field])) $value[$field]=$old[$field];
                }
                unset($value);
            }
            foreach ($rows as &$row) {
                $row['TargetComparison']=IPSAHProgress::comparison($row);
                $row['SensorQuality']=IPSAHEnvironment::sensors($mappingByRoom[$row['Room']]['Candidates']['isttemperatur']??[],(int)$row['SensorID'],$end);
                $row['Humidity']=IPSAHEnvironment::humidity($humidity['Rooms'][$row['Room']]??[],$row,$end);
                $row['PlanComfortAssessment']=IPSAHEnvironment::comfort($row);
                $day=$row['DayNightAnalysis']['Periods']['Day']??[];$night=$row['DayNightAnalysis']['Periods']['Night']??[];
                $row['OtherHeatObservation']=['DayHours'=>$day['WarmingWithoutDemandHours']??null,'NightHours'=>$night['WarmingWithoutDemandHours']??null,
                    'DayComparableHours'=>$day['ComparablePauseHours']??null,'NightComparableHours'=>$night['ComparablePauseHours']??null,
                    'SolarAttributionConfirmed'=>false];
                $row['OtherHeatComparison']=IPSAHEnvironment::otherHeat($row);
                $row['DataModelQuality']=IPSAHLongDiagnostics::quality($row);
                $row['PersistentComfortState']=IPSAHLongDiagnostics::persistentComfort($row['HistoricalComfortReference']);
                $row['RoomLightCandidates']=IPSAHLongDiagnostics::live($discovery['RoomLight'][$row['Room']]??[],$end);
            }
            unset($row);
            // User-confirmed topology for this known plant, or a separately configured override.
            // No changes to room profiles, stored signatures, heating commands or model training.
            $topology=$this->heatTopology();
            $relations=IPSAHHeatContext::relations($topology);
            $geometry=IPSAHHeatContext::geometry($topology,$rows);
            $heatSignature=IPSAHHeatContext::signature($topology,$rows);
            $heatLive=IPSAHHeatContext::live($topology,$rows);
            $afd=$this->attachAFDArchive($this->afdStatus(time()),$profiles);
            $heatArchive=[];
            if ($history) {
                $heatArchive=IPSAHHeatContext::archive($topology,$rows,$heatBins,$weatherBins['SolarProxy']??$weatherBins['OutdoorLight']??[],$start,$end,$now->getTimezone());
            } elseif (($previous['HeatContext']['Signature']??null)===$heatSignature) {
                $heatArchive=$previous['HeatContext']['Archive']??[];
            }
            foreach ($rows as &$row) {
                $room=$row['Room'];$row['HeatContext']=$heatLive[$room];
                $row['HeatContext']['Archive']=$heatArchive['RoomOverheating'][$room]??[];
                $row['HeatContext']['Geometry']=$geometry['RoomAreas'][$room]??null;
                if (isset($relations[$room])) {
                    $row['HeatContext']['AFD']=['Valid'=>$afd['Valid']??false,'Phase'=>!empty($afd['Valid'])?($afd['Measurements']['burnOffPhase']??null):null,'RoomDelta'=>!empty($afd['Valid'])?($afd['History']['Active']['RoomDelta'][$room]??null):null,'Relation'=>$relations[$room],'AttributionConfirmed'=>false];
                }
                if ($row['HeatContext']['LiveState']==='WarmWithoutDemandKnownHeatContext'||!empty($row['HeatContext']['Archive']['PersistentIndication'])) {
                    $row['HeatContext']['Recommendation']='Fremdwärme bzw. Wärmeübertragung und Ventil-/Messzustand prüfen; keine automatische Absenkung aufgrund dieser Beobachtung.';
                }
            }
            unset($row);
            $report=['At'=>$now->format(DATE_ATOM),'ArchiveAt'=>$archiveAt,'Start'=>$start,'End'=>$end,'Central'=>$central,'Rooms'=>$rows,'LiveScheduleAudit'=>$liveSchedules['Audit'],'LiveScheduleWarnings'=>$liveSchedules['Warnings'],'AutomaticWeeklyDraft'=>$weekly,'ArchiveChecklist'=>IPSAHAdvancedAnalysis::archiveChecklist($rows,$central),'WriteEnabled'=>false];
            $report['HafnertecAFD']=$afd;
            $counter=[];
            $report['HeatContext']=['Topology'=>$topology,'Signature'=>$heatSignature,'ArchiveAt'=>$heatArchive?($history?$archiveAt:($previous['HeatContext']['ArchiveAt']??null)):null,'Archive'=>$heatArchive,'Geometry'=>$geometry,'StoveRelations'=>$relations,'WriteEnabled'=>false];
            if ($history) {
                $signature=hash('sha256',$this->json(['Root'=>$this->ReadPropertyInteger('RootID'),'LearningStart'=>$learningStart,
                    'RoomIDs'=>array_map(static fn($v)=>array_intersect_key($v,array_fill_keys(['Room','SensorID','DemandID','TargetID'],true)),$rows),
                    'CentralIDs'=>array_column($central,'ID'),'Method'=>'MultiHorizonV14']));
                $snapshot=IPSAHProgress::snapshot($report,$signature);
                $stored=json_decode($this->ReadAttributeString('LearningSnapshots'),true)?:[];
                $stored=IPSAHProgress::retain($stored,$snapshot,$now->getTimezone());
                $report['LearningProgress']=IPSAHProgress::summarize($stored,$snapshot);
                $long=json_decode($this->ReadAttributeString('BasementArchiveCache'),true)?:[];
                $dayKey=$now->format('Y-m-d').'|'.$signature;
                if (($long['Key']??null)!==$dayKey) {
                    $readLong=static function(int $id,int $a,int $b) use ($checkLogging,$learningStart): array {
                        $state=$checkLogging($id);
                        if ($state['State']==='Enabled') {
                            try { return IPSAdaptiveHeatingData::history($state['ArchiveID'],$id,$a,$b,$learningStart); }
                            catch(Throwable $e) {}
                        }
                        return ['Rows'=>[],'QueryComplete'=>false];
                    };
                    $long=['Key'=>$dayKey,'Data'=>IPSAHProgress::basement($rows,$end,$learningStart,$readLong)];
                }
                $report['BasementHistory']=$long['Data'];
                $comfortKey=$now->format('Y-m-d').'|'.hash('sha256',$this->json([$signature,$profiles,$discovery['Humidity']]));
                $longComfort=json_decode($this->ReadAttributeString('LongComfortCache'),true)?:[];
                if (($longComfort['Key']??null)!==$comfortKey) {
                    $readComfort=static function(int $id,int $a,int $b) use ($checkLogging,$learningStart): array {
                        $state=$checkLogging($id);
                        if ($state['State']==='Enabled') {
                            try { return IPSAdaptiveHeatingData::history($state['ArchiveID'],$id,$a,$b,$learningStart); } catch(Throwable $e) {}
                        }
                        return ['Rows'=>[],'QueryComplete'=>false];
                    };
                    $longComfort=['Key'=>$comfortKey,'Data'=>IPSAHLongDiagnostics::historical($rows,$profiles,$discovery,$end,$learningStart,$now->getTimezone(),$readComfort)];
                    $this->WriteAttributeString('LongComfortCache',IPSAHDiagnosticReport::encode($longComfort));
                }
                $report['LongComfortHistory']=$longComfort['Data'];
                $pumpBins=[]; $requestBins=[]; $returnBins=[];
                foreach (['PumpID','PumpRequestID','ReturnID'] as $key) {
                    if ($key==='ReturnID'&&(!$central[$key]['UsableForAnalysis']||($central[$key]['SensorCheck']['State']??'')==='ConstantValueReview')) continue;
                    $h=$get((int)$central[$key]['ID']);
                    if (!$h['QueryComplete']) continue;
                    if ($key==='PumpID') $pumpBins=IPSAHThermalModel::bins(IPSAHProgress::booleanRows($h['Rows']),$start,$end,0,1);
                    elseif ($key==='PumpRequestID') $requestBins=IPSAHThermalModel::bins(IPSAHProgress::booleanRows($h['Rows']),$start,$end,0,1);
                    else $returnBins=IPSAHThermalModel::bins($h['Rows'],$start,$end,0,100);
                }
                $report['CentralDiagnostics']=IPSAHProgress::central($central,$pumpBins,$requestBins,$flowBins,$returnBins);
            } else {
                foreach (['LearningProgress','BasementHistory','CentralDiagnostics','LongComfortHistory'] as $key) $report[$key]=$previous[$key]??[];
            }
            $report['CentralDiagnostics']=IPSAHPlantContext::returnDiagnostics($report['CentralDiagnostics'],$central,$history);
            if ($plant) {
                $master=[];
                foreach (['MasterFlowID','MasterReturnID'] as $key) {
                    $id=(int)$plant[$key]; $value=$this->live($id,0,120);
                    $updated=$id>1&&IPS_VariableExists($id)?IPS_GetVariable($id)['VariableUpdated']:null;
                    $master[$key]=['ID'=>$id,'Value'=>$value,'Updated'=>$updated,'Fresh'=>$value!==null&&$updated!==null&&$end-$updated<=300];
                }
                $tracking=[];
                if ($history) {
                    $h=$get((int)$central['FlowTargetID']['ID']);
                    $tracking=IPSAHPlantContext::flowTracking($flowBins,$h['QueryComplete']?IPSAHThermalModel::bins($h['Rows'],$start,$end,0,100):[]);
                } elseif (($previous['Central']['FlowID']['ID']??null)===$central['FlowID']['ID']&&($previous['Central']['FlowTargetID']['ID']??null)===$central['FlowTargetID']['ID']) {
                    $tracking=$previous['Danfoss']['FloorCircuit']['ArchiveTracking']??[];
                }
                $report['Danfoss']=IPSAHPlantContext::context($plant,$central,$rows,$master,$tracking,$end);
                $extra=[];
                foreach ($plant['AdditionalLiveSources']??[] as $key=>$source) {
                    $id=(int)$source['ID'];
                    $matched=IPS_VariableExists($id)&&IPS_GetObject($id)['ParentID']===$source['ParentID'];
                    $v=$matched?$this->live($id,(float)$source['Low'],(float)$source['High']):null;
                    $updated=$matched?IPS_GetVariable($id)['VariableUpdated']:null;
                    $extra[$key]=['ID'=>$id,'PNU'=>$source['PNU'],'Role'=>$source['Role'],'Value'=>$v,
                        'FormattedValue'=>$v!==null?GetValueFormatted($id):null,'Updated'=>$updated,
                        'Fresh'=>$v!==null&&$updated!==null&&$end-$updated<=300,'SourceMatched'=>$matched];
                    if ($history&&$matched&&$key==='TankTemperatureC') {
                        $h=$get($id);
                        $extra[$key]['ArchiveStats']=IPSAdaptiveHeatingData::stats($h['Rows'],$start,$end,(float)$source['Low'],(float)$source['High']);
                        $extra[$key]['QueryComplete']=$h['QueryComplete'];
                    }
                }
                $report['Danfoss']['AdditionalLive']=$extra;
                $signals=$this->plantSignals($end);
                $report['Danfoss']['Signals']=$signals;
                $signalSignature=hash('sha256',$this->json(array_map(static fn($v)=>array_intersect_key($v,array_fill_keys(['State','ID','InstanceID','Multiplier'],true)),$signals)));
                $plantSignature=hash('sha256',$this->json([$plant,$central['OutdoorID']['ID'],$central['FlowID']['ID'],$central['FlowTargetID']['ID'],$central['PumpID']['ID'],$profiles,$points,
                    array_map(static fn($v)=>array_intersect_key($v,array_fill_keys(['Room','SensorID','DemandID','TargetID'],true)),$rows),
                    array_column($extra,'SourceMatched'),$learningStart,$heatSignature]));
                if ($history) {
                    $energyID=!empty($extra['StationEnergyKWh']['SourceMatched'])?(int)$extra['StationEnergyKWh']['ID']:0;
                    $tankID=!empty($extra['TankTemperatureC']['SourceMatched'])?(int)$extra['TankTemperatureC']['ID']:0;
                    $energyHistory=$get($energyID);$tankHistory=$get($tankID);
                    $meterFresh=$extra['StationEnergyKWh']['Fresh']??false;
                    $meterEnd=$meterFresh?$end:min($end,max($start,(int)($extra['StationEnergyKWh']['Updated']??0)));
                    $counter=IPSAHPlantDiagnostics::counter($energyHistory['QueryComplete']?$energyHistory['Rows']:[],$start,$meterEnd);
                    $energy=IPSAHPlantDiagnostics::calendarEnergy($counter,$start,$end,$now->getTimezone());
                    $energy['WindowHours']=round(($end-$start)/3600,2);
                    $energy['ArchiveLogging']=$checkLogging($energyID);
                    $energy['QueryComplete']=$energyHistory['QueryComplete'];
                    $energy['LiveCounterFresh']=$meterFresh;
                    $energy['LatestEligibleArchiveEnd']=$meterEnd;
                    $contextSources=[];
                    foreach (['Fernwärme Gesamtstation Zählerstand'=>$energyID,'Warmwasserspeicher S10'=>$tankID,'Führungs-Vorlauf S3'=>(int)$plant['MasterFlowID']] as $role=>$id) {
                        $log=$checkLogging($id);$contextSources[$role]=$log;
                        if ($id>1&&$log['State']!=='Enabled') $report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Zentral','Role'=>$role]);
                    }
                    $signalSegments=[];
                    foreach ($signals as $key=>$source) {
                        if(isset(IPSAHControlStudy::CONFIG[$key])) continue; // live settings, not mandatory archive sources
                        $id=(int)$source['ID'];$log=$checkLogging($id);$contextSources[$source['Role']]=$log;
                        $report['Danfoss']['Signals'][$key]['ArchiveLogging']=$log;
                        if ($id>1&&$log['State']!=='Enabled') $report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Zentral','Role'=>$source['Role']]);
                        $h=$get($id);
                        $signalSegments[$key]=IPSAHPlantDiagnostics::intervals($h['QueryComplete']?IPSAHPlantSignals::normalize($source,$h['Rows']):[],$start,$end,$source['Low'],$source['High']);
                    }
                    foreach (['HeatingMode'=>'HeatingControllerMode','HeatingStatus'=>'HeatingControllerStatus'] as $key=>$source) {
                        $id=!empty($extra[$source]['SourceMatched'])?(int)$extra[$source]['ID']:0;
                        $log=$checkLogging($id);$contextSources[$key]=$log;
                        if ($id>1&&$log['State']!=='Enabled') $report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Zentral','Role'=>$key]);
                        $h=$get($id);
                        $signalSegments[$key]=IPSAHPlantDiagnostics::intervals($h['QueryComplete']?$h['Rows']:[],$start,$end,0,$key==='HeatingStatus'?3:5);
                    }
                    $tankBins=$tankHistory['QueryComplete']?IPSAHThermalModel::bins($tankHistory['Rows'],$start,$end,0,100):[];
                    $demand=IPSAHPlantDiagnostics::demand($plantDemandBins,$expectedFloorRooms);
                    $mapped=$report['Danfoss']['FloorCircuit']['MappingConfirmed'];
                    $associations=IPSAHPlantDiagnostics::associations($demand,$expectedFloorRooms,$outBins,$mapped?$flowBins:[],$pumpBins,$tankBins,$counter,$start);
                    $spikes=[];$stb=[];$transitionStudy=[];
                    if ($mapped) {
                        $targetHistory=$get((int)$central['FlowTargetID']['ID']);
                        $mf=$get((int)$plant['MasterFlowID']);
                        $flowSegments=IPSAHPlantDiagnostics::intervals($flowHistory['QueryComplete']?$flowHistory['Rows']:[],$start,$end,0,100);
                        $stb=IPSAHPlantInventory::stbExposure($flowSegments,$start,$end,isset($this->inventory()['FloorProtection']['LabelC'])?(float)$this->inventory()['FloorProtection']['LabelC']:null);
                        $spikes=IPSAHPlantDiagnostics::spikes(
                            $flowSegments,
                            IPSAHPlantDiagnostics::intervals($targetHistory['QueryComplete']?$targetHistory['Rows']:[],$start,$end,0,100),
                            IPSAHPlantDiagnostics::intervals($tankHistory['QueryComplete']?$tankHistory['Rows']:[],$start,$end,0,100),
                            IPSAHPlantDiagnostics::intervals($mf['QueryComplete']?$mf['Rows']:[],$start,$end,0,120),$start,$end,
                            (float)$plant['ConfigurationSnapshot']['FloorFlowMaxC'],$now->getTimezone(),$signalSegments);
                        $controlSignals=$signalSegments;
                        $controlSignals['FloorTarget']=IPSAHPlantDiagnostics::intervals($targetHistory['QueryComplete']?$targetHistory['Rows']:[],$start,$end,0,100);
                        $controlSignals['MasterFlow']=IPSAHPlantDiagnostics::intervals($mf['QueryComplete']?$mf['Rows']:[],$start,$end,0,120);
                        $transitionStudy=IPSAHControlStudy::transitions($flowSegments,$controlSignals);

                    }
                    // Up to 28 completed calendar days, cache once per day; no repeated lengthy archive query on live scans.
                    $energyCache=json_decode($this->ReadAttributeString('PlantEnergyCache'),true)?:[];
                    $midnight=$now->setTime(0,0);$longEnd=$midnight->getTimestamp();
                    $longStart=max($learningStart,$midnight->modify('-28 days')->getTimestamp());
                    $energyKey=$midnight->format(DATE_ATOM).'|'.$energyID.'|'.($energy['ArchiveLogging']['ArchiveID']??0).'|'.$learningStart;
                    if (($energyCache['Key']??null)!==$energyKey||($energy['ArchiveLogging']['State']==='Enabled'&&empty($energyCache['Data']['QueryComplete'])&&$end-($energyCache['ComputedAt']??0)>3600)||($meterFresh&&empty($energyCache['MeterReachedEnd']))) {
                        $h=['Rows'=>[],'QueryComplete'=>false];
                        if ($longStart<$longEnd&&$energy['ArchiveLogging']['State']==='Enabled') {
                            try {$h=IPSAdaptiveHeatingData::history($energy['ArchiveLogging']['ArchiveID'],$energyID,$longStart,$longEnd,$learningStart);} catch(Throwable $e) {}
                        }
                        $longMeterEnd=$meterFresh?$longEnd:min($longEnd,max($longStart,(int)($extra['StationEnergyKWh']['Updated']??0)));
                        $longEnergy=IPSAHPlantDiagnostics::counter($h['QueryComplete']?$h['Rows']:[],$longStart,$longMeterEnd);
                        $longData=$longStart<$longEnd?IPSAHPlantDiagnostics::calendarEnergy($longEnergy,$longStart,$longEnd,$now->getTimezone()):[];
                        unset($longData['RecentHourly']);
                        $longData['QueryComplete']=$h['QueryComplete'];$longData['RequestedCalendarDays']=28;
                        $longData['Weeks']=[];
                        for ($i=0;$i<4;$i++) {
                            $a=$midnight->modify('-'.(7*($i+1)).' days')->getTimestamp();$b=$midnight->modify('-'.(7*$i).' days')->getTimestamp();
                            $longData['Weeks'][]=IPSAHPlantDiagnostics::counterWindow($longEnergy,$a,$b);
                        }
                        $energyCache=['Key'=>$energyKey,'ComputedAt'=>$end,'MeterReachedEnd'=>$longMeterEnd===$longEnd,'Data'=>$longData];
                        $this->WriteAttributeString('PlantEnergyCache',IPSAHDiagnosticReport::encode($energyCache));
                    }
                    // Shared-stove/open-room comfort and low demand may be caused by external heat.
                    // Exclude them from positive heating-curve evidence, but retain every
                    // room in overall plant/demand statistics and in under-temperature checks.
                    $affected=IPSAHHeatContext::affectedRooms($topology);
                    $studyProfiles=array_values(array_filter($profiles,static fn($p)=>($p['Heating']??'')==='Fussboden'&&!in_array($p['Room'],$affected,true)));
                    $studyRoomNames=array_column($studyProfiles,'Room');$studyBins=[];
                    foreach ($rows as $room) if (in_array($room['Room'],$studyRoomNames,true)&&isset($plantDemandBins[$room['DemandID']])) $studyBins[$room['DemandID']]=$plantDemandBins[$room['DemandID']];
                    $studyDemand=IPSAHPlantDiagnostics::demand($studyBins,count($studyProfiles));
                    $lowHours=count(array_filter($studyDemand,static fn($d)=>$d['Mean']<5));
                    $comfortOK=true;$comfortRooms=0;
                    foreach ($rows as $room) {
                        $ref=$room['HistoricalComfortReference']??[];$period=$ref['Periods']['Day']??[];
                        if (($room['AutomaticWeeklyPlan']['DayTarget']??null)===null) continue;
                        if (!in_array($room['Room'],$affected,true)) $comfortRooms++;
                        if (($period['Hours']??0)<96||($period['BelowPercent']??100)>10||(($ref['MinimumObservedHours']??0)>0&&($ref['HourlyMeansBelowMinimum']??0)>0.1*$ref['MinimumObservedHours'])) $comfortOK=false;
                    }
                    $currentStudy=['WeatherBands'=>array_map(static fn($v)=>['OutdoorFromC'=>$v['OutdoorFromC'],'Hours'=>$v['Hours']],$associations['OutdoorBands']),'Start'=>$start,'End'=>$end,'Signature'=>$plantSignature,'OutdoorMeanC'=>$central['OutdoorID']['Stats']['Mean']??null,
                        'FlowMeanC'=>$central['FlowID']['Stats']['Mean']??null,'StationEnergyKWh'=>$energy['Period']['EnergyKWh'],
                        'DemandCoveredHours'=>count($studyDemand),'LowDemandHours'=>$lowHours,'ComfortRooms'=>$comfortRooms,'KnownExternalHeatContextRooms'=>$affected,'StudyFloorRoomCount'=>count($studyProfiles),
                        'CoverageOK'=>$mapped&&$associations['AllRoomPairedHours']>=152&&count($studyDemand)>=152&&count($outBins)>=152&&count($flowBins)>=152,
                        'LowDemandEvidence'=>$lowHours>=0.75*max(1,count($studyDemand)),
                        'ComfortEvidence'=>$comfortRooms>0&&$comfortOK&&($spikes['EpisodeCount']??1)===0];
                    $study=IPSAHPlantDiagnostics::study(json_decode($this->ReadAttributeString('PlantStudySnapshots'),true)?:[],$currentStudy,$now->getTimezone());
                    $this->WriteAttributeString('PlantStudySnapshots',IPSAHDiagnosticReport::encode($study['Stored']));
                    $report['Danfoss']['ExtendedAnalysis']=['ArchiveAt'=>$now->format(DATE_ATOM),'Signature'=>$plantSignature,'SignalSignature'=>$signalSignature,
                        'FlowEpisodes'=>$spikes,'STBLabelExposure'=>$stb,'TransitionStudy'=>$transitionStudy,'StationEnergy'=>$energy,'CompletedCalendarEnergy'=>$energyCache['Data'],'ContextArchiveSources'=>$contextSources,
                        'Associations'=>$associations,'HeatingCurveStudy'=>$study['Report'],'WriteEnabled'=>false];
                } elseif (($previous['Danfoss']['ExtendedAnalysis']['Signature']??null)===$plantSignature) {
                    $report['Danfoss']['ExtendedAnalysis']=$previous['Danfoss']['ExtendedAnalysis'];
                    if (($report['Danfoss']['ExtendedAnalysis']['SignalSignature']??null)!==$signalSignature) {
                        unset($report['Danfoss']['ExtendedAnalysis']['TransitionStudy'],$report['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['ContextComparison'],$report['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['AllEpisodeDistribution']['SignalExposure'],$report['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['AllEpisodeDistribution']['ModeTransitionAssociations'],$report['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['AllEpisodeDistribution']['PeakSignalSummary']);
                        foreach ($report['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['Episodes']??[] as $i=>$episode) unset($report['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['Episodes'][$i]['SignalsAtPeak']);
                    }
                    foreach ($report['Danfoss']['ExtendedAnalysis']['ContextArchiveSources']??[] as $role=>$log) if (($log['State']??'Enabled')!=='Enabled'&&($log['VariableID']??0)>1) $report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Zentral','Role'=>$role]);
                }
            }
            // The room and plant calculations above are finished; preserve their derived
            // report and station counter, but release raw histories and transient time bins.
            // Later storage reads can repopulate the bounded cache as needed.
            $archiveMemoryBeforeRelease=memory_get_usage(true);$archiveCacheMetrics=$cache->metrics();
            $cache->clear();
            unset($th,$dh,$h,$targetHistory,$outHistory,$flowHistory,$energyHistory,$tankHistory,$mf,$longEnergy,
                $flowSegments,$signalSegments,$controlSignals,$tempBins,$targetBins,$demandBins,$heatBins,$plantDemandBins,
                $weatherBins,$outBins,$flowBins,$pumpBins,$tankBins,$studyBins,$studyDemand,$demand,$scan,$b);
            if (function_exists('gc_mem_caches')) gc_mem_caches();
            // Long AFD history uses only archived, sequence-qualified captures.
            // Query on history scans, retain only bounded derived data for live scans/Alexa.
            if ($history&&$this->ReadPropertyBoolean('AFDEnabled')&&!empty($afd['SourceIDs'])) {
                $sources=IPSAHAFDArchive::sources($afd,$checkLogging);
                $afdStart=max($learningStart,$now->setTime(0,0)->modify('-30 days')->getTimestamp());
                $histories=[];
                foreach ($sources as $key=>$log) {
                    if ($log['Required']&&$log['State']!=='Enabled') {
                        if ($log['VariableID']>1) $report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Kachelofen','Role'=>$key]);
                    }
                }
                // The raw phase mapping is verified for the installed 0.3.0 protocol.
                $protocolOK=($afd['Meta']['schema']??null)===1&&($afd['Meta']['version']??null)==='0.3.0';
                $requestedAfdStart=$afdStart;
                $memory=IPSAHAFDArchive::memoryBudget((string)ini_get('memory_limit'),memory_get_usage(true));
                $selection=$protocolOK?IPSAHAFDArchive::boundedHistories($sources,
                    static fn(int $archive,int $id,int $from,int $maxRows)=>IPSAdaptiveHeatingData::history($archive,$id,$from,$end,$learningStart,$maxRows),
                    $requestedAfdStart,$end,$memory['MaxTotalRows']):
                    ['Data'=>[],'Start'=>$requestedAfdStart,'Rows'=>0,'State'=>'ProtocolUnavailable','Attempts'=>[]];
                $histories=$selection['Data'];unset($selection['Data']);
                $afdStart=$selection['Start'];
                $roomSegments=[];$outdoorSegments=[];$omittedContext=[];
                $remaining=max(0,$memory['MaxTotalRows']-$selection['Rows']);
                // Raw room/plant histories have been released. Retrieve context only
                // inside the accepted AFD window and only within its remaining budget.
                $contextStart=max($start,$afdStart);
                $readContext=static function(int $id,int $budget) use ($checkLogging,$contextStart,$end,$learningStart): array {
                    if ($budget<1) return ['Rows'=>[],'QueryComplete'=>false,'RowBudgetExceeded'=>true];
                    $source=$checkLogging($id);
                    if ($source['State']!=='Enabled') return ['Rows'=>[],'QueryComplete'=>false];
                    try {return IPSAdaptiveHeatingData::history((int)$source['ArchiveID'],$id,$contextStart,$end,$learningStart,$budget);}
                    catch(Throwable $e){return ['Rows'=>[],'QueryComplete'=>false];}
                };
                if (in_array($selection['State'],['RequestedWindow','ReducedWindow'],true)) {
                    foreach ($rows as $room) {
                        if (!isset($relations[$room['Room']])) continue;
                        $h=$readContext((int)$room['SensorID'],$remaining);
                        if (!empty($h['RowBudgetExceeded'])) {$omittedContext[]=$room['Room'];unset($h);continue;}
                        if (!empty($h['QueryComplete'])) {
                            $remaining-=count($h['Rows']);
                            $roomSegments[$room['Room']]=IPSAHPlantDiagnostics::intervals($h['Rows'],$contextStart,$end,0,45);
                        }
                        unset($h);
                    }
                    $outdoorHistory=$readContext((int)$central['OutdoorID']['ID'],$remaining);
                    if (!empty($outdoorHistory['RowBudgetExceeded'])) $omittedContext[]='Außentemperatur';
                    elseif (!empty($outdoorHistory['QueryComplete'])) {
                        $remaining-=count($outdoorHistory['Rows']);
                        $outdoorSegments=IPSAHPlantDiagnostics::intervals($outdoorHistory['Rows'],$contextStart,$end,-60,60);
                    }
                }
                $afdArchive=IPSAHAFDArchive::analyze($histories,$afdStart,$end,(int)($afd['Meta']['pollIntervalSeconds']??0),
                    $now->getTimezone(),$roomSegments,$counter,$outdoorSegments,$relations);
                foreach ($sources as $key=>&$log) if (!empty($log['Required'])||$key==='operationCycles') $log['HistoryReadState']=isset($histories[$key])?'CompleteQuery':($log['State']==='Enabled'?'NotReadOrIncomplete':'Unavailable');
                unset($log,$histories,$roomSegments,$outdoorSegments,$outdoorHistory,$h);
                $afdArchive['ArchiveLogging']=$sources;
                $afdArchive['ArchiveAt']=$archiveAt;$afdArchive['RoomEnergyContextStart']=max($start,$afdStart);
                $afdArchive['HistoryMemory']=$memory+['RequestedStart'=>$requestedAfdStart,'ActualStart'=>$selection['State']==='MemoryBudgetExceeded'?null:$afdStart,
                    'State'=>$selection['State'],'RowsRead'=>$selection['Rows'],'Attempts'=>$selection['Attempts'],'OmittedContext'=>$omittedContext,
                    'BeforeReleaseBytes'=>$archiveMemoryBeforeRelease,'HistoryCache'=>$archiveCacheMetrics];
                if ($selection['State']==='ReducedWindow'||$afdStart>$requestedAfdStart)
                    $afdArchive['Detail'].=' Archivzeitraum wegen PHP-Speicherbudget verkürzt; keine vollständige Monatsstatistik.';
                if ($selection['State']==='MemoryBudgetExceeded')
                    $afdArchive['Detail'].=' AFD-Archiv wegen PHP-Speicherbudget nicht ausgewertet; übrige Heizungsanalyse läuft weiter.';
                if ($omittedContext) $afdArchive['Detail'].=' Zusatzkontext teilweise aus Speichergründen ausgelassen.';
                if (!$protocolOK) $afdArchive['ProtocolReview']='Unbekannte AFD-Firmware/Schema; bitte Statuscodierung prüfen.';
                $signature=IPSAHAFDArchive::signature($afd,$profiles,$this->afdArchiveContext(),$relations);
                $afdArchive['SourceSignature']=$signature;
                $report['HafnertecAFD']['ArchiveHistory']=$afdArchive;
                $this->WriteAttributeString('AFDArchiveCache',IPSAHDiagnosticReport::bounded(IPSAHDiagnosticReport::encode(['Signature'=>$signature,'Report'=>$afdArchive]),'AFD Archivübersicht'));
            } elseif (!$history) {
                foreach ($afd['ArchiveHistory']['ArchiveLogging']??[] as $key=>$log) {
                    if (!empty($log['Required'])&&$log['State']!=='Enabled'&&$log['VariableID']>1)
                        $report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Kachelofen','Role'=>$key]);
                }
            }
            // The configured expectation changes diagnostics only, never pump operation.
            $report['CentralDiagnostics']=IPSAHProgress::pumpExpectation($report['CentralDiagnostics'],$central,$this->ReadPropertyBoolean('PumpContinuousExpected'));
            $report['WeatherObservation']=$weather;
            $report['EnvironmentalDiscovery']=['HumidityRooms'=>count($discovery['Humidity']),'RoomLightRooms'=>count($discovery['RoomLight']),'WeatherKinds'=>array_keys($weather),'ReadErrors'=>$discovery['Errors']];
            $report['HumidityDiscovery']=['Scope'=>$humidityScope,'UnassignedCount'=>$humidity['UnassignedCount'],'Error'=>$humidityError,
                'RoomsWithHumidity'=>count(array_filter($rows,static fn($r)=>$r['Humidity']['State']==='HumidityAvailable'))];
            $report['StableModelPreference']=$history?IPSAHEnvironment::stableModels($report['LearningProgress'],$report):($previous['StableModelPreference']??[]);
            $report['RoomComfortSummary']=IPSAHProgress::roomComfort($rows);
            // Separate live snapshot: no feedback into heating decisions, archives,
            // learning signatures, room states or the existing optimization results.
            if ($history&&$this->ReadPropertyBoolean('PlantSchemaEnabled')) $this->RefreshPlantSchema();
            $schemaSnapshot=json_decode($this->GetValue('PlantSchemaData'),true)?:[];
            $report['PlantVisualization']=IPSAHPlantSchema::export($schemaSnapshot,time());
            $report['PlantDetails']=IPSAHPlantDetails::report($this->detailsJson(),$rows,$topology);
            if(!empty($report['Danfoss'])) $report['Danfoss']['ControlStudy']=IPSAHControlStudy::live($report['Danfoss']['Signals']??[],$report['PlantVisualization']['Signals']??[],$this->privateData()['ControlSnapshot']??[]);
            $siteSchema=$this->schemaInstallation();
            if ($siteSchema) {
                // Evidence is outside the thermal/plant study signature, and never modifies a source.
                $report['InstallationEvidence']=IPSAHPlantInventory::evidence($this->inventory());
                $storeSources=[];
                if (($report['PlantVisualization']['State']??'')==='LiveSnapshot') {
                    foreach (['store_top','store_mid','store_bottom','ww'] as $key) {
                        $src=$schemaSnapshot['Signals'][$key]??[];
                        if (($src['Kind']??'')==='Installation'&&in_array($src['State']??'',['Available','Stale'],true)
                            &&($src['ID']??0)===($siteSchema['Sources'][$key]['ID']??null)) $storeSources[$key]=(int)$src['ID'];
                    }
                }
                $storeArchive=[];
                if ($history) {
                    $bins=[];$stats=[];
                    foreach ($storeSources as $key=>$id) {
                        $log=$checkLogging($id);$h=$get($id);
                        if ($log['State']!=='Enabled') $report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Zentral','Role'=>IPSAHPlantSchema::specs()[$key][0]]);
                        [, $lo,$hi]=IPSAHPlantSchema::specs()[$key];
                        $rowsForStore=$h['QueryComplete']?$h['Rows']:[];
                        $bins[$key]=IPSAHThermalModel::bins($rowsForStore,$start,$end,$lo,$hi);
                        $stats[$key]=['ID'=>$id,'ArchiveLogging'=>$log,'QueryComplete'=>$h['QueryComplete'],
                            'Stats'=>IPSAdaptiveHeatingData::stats($rowsForStore,$start,$end,$lo,$hi)];
                    }
                    $contextIDs=[];
                    foreach(['solar_flow','p5'] as $key){
                        $src=$report['PlantVisualization']['Signals'][$key]??[];
                        // Archive scaling for raw Modbus is not present in the exported source; use known solar source,
                        // and relay binary, for which the multiplier is necessarily 1.
                        if(empty($src['Fresh'])||empty($src['ID'])||($key==='solar_flow'&&($src['Kind']??'')==='Modbus'))continue;
                        $id=(int)$src['ID'];$contextIDs[$key]=$id;$log=$checkLogging($id);$h=$get($id);
                        if($log['State']!=='Enabled')$report['ArchiveChecklist'][]=array_merge($log,['Room'=>'Zentral','Role'=>IPSAHPlantSchema::specs()[$key][0]]);
                        [, $lo,$hi]=IPSAHPlantSchema::specs()[$key];
                        $rowsContext=$h['QueryComplete']?$h['Rows']:[];
                        foreach($rowsContext as &$r)if(is_bool($r['Value']??null))$r['Value']=(int)$r['Value'];unset($r);
                        $bins[$key]=IPSAHThermalModel::bins($rowsContext,$start,$end,$lo,$hi);
                    }
                    $storeArchive=['ArchiveAt'=>$now->format(DATE_ATOM),'Sources'=>$storeSources,'Levels'=>$stats,
                        'ContextSources'=>$contextIDs,'NightContext'=>IPSAHControlStudy::storage($bins,$counter??[],$start,$now->getTimezone()),

                        'Solar'=>IPSAHPlantInventory::storeHistory($bins,$start,$now->getTimezone()),
                        'Warmwater'=>IPSAHPlantInventory::storeHistory(['store_top'=>$bins['ww']??[]],$start,$now->getTimezone()),
                        'WriteEnabled'=>false];
                } elseif ($storeSources&&($previous['StorageDiagnostics']['Sources']??null)===$storeSources) {
                    $storeArchive=$previous['StorageDiagnostics'];
                    foreach($storeArchive['ContextSources']??[] as $key=>$id)if(($report['PlantVisualization']['Signals'][$key]['ID']??null)!==$id){unset($storeArchive['NightContext']);break;}
                }
                $report['StorageDiagnostics']=$storeArchive;
            }
            $report['PrioritizedIssues']=IPSAHProgress::issues($report);
            $afdMemory=$report['HafnertecAFD']['ArchiveHistory']['HistoryMemory']??[];
            if (in_array($afdMemory['State']??'', ['ReducedWindow','MemoryBudgetExceeded'],true)||!empty($afdMemory['OmittedContext']))
                $report['PrioritizedIssues'][]=['Priority'=>'Info','Scope'=>'Kachelofen','Code'=>'AFD_ARCHIVE_MEMORY_BUDGET',
                    'Detail'=>'AFD-Archivzeitraum oder Zusatzkontext speicherbedingt begrenzt; Details unter HafnertecAFD / ArchiveHistory / HistoryMemory. Keine vollständige Monatsstatistik bestätigt.'];

            $extended=$report['Danfoss']['ExtendedAnalysis']??[];
            $control=$report['Danfoss']['ControlStudy']??[];
            if (($control['HeatingSendOffLive']??null)===true||($control['TargetGapObserved']??null)===true)
                $report['PrioritizedIssues'][]=['Priority'=>'Medium','Scope'=>'Danfoss','Code'=>'MASTER_TARGET_REVIEW','Detail'=>'Live: Heizkreis-Sollwertübermittlung AUS oder S4-Soll mehr als 2 K über Führungs-Soll. Reglerstrategie fachlich prüfen; keine Ursache nachgewiesen.'];

            $report['CentralControlSummary']=['FlowTracking'=>$report['Danfoss']['FloorCircuit']['ArchiveTracking']??[],'AboveLimitEpisodes'=>($extended['FlowEpisodes']['State']??'')==='Observed'?$extended['FlowEpisodes']['EpisodeCount']:null,
                'AboveLimitSeconds'=>$extended['FlowEpisodes']['AboveLimitSeconds']??null,'STBLabelExposure'=>$extended['STBLabelExposure']??[],'OscillationCandidates'=>($extended['FlowEpisodes']['OscillationCandidates']['State']??'')==='Observed'?$extended['FlowEpisodes']['OscillationCandidates']['PatternCount']:null,
                'FaultConfirmed'=>false,'WriteEnabled'=>false];
            if (($extended['FlowEpisodes']['EpisodeCount']??0)>0) $report['PrioritizedIssues'][]=['Priority'=>(($extended['FlowEpisodes']['PeakAboveLimitC']??0)-($extended['FlowEpisodes']['LimitFromECLSnapshotC']??0)>=5?'High':'Medium'),'Scope'=>'Danfoss','Code'=>'FLOW_ABOVE_CONFIGURED_LIMIT','Detail'=>'Vorlauf-Ist über Sollwertbegrenzung des ECL-Snapshots beobachtet; Dauer und Reglerzustand fachlich prüfen. Kein bestätigter Defekt.'];
            if (($extended['STBLabelExposure']['EpisodeCount']??0)>0) $report['PrioritizedIssues'][]=['Priority'=>'High','Scope'=>'Danfoss','Code'=>'S4_AT_OR_ABOVE_STB_LABEL','Detail'=>'S4 erreicht oder überschreitet die lokal dokumentierte STB-Aufschrift im Archiv. Schutzfunktion fachlich prüfen; keine Auslöse-Rückmeldung und kein bestätigter Defekt.'];
            if (($report['PlantVisualization']['InstallationLive']['S4AtOrAboveLabel']??null)===true) $report['PrioritizedIssues'][]=['Priority'=>'High','Scope'=>'Danfoss','Code'=>'S4_CURRENT_STB_LABEL','Detail'=>'Frischer S4-Wert mindestens 50 °C (STB-Aufschrift). Fachlich prüfen; keine automatische Aktion.'];
            if (($extended['FlowEpisodes']['OscillationCandidates']['PatternCount']??0)>0) $report['PrioritizedIssues'][]=['Priority'=>'Medium','Scope'=>'Danfoss','Code'=>'REPEATED_FLOW_DEVIATIONS','Detail'=>'Wiederholt alternierende Vorlauf-Ist/Soll-Abweichungen beobachtet. Reglerverhalten und Signalwechsel vergleichen; kein Defektnachweis.'];
            if (($extended['Associations']['NoDemandWarmFlowPumpOnHours']??0)>=12) $report['PrioritizedIssues'][]=['Priority'=>'Medium','Scope'=>'Danfoss','Code'=>'WARM_FLOW_NO_DEMAND','Detail'=>'Warmer Vorlauf und aktive Pumpe bei gleichzeitig sehr geringer Stellgröße aller erfassten Räume; hydraulische/energetische Bedeutung offen. Dauerbetrieb allein ist kein Fehler.'];
            foreach ($rows as $row) {
                $heat=$row['HeatContext']??[];$persistent=$heat['Archive']['PersistentIndication']??false;
                if ($persistent) {
                    $known=!empty($heat['SharedStoves'])||!empty($heat['OpenNeighbours']);
                    $report['PrioritizedIssues'][]=['Priority'=>$known?'Info':'Medium','Scope'=>$row['Room'],'Code'=>$known?'WARM_WITHOUT_DEMAND_HEAT_CONTEXT':'WARM_WITHOUT_DEMAND_REVIEW',
                        'Detail'=>$heat['Archive']['AboveActualTargetHalfKZeroDemandHours'].' belegte Stunden über tatsächlichem Sollwert bei 0 % Anforderung. '.($known?'Bekannter Kachelofen/offener Wärmeverbund; Fremdwärme plausibel, nicht nachgewiesen.':'Wärmeeintrag, Leitungen, Ventil und Sensorzuordnung prüfen; Ursache offen.')];
                }
                if ($row['SensorQuality']['ReviewSpread']) $report['PrioritizedIssues'][]=['Priority'=>'Medium','Scope'=>$row['Room'],'Code'=>'SENSOR_SPREAD','Detail'=>'Frische Raumfühler weichen um '.$row['SensorQuality']['SpreadK'].' K voneinander ab.'];
                if ($row['Humidity']['HighHumidityObservation']===true) $report['PrioritizedIssues'][]=['Priority'=>'Medium','Scope'=>$row['Room'],'Code'=>'HUMIDITY_REVIEW','Detail'=>'Momentane relative Luftfeuchte ab 60 %; Verlauf und Oberflächen prüfen.'];
            }
            $actions=[];
            foreach ($report['PrioritizedIssues'] as $issue) if ($issue['Priority']==='High'||$issue['Code']==='MASTER_TARGET_REVIEW') $actions[]=$issue;
            foreach ($rows as $row) {
                if (in_array($row['PersistentComfortState'],['FrequentlyAboveReference','FrequentlyBelowReference'],true)) $actions[]=['Priority'=>'Medium','Scope'=>$row['Room'],'Code'=>$row['PersistentComfortState'],'Detail'=>'Mindestens 75 % der belegten Tagstunden mehr als 0,5 K vom heutigen Planziel in gleicher Richtung entfernt; historische Referenz, kein Regelungstest.'.(!empty($row['HeatContext']['SharedStoves'])||!empty($row['HeatContext']['OpenNeighbours'])?' Bekannten Wärmeverbund berücksichtigen.':'')];
            }
            if (($extended['Associations']['NoDemandWarmFlowPumpOnHours']??0)>=12) $actions[]=['Priority'=>'Medium','Scope'=>'Danfoss','Code'=>'WARM_FLOW_NO_DEMAND','Detail'=>'Warmer Vorlauf trotz fehlender Raumheizanforderung beobachten. Kein Nachweis unnötiger Wärmezufuhr oder geschlossener Ventile.'];
            foreach ($report['HeatContext']['Archive']['StoveCandidates']??[] as $stove) {
                if (($stove['CandidateEpisodeCount']??0)>0) $actions[]=['Priority'=>'Info','Scope'=>$stove['Name'],'Code'=>'STOVE_WARMING_CANDIDATES','Detail'=>$stove['CandidateEpisodeCount'].' vermutete Aufheizphasen in den Archiven; keine bestätigten Anzündzeitpunkte.'];
            }
            foreach ($report['PrioritizedIssues'] as $issue) if (in_array($issue['Code'],['WARM_WITHOUT_DEMAND_REVIEW','WARM_WITHOUT_DEMAND_HEAT_CONTEXT'],true)) $actions[]=$issue;
            if ($extended) $actions[]=['Priority'=>'Info','Scope'=>'Danfoss','Code'=>'HEATING_CURVE_STUDY','Detail'=>$extended['HeatingCurveStudy']['Recommendation']];
            if (!$report['HumidityDiscovery']['RoomsWithHumidity']) $actions[]=['Priority'=>'Info','Scope'=>'Feuchte','Code'=>'NO_FRESH_HUMIDITY','Detail'=>'Keine eindeutig zugeordneten frischen Luftfeuchtewerte; Feuchteschutz nicht beurteilbar.'];
            if ($report['ArchiveChecklist']) $actions[]=['Priority'=>'Medium','Scope'=>'Archiv','Code'=>'ARCHIVE_REVIEW','Detail'=>count($report['ArchiveChecklist']).' relevante Archivzuordnungen prüfen.'];
            $report['ActionOverview']=array_slice($actions,0,20);
            $previewRows=[];
            foreach ($profiles as $p) $previewRows[]=IPSAHRoomProfiles::preview($p,$points,$now);
            $preview=['At'=>$report['At'],'Rooms'=>$previewRows,'AutomaticWeeklyDraft'=>$weekly,'WriteEnabled'=>false];
            $status=$now->format('d.m.Y H:i:s').' | '.count($rows).' Raumkandidaten | '.($history?'7-Tage-Analyse':'Live-Scan').' | Nur lesend';
            $export=null;
            if ($history) {
                $settings=[];
                foreach (['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart','HumidityRootID'] as $key) $settings[$key]=$this->ReadPropertyInteger($key);
                foreach (['Monitor','AutoAnalysis','PumpContinuousExpected','DisableReturnSensor'] as $key) $settings[$key]=$this->ReadPropertyBoolean($key);
                $export=IPSAHDiagnosticReport::encode(IPSAHDiagnosticReport::build($report,$mapping,$profiles,$points,$preview,$settings,$status));
            }
            // Prepare all outputs before writing: never pass oversized strings to
            // Symcon and never truncate diagnostic fields. Keep json() unchanged
            // for configuration and existing learning signatures.
            $out=[
                'Rooms'=>IPSAHDiagnosticReport::bounded(IPSAHDiagnosticReport::encode($mapping),'Raumzuordnung'),
                'SchedulePreview'=>IPSAHDiagnosticReport::bounded(IPSAHDiagnosticReport::encode($preview),'Wochenplanvorschau'),
                'WeeklyRecommendation'=>IPSAHDiagnosticReport::bounded(IPSAHDiagnosticReport::encode($weekly),'Wochenplanentwurf'),
                'Dashboard'=>IPSAHDiagnosticReport::bounded($this->dashboard($report,$history),'Heizungsübersicht')
            ];
            if ($history) {
                $analysisJson=IPSAHDiagnosticReport::encode($report);
                $out['Analysis']=IPSAHDiagnosticReport::forStorage($analysisJson,'Analysis');
                $out['DiagnosticReport']=IPSAHDiagnosticReport::forStorage($export,'DiagnosticReport');
                $status.=' | JSON '.round(strlen($out['Analysis'])/1024).' / '.round(strlen($out['DiagnosticReport'])/1024).' KiB';
                if ($out['Analysis']!==$analysisJson||$out['DiagnosticReport']!==$export) $status.=' (verlustfrei komprimiert)';
            }
            // Verify that the two important status strings were actually written.
            foreach ($out as $ident=>$value) {
                $this->SetValue($ident,$value);
                if (in_array($ident,['Analysis','DiagnosticReport'],true)&&$this->GetValue($ident)!==$value)
                    throw new RuntimeException($ident.': Speicherung nicht bestätigt.');
            }
            if ($export!==null) {
                $encodedStored=IPSAHDiagnosticReport::encode($stored);
                if ($encodedStored!==$this->ReadAttributeString('LearningSnapshots')) $this->WriteAttributeString('LearningSnapshots',$encodedStored);
                $encodedLong=IPSAHDiagnosticReport::encode($long);
                if ($encodedLong!==$this->ReadAttributeString('BasementArchiveCache')) $this->WriteAttributeString('BasementArchiveCache',$encodedLong);
            }
            $this->SetValue('Status',$status);
            return $export;
        } catch(Throwable $e) {
            $this->SetValue('Status','Fehler: '.$e->getMessage());
            return null;
        } finally { IPS_SemaphoreLeave($lock); }
    }
    private function energyBars(array $energy): string
    {
        $esc=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<details open><summary>Fernwärme Gesamtstation – abgeschlossene Zeiträume</summary>';
        foreach (['Weeks'=>'Vier 7-Tage-Zeiträume','Daily'=>'Tageswerte (bis 28 Tage)'] as $key=>$title) {
            $entries=$energy[$key]??[];if (!$entries) continue;
            if ($key==='Weeks') $entries=array_reverse($entries);
            $max=max(1,max(array_map(static fn($v)=>(float)($v['EnergyKWh']??0),$entries)));
            $html.='<p><b>'.$title.'</b></p>';
            foreach ($entries as $v) {
                $tz=$this->now()->getTimezone();
                $label=$v['Date']??(new DateTimeImmutable('@'.$v['Start']))->setTimezone($tz)->format('d.m.').'–'.(new DateTimeImmutable('@'.($v['End']-1)))->setTimezone($tz)->format('d.m.');
                $kwh=$v['EnergyKWh']??null;$width=$kwh===null?0:100*$kwh/$max;
                $html.='<div style="display:flex;align-items:center;gap:8px;margin:4px 0"><span style="width:105px">'.$esc($label).'</span><span style="flex:1;background:#8882"><span style="display:block;height:10px;width:'.round($width,1).'%;background:#3183ab"></span></span><span style="width:100px;text-align:right">'.($kwh===null?'–':number_format($kwh,1,',','.').' kWh').'</span></div>';
            }
        }
        return $html.'<p>Gesamtverbrauch inkl. Warmwasser; fehlende Werte werden nicht als 0 kWh dargestellt.</p></details>';
    }

    private function dashboard(array $r,bool $history): string
    {
        $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $n=static fn($v,$unit='')=>$v===null?'–':number_format((float)$v,1,',','.').' '.$unit;
        $html='<div style="font-family:system-ui,sans-serif;padding:12px"><h2 style="margin:0">Heizungsübersicht</h2><p>'.$esc($r['At']).' · '.($history?'Archiv und Live-Werte':'Live-Werte').' · Analysemodus</p>';
        if ($r['ArchiveAt']??null) $html.='<p>Archivstand: '.$esc($r['ArchiveAt']).'</p>';
        $html.='<p>Außen: <b>'.$n($r['Central']['OutdoorID']['Value'],'°C').'</b> · Vorlauf: <b>'.$n($r['Central']['FlowID']['Value'],'°C').'</b> · Rücklauf: <b>'.$n($r['Central']['ReturnID']['Value'],'°C').'</b></p>';
        $html.='<p>FBH-Rücklauf: '.$esc($r['Central']['ReturnID']['Detail']??'Unbekannt').' · Spreizung: '.$n($r['CentralDiagnostics']['MeanFlowReturnDifference']??null,'K').'</p>';
        if (!empty($r['Danfoss'])) {
            $d=$r['Danfoss'];$html.=IPSAHControlStudy::render($d['ControlStudy']??[]);$master=$d['MasterCircuit'];$floor=$d['FloorCircuit'];$demand=$d['RoomDemand'];
            $html.='<p><b>Danfoss P330.15</b> · Führungs-Vorlauf: '.$n(!empty($master['MasterFlowID']['Fresh'])?$master['MasterFlowID']['Value']:null,'°C').' · Führungs-Rücklauf: '.$n(!empty($master['MasterReturnID']['Fresh'])?$master['MasterReturnID']['Value']:null,'°C').' (anderer Kreis).</p>';
            $extra=$d['AdditionalLive']??[];
            $show=static fn($k)=>!empty($extra[$k]['Fresh'])?$extra[$k]['FormattedValue']:'–';
            $html.='<p>Heizmodus: '.$esc($show('HeatingControllerMode')).' · Status: '.$esc($show('HeatingControllerStatus')).' · Warmwasser: '.$esc($show('TankTemperatureC')).' · Wärmemengenzähler gesamt: '.$esc($show('StationEnergyKWh')).'</p>';
            $html.='<p>FBH-Vorlauf Ist/Soll: Abweichung '.$n($floor['FlowTargetErrorK'],'K').' · Räume ohne Anforderung: '.$esc($demand['ZeroDemandRooms']).'/'.$esc($demand['FreshRooms']).' · Heizkurve '.$esc($d['ConfigurationSnapshot']['HeatingCurve']).' (ECL-Export, nicht live).</p>';
            $html.='<details><summary>Danfoss Zusatzsignale (nur lesend)</summary>';
            foreach ($d['Signals']??[] as $sig) {
                $html.='<div>'.$esc($sig['Role']).' · PNU '.$esc($sig['PNU']).' / Adresse '.$esc($sig['ReadAddress']).' · '.($sig['Fresh']?$n($sig['Value']):$esc($sig['State']==='Matched'?'Kein frischer Wert':$sig['State'])).'</div>';
            }
            $html.='</details>';
            if (!empty($d['ExtendedAnalysis'])) {
                $ex=$d['ExtendedAnalysis'];$sp=$ex['FlowEpisodes'];$en=$ex['StationEnergy'];$asc=$ex['Associations'];$study=$ex['HeatingCurveStudy'];
                $html.='<h3>Danfoss Anlagenanalyse</h3><p>Archivstand: '.$esc($ex['ArchiveAt']).' · Gesamtstation Zählerdifferenz ('.$esc($en['WindowHours']??'–').' h): <b>'.$n($en['Period']['EnergyKWh']??null,'kWh').'</b> · Keine FBH-Verbrauchsmessung.</p>';
                $lastWeek=$ex['CompletedCalendarEnergy']['Weeks'][0]??[];
                $html.='<p>Letzte 7 abgeschlossene Kalendertage: '.$n($lastWeek['EnergyKWh']??null,'kWh').' · Archivabdeckung '.$n($lastWeek['CoveragePercent']??null,'%').'</p>';
                $html.='<p>Vorlauf über ECL-Sollwertgrenze: '.$esc($sp['EpisodeCount']??'–').' Episoden · Dauer: '.$n(isset($sp['AboveLimitSeconds'])?$sp['AboveLimitSeconds']/60:null,'min').' · Spitze: '.$n($sp['PeakAboveLimitC']??null,'°C').'</p>';
                $stb=$ex['STBLabelExposure']??[];
                if ($stb) $html.='<p><b>S4 ab STB-Aufschrift '.$n($stb['LabelC']??null,'°C').':</b> '.$esc($stb['EpisodeCount']??'–').' Episoden · '.$n(isset($stb['SecondsAtOrAbove'])?$stb['SecondsAtOrAbove']/60:null,'min').' · Max '.$n($stb['PeakC']??null,'°C').' · Archivabdeckung '.$n($stb['CoveragePercent'],'%').' · Keine Auslöse-Rückmeldung.</p>';
                foreach($stb['Episodes']??[] as $e) $html.='<div>S4/STB: '.$esc(date('d.m. H:i:s',$e['StartAt'])).' – '.$esc(date('H:i:s',$e['EndAt'])).' · '.$n($e['PeakC'],'°C').' · '.$n($e['DurationSeconds']/60,'min').'</div>';
                if(!empty($ex['TransitionStudy']['Signals'])){
                    $html.='<details><summary>Reglerwechsel: S4 davor / danach</summary>';
                    foreach($ex['TransitionStudy']['Signals'] as $key=>$sig)foreach($sig['Directions'] as $dir=>$g)
                        $html.='<div>'.$esc($key).' '.$esc($dir==='Up'?'↑':'↓').' · n='.$esc($g['Paired']).'/'.$esc($g['Count']).' · -5/0 min '.$n($g['BeforeMeanK'],'K').' · +2 min '.$n($g['After2MeanK'],'K').' · +5 min '.$n($g['After5MeanK'],'K').'</div>';
                    $html.='<p>'.$esc($ex['TransitionStudy']['Detail']).'</p></details>';
                }
                $dist=$sp['AllEpisodeDistribution']??[];$osc=$sp['OscillationCandidates']??[];
                if ($dist) {
                    $hourly=$dist['PeakHourLocal'];$max=max(1,max(array_column($hourly,'Peaks')));
                    $html.='<details><summary>Alle Vorlaufspitzen nach lokaler Uhrzeit</summary>';
                    foreach ($hourly as $hour=>$rec) {
                        $html.='<div style="display:flex;align-items:center;gap:8px;margin:3px 0"><span style="width:44px">'.sprintf('%02d:00',$hour).'</span><span style="flex:1;background:#8882"><span style="display:block;height:10px;width:'.round(100*$rec['Peaks']/$max,1).'%;background:#c96b32"></span></span><span style="width:115px;text-align:right">'.$esc($rec['FlowCoveredSeconds']?$rec['Peaks'].' · '.round($rec['AboveLimitSeconds']/60,1).' min':'keine Daten').'</span></div>';
                    }
                    $html.='</details>';
                    foreach ($dist['ModeTransitionAssociations']??[] as $key=>$v) if (($dist['SignalExposure'][$key]['CoveredSeconds']??0)>0) $html.='<div>'.$esc($key).' · belegte Spitzen: '.$esc($v['EpisodesWithPeakValue']).' · Wechsel 30 min davor/danach: '.$esc($v['EpisodesWithin30MinAfterTransition']).'/'.$esc($v['EpisodesWithin30MinBeforeTransition']).'</div>';
                    $relay=$dist['SignalExposure']['Relay5']??[];
                    $html.='<p>Relais 5 EIN (mögliche Ladepumpen-Anforderung): '.$n(isset($relay['OutputOnSeconds'])?$relay['OutputOnSeconds']/3600:null,'h').' · keine bestätigte Ladung oder Pumpenrückmeldung.</p>';
                }
                $compare=$sp['ContextComparison']??[];
                if ($compare) {
                    $html.='<details open><summary>Vorlaufspitzen im Vergleich zur gesamten belegten Zeit</summary>';
                    foreach ($compare['SignalComparisons']??[] as $key=>$sig) {
                        $html.='<p><b>'.$esc($key).'</b> · belegte Zeit '.$n($sig['FlowCoveragePercent'],'%').' · '.$esc($sig['EvidenceState']).'</p>';
                        foreach ($sig['States'] as $name=>$v) $html.='<div>'.$esc($name).' · '.$n($v['CoveredSeconds']/3600,'h').' · Anteil über Grenze '.$n($v['AboveLimitPercent'],'%').($v['SufficientExposure']?'':' · kurze Beobachtung').'</div>';
                    }
                    $joint=$compare['JointM2Relay5']??[];
                    if ($joint) {
                        $html.='<h4>M2-Position &amp; P5-Ausgang gleichzeitig</h4><p>Belegte Vorlaufzeit: '.$n($joint['FlowCoveragePercent'],'%').' · '.$esc($joint['EvidenceState']).'</p>';
                        foreach ($joint['States'] as $band=>$states) foreach ($states as $state=>$v)
                            $html.='<div>M2 '.$esc($band).' · '.$esc($state).' · '.$n($v['CoveredSeconds']/3600,'h').' · Anteil über Grenze '.$n($v['AboveLimitPercent'],'%').($v['SufficientExposure']?'':' · kurze Beobachtung').'</div>';
                        $html.='<p>'.$esc($joint['Limitation']).'</p>';
                    }
                    $tank=$compare['TankEpisodeContext'];
                    $html.='<p>Speicheranstieg ≥1 K: '.$esc($tank['EpisodesWithRiseAtLeast1K']).' Episoden · ohne signifikanten Anstieg '.$esc($tank['EpisodesWithoutSignificantRise']).' · ohne vollständige Daten '.$esc($tank['EpisodesWithoutCoverage']).'. Keine bestätigte Ursache.</p></details>';
                }
                $html.='<p>Wiederkehrende alternierende Sollabweichungen: '.$esc(($osc['State']??'')==='Observed'?$osc['PatternCount']:'–').' Muster (Prüfhinweis).</p>';
                $html.=$this->energyBars($ex['CompletedCalendarEnergy']??[]);
                $html.='<p>Warmer Vorlauf und Pumpe bei fehlender Raumheizanforderung: '.$n($asc['NoDemandWarmFlowPumpOnHours'],'h').' (keine direkte Ventilrückmeldung).</p>';
                $html.='<p>Heizkurvenstudie: '.$esc($study['IndependentCoveredWeeks']).' getrennte Wochen. '.$esc($study['Recommendation']).'</p>';
                $html.='<details><summary>Vorlaufspitzen (bis zu 20 höchste)</summary>';
                foreach ($sp['Episodes']??[] as $episode) $html.='<div>'.$esc($episode['PeakAt']).' · '.$n($episode['PeakC'],'°C').' · '.$n($episode['DurationSeconds']/60,'min').' · Soll '.$n($episode['TargetAtPeakC'],'°C').' · Speicheränderung '.$n($episode['TankChangeAroundEpisodeK'],'K').'</div>';
                $html.='</details><details><summary>Fernwärme-Tageswerte (Gesamtstation)</summary>';
                foreach ($en['Daily']??[] as $day) $html.='<div>'.$esc($day['Date']).($day['Partial']?' (Teilzeitraum)':'').' · '.$n($day['EnergyKWh'],'kWh').' · '.$esc($day['State']).'</div>';
                $html.='</details>';
            }
        }
        if (!empty($r['InstallationEvidence'])) {
            $html.='<h3>Dokumentierte Anlage</h3>'.IPSAHPlantInventory::render($r['InstallationEvidence'],$r['PlantVisualization']['InstallationLive']??[]);
            $store=$r['StorageDiagnostics']??[];
            if ($store) {
                $html.='<h4>Speicherverhalten · Archiv '.$esc($store['ArchiveAt']).'</h4>';
                foreach ($store['Levels'] as $key=>$l) $html.='<div>'.$esc(IPSAHPlantSchema::specs()[$key][0]).' · Mittel '.$n($l['Stats']['Mean'],'°C').' · Min / Max '.$n($l['Stats']['Min'],'°C').' / '.$n($l['Stats']['Max'],'°C').' · Abdeckung '.$n($l['Stats']['CoveragePercent'],'%').'</div>';
                $sol=$store['Solar'];$ww=$store['Warmwater'];
                if(!empty($store['NightContext']['Stores'])){
                    $html.='<details><summary>Nächtliche Speicheränderungen im Anlagenkontext</summary>';
                    foreach($store['NightContext']['Stores'] as $name=>$v)foreach($v['Groups'] as $label=>$g)
                        $html.='<div>'.$esc($name==='ww'?'Warmwasser':'Solar oben').' · '.$esc($label).' · n='.$esc($g['Pairs']).' · '.$n($g['MeanChangeK'],'K/h').' · Gesamtstation '.$n($g['StationEnergyKWh'],'kWh').' ('.$esc($g['StationMeterPairs']).' belegte Stunden)</div>';
                    $html.='<p>'.$esc($store['NightContext']['Detail']).'</p></details>';
                }

                $html.='<p>Solar oben–unten: '.$n($sol['MeanTopBottomK'],'K').' ('.$esc($sol['PairedLayerHours']).' gepaarte Stunden). Nacht-Trend oben '.$n($sol['NightMeanChangeKPerHour'],'K/h').' · Warmwasser '.$n($ww['NightMeanChangeKPerHour'],'K/h').'. Keine Verlust- oder Ladeursachenzuordnung.</p>';
            }
        }
        $html.=IPSAHHafnertecAFD::render($r['HafnertecAFD']??[]);
        $heat=$r['HeatContext']??[];$ha=$heat['Archive']??[];
        if (!empty($heat['Topology']['Stoves'])||!empty($heat['Topology']['OpenConnections'])||!empty($heat['Topology']['ConditionalConnections'])||!empty($heat['Topology']['RoomAreas'])) {
            $html.='<h3>Kachelofen &amp; Wärmeverbund</h3><p>Archivstand: '.$esc($heat['ArchiveAt']??'Noch keine Archivanalyse').'</p>';
            foreach ($heat['Topology']['Stoves']??[] as $stove) $html.='<p><b>'.$esc($stove['Name']).'</b>: '.$esc(implode(', ',$stove['Rooms'])).'</p>';
            foreach ($ha['StoveCandidates']??[] as $stove) {
                $html.='<p>Vermutete Aufheizphasen: <b>'.$esc($stove['CandidateEpisodeCount']??'–').'</b> · belegte Vergleichsfenster: '.$esc($stove['ComparableWindows']).'</p>';
                foreach (array_reverse($stove['Episodes']) as $e) {
                    $v=[];foreach ($e['Rooms'] as $room) $v[]=$room['Room'].' +'.number_format($room['RiseOver2hK'],2,',','.').' K';
                    $html.='<div>'.$esc($e['ObservedFrom'].' – '.$e['ObservedThrough']).' · '.$esc(implode(', ',$v)).' · '.$esc($e['LowLightWindows']).' Fenster bei geringer Helligkeit</div>';
                }
                $html.='<p style="font-size:12px">'.$esc($stove['Limitation']).'</p>';
            }
            foreach ($ha['OpenConnectionAnalysis']??[] as $link) $html.='<p>Offen: '.$esc($link['From'].' ↔ '.$link['To']).' · mittleres Temperaturgefälle '.$n($link['MeanFromMinusToK'],'K').' · gleichzeitig wärmer werdend '.$esc($link['CoWarmingHours']??'–').' Stunden. Keine gemessene Wärmeübertragung.</p>';
            foreach ($heat['Topology']['ConditionalConnections']??[] as $link) $html.='<p>Tür: '.$esc($link['From'].' ↔ '.$link['To']).' · Zustand unbekannt, keine bestätigte Wärmeübertragung.</p>';
            foreach ($ha['ConditionalConnectionAnalysis']??[] as $link) $html.='<p>Türvergleich: '.$esc($link['From'].' ↔ '.$link['To']).' · mittleres Temperaturgefälle '.$n($link['MeanFromMinusToK'],'K').' · '.$esc($link['PairedHours']).' gepaarte Stunden.</p>';
            $html.=IPSAHHeatContext::renderGeometry($heat['Geometry']??[],$ha['AreaWeightedArchive']??[]);

        }
        $comfort=$r['RoomComfortSummary']??[];
        $control=$r['CentralControlSummary']??[];
        $html.='<h3>Raumkomfort</h3><p>Im Bereich ±0,5 K: '.$esc($comfort['WithinHalfK']??'–').' · darüber: '.$esc($comfort['AboveHalfK']??'–').' · darunter: '.$esc($comfort['BelowHalfK']??'–').' · ohne Entwurfsziel: '.$esc($comfort['NoProposedTarget']??'–').' · unklar: '.$esc($comfort['UnknownOrStale']??'–').' · unter Mindestziel: '.$esc($comfort['BelowMinimum']??'–').'</p>';
        $html.='<p><b>Zentrale Regelung:</b> mittlere absolute Vorlaufabweichung: '.$n($control['FlowTracking']['MeanAbsoluteErrorK']??null,'K').' · Spitzen: '.$esc($control['AboveLimitEpisodes']??'–').' · wiederkehrende Muster: '.$esc($control['OscillationCandidates']??'–').'. Komfort und Anlagenverhalten werden getrennt beurteilt.</p>';
        $html.='<p><b>Archiv-Assistent:</b> '.count($r['ArchiveChecklist']).' relevante Variablen nicht als archiviert bestätigt (siehe Gesamtanalyse).</p>';
        $issues=[];
        foreach ($r['Central'] as $key=>$v) if (($v['SensorCheck']['State']??'')==='ConstantValueReview') $issues[]=$key.': Messwert im Archiv unverändert';
        $conflicts=count(array_filter($r['Rooms'],static fn($row)=>($row['ScheduleAudit']['State']??'')==='LiveScheduleStatusMismatch'));
        $constant=count(array_filter($r['Rooms'],static fn($row)=>($row['ScheduleAudit']['ExecutionEvidence']['Classification']??'')==='ConstantPlanDiffers'));
        if ($constant) $issues[]=$constant.' konstante Wochenpläne mit abweichendem Reglerstatus – kein wiederkehrender Schaltpunkt nachgewiesen';
        if ($conflicts>$constant) $issues[]=($conflicts-$constant).' weitere Statusabweichungen – zeitabhängigen Schaltpunkt prüfen';
        $html.='<div style="border:1px solid #8886;border-radius:12px;padding:12px"><b>Diagnoseübersicht</b>';
        foreach ($issues as $issue) $html.='<div>'.$esc($issue).'</div>';
        foreach (['PumpID'=>'Pumpe','PumpRequestID'=>'Pumpenanforderung'] as $key=>$label) $html.='<div>'.$esc($label).': '.$n($r['Central'][$key]['Stats']['OnHours']??null,'h').' aktiv im Archivzeitraum</div>';
        $pumpExpected=$r['CentralDiagnostics']['PumpContinuousExpected']??false;
        if ($pumpExpected) $html.='<div>Pumpe: Dauerbetrieb vorgesehen (Anlagenkonfiguration); keine Warnung allein wegen durchgehendem Betrieb.</div>';
        $html.='<details><summary>Archivierungs-Checkliste</summary>';
        foreach ($r['ArchiveChecklist'] as $entry) $html.='<div>'.$esc($entry['Room'].' · '.$entry['Role'].' · ID '.$entry['VariableID'].' · '.$entry['State']).'</div>';
        $html.='</details></div>';
        $html.='<p><b>Feuchte:</b> '.$esc($r['HumidityDiscovery']['RoomsWithHumidity']??0).' Räume mit gültigem Feuchtewert. Keine Oberflächentemperaturmessung.</p>';
        $html.='<p><b>Lernhistorie:</b> '.$esc($r['LearningProgress']['StoredDays']??0).' gespeicherte Tage · '.$esc($r['LearningProgress']['ComparableWindows']??0).' getrennte Archivfenster</p>';
        $html.='<details><summary>Priorisierte Hinweise ('.count($r['PrioritizedIssues']??[]).')</summary>';
        foreach ($r['PrioritizedIssues']??[] as $issue) $html.='<div>'.$esc((['High'=>'Hoch','Medium'=>'Mittel','Info'=>'Info'][$issue['Priority']]??$issue['Priority']).' · '.$issue['Scope'].' · '.$issue['Detail']).'</div>';
        $html.='</details>';
        $html.='<h3>Kompakte Handlungshinweise</h3>';
        foreach ($r['ActionOverview']??[] as $issue) $html.='<div>'.$esc($issue['Scope'].' · '.$issue['Detail']).'</div>';
        $html.='<p>Erkannte Lichtmessräume: '.$esc($r['EnvironmentalDiscovery']['RoomLightRooms']??0).' · Feuchtemessräume: '.$esc($r['EnvironmentalDiscovery']['HumidityRooms']??0).'</p>';
        $groups=[]; foreach ($r['Rooms'] as $row) {
            $prefix=explode(' ',$row['Room'],2)[0]; $group=in_array($prefix,['Keller','EG','OG'],true)?$prefix:'Weitere';
            $groups[$group][]=$row;
        }
        foreach (['Keller','EG','OG','Weitere'] as $group) {
            if (empty($groups[$group])) continue;
            $html.='<h3 style="margin:22px 0 10px">'.$esc($group).'</h3><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:12px">';
            foreach ($groups[$group] as $row) {
            $state=$row['FloorComfort']['State']??'Observe';
            $accent=in_array($state,['BelowMinimum','DataMissing'],true)?'#c06a30':($row['ScheduleModeConflict']?'#b68c30':'#4b917f');
            $html.='<section style="border:1px solid #8886;border-top:4px solid '.$accent.';border-radius:12px;padding:14px"><b>'.$esc($row['Room']).'</b><div style="font-size:26px;margin:6px 0">'.$n($row['CurrentTemperature'],'°C').'</div>';
            $html.='<div>Soll Ist-Regler: '.$n($row['CurrentTarget'],'°C').' · Stellgröße: '.$n($row['Demand'],'%').'</div>';
            $weekly=$row['AutomaticWeeklyPlan']??null;
            if ($weekly!==null) {
                $html.='<div style="border-top:1px solid #8885;margin-top:8px;padding-top:8px"><b>Automatischer Wochenplan (Entwurf)</b><br>'.$esc(IPSAHWeeklyDraft::label($weekly));
                if ($weekly['DayTarget']!==null) $html.='<br>Tag '.$n($weekly['DayTarget'],'°C').' · Nacht '.$n($weekly['NightTarget'],'°C').' · jetzt '.$n($weekly['CurrentTarget'],'°C');
                $html.='</div>';
            }
            $heatRoom=$row['HeatContext']??[];
            if (isset($heatRoom['Geometry'])) {
                $g=$heatRoom['Geometry'];
                $html.='<div>Planfläche: '.$n($g['AreaM2'],'m²').($g['AreaM2']===null?' · '.$n($g['GroupAreaM2'],'m²').($g['Confirmed']?' gemeinsame Fläche':' Zuordnung prüfen'):'').'</div>';
            }
            if (($heatRoom['StoveRelation']??'none')!=='none') $html.='<div>Kachelofen: '.$esc(['direct'=>'direkter Bereich','indirect'=>'offener Wärmeverbund','conditional'=>'Türverbindung – Zustand unbekannt','comparison'=>'Vergleichsraum (kein bestätigter offener Pfad)'][$heatRoom['StoveRelation']]??'').'</div>';

            if (!empty($heatRoom['SharedStoves'])) $html.='<div style="font-weight:bold;color:#b96b33">Kachelofen: '.$esc(implode(', ',$heatRoom['SharedStoves'])).'</div>';
            if (!empty($heatRoom['OpenNeighbours'])) $html.='<div>Offen verbunden: '.$esc(implode(', ',$heatRoom['OpenNeighbours'])).'</div>';
            if (isset($heatRoom['Archive']['AboveActualTargetHalfKZeroDemandHours'])) $html.='<div>Zu warm trotz 0 %: '.$esc($heatRoom['Archive']['AboveActualTargetHalfKZeroDemandHours']).' belegte Stunden (Ist-Reglersoll)</div>';
            if (str_starts_with($heatRoom['LiveState']??'','WarmWithoutDemand')) $html.='<div>Aktuell Wärme ohne Heizanforderung – Ursache nicht bestätigt</div>';
            $cmp=$row['TargetComparison']??[];
            if (($cmp['RegulatorMinusPlan']??null)!==null) $html.='<div>Regler minus Plan: '.$n($cmp['RegulatorMinusPlan'],'K').'</div>';
            if (!empty($cmp['TemperatureBelowMinimum'])||!empty($cmp['RegulatorBelowMinimum'])) $html.='<div style="font-weight:bold;color:#c06a30">Mindestziel '.$n($cmp['MinimumTarget'],'°C').' nicht erreicht oder Regler-Soll zu niedrig</div>';
            $html.='<div>Importierter Vergleichsplan: '.$n($row['Plan']['ScheduleTarget'],'°C').' · '.($row['Plan']['DayMode']?'Tag':'Nacht').'</div>';
            $html.='<div>Boden: '.$esc($row['Floor']).' · Bodenkomfort: '.(($weekly['WarmFloorRequested']??$row['Plan']['WarmFloorRequested'])?'gewünscht':'aus').'</div>';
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
            $prediction=$row['ForecastValidation']??[];
            if ($prediction) $html.='<div style="margin-top:8px">Historischer Prognosetest: '.$n($prediction['MAE']??null,'K').' · Vergleich konstant: '.$n($prediction['PersistenceMAE']??null,'K').' · Teststunden: '.$esc($prediction['ValidationHours']??0).'</div>';
            foreach ($row['MultiHorizonValidation']??[] as $h) {
                $html.='<div style="font-size:12px">'.$esc($h['HorizonHours']).' h: '.$esc($h['SelectedModel']??'Zu wenig Daten').' · Testfehler '.($h['SelectedTestMAE']===null?'–':number_format($h['SelectedTestMAE'],3,',','.').' K').' · '.$esc($h['TestSamples']).' Testwerte</div>';
            }
            $pause=$row['PauseStatistics']??[];
            if ($pause) $html.='<div style="font-size:12px">Pausen ab 4 h: '.$esc($pause['SegmentsAtLeast4h']).' · ab 12 h: '.$esc($pause['SegmentsAtLeast12h']).'</div>';
            if (($row['TemperatureSensorCheck']['State']??'')==='ConstantValueReview') $html.='<div>Temperaturwert im Archiv unverändert – prüfen</div>';
            $hum=$row['Humidity']??[];
            if (($hum['State']??'')==='HumidityAvailable') $html.='<div>Luftfeuchte: '.$n($hum['RelativeHumidity'],'%').' · Taupunkt: '.$n($hum['DewPointC'],'°C').'</div>';
            elseif (strpos($row['Room'],'Keller ')===0) $html.='<div>Feuchtdiagnose: '.$esc($hum['State']??'Missing').'</div>';
            if ($row['SensorQuality']['ReviewSpread']??false) $html.='<div>Fühlerabweichung: '.$n($row['SensorQuality']['SpreadK'],'K').'</div>';
            $assessment=$row['PlanComfortAssessment']??[];
            if (($assessment['RoomMinusPlanK']??null)!==null) $html.='<div>Raumtemperatur minus Plan: '.$n($assessment['RoomMinusPlanK'],'K').'</div>';
            $quality=$row['DataModelQuality']??[];
            if (($quality['TargetCoverage']??null)!==null) $html.='<div>Sollwertarchiv: '.$n($quality['TargetCoverage'],'%').' · '.$n($quality['TargetHours'],'h').' · '.$esc($quality['EvaluatedHorizons']).'/4 Testhorizonte</div>';
            $ref=$row['HistoricalComfortReference']??[];
            if (($ref['MinimumObservedHours']??0)>0) $html.='<div>Stundenmittel unter Minimum: '.$esc($ref['HourlyMeansBelowMinimum']).' / '.$esc($ref['MinimumObservedHours']).'</div>';
            $inertia=$row['ThermalInertiaObservation']??[];
            if (($inertia['State']??'')==='Observed') $html.='<div>Median Temperaturänderung in Heizpause: '.$n($inertia['MedianPauseChangeKPerHour'],'K/h').'</div>';
            $series=$row['RecentTemperatures']??[];
            $values=array_values(array_filter(array_column($series,'Temperature'),static fn($x)=>$x!==null));
            if ($values) {
                $lo=min($values);$hi=max($values);
                $html.='<div style="margin-top:8px;font-size:12px">Letzte Archivstunden: '.$n($lo,'°C').' – '.$n($hi,'°C').'</div><div style="height:34px;display:flex;align-items:flex-end;gap:2px">';
                foreach ($series as $v) {
                    $t=$v['Temperature'];$height=$t===null?3:6+28*($t-$lo)/max(0.1,$hi-$lo);
                    $html.='<span title="'.$esc($v['At'].' '.($t===null?'Keine Daten':$n($t,'°C'))).'" style="flex:1;background:'.($t===null?'#8884':'#4b917f').';height:'.(int)$height.'px;border-radius:2px"></span>';
                }
                $html.='</div>';
            }
            $html.='<div style="margin-top:8px;font-size:12px">Wochenplanprüfung: '.$esc($row['ScheduleAudit']['State']??'Unavailable').' · '.$esc($row['ScheduleAudit']['ExecutionEvidence']['Classification']??'Unbekannt').'</div>';
            $html.='<p style="font-size:13px">'.$esc($row['Note']).'</p><p style="font-size:13px;border-left:3px solid #789;padding-left:8px">'.$esc($row['ComfortRecommendation']).'</p></section>';
            }
            $html.='</div>';
        }
        return $html.'<p style="font-size:12px">Bodentemperatur wird nicht gemessen. Prognose ist ein historischer Test. Keine automatische Ansteuerung.</p></div>';
    }
}

