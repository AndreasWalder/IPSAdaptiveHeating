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

ensure16(IPSAHDiagnosticReport::forStorage($compact,'Analysis')===$compact,'small reports stay ordinary JSON');
ensure16(IPSAHDiagnosticReport::decodeStored($pretty)===$r,'legacy pretty reports remain readable');
ensure16(IPSAHDiagnosticReport::decodeStored('')===[],'empty initial cache');
$large=['Rooms'=>array_fill(0,20,['Room'=>'Küche','Replay'=>array_fill(0,1000,['Hour'=>123,'Actual'=>23.25,'Predicted'=>23.2,'Flag'=>false,'Unknown'=>null])])];
$raw=IPSAHDiagnosticReport::encode($large);
ensure16(strlen($raw)>1048576,'fixture exceeds actual 1 MiB variable limit');
$stored=IPSAHDiagnosticReport::forStorage($raw,'Analysis');
ensure16(strlen($stored)<=IPSAHDiagnosticReport::STORAGE_LIMIT,'oversized report compressed below variable limit');
ensure16(IPSAHDiagnosticReport::decodeStored($stored)===$large,'full lossless report restored (all fields, numeric types and UTF-8)');
$url=IPSAHDiagnosticReport::downloadUrl($raw);
ensure16(strlen($url)<=1000000,'oversized report download respects output limit');
ensure16(IPSAHDiagnosticReport::decodeStored(base64_decode(substr($url,strlen('data:application/json;base64,')),true))===$large,'download retains entire report');
$bad=json_decode($stored,true);$bad['SHA256']=str_repeat('0',64);
$failed=false;
try { IPSAHDiagnosticReport::decodeStored(IPSAHDiagnosticReport::encode($bad)); } catch (RuntimeException $e) { $failed=true; }
ensure16($failed,'corrupt report rejected, not interpreted as analysis');
$failed=false;
try { IPSAHDiagnosticReport::bounded(str_repeat('x',1000001),'fixture'); } catch (LengthException $e) { $failed=true; }
ensure16($failed,'oversized unsupported output rejected before Symcon write');
$failed=false;
try { IPSAHDiagnosticReport::forStorage(IPSAHDiagnosticReport::encode(['random'=>base64_encode(random_bytes(1000000))]),'Analysis'); } catch (LengthException $e) { $failed=true; }
ensure16($failed,'incompressible report fails explicitly, no oversized write');
echo "OK: lossless compressed fallback, integrity check, complete large download and bounded storage\n";
