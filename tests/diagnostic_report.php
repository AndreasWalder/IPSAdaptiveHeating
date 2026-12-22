<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/DiagnosticReport.php';
function ensure(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
$at='2026-12-13T13:40:00+01:00';
$analysis=['At'=>$at,'Central'=>['ReturnID'=>['Stats'=>['CoveragePercent'=>0]]],'Rooms'=>[
 ['Room'=>'Example','Heating'=>'Fussboden','Fresh'=>true,'ScheduleModeConflict'=>true,'ActualScheduleMode'=>'Comfort','CurrentTemperature'=>21,'Plan'=>['ScheduleMode'=>'Standby','MinimumTarget'=>22],'TemperatureStats'=>['CoveragePercent'=>100],'DemandStats'=>['CoveragePercent'=>10]],
 ['Room'=>'Monitor','Heating'=>'Beobachtung','Fresh'=>false]
],'WriteEnabled'=>false];
$mapping=['Rooms'=>[['Room'=>'Example','Strategy'=>'Fussboden','ReviewRequired'=>[]],['Room'=>'Monitor','Strategy'=>'Beobachtung','ReviewRequired'=>['Keine Stellgröße gefunden']]]];
$profiles=[['Room'=>'Example','Floor'=>'Fliesen','WarmDay'=>true,'Password'=>'never-export'],['Room'=>'Monitor','Floor'=>'Unbekannt']];
$points=[['Room'=>'Example','Day'=>7,'Time'=>'00:00','Mode'=>'Standby','Target'=>22]];
$preview=['At'=>$at,'Rooms'=>[],'WriteEnabled'=>false];
$r=IPSAHDiagnosticReport::build($analysis,$mapping,$profiles,$points,$preview,['RootID'=>12,'ApiKey'=>'never-export'],'OK');
$manifest=json_decode(file_get_contents(__DIR__.'/../library.json'),true,512,JSON_THROW_ON_ERROR);
ensure($r['ModuleVersion']===$manifest['version']&&$r['ModuleBuild']===$manifest['build'],'Version and build from installed manifest');
ensure($r['GeneratedAt']===$at&&$r['SchedulePreview']['At']===$at,'Timestamp mismatch');
ensure($r['Summary']['HeatedRooms']===1&&$r['Summary']['MonitoredRooms']===1,'Room count');
ensure($r['Summary']['ScheduleConflicts']===1&&$r['Summary']['Warnings']===4,'Diagnostics count');
ensure(!isset($r['Settings']['ApiKey'])&&!isset($r['RoomProfiles'][0]['Password']),'Unexpected configuration fields');
ensure($r['WriteEnabled']===false,'Read-only flag');
$json=json_encode($r,JSON_THROW_ON_ERROR);
$url=IPSAHDiagnosticReport::dataUrl($json);
ensure(base64_decode(substr($url,strlen('data:application/json;base64,')),true)===$json,'Download encoding');
echo "OK: coherent snapshot, diagnostics, configuration allowlist and JSON download\n";
