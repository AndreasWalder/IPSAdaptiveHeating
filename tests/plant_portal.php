<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/PlantSchema.php';
require_once __DIR__.'/../libs/PlantPortal.php';
function portalCheck(bool $test,string $why): void {if(!$test)throw new RuntimeException($why);}
$md="# Fixture\n\n## P2\n**Pipe** and `source`\n| Part | Value |\n| --- | --- |\n| valve | 2 |\n<img src=x onerror=alert(1)>\n<script>alert(1)</script>\n```\n## inside code\n```";
$doc=IPSAHPlantPortal::document(base64_encode($md));
portalCheck($doc['State']==='Available'&&count($doc['Sections'])===2,'markdown parses fenced content and sections');
$html=IPSAHPlantPortal::documentationHTML($doc);
portalCheck(str_contains($html,'<table>')&&str_contains($html,'<strong>Pipe</strong>')&&str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<img'),'markdown escaped, tables and formatting');
portalCheck(IPSAHPlantPortal::document('')['State']==='NotUploaded'&&IPSAHPlantPortal::document('??!!')['State']==='InvalidText'&&IPSAHPlantPortal::document(base64_encode("\0"))['State']==='InvalidText','invalid documents isolated');
$now=time();$state=IPSAHPlantSchema::state(['p2'=>IPSAHPlantSchema::reading('p2',['ID'=>91000,'State'=>'Matched','Kind'=>'Manual'],1,$now,$now)],[],5,$now);
$payload=IPSAHPlantPortal::payload(IPSAHPlantSchema::render($state),$state,$now);
portalCheck($payload['fresh']&&$payload['signals']['p2']['value']==='EIN-Meldung'&&$payload['signals']['s4']['value']==='—','fresh/unknown signals');
portalCheck(!IPSAHPlantPortal::payload('OLD',$state,$now+31)['fresh']&&!str_contains(IPSAHPlantPortal::payload('OLD',$state,$now+31)['html'],'OLD'),'expired snapshot removed');
$render=IPSAHPlantPortal::render($payload,$doc,[],[],[]);
portalCheck(str_contains($render,'Hydraulik live')&&str_contains($render,'Heizkreise &amp; Bestand')&&str_contains($render,'window.handleMessage=receive')&&str_contains($render,'hp-doc-section'),'portal tabs and live updates');
portalCheck(!str_contains($render,'<script>alert(1)</script>')&&!str_contains($render,'data-hp-action'),'no raw document HTML or actuator controls');
portalCheck(str_contains($render,'&lt;img src=x onerror=alert(1)&gt;'),'raw HTML treated as text');
$native=IPSAHPlantSchema::render($state+['VisualizationInstance'=>91001]);
portalCheck(!str_contains($native,'<script')&&str_contains($native,'class="ha-native-link"')&&str_contains($native,'class="ha-hover-tip"'),'legacy schema interactive without JavaScript');
preg_match_all('/href="#(ha-component-91001-[a-z0-9_]+)"/',$native,$links);
portalCheck(count(array_unique($links[1]))===count(IPSAHPlantInteraction::components()),'every component has a native navigation link');
foreach($links[1] as $id)portalCheck(substr_count($native,'id="'.$id.'"')===1,'unique fragment target: '.$id);
portalCheck(str_contains($native,'ha-component-91001-p2')&&str_contains($native,'EIN-Meldung')&&str_contains($native,'Keine Quelle'),'component details contain state and missing source');
portalCheck(str_contains($render,"querySelectorAll('[data-ha-component]')")&&str_contains($render,"e.preventDefault();selectComponent(key)"),'SDK upgrades shared native links');
echo "OK: independent portal, safe documentation, source validity, stale view, no actuator commands\n";
