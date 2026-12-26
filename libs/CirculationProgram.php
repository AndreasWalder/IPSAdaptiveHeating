<?php
declare(strict_types=1);

/** Independent local timer: schedule is a projection, never a measured pump state or command. */
final class IPSAHCirculationProgram
{
    private static function minute(string $s): ?int
    {
        if(!preg_match('/^(\d{2}):(00|30)$/D',$s,$m))return null;
        $h=(int)$m[1];$n=(int)$m[2];
        return $h<24||($h===24&&$n===0)?$h*60+$n:null;
    }
    private static function time(int $m): string {return sprintf('%02d:%02d',intdiv($m,60),$m%60);}
    public static function evaluate(array $data,int $now): array
    {
        $base=['State'=>'NotConfigured','ScheduleText'=>'','Windows'=>[],'HoursPerDay'=>null,'WindowActive'=>null,
            'LocalTime'=>date('H:i',$now),'LocalMinute'=>(int)date('G',$now)*60+(int)date('i',$now),'TimeZone'=>date_default_timezone_get(),
            'TemperatureMode'=>null,'ClockSynchronized'=>false,'ActualRun'=>null,'RunMeasured'=>false,'WriteEnabled'=>false,
            'Limitation'=>'Projektion anhand der Symcon-Uhr. Interne Pumpenuhr und Temperaturregelung nicht ausgelesen; tatsächlicher Lauf unbekannt.'];
        $raw=$data['ScheduleText']??'';
        if(!is_string($raw)||strlen($raw)>500)return array_replace($base,['State'=>'InvalidSchedule']);
        if(trim($raw)==='')return $base;
        $parsed=[];$occupied=array_fill(0,48,false);
        foreach(preg_split('/\s*;\s*/',trim($raw)) as $row){
            if(!preg_match('/^(\d{2}:\d{2})\s*[-–]\s*(\d{2}:\d{2})$/uD',$row,$m))return array_replace($base,['State'=>'InvalidSchedule']);
            $a=self::minute($m[1]);$b=self::minute($m[2]);
            if($a===null||$b===null||$a>=$b)return array_replace($base,['State'=>'InvalidSchedule']);
            for($i=intdiv($a,30);$i<intdiv($b,30);$i++){if($occupied[$i])return array_replace($base,['State'=>'InvalidSchedule']);$occupied[$i]=true;}
            $parsed[]=['Start'=>self::time($a),'End'=>self::time($b),'StartMinute'=>$a,'EndMinute'=>$b];
        }
        usort($parsed,static fn($a,$b)=>$a['StartMinute']<=>$b['StartMinute']);
        return array_replace($base,['State'=>'ScheduleProjection','ScheduleText'=>implode('; ',array_map(static fn($v)=>$v['Start'].'-'.$v['End'],$parsed)),
            'Windows'=>$parsed,'HoursPerDay'=>count(array_filter($occupied))/2,'WindowActive'=>$occupied[intdiv($base['LocalMinute'],30)],
            'TemperatureMode'=>is_bool($data['TemperatureMode']??null)?$data['TemperatureMode']:null,'Slots'=>$occupied]);
    }
    /** Compact SVG labels alongside the pump. The full clock below retains all windows. */
    public static function inlineWindows(array $p): string
    {
        if(($p['State']??'')!=='ScheduleProjection')return '';
        $windows=$p['Windows']??[];$minute=$p['LocalMinute']??-1;
        $active=static fn(array $w): bool=>$minute>=$w['StartMinute']&&$minute<$w['EndMinute'];
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $count=count($windows);
        $visible=array_slice($windows,0,$count>4?3:4);
        if($count>4){
            foreach(array_slice($windows,3) as $w)if($active($w)){$visible[2]=$w;break;}
        }
        $svg='<g data-circulation-windows="true"><title>'.$e($p['ScheduleText']).' · Symcon-Uhr, tatsächlicher Pumpenlauf unbekannt</title>';
        foreach($visible as $i=>$w){
            $y=614+16*$i;$on=$active($w);
            $svg.='<rect x="896" y="'.($y-11).'" width="88" height="14" rx="4" fill="'.($on?'#d8f6e8':'#edf2f5').'"/>';
            $svg.='<text x="940" y="'.$y.'" text-anchor="middle" data-window-active="'.($on?'true':'false').'" style="font-size:11px;fill:'.($on?'#116c51':'#435966').';font-weight:'.($on?'700':'500').'">'.$e($w['Start']).'–'.$e($w['End']).'</text>';
        }
        if($count>count($visible))$svg.='<text x="940" y="662" text-anchor="middle" class="caption">+'.($count-count($visible)).' weitere</text>';
        return $svg.'</g>';
    }

