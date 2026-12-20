<?php
declare(strict_types=1);

final class IPSAHDiagnosticReport
{
    public static function build(array $analysis,array $mapping,array $profiles,array $points,array $preview,array $settings,string $status): array
    {
        // Explicit configuration allowlist: no complete system/instance backups, credentials or scripts.
        $profileKeys=array_fill_keys(['Room','Floor','WarmDay','MinimumEnabled','Minimum','DayStart','DayEnd','Comfort','Eco','Standby','Regulator','Heating','SensorID','DemandID'],true);
        $pointKeys=array_fill_keys(['Room','Day','Time','Mode','Target'],true);
        $settingKeys=array_fill_keys(['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart','HumidityRootID','Monitor','AutoAnalysis','PumpContinuousExpected','DisableReturnSensor'],true);
        $profiles=array_map(static fn($p)=>array_intersect_key($p,$profileKeys),$profiles);
        $points=array_map(static fn($p)=>array_intersect_key($p,$pointKeys),$points);
        $warnings=[]; $heated=0; $monitored=0; $conflicts=0; $quality=[]; $disabled=[]; $forecastStates=[]; $scheduleStates=[]; $selectedModels=[];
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
                $warnings[]=['Room'=>$name,'Code'=>'SCHEDULE_CONFLICT','Actual'=>$row['ActualScheduleMode'],'Draft'=>$row['Plan']['ScheduleMode']];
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
        return ['SchemaVersion'=>1,'Module'=>'IPSAdaptiveHeating','ModuleVersion'=>'0.23','GeneratedAt'=>$analysis['At'],
            'Status'=>$status,'WriteEnabled'=>false,
            'Summary'=>['AnalyzedRooms'=>count($analysis['Rooms']),'HeatedRooms'=>$heated,'MonitoredRooms'=>$monitored,
                'ConfiguredRooms'=>count($profiles),'SchedulePoints'=>count($points),'ScheduleConflicts'=>$conflicts,'Warnings'=>count($warnings),'ThermalModelQuality'=>$quality,'RoomVariablesLoggingNotEnabled'=>count($disabled),'ForecastValidationStates'=>$forecastStates,'LiveScheduleStates'=>$scheduleStates,'SelectedModelsByHorizon'=>$selectedModels,'ArchiveChecklistCount'=>count($analysis['ArchiveChecklist']??[]),'AutomaticWeeklyDraftPoints'=>count($analysis['AutomaticWeeklyDraft']['Points']??[]),'LearningStoredDays'=>$analysis['LearningProgress']['StoredDays']??0,'LearningComparisonWindows'=>$analysis['LearningProgress']['ComparableWindows']??0,'PrioritizedIssueCount'=>count($analysis['PrioritizedIssues']??[]),'RoomsWithHumidity'=>$analysis['HumidityDiscovery']['RoomsWithHumidity']??0,'RoomLightRooms'=>$analysis['EnvironmentalDiscovery']['RoomLightRooms']??0,'ActionOverviewCount'=>count($analysis['ActionOverview']??[]),'ReturnSensorState'=>$analysis['CentralDiagnostics']['ReturnSensorState']??'Unknown','PlantFlowEpisodes'=>$analysis['Danfoss']['ExtendedAnalysis']['FlowEpisodes']['EpisodeCount']??null,'StationEnergyWindowKWh'=>$analysis['Danfoss']['ExtendedAnalysis']['StationEnergy']['Period']['EnergyKWh']??null,'StationEnergyWindowHours'=>$analysis['Danfoss']['ExtendedAnalysis']['StationEnergy']['WindowHours']??null,'PlantIndependentWeeks'=>$analysis['Danfoss']['ExtendedAnalysis']['HeatingCurveStudy']['IndependentCoveredWeeks']??0],
            'Settings'=>array_intersect_key($settings,$settingKeys),'RoomProfiles'=>$profiles,'SchedulePoints'=>$points,
            'Mapping'=>$mapping,'SchedulePreview'=>$preview,'Analysis'=>$analysis,'Warnings'=>$warnings];
    }

    public static function encode(array $report): string
    {
        // Preserve every field; avoid indentation and escaped slash overhead.
        return json_encode($report,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR);
    }

    public static function dataUrl(string $json): string
    {
        // Leave headroom below the console's 1 MiB output buffer.
        $prefix='data:application/json;base64,';
        if (strlen($prefix)+4*(int)ceil(strlen($json)/3)>1000000) {
            throw new LengthException('Gesamtanalyse zu groß für den Konsolendownload. Der vollständige JSON-Bericht steht in der Variable „Gesamtanalyse für ChatGPT (JSON)“.');
        }
        return $prefix.base64_encode($json);
    }
}
