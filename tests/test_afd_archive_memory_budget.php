<?php
declare(strict_types=1);
require_once __DIR__.'/../libs/HeatingData.php';
require_once __DIR__.'/../libs/AFDArchive.php';

function check(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
$start=10*24*3600; $end=$start+30*24*3600;
$requestedLimits=[];
function AC_GetLoggedValues(int $archive,int $id,int $a,int $b,int $limit): array {
    global $requestedLimits,$start;
    $requestedLimits[]=$limit;
    $out=[];
    // Generate only requested records, simulating a dense archive with real boolean values.
    for($t=$b-($b%60);$t>=max($a,$start)&&count($out)<$limit;$t-=60) {
        $v=match($id){1=>200.0,2=>2,3=>intdiv($t,60),4,5=>true,6=>intdiv($t,24*3600),default=>0};
        $out[]=['TimeStamp'=>$t,'Duration'=>60,'Value'=>$v];
    }
    return $out;
}
$keys=['fireRoomTemperature','burnOffStateRaw','snapshot_sequence','snapshot_valid','snapshot_lastAttemptOk','operationCycles'];
$sources=[];
foreach($keys as $i=>$key)$sources[$key]=['State'=>'Enabled','ArchiveID'=>1,'VariableID'=>$i+1];
$load=static fn(int $archive,int $id,int $from,int $rows)=>IPSAdaptiveHeatingData::history($archive,$id,$from,$end,$start,$rows);

check(IPSAHAFDArchive::memoryBudget('64M',48*1024*1024)['MaxTotalRows']===0,'no budget at reserved memory threshold');
check(IPSAHAFDArchive::memoryBudget('64M',32*1024*1024)['MaxTotalRows']===8192,'conservative aggregate memory budget');
check(IPSAHAFDArchive::memoryBudget('-1',0)['MaxTotalRows']===60*1000,'unlimited PHP retains application cap');
$oversized=$load(1,1,$start,100);
check($oversized['Rows']===[]&&!$oversized['QueryComplete']&&!empty($oversized['RowBudgetExceeded']),'bounded query never returns partial records as complete');
$one=$load(1,1,$end-600,20);
check($one['QueryComplete']&&count($one['Rows'])===11,'small exact query remains complete');
check(IPSAHPlantDiagnostics::intervals([['TimeStamp'=>100,'Duration'=>60,'Value'=>true]],100,160,0,1)===[],'existing numeric-only behavior preserved');
check(IPSAHPlantDiagnostics::intervals([['TimeStamp'=>100,'Duration'=>60,'Value'=>true]],100,160,0,1,true)===[['A'=>100,'B'=>160,'V'=>1.0]],'boolean conversion without row copy');

// A bounded LRU must retain exact complete results, not truncate them to
// its capacity. Evicted histories are queried again at the same fixed window.
$cache=new IPSAHHistoryCache(5,2);$calls=[];
$fetch=static function(int $id)use(&$calls):array {
    $calls[$id]=($calls[$id]??0)+1;
    return ['Rows'=>array_fill(0,$id===9?8:3,['TimeStamp'=>100,'Duration'=>60,'Value'=>$id]),'QueryComplete'=>true];
};
$first=$cache->get(1,$fetch);$cache->get(2,$fetch);
check($cache->get(2,$fetch)['QueryComplete']&&$calls[2]===1,'cache hit reuses complete archive result');
check($cache->get(1,$fetch)===$first&&$calls[1]===2,'evicted archive reloaded without losing data');
check(count($cache->get(9,$fetch)['Rows'])===8,'large history passed through intact');
$cache->get(9,$fetch);
check($calls[9]===2&&$cache->metrics()['Rows']<=5,'oversized archive not retained');
$cache->clear();
check($cache->metrics()['Rows']===0&&$cache->metrics()['Entries']===0,'clear releases cached histories');
unset($first,$cache);

// Emulate many separate 7-day histories. Each archive row is a distinct
// array; prior build held every one for the entire analysis execution.
$cache=new IPSAHHistoryCache();
for($i=1;$i<=48;$i++){
    $cache->get($i,static function(int $id):array{
        $rows=[];for($j=0;$j<2000;$j++)$rows[]=['TimeStamp'=>$j*60,'Duration'=>60,'Value'=>$id+$j/100];
        return ['Rows'=>$rows,'QueryComplete'=>true];
    });
}
check($cache->metrics()['Rows']<=8*1000&&$cache->metrics()['Evictions']>0,'large whole-house archive cache stays bounded');
$cache->clear();unset($cache);
if(function_exists('gc_mem_caches'))gc_mem_caches();

// Emulate memory already occupied by seven-day room and plant archives.
// The entire test runs with memory_limit=64M in CI.
$padding=str_repeat('x',28*1024*1024);
$plan=IPSAHAFDArchive::memoryBudget((string)ini_get('memory_limit'),memory_get_usage(true));
$selection=IPSAHAFDArchive::boundedHistories($sources,$load,$start,$end,$plan['MaxTotalRows']);
check($selection['State']==='ReducedWindow','dense thirty-day archive falls back to one shared shorter window');
check($selection['Start']>$start&&$selection['Rows']<=$plan['MaxTotalRows'],'actual window and total retained rows bounded');
check(count($selection['Data'])===count($keys),'all required signals retained together');
foreach($selection['Data'] as $series)check($series[0]['TimeStamp']<=$end,'bounded query returned requested data');
$r=IPSAHAFDArchive::analyze($selection['Data'],$selection['Start'],$end,60,new DateTimeZone('Europe/Vienna'));
check($r['State']==='Observed'&&$r['AcceptedSamples']>0&&$r['WriteEnabled']===false,'same valid sequence analysis under memory pressure');
check($r['Start']===$selection['Start']&&$r['ObservedStarts']===0,'reduced period explicitly represented; idle sequence creates no starts');
unset($selection,$padding,$r);
$none=IPSAHAFDArchive::boundedHistories($sources,$load,$start,$end,1);
check($none['State']==='MemoryBudgetExceeded'&&$none['Data']===[],'impossible budget produces unavailable data, not invented counts');
$r=IPSAHAFDArchive::analyze($none['Data'],$start,$end,60,new DateTimeZone('Europe/Vienna'));
check($r['State']==='Unavailable'&&$r['ObservedStarts']===null,'unavailable archive must not become zero starts');
check(max($requestedLimits)<=1000,'bounded archive read never asks for a full giant page');
$called=0;
$unavailable=IPSAHAFDArchive::boundedHistories($sources,static function()use(&$called){$called++;return ['Rows'=>[],'QueryComplete'=>false];},$start,$end,100);
check($unavailable['State']==='IncompleteArchive'&&count($unavailable['Attempts'])===1,'ordinary archive error not relabelled as memory issue');
$small=IPSAHAFDArchive::boundedHistories($sources,$load,$end-600,$end,100);
check($small['State']==='RequestedWindow'&&$small['Start']===$end-600,'requested period preserved when it fits');
echo 'AFD archive memory budget regression passed, peak PHP memory '.round(memory_get_peak_usage(true)/1024/1024,1)." MiB\n";
