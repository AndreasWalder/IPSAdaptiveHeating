<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/DiagnosticReport.php';
function ensure16(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$r=['Rooms'=>array_fill(0,19,['Room'=>'Küche','Target'=>22.0,'Replay'=>array_fill(0,100,['Hour'=>123,'Actual'=>23.25,'Predicted'=>23.2,'Flag'=>false,'Unknown'=>null])])];
$compact=IPSAHDiagnosticReport::encode($r);
$pretty=json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR);
ensure16(strlen($compact)<strlen($pretty),'Compact size');
ensure16(json_decode($compact,true,512,JSON_THROW_ON_ERROR)===$r,'All fields and numeric types preserved');
$url=IPSAHDiagnosticReport::dataUrl($compact);
ensure16(strlen($url)<=1000000,'Download limit');
ensure16(base64_decode(substr($url,strlen('data:application/json;base64,')),true)===$compact,'Round trip');
$rejected=false;
try { IPSAHDiagnosticReport::dataUrl(str_repeat('x',800000)); } catch (LengthException $e) { $rejected=true; }
ensure16($rejected,'Oversized output rejected before echo');
echo "OK: lossless compact JSON, data URL and output limit\n";
