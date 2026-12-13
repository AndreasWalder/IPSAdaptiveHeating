<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/Environment.php';
function check18(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
check18(abs(IPSAHEnvironment::dewPoint(20,50)-9.26)<0.05,'Dew point');
check18(IPSAHEnvironment::dewPoint(20,0)===null,'Invalid RH');
$scan=['Variables'=>[['ID'=>1,'Type'=>2,'Name'=>'Luftfeuchte','Path'=>'Haus\\Keller Sauna\\Luftfeuchte','FormattedValue'=>'65 %','CurrentValue'=>65,'Updated'=>10000],['ID'=>2,'Type'=>2,'Name'=>'Absolute Luftfeuchte','Path'=>'Haus\\Keller Sauna\\Absolute Luftfeuchte','FormattedValue'=>'12 %','CurrentValue'=>12,'Updated'=>10000]]];
$c=IPSAHEnvironment::humidityCandidates($scan,[['Room'=>'Keller Sauna']]);
check18(count($c['Rooms']['Keller Sauna'])===1,'Relative humidity detection');
$s=IPSAHEnvironment::sensors([['ID'=>3,'CurrentValue'=>20,'Updated'=>10000],['ID'=>4,'CurrentValue'=>22,'Updated'=>10000]],3,10000);
check18($s['ReviewSpread']&&$s['SelectedState']==='Fresh','Spread');
$h=IPSAHEnvironment::humidity($c['Rooms']['Keller Sauna'],['CurrentTemperature'=>20,'SensorQuality'=>$s],10000);
check18($h['HighHumidityObservation']&&$h['DewPointC']!==null&&!$h['CondensationConfirmed'],'Humidity observation only');
check18(IPSAHEnvironment::humidity($c['Rooms']['Keller Sauna'],[],20000)['State']==='Stale','Stale RH');
$progress=['Rooms'=>[['Room'=>'Example','Windows'=>[]]]];
check18(IPSAHEnvironment::stableModels($progress,['Start'=>0,'Rooms'=>[]])['Rooms'][0]['Horizons'][0]['State']==='Collecting','No invented history');
echo "OK: humidity, dew point, sensor spread and historical model fallback\n";
