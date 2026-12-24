<?php
declare(strict_types=1);
require_once __DIR__.'/ControlStudy.php';

/** Read-only identification and normalization of optional Danfoss registers. */
final class IPSAHPlantSignals
{
    public const GATEWAY=27526;
    public const MODBUS='{CB197E50-273D-4535-8C91-BB35273E3CA5}';
    public static function specs(): array
    {
        $specs = [
            'M1Position'=>[3995,100,0,100,'M1 geschätzte Position (%) – keine Ventilrückmeldung'],
            'M2Position'=>[3996,100,0,100,'M2 geschätzte Position (%) – hydraulische Zuordnung offen'],
            'DHWMode'=>[4202,1,0,5,'Warmwasser Betriebsart (kein Ladenachweis)'],
            'DHWStatus'=>[4212,1,0,3,'Warmwasser Zeitprogrammstatus (kein Ladenachweis)'],
            'MasterMode'=>[4205,1,0,5,'Kreis 5 Betriebsart – Führungskreis-Zuordnung offen'],
            'MasterStatus'=>[4215,1,0,3,'Kreis 5 Zeitprogrammstatus – Führungskreis-Zuordnung offen'],
            'MasterTarget'=>[15253,100,0,120,'Führungskreis Solltemperatur (°C)'],
            'DHWTarget'=>[12260,100,0,100,'Warmwasserspeicher Solltemperatur (S10)'],
            'Relay1'=>[4006,1,0,1,'Relais 1 – Reglerausgang P1, keine physische Rückmeldung'],
            'Relay2'=>[4007,1,0,1,'Relais 2 – Reglerausgang P2, keine physische Rückmeldung'],
            'Relay5'=>[4010,1,0,1,'Relais 5 – Reglerausgang; P5 Ladepumpe laut P330.15, reale Verdrahtung nicht bestätigt']
        ];
        foreach(IPSAHControlStudy::CONFIG as $key=>[$pnu,$label,$lo,$hi]) $specs[$key]=[$pnu,1,$lo,$hi,$label];
        return $specs;
    }

    /** Candidates are API snapshots of existing Modbus Address instances only. Never creates or modifies them. */
    public static function resolve(array $candidates): array
    {
        $out=[];
        foreach (self::specs() as $key=>[$pnu,$div,$lo,$hi,$role]) {
            $s=['PNU'=>$pnu,'ReadAddress'=>$pnu-1,'Role'=>$role,'Divisor'=>$div,'Low'=>$lo,'High'=>$hi,
                'State'=>'MissingSource','ID'=>0,'InstanceID'=>0,'Multiplier'=>null,'WriteEnabled'=>false];
            $found=array_values(array_filter($candidates,static fn($c)=>($c['Gateway']??0)===self::GATEWAY&&($c['Config']['ReadAddress']??null)===$pnu-1&&in_array($c['Config']['ReadFunctionCode']??null,[3,4],true)));
            if (count($found)>1) $s['State']='AmbiguousSource';
            elseif (count($found)===1) {
                $c=$found[0];$cfg=$c['Config'];$s['InstanceID']=$c['InstanceID'];
                $factor=$cfg['Factor']??null;
                $expected=1/$div;
                // IPS raw/no-factor or the exact expected multiplier; reject all other scales.
                $s['PollerMs']=isset($cfg['Poller'])&&is_numeric($cfg['Poller'])?(int)$cfg['Poller']:null;
                if (!is_numeric($factor)||(!in_array((float)$factor,[0.0,1.0,$expected],true))||
                    (int)($cfg['ByteOrder']??-1)!==0||!in_array($cfg['DataType']??null,$div===100?[5]:[2,5],true)) $s['State']='ConfigurationReview';
                elseif (($c['ID']??0)<=1) $s['State']='MissingVariable';
                else {$s['State']='Matched';$s['ID']=$c['ID'];$s['Multiplier']=((float)$factor===0.0||(float)$factor===1.0)?$expected:1.0;}
            }
            $out[$key]=$s;
        }
        return $out;
    }

    public static function value(array $s,$v): ?float
    {
        if (($s['State']??'')!=='Matched'||!is_numeric($v)||!is_finite((float)$v)) return null;
        $v=(float)$v*$s['Multiplier'];
        if ($v<$s['Low']||$v>$s['High']||($s['Divisor']===1&&floor($v)!==$v)) return null;
        return round($v,4);
    }

    public static function normalize(array $s,array $rows): array
    {
        foreach ($rows as &$r) $r['Value']=self::value($s,$r['Value']??null);
        unset($r);return $rows;
    }
}
