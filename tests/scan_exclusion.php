<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';

// Standalone mock: no real Symcon installation or heating control required.
$parents=[10=>0,11=>10,12=>11,20=>10,21=>20,22=>21,23=>11,24=>11,30=>0,31=>30,32=>11];
$types=[10=>0,11=>0,12=>2,20=>1,21=>0,22=>2,23=>6,24=>6,30=>1,31=>2,32=>6];
$links=[23=>22,24=>12,32=>31];
function IPS_ObjectExists(int $id): bool { return isset($GLOBALS['parents'][$id]); }
function IPS_GetParent(int $id): int { return $GLOBALS['parents'][$id]; }
function IPS_GetChildrenIDs(int $id): array { return array_keys(array_filter($GLOBALS['parents'],static fn($p)=>$p===$id)); }
function IPS_GetObject(int $id): array { return ['ParentID'=>IPS_GetParent($id),'ObjectType'=>$GLOBALS['types'][$id],'ObjectName'=>'Object'.$id]; }
function IPS_GetName(int $id): string { return 'Object'.$id; }
function IPS_GetLocation(int $id): string { return IPS_GetParent($id)>0?IPS_GetLocation(IPS_GetParent($id)).'\\'.IPS_GetName($id):IPS_GetName($id); }
function IPS_GetLink(int $id): array { return ['TargetID'=>$GLOBALS['links'][$id]]; }
function IPS_GetVariable(int $id): array { return ['VariableType'=>2,'VariableUpdated'=>1]; }
function GetValue(int $id): float { return 22.0; }
function GetValueFormatted(int $id): string { return '22 °C'; }
function checkScan(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }

$inside=IPSAdaptiveHeatingData::scan(10,20);
$ids=array_column($inside['Objects'],'ID');
$vars=array_column($inside['Variables'],'ID');
foreach ([20,21,22,23] as $id) checkScan(!in_array($id,$ids,true),'Own branch or link included: '.$id);
checkScan(!in_array(22,$vars,true),'Own linked variable included');
checkScan(in_array(12,$vars,true)&&in_array(31,$vars,true),'Foreign variables lost');
checkScan(in_array(24,$ids,true),'Valid link lost');

$outside=IPSAdaptiveHeatingData::scan(10,30);
checkScan(!in_array(31,array_column($outside['Variables'],'ID'),true),'External own variable included');
checkScan(!in_array(32,array_column($outside['Objects'],'ID'),true),'External own link included');
checkScan(in_array(12,array_column($outside['Variables'],'ID'),true),'Foreign variable lost');

foreach ([20,21,22,999] as $root) {
    $rejected=false;
    try { IPSAdaptiveHeatingData::scan($root,20); } catch (RuntimeException $e) { $rejected=true; }
    checkScan($rejected,'Invalid scan root accepted: '.$root);
}
echo "OK: nested/external module, own subtree and links excluded, valid roots and references retained\n";
