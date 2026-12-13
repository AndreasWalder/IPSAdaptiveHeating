<?php
declare(strict_types=1);
final class IPSAHRoomProfiles
{
    public static function make(string $room): array
    {
        return ['Room'=>$room,'Floor'=>'Unbekannt','WarmDay'=>false,'MinimumEnabled'=>false,'Minimum'=>0.0,
            'DayStart'=>'05:00','DayEnd'=>'22:00','Comfort'=>22.0,'Eco'=>15.0,'Standby'=>7.0,
            'Regulator'=>'Unbekannt','Heating'=>'Unbekannt','SensorID'=>0,'DemandID'=>0,'Schedule'=>[]];
    }
    public static function validTime($x): bool
    {
        return is_string($x)&&preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$x)===1;
    }
    public static function validate(array $profiles,array $points): void
    {
        $seen=[]; $keys=[];
        foreach ($profiles as $p) {
            $r=$p['Room']??'';
            if (!is_string($r)||trim($r)===''||isset($seen[$r])) throw new RuntimeException('Raumname fehlt oder ist doppelt.');
            $seen[$r]=true;
            $p=array_replace(self::make($r),$p);
            if (!in_array($p['Floor'],['Fliesen','Laminat','Andere','Unbekannt'],true)) throw new RuntimeException($r.': Bodenbelag ungültig.');
            if (!in_array($p['Heating'],['Fussboden','Radiator','Beobachtung','Unbekannt'],true)) throw new RuntimeException($r.': Heizungsart ungültig.');
            if (!in_array($p['Regulator'],['ABB extern','MDT .02','MDT .03','Andere','Unbekannt'],true)) throw new RuntimeException($r.': Reglerprofil ungültig.');
            if (!self::validTime($p['DayStart'])||!self::validTime($p['DayEnd'])||$p['DayStart']===$p['DayEnd']) throw new RuntimeException($r.': Tag-/Nachtzeiten ungültig.');
            foreach (['Comfort','Eco','Standby','Minimum'] as $k) {
                $low=$k==='Minimum'&&!$p['MinimumEnabled']?0:7;
                if (!is_numeric($p[$k])||$p[$k]<$low||$p[$k]>28) throw new RuntimeException($r.': Sollwert ungültig: '.$k);
            }
        }
        foreach ($points as $s) {
            $r=$s['Room']??''; $d=$s['Day']??0; $t=$s['Time']??'';
            if (!isset($seen[$r])||!is_numeric($d)||(int)$d!=$d||$d<1||$d>7||!self::validTime($t)) throw new RuntimeException('Ungültiger Wochenplanpunkt: '.$r);
            if (!in_array($s['Mode']??'',['Comfort','Eco','Standby','Fixed'],true)) throw new RuntimeException('Ungültige Betriebsart im Wochenplan.');
            if (($s['Mode']??'')==='Fixed'&&(!is_numeric($s['Target']??null)||$s['Target']<7||$s['Target']>28)) throw new RuntimeException('Ungültiger fester Sollwert.');
            $key=$r.'|'.$d.'|'.$t;
            if (isset($keys[$key])) throw new RuntimeException('Doppelter Wochenplanpunkt: '.$key);
            $keys[$key]=true;
        }
    }
    public static function preview(array $profile,array $points,DateTimeImmutable $now): array
    {
        $p=array_replace(self::make($profile['Room']),$profile);
        $clock=$now->format('H:i'); $start=$p['DayStart']; $end=$p['DayEnd'];
        $day=$start<$end?($clock>=$start&&$clock<$end):($clock>=$start||$clock<$end);
        $minute=((int)$now->format('N')-1)*1440+(int)$now->format('G')*60+(int)$now->format('i');
        $best=-PHP_INT_MAX; $target=null; $mode=null; $point=null;
        foreach ($points as $s) {
            if ($s['Room']!==$p['Room']) continue;
            [$h,$m]=array_map('intval',explode(':',$s['Time']));
            $at=((int)$s['Day']-1)*1440+$h*60+$m;
            if ($at>$minute) $at-=10080;
            if ($at>$best) {
                $best=$at; $mode=$s['Mode']; $point=$s;
                $target=$mode==='Fixed'?(float)$s['Target']:(float)$p[$mode];
            }
        }
        $min=$p['MinimumEnabled']?(float)$p['Minimum']:null;
        $clamped=$target!==null&&$min!==null&&$target<$min;
        if ($clamped) $target=$min;
        return ['Room'=>$p['Room'],'DayMode'=>$day,'WarmFloorRequested'=>$day&&(bool)$p['WarmDay']&&$p['Heating']==='Fussboden',
            'MinimumTarget'=>$min,'ScheduleTarget'=>$target,'ScheduleMode'=>$mode,'MinimumClamped'=>$clamped,'SchedulePoint'=>$point,'WriteEnabled'=>false];
    }
    public static function advice(array $p,array $preview,?float $temp,?float $target,?float $demand,?float $trend,array $stats,bool $fresh): string
    {
        if ($p['Heating']==='Beobachtung') return 'Nur Temperaturüberwachung';
        if ($fresh&&$preview['MinimumTarget']!==null&&$temp!==null&&$temp<$preview['MinimumTarget']) return 'Raum unter gewünschtem Minimum – bestehende Regelung prüfen';
        if (!$fresh||$temp===null||$target===null||$demand===null) return 'Messwerte fehlen, sind veraltet oder nicht eindeutig';
        if ($preview['MinimumTarget']!==null&&$target<$preview['MinimumTarget']) return 'Aktueller Regler-Sollwert unter geplantem Minimum – Abweichung prüfen';
        if ($temp>=$target+0.5) return 'Oberhalb Komfortbereich – keine zusätzliche Bodentemperierung';
        if ($temp<$target-0.5) return 'Unter Soll – vorhandene KNX-Regelung beobachten';
        if (!$preview['WarmFloorRequested']) return $preview['DayMode']?'Normale Raumregelung – kein Bodenkomfort angefordert':'Nachtbetrieb – kein Bodenkomfort angefordert';
        if (($stats['CoveragePercent']??0)<60||$trend===null) return 'Zu wenig belastbare Historie für adaptive Empfehlung';
        if ($trend>0.15) return 'Temperatur steigt – Nachheizeffekt / Fremdwärme möglich';
        if ($demand<=0&&($stats['CurrentZeroHours']??0)>=1&&$temp<$target+0.2) return 'Lange Heizpause, Bodenkomfort prüfen; keine Bodentemperaturmessung';
        if ($demand>0) return 'Heizanforderung vorhanden – thermische Trägheit beobachten';
        return 'Komfortbereich – Verlauf beobachten';
    }
}
