<?php
declare(strict_types=1);

final class IPSAHWeeklyDraft
{
    // A planning policy only. No action IDs, event modifications or actuator commands.
    // Null means no discretionary comfort-heating target proposed, NOT zero or frost protection off.
    public static function build(array $profiles,DateTimeImmutable $now): array
    {
        $rooms=[];$points=[];
        foreach ($profiles as $profile) {
            $p=array_replace(IPSAHRoomProfiles::make($profile['Room']),$profile);
            $room=$p['Room'];
            $isSauna=strcasecmp(trim($room),'Keller Sauna')===0;
            $isBasement=preg_match('/^Keller(?:\s|$)/iu',trim($room))===1;
            $min=$p['MinimumEnabled']?(float)$p['Minimum']:null;
            $dayTarget=null;$nightTarget=null;
            if ($p['Heating']==='Beobachtung') {
                $policy='MonitoringOnly';
            } elseif ($isSauna&&$p['Heating']==='Fussboden') {
                $policy='SaunaMinimum';
                $min=$min??22.0;
                $dayTarget=$nightTarget=$p['MinimumEnabled']?max($min,(float)$p['Comfort']):$min;
            } elseif ($isBasement) {
                $policy='NoDiscretionaryHeating';
            } elseif ($p['Heating']==='Fussboden') {
                $policy='ComfortWithSmallNightReduction';
                $dayTarget=max((float)$p['Comfort'],$min??7.0);
                $nightTarget=max($dayTarget-0.5,$min??7.0);
            } else {
                $policy='ReviewRequired';
            }
            $clock=$now->format('H:i');$a=$p['DayStart'];$b=$p['DayEnd'];
            $day=$a<$b?($clock>=$a&&$clock<$b):($clock>=$a||$clock<$b);
            $warmRequested=$day&&$p['WarmDay']&&$p['Heating']==='Fussboden'&&$dayTarget!==null;
            $current=$day?$dayTarget:$nightTarget;
            $rooms[]=['Room'=>$room,'Policy'=>$policy,'DayStart'=>$a,'DayEnd'=>$b,'DayTarget'=>$dayTarget,
                'NightTarget'=>$nightTarget,'CurrentTarget'=>$current,'DayMode'=>$day,'MinimumTarget'=>$min,
                'WarmFloorRequested'=>$warmRequested,'ExistingProtectionUnchanged'=>true,'WriteEnabled'=>false];
            if ($policy==='MonitoringOnly'||$policy==='ReviewRequired') continue;
            $slots=$dayTarget===$nightTarget?['00:00'=>$dayTarget]:[$a=>$dayTarget,$b=>$nightTarget];
            ksort($slots);
            for ($d=1;$d<=7;$d++) foreach ($slots as $time=>$target) {
                $points[]=['Room'=>$room,'Day'=>$d,'Time'=>$time,'Policy'=>$policy,'Target'=>$target,'WriteEnabled'=>false];
            }
        }
        return ['At'=>$now->format(DATE_ATOM),'Method'=>'ProfileBasedWeeklyProposal',
            'NightReductionK'=>0.5,'Rooms'=>$rooms,'Points'=>$points,
            'Limitations'=>'Planungsentwurf; null bedeutet kein zusätzlicher Komfortheizwunsch. Bestehende Frost-, Feuchte- und sonstige Schutzfunktionen bleiben unverändert. Keine erlernte oder freigegebene Heizungssteuerung.',
            'WriteEnabled'=>false];
    }

    public static function label(array $row): string
    {
        switch ($row['Policy']??'') {
            case 'MonitoringOnly': return 'Nur Temperaturüberwachung';
            case 'NoDiscretionaryHeating': return 'Keine zusätzliche Komfortheizung vorgesehen; Schutzbetrieb unverändert';
            case 'SaunaMinimum': return 'Ganztägiges Mindesttemperaturziel';
            case 'ComfortWithSmallNightReduction': return 'Komfort tagsüber, geringe Nachtabsenkung';
            default: return 'Zuordnung prüfen';
        }
    }
}