    public static function render(array $p): string
    {
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $state=$p['State']??'NotConfigured';
        if($state!=='ScheduleProjection')return '<div class="ha-note"><b>Trinkwasserzirkulation</b> · '.($state==='InvalidSchedule'?'Zeitprogramm ungültig. HH:MM-HH:MM in 30-Minuten-Schritten, getrennt durch Semikolon.':'Zeitprogramm nicht erfasst; Lauf unbekannt.').'</div>';
        $svg='<svg viewBox="0 0 180 180" width="200" height="200" style="flex:0 0 200px;max-width:100%;height:auto" role="img" aria-label="24-Stunden-Programm; grüne Segmente sind Zeitfenster, orange ist die Symcon-Uhr"><circle cx="90" cy="90" r="65" fill="#f3f8f6" stroke="#cbdcd7" stroke-width="2"/>';
        for($i=0;$i<48;$i++){
            $angle=$i*7.5;
            $svg.='<rect x="87" y="12" width="6" height="12" rx="1.5" fill="'.(!empty($p['Slots'][$i])?'#159d73':'#cbd6db').'" transform="rotate('.$angle.' 90 90)"/>';
        }
        $clock=($p['LocalMinute']??0)/4;
        $svg.='<path d="M90 5 V12" stroke="#d58715" stroke-width="4" stroke-linecap="round" transform="rotate('.$clock.' 90 90)"/>';
        foreach([[90,37,'0'],[142,93,'6'],[90,151,'12'],[37,93,'18']] as [$x,$y,$t])$svg.='<text x="'.$x.'" y="'.$y.'" text-anchor="middle" style="fill:#435966;font-size:13px;font-weight:650">'.$t.'</text>';
        $svg.='<text x="90" y="85" text-anchor="middle" style="fill:#173646;font-size:26px;font-weight:750">'.$e($p['LocalTime']).'</text><text x="90" y="104" text-anchor="middle" style="fill:#506672;font-size:10px;font-weight:650">SYMCON-UHR</text></svg>';
        $windows='';foreach($p['Windows'] as $w)$windows.='<span style="display:inline-block;background:#e5f5ee;color:#176b55;border:1px solid #cce9dd;border-radius:6px;padding:5px 8px;margin:3px 4px 3px 0;font-weight:650">'.$e($w['Start']).'–'.$e($w['End']).'</span>';
        $mode=($p['TemperatureMode']??null)===true?'Timer + Temperaturregelung':(($p['TemperatureMode']??null)===false?'Timer':'Temperaturmodus unbekannt');
        return '<article style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;margin:14px 0;padding:14px;background:white;border:1px solid #dce4eb;border-radius:13px">'.$svg.'<div style="flex:1;min-width:190px"><h3 style="margin:0">Trinkwasserzirkulation · Tagesprogramm</h3><p style="margin:4px 0;color:#526b79">'.$e($mode).' · '.$e($p['HoursPerDay']).' h Zeitfreigabe pro Tag</p><div>'.$windows.'</div><p style="font-weight:650;color:#176b55">'.($p['WindowActive']?'Zeitfenster laut Plan aktiv':'Außerhalb des Zeitfensters').'</p><p style="font-size:12px;color:#607486">'.$e($p['Limitation']).' Die grünen Punkte zeigen Zeitfreigabe, nicht gemessenen Durchfluss.</p></div></article>';
    }
}
