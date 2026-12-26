<?php
declare(strict_types=1);

final class IPSAHDiagnosticReport
{
    // Symcon string variables have a 1 MiB limit. Leave room for internal transport.
    public const STORAGE_LIMIT = 1000000;
    private const DOWNLOAD_LIMIT = 1000000;
    private const MAX_UNPACKED = 33554432;
    private const PACKED_SCHEMA = 'IPSAdaptiveHeating.CompressedJSON';
    public static function build(array $analysis,array $mapping,array $profiles,array $points,array $preview,array $settings,string $status): array
    {
        // Explicit configuration allowlist: no complete system/instance backups, credentials or scripts.
        $profileKeys=array_fill_keys(['Room','Floor','WarmDay','MinimumEnabled','Minimum','DayStart','DayEnd','Comfort','Eco','Standby','Regulator','Heating','SensorID','DemandID'],true);
        $pointKeys=array_fill_keys(['Room','Day','Time','Mode','Target'],true);
        $settingKeys=array_fill_keys(['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart','HumidityRootID','Monitor','AutoAnalysis','PumpContinuousExpected','DisableReturnSensor'],true);
        $profiles=array_map(static fn($p)=>array_intersect_key($p,$profileKeys),$profiles);
        $points=array_map(static fn($p)=>array_intersect_key($p,$pointKeys),$points);
        $warnings=[]; $heated=0; $monitored=0; $conflicts=0; $constantConflicts=0; $transitionReviews=0; $quality=[]; $disabled=[]; $forecastStates=[]; $scheduleStates=[]; $selectedModels=[];
        foreach ($analysis['Rooms'] as $row) {
            $name=$row['Room'];
            if ($row['Heating']==='Beobachtung') { $monitored++; continue; }
            $heated++;
            foreach ($row['MultiHorizonValidation']??[] as $h) {
                $key=(string)$h['HorizonHours'].'h';$nameModel=$h['SelectedModel']??'Insufficient';
                $selectedModels[$key][$nameModel]=($selectedModels[$key][$nameModel]??0)+1;
            }
            $fs=$row['ForecastValidation']['State']??'Insufficient'; $forecastStates[$fs]=($forecastStates[$fs]??0)+1;
            $ss=$row['ScheduleAudit']['State']??'Unavailable'; $scheduleStates[$ss]=($scheduleStates[$ss]??0)+1;
            if ($ss==='LiveScheduleStatusMismatch') {
                if (($row['ScheduleAudit']['ExecutionEvidence']['Classification']??null)==='ConstantPlanDiffers') $constantConflicts++;else $transitionReviews++;
            }
            $q=$row['ThermalModel']['Quality']??'Insufficient';
            $quality[$q]=($quality[$q]??0)+1;
            foreach (['isttemperatur'=>'SensorID','stellgroesse'=>'DemandID','solltemperatur'=>'TargetID'] as $role=>$idKey) {
                foreach ($row['ArchiveLogging'][$role]??[] as $entry) {
                    if ($entry['VariableID']!==($row[$idKey]??0)||$entry['State']==='Enabled') continue;
                    $disabled[$entry['VariableID']]=true;
                    $warnings[]=['Room'=>$name,'Code'=>'ARCHIVE_LOGGING_NOT_ENABLED','VariableID'=>$entry['VariableID'],'State'=>$entry['State']];
                }
            }
            if (!empty($row['ScheduleModeConflict'])) {
                $conflicts++;
                $classification=$row['ScheduleAudit']['ExecutionEvidence']['Classification']??null;
                $constant=$classification==='ConstantPlanDiffers';
                $warnings[]=['Room'=>$name,'Code'=>$constant?'CONSTANT_PLAN_STATUS_REVIEW':'SCHEDULE_CONFLICT','Actual'=>$row['ActualScheduleMode'],'Draft'=>$row['Plan']['ScheduleMode'],'ScheduleFailureConfirmed'=>false];
            }
            if (empty($row['Fresh'])) $warnings[]=['Room'=>$name,'Code'=>'STALE_OR_MISSING_LIVE_DATA'];
            foreach (['TemperatureStats','DemandStats'] as $key) {
                if (($row[$key]['CoveragePercent']??0)<60) $warnings[]=['Room'=>$name,'Code'=>'LOW_ARCHIVE_COVERAGE','Series'=>$key,'CoveragePercent'=>$row[$key]['CoveragePercent']??0];
            }
            if (($row['Plan']['MinimumTarget']??null)!==null&&$row['CurrentTemperature']!==null&&$row['CurrentTemperature']<$row['Plan']['MinimumTarget']) {
                $warnings[]=['Room'=>$name,'Code'=>'BELOW_MINIMUM','Actual'=>$row['CurrentTemperature'],'Minimum'=>$row['Plan']['MinimumTarget']];
            }
        }
        foreach ($analysis['Rooms'] as $row) {
            if (($row['TemperatureSensorCheck']['State']??'')==='ConstantValueReview') $warnings[]=['Room'=>$row['Room'],'Code'=>'CONSTANT_TEMPERATURE_REVIEW'];
        }
        foreach ($analysis['Central'] as $key=>$v) {
            if ($key==='ReturnID'&&isset($v['UsableForAnalysis'])&&!$v['UsableForAnalysis']) continue;
            if (($v['SensorCheck']['State']??'')==='ConstantValueReview') $warnings[]=['Code'=>'CONSTANT_CENTRAL_SENSOR_REVIEW','Series'=>$key];
            if (array_key_exists('Stats',$v)&&($v['Stats']['CoveragePercent']??0)<60) $warnings[]=['Code'=>'LOW_CENTRAL_ARCHIVE_COVERAGE','Series'=>$key,'CoveragePercent'=>$v['Stats']['CoveragePercent']??0];
        }
        $mapRooms=array_column($mapping['Rooms']??[],null,'Room');
        foreach ($profiles as $profile) {
            if (!isset($mapRooms[$profile['Room']])) $warnings[]=['Room'=>$profile['Room'],'Code'=>'PROFILE_NOT_FOUND_IN_MAPPING'];
        }
        foreach ($mapping['Rooms']??[] as $room) {
            foreach ($room['ReviewRequired']??[] as $issue) {
                if ($room['Strategy']==='Beobachtung'&&$issue==='Keine Stellgröße gefunden') continue;
                $warnings[]=['Room'=>$room['Room'],'Code'=>'MAPPING_REVIEW','Detail'=>$issue];
            }
        }
        $observedStoves=array_values(array_filter($analysis['HeatContext']['Archive']['StoveCandidates']??[],static fn($v)=>($v['State']??null)==='Observed'));
        $manifest=json_decode((string)file_get_contents(__DIR__.'/../library.json'),true,512,JSON_THROW_ON_ERROR);
        return ['SchemaVersion'=>1,'Module'=>'IPSAdaptiveHeating','ModuleVersion'=>(string)$manifest['version'],'ModuleBuild'=>(int)$manifest['build'],'GeneratedAt'=>$analysis['At'],
            'Status'=>$status,'WriteEnabled'=>false,
            'Summary'=>['HydraulicCircuitCount'=>$analysis['PlantDetails']['Summary']['CircuitCount']??null,'KnownPipeLengthM'=>$analysis['PlantDetails']['Summary']['KnownLengthM']??null,'UnknownPipeLengthCount'=>$analysis['PlantDetails']['Summary']['LengthUnknownCount']??null,'ApproxPlanVolumeM3'=>$analysis['PlantDetails']['Volume']['ApproxVolumeM3']??null,'OpenInstallationQuestions'=>isset($analysis['PlantDetails']['OpenQuestions'])?count($analysis['PlantDetails']['OpenQuestions']):null,'AnalyzedRooms'=>count($analysis['Rooms']),'HeatedRooms'=>$heated,'MonitoredRooms'=>$monitored,
                'ConfiguredRooms'=>count($profiles),'SchedulePoints'=>count($points),'ScheduleConflicts'=>$conflicts,'ConstantPlanStatusDifferences'=>$constantConflicts,'OtherLiveScheduleStatusDifferences'=>$transitionReviews,'StoveCandidateEpisodes'=>$observedStoves?array_sum(array_column($observedStoves,'CandidateEpisodeCount')):null,'StoveCandidateGroupsObserved'=>count($observedStoves),'AFDCounterIncrementsToday'=>$analysis['HafnertecAFD']['CounterHistory']['Day']['ObservedIncrements']??$analysis['HafnertecAFD']['ArchiveHistory']['CycleCounter']['Day']['ObservedIncrements']??null,'AFDCounterIncrementsWeek'=>$analysis['HafnertecAFD']['CounterHistory']['Week']['ObservedIncrements']??$analysis['HafnertecAFD']['ArchiveHistory']['CycleCounter']['Week']['ObservedIncrements']??null,'AFDCounterIncrementsMonth'=>$analysis['HafnertecAFD']['CounterHistory']['Month']['ObservedIncrements']??$analysis['HafnertecAFD']['ArchiveHistory']['CycleCounter']['Month']['ObservedIncrements']??null,'AFDArchiveObservedStarts'=>$analysis['HafnertecAFD']['ArchiveHistory']['ObservedStarts']??null,'AFDPartialObservations'=>$analysis['HafnertecAFD']['ArchiveHistory']['PartialObservationCount']??null,'AFDArchiveCoveragePercent'=>$analysis['HafnertecAFD']['ArchiveHistory']['CoveragePercent']??null,'ConfirmedMappedAreaM2'=>$analysis['HeatContext']['Geometry']['Scopes']['Haus']['ConfirmedMappedAreaM2']??null,'TemperatureCoveredAreaM2'=>$analysis['HeatContext']['Geometry']['Scopes']['Haus']['TemperatureCoveredAreaM2']??null,'Warnings'=>count($warnings),'ThermalModelQuality'=>$quality,'RoomVariablesLoggingNotEnabled'=>count($disabled),'ForecastValidationStates'=>$forecastStates,'LiveScheduleStates'=>$scheduleStates,'SelectedModelsByHorizon'=>$selectedModels,'ArchiveChecklistCount'=>count($analysis['ArchiveChecklist']??[]),'AutomaticWeeklyDraftPoints'=>count($analysis['AutomaticWeeklyDraft']['Points']??[]),'LearningStoredDays'=>$analysis['LearningProgress']['StoredDays']??0,'LearningComparisonWindows'=>$analysis['LearningProgress']['ComparableWindows']??0,'PrioritizedIssueCount'=>count($analysis['PrioritizedIssues']??[]),'RoomsWithHumidity'=>$analysis['HumidityDiscovery']['RoomsWithHumidity']??0,'RoomLightRooms'=>$analysis['EnvironmentalDiscovery']['RoomLightRooms']??0,'ActionOverviewCount'=>count($analysis['ActionOverview']??[]),'ReturnSensorState'=>$analysis['CentralDiagnostics']['ReturnSensorState']??'Unknown','PlantFlowEpisodes'=>$analysis['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['EpisodeCount']??null,'StationEnergyWindowKWh'=>$analysis['Danfoss']['ExtendedAnalysis']['StationEnergy']['Period']['EnergyKWh']??null,'StationEnergyWindowHours'=>$analysis['Danfoss']['ExtendedAnalysis']['StationEnergy']['WindowHours']??null,'PlantIndependentWeeks'=>$analysis['Danfoss']['ExtendedAnalysis']['HeatingCurveStudy']['IndependentCoveredWeeks']??0],
            'Settings'=>array_intersect_key($settings,$settingKeys),'RoomProfiles'=>$profiles,'SchedulePoints'=>$points,
            'Mapping'=>$mapping,'SchedulePreview'=>$preview,'Analysis'=>$analysis,'Warnings'=>$warnings];
    }

    public static function encode(array $report): string
    {
        // Preserve every field; avoid indentation and escaped slash overhead.
        return json_encode($report,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR);
    }

    /** Bound every status-string write before it reaches Symcon. */
    public static function bounded(string $value,string $label): string
    {
        if (strlen($value)>self::STORAGE_LIMIT) {
            throw new LengthException($label.': '.strlen($value).' Bytes – zu groß für die Symcon-Variable; bisheriger Bericht bleibt erhalten.');
        }
        return $value;
    }

    private static function pack(string $json,string $kind): string
    {
        if (strlen($json)>self::MAX_UNPACKED||!function_exists('gzencode')) {
            throw new LengthException($kind.': JSON zu groß; verlustfreie Komprimierung nicht verfügbar oder Größenlimit erreicht.');
        }
        $compressed=gzencode($json,6);
        if ($compressed===false) throw new RuntimeException($kind.': JSON-Komprimierung fehlgeschlagen.');
        // Valid JSON file, losslessly recoverable, no data omitted or truncated.
        return self::encode(['Schema'=>self::PACKED_SCHEMA,'SchemaVersion'=>1,'Kind'=>$kind,'Encoding'=>'gzip+base64',
            'OriginalBytes'=>strlen($json),'SHA256'=>hash('sha256',$json),'Payload'=>base64_encode($compressed)]);
    }

    /** Normal reports remain plain JSON; oversized reports are stored losslessly. */
    public static function forStorage(string $json,string $kind): string
    {
        if (strlen($json)<=self::STORAGE_LIMIT) return $json;
        return self::bounded(self::pack($json,$kind),$kind.' (komprimiert)');
    }

    /** Accept legacy/ordinary JSON and verified compressed storage transparently. */
    public static function decodeStored(string $value): array
    {
        if ($value==='') return [];
        $data=json_decode($value,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('JSON-Bericht ungültig.');
        if (($data['Schema']??null)!==self::PACKED_SCHEMA) return $data;
        $size=$data['OriginalBytes']??null;
        if (($data['SchemaVersion']??null)!==1||($data['Encoding']??null)!=='gzip+base64'||
            !is_int($size)||$size<=0||$size>self::MAX_UNPACKED||!is_string($data['Payload']??null)||
            !is_string($data['SHA256']??null)||!function_exists('gzdecode')) throw new RuntimeException('Komprimierter JSON-Bericht ungültig.');
        $compressed=base64_decode($data['Payload'],true);
        if ($compressed===false) throw new RuntimeException('Komprimierter JSON-Bericht enthält ungültige Daten.');
        // Corruption is a report error, not a PHP warning in the timer.
        $json=@gzdecode($compressed,$size+1);
        if ($json===false||strlen($json)!==$size||!hash_equals($data['SHA256'],hash('sha256',$json)))
            throw new RuntimeException('Komprimierter JSON-Bericht: Integritätsprüfung fehlgeschlagen.');
        $result=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($result)) throw new RuntimeException('JSON-Bericht ungültig.');
        return $result;
    }

    public static function dataUrl(string $json): string
    {
        // Leave headroom below the console's 1 MiB output buffer.
        $prefix='data:application/json;base64,';
        if (strlen($prefix)+4*(int)ceil(strlen($json)/3)>self::DOWNLOAD_LIMIT) {
            throw new LengthException('Gesamtanalyse zu groß für den Konsolendownload. Bitte die Variable „Gesamtanalyse für ChatGPT (JSON)“ kopieren.');
        }
        return $prefix.base64_encode($json);
    }

    public static function downloadUrl(string $json): string
    {
        try { return self::dataUrl($json); }
        catch (LengthException $e) { return self::dataUrl(self::pack($json,'DiagnosticReport')); }
    }
}
