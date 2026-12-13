<?php
declare(strict_types=1);

final class IPSAHDiagnosticReport
{
    public static function build(array $analysis,array $mapping,array $profiles,array $points,array $preview,array $settings,string $status): array
    {
        // Explicit configuration allowlist: no complete system/instance backups, credentials or scripts.
        $profileKeys=array_fill_keys(['Room','Floor','WarmDay','MinimumEnabled','Minimum','DayStart','DayEnd','Comfort','Eco','Standby','Regulator','Heating','SensorID','DemandID'],true);
        $pointKeys=array_fill_keys(['Room','Day','Time','Mode','Target'],true);
        $settingKeys=array_fill_keys(['RootID','OutdoorID','FlowID','ReturnID','FlowTargetID','PumpID','PumpRequestID','LearningStart','Monitor','AutoAnalysis'],true);
        $profiles=array_map(static fn($p)=>array_intersect_key($p,$profileKeys),$profiles);
        $points=array_map(static fn($p)=>array_intersect_key($p,$pointKeys),$points);
        $warnings=[]; $heated=0; $monitored=0; $conflicts=0;
        foreach ($analysis['Rooms'] as $row) {
            $name=$row['Room'];
            if ($row['Heating']==='Beobachtung') { $monitored++; continue; }
            $heated++;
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
        foreach ($analysis['Central'] as $key=>$v) {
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
        return ['SchemaVersion'=>1,'Module'=>'IPSAdaptiveHeating','ModuleVersion'=>'0.11','GeneratedAt'=>$analysis['At'],
            'Status'=>$status,'WriteEnabled'=>false,
            'Summary'=>['AnalyzedRooms'=>count($analysis['Rooms']),'HeatedRooms'=>$heated,'MonitoredRooms'=>$monitored,
                'ConfiguredRooms'=>count($profiles),'SchedulePoints'=>count($points),'ScheduleConflicts'=>$conflicts,'Warnings'=>count($warnings)],
            'Settings'=>array_intersect_key($settings,$settingKeys),'RoomProfiles'=>$profiles,'SchedulePoints'=>$points,
            'Mapping'=>$mapping,'SchedulePreview'=>$preview,'Analysis'=>$analysis,'Warnings'=>$warnings];
    }

    public static function dataUrl(string $json): string
    {
        return 'data:application/json;base64,'.base64_encode($json);
    }
}
