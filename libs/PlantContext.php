<?php
declare(strict_types=1);

final class IPSAHPlantContext
{
    public static function installation(int $root): array
    {
        $path=__DIR__.'/../config/Anlagenkonfiguration.json';
        $raw=is_readable($path)?file_get_contents($path):false;
        $config=$raw===false?[]:json_decode($raw,true);
        return is_array($config)&&$root>1&&$root===($config['RootID']??0)?($config['PlantKnowledge']??[]):[];
    }

    // Only migrate the exact previous installation default, never another room or a custom target.
    public static function profiles(array $profiles,array $plant): array
    {
        if (empty($plant['SaunaPreference'])) return $profiles;
        foreach ($profiles as &$p) {
            if ($p['Room']==='Keller Sauna'&&($p['Heating']??'')==='Fussboden'&&!empty($p['MinimumEnabled'])
                &&(float)$p['Minimum']===22.0&&(float)$p['Comfort']===22.0) {
                $p['Minimum']=(float)$plant['SaunaPreference']['Minimum'];
                $p['Comfort']=(float)$plant['SaunaPreference']['Comfort'];
            }
        }
        unset($p);
        return $profiles;
    }

    public static function returnState(array $sensor,bool $disabled,array $plant): array
    {
        $id=(int)$sensor['ID'];
        $known=$id>1&&$id===($plant['InvalidFloorReturnID']??0);
        if ($known) { $state='KnownInvalidSource'; $detail='S6 liefert 192 °C (ECL-Export); frühere 19,2 °C sind kein Messwert. Kein nutzbarer FBH-Rücklauffühler.'; }
        elseif ($disabled) { $state='Disabled'; $detail='Rücklauf bewusst nicht ausgewertet.'; }
        elseif ($id<=1) { $state='NotConfigured'; $detail='Kein Rücklauffühler konfiguriert.'; }
        elseif (isset($plant['MasterReturnID'])&&$id===$plant['MasterReturnID']) { $state='WrongCircuit'; $detail='S5 gehört zum Führungskreis, nicht zum FBH-Rücklauf S6.'; }
        elseif ($sensor['Value']===null) { $state='InvalidReading'; $detail='Rücklauf konfiguriert, aber aktuell kein plausibler Messwert.'; }
        else { $state='Available'; $detail='Plausibler Messwert; Archivqualität getrennt prüfen.'; }
        $sensor['State']=$state; $sensor['Detail']=$detail;
        $sensor['UsableForAnalysis']=$state==='Available';
        $sensor['EffectiveID']=$sensor['UsableForAnalysis']?$id:0;
        if (!$sensor['UsableForAnalysis']) $sensor['Value']=null;
        return $sensor;
    }

    public static function returnDiagnostics(array $diagnostics,array $central,bool $freshArchive): array
    {
        $r=$central['ReturnID']??[];
        if (!isset($r['State'])) return $diagnostics; // older callers
        $id=$r['ID'];
        $constant=($r['SensorCheck']['State']??'')==='ConstantValueReview';
        $usable=$r['UsableForAnalysis']&&!$constant;
        $flowID=$central['FlowID']['ID']??null;
        $same=$freshArchive||(($diagnostics['ReturnSensorID']??null)===$id&&($diagnostics['FlowReturnID']??null)===$flowID);
        // Never carry cached spreads forward from an excluded sensor or an unverified old report.
        if (!$usable||!$same) {
            $diagnostics['FlowReturnPairedHours']=0;
            $diagnostics['MeanFlowReturnDifference']=null;
        }
        $diagnostics['ReturnSensorID']=$id;
        $diagnostics['FlowReturnID']=$flowID;
        $diagnostics['ReturnSensorState']=$constant&&$r['UsableForAnalysis']?'ConstantValueReview':$r['State'];
        $diagnostics['ReturnSensorDetail']=$r['Detail'];
        $diagnostics['ReturnConstantReview']=$r['UsableForAnalysis']&&$constant;
        $diagnostics['FlowReturnState']=$usable&&$same&&!empty($diagnostics['FlowReturnPairedHours'])?'Available':'Unavailable';
        return $diagnostics;
    }

    public static function flowTracking(array $flow,array $target): array
    {
        $errors=[];
        foreach ($flow as $hour=>$v) if (isset($target[$hour])) $errors[]=$v-$target[$hour];
        return ['PairedHours'=>count($errors),'MeanErrorK'=>$errors?round(array_sum($errors)/count($errors),2):null,
            'MeanAbsoluteErrorK'=>$errors?round(array_sum(array_map('abs',$errors))/count($errors),2):null,
            'HoursMoreThan2KAbove'=>count(array_filter($errors,static fn($e)=>$e>2)),
            'HoursMoreThan2KBelow'=>count(array_filter($errors,static fn($e)=>$e< -2)),
            'Method'=>'Paired hourly means; not a controller fault test.'];
    }

    public static function context(array $plant,array $central,array $rooms,array $master,array $tracking,int $now): array
    {
        if (!$plant) return [];
        $flow=$central['FlowID']; $target=$central['FlowTargetID'];
        $mapped=$flow['ID']===$plant['FloorFlowID']&&$target['ID']===$plant['FloorTargetID'];
        $current=null;
        if ($mapped&&$flow['Value']!==null&&$target['Value']!==null&&$now-($flow['Updated']??0)<=300
            &&$now-($target['Updated']??0)<=300&&abs($flow['Updated']-$target['Updated'])<=120) $current=round($flow['Value']-$target['Value'],2);
        $demands=[];
        foreach ($rooms as $r) if (($r['Heating']??'')==='Fussboden'&&!empty($r['Fresh'])&&is_numeric($r['Demand'])) $demands[]=(float)$r['Demand'];
        return ['Controller'=>$plant['Controller'],'Source'=>$plant['Source'],'ConfigurationSnapshot'=>$plant['ConfigurationSnapshot'],
            'SensorRoles'=>$plant['SensorRoles'],'MasterCircuit'=>$master,
            'FloorCircuit'=>['MappingConfirmed'=>$mapped,'FlowTargetErrorK'=>$current,'ArchiveTracking'=>$mapped?$tracking:[],
                'ReturnState'=>$central['ReturnID']['State']??'Unknown'],
            'RoomDemand'=>['FreshRooms'=>count($demands),'ZeroDemandRooms'=>count(array_filter($demands,static fn($d)=>$d<=0)),
                'MeanPercent'=>$demands?round(array_sum($demands)/count($demands),2):null],
            'Limitations'=>['Konfigurationssnapshot aus ECL Tool, keine aktuellen Reglereinstellungen.',
                'Führungskreis und Heizkreis nicht mischen. Kein FBH-Wärmeverbrauch ohne geeignete Messung.',
                'Stellgrößen sind Anforderungen, keine Durchfluss- oder Wärmeleistungsmessung. Keine automatische Heizkurven- oder Regleränderung.'],
            'WriteEnabled'=>false];
    }
}
