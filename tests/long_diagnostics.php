<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/LongDiagnostics.php';
function check19(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$rooms=['Example Room'];
check19(IPSAHLongDiagnostics::classify('Luftfeuchte','Haus\\Example Room\\Luftfeuchte','~Humidity','65 %',$rooms)['Kind']==='Humidity','Explicit RH');
check19(IPSAHLongDiagnostics::classify('Value','Haus\\Example Room\\WifiQualität\\Value','~Humidity','80 %',$rooms)===null,'Not wifi');
check19(IPSAHLongDiagnostics::classify('Bodenfeuchte','Haus\\Wetterstation\\Bodenfeuchte','~Humidity','50 %',$rooms)===null,'Not soil');
check19(IPSAHLongDiagnostics::classify('Helligkeit','Haus\\Example Room\\Light','~Intensity.100','50 %',$rooms)===null,'Not dimming');
check19(IPSAHLongDiagnostics::classify('Solar Einstrahlung','Wetterstation\\Solar Einstrahlung','~Illumination','500 lx',$rooms)['Unit']==='lx','No invented irradiance');
$p=['DayStart'=>'05:00','DayEnd'=>'22:00'];$plan=['DayTarget'=>22,'NightTarget'=>22,'MinimumTarget'=>22];
$ref=IPSAHLongDiagnostics::reference(array_fill(0,168,21),[],$p,$plan,0,new DateTimeZone('UTC'));
check19($ref['HourlyMeansBelowMinimum']===168&&$ref['HistoricalTargetPairedHours']===0,'Minimum and missing target');
check19(IPSAHLongDiagnostics::persistentComfort($ref)==='FrequentlyBelowReference','Persistent deviation');
check19(IPSAHLongDiagnostics::inertia([0=>22,1=>21.9,5=>21.8],[0=>0,1=>0,5=>0])['PauseRateSamples']===0,'Gap breaks episode');
check19(IPSAHLongDiagnostics::lightAssociation([0=>22],[0=>0],[0=>100])['State']==='Insufficient','Insufficient light data');
echo "OK: environmental filters, comfort and minimum, gaps and missing light\n";
