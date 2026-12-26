<?php
declare(strict_types=1);

/** Private, manually documented installation metadata. Never a source of actuator commands. */
final class IPSAHPlantDetails
{
    private static function text($v,int $limit=300): string
    {
        if (!is_string($v)||trim($v)===''||strlen($v)>$limit) throw new RuntimeException('Anlagendetails: ungültiger Text.');
        return $v;
    }

    private static function list($v,int $max): array
    {
        if (!is_array($v)||!array_is_list($v)||count($v)>$max) throw new RuntimeException('Anlagendetails: ungültige Liste.');
        return $v;
    }

    private static function number($v,float $max): float
    {
        if ((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<=0||$v>$max) throw new RuntimeException('Anlagendetails: ungültige Zahl.');
        return (float)$v;
    }

    public static function config(string $json): array
    {
        if (trim($json)===''||trim($json)==='{}') return [];
        if (strlen($json)>60000) throw new RuntimeException('Anlagendetails: Konfiguration zu groß.');
        $d=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($d)||($d['Version']??null)!==1||array_diff(array_keys($d),['Version','Revision','Manifolds','RoomHeights','Context','OpenQuestions']))
            throw new RuntimeException('Anlagendetails: unbekannte Konfiguration.');
        $out=['Version'=>1,'Revision'=>self::text($d['Revision']??null,40),'Manifolds'=>[],'RoomHeights'=>[],'Context'=>[],'OpenQuestions'=>[]];
        $names=[];
        foreach (self::list($d['Manifolds']??[],12) as $m) {
            $name=self::text($m['Name']??null,60);
            if(isset($names[$name])) throw new RuntimeException('Anlagendetails: Verteiler doppelt.');
            $names[$name]=true;$ids=[];$circuits=[];
            foreach(self::list($m['Circuits']??[],40) as $c) {
                $id=$c['Number']??null;
                if(!is_int($id)||$id<1||$id>100||isset($ids[$id])) throw new RuntimeException('Anlagendetails: Kreisnummer ungültig oder doppelt.');
                $ids[$id]=true;
                $room=self::text($c['Room']??null,120);
                $channel=isset($c['Channel'])?self::text($c['Channel'],20):null;
                $length=isset($c['LengthM'])?self::number($c['LengthM'],1000):null;
                $circuits[]=['Number'=>$id,'Room'=>$room,'Channel'=>$channel,'LengthM'=>$length,'Note'=>isset($c['Note'])?self::text($c['Note']):null];
            }
            $reserves=[];
            foreach(self::list($m['Reserves']??[],20) as $r) {
                $position=self::text($r['Position']??null,40);
                $status=$r['State']??null;
                if(!in_array($status,['UnusedConfirmed','UnusedTentative'],true)) throw new RuntimeException('Anlagendetails: Reservestatus ungültig.');
                $reserves[]=['Position'=>$position,'State'=>$status];
            }
            $out['Manifolds'][]=['Name'=>$name,'Circuits'=>$circuits,'Reserves'=>$reserves,'Note'=>isset($m['Note'])?self::text($m['Note']):null];
        }
        foreach(self::list($d['RoomHeights']??[],100) as $h) {
            $room=self::text($h['Room']??null,120);
            if(isset($out['RoomHeights'][$room])) throw new RuntimeException('Anlagendetails: Raumhöhe doppelt.');
            $out['RoomHeights'][$room]=self::number($h['HeightM']??null,10);
        }
        foreach(self::list($d['Context']??[],50) as $c) $out['Context'][]=['Topic'=>self::text($c['Topic']??null,80),'Detail'=>self::text($c['Detail']??null,800)];
        $codes=[];
        foreach(self::list($d['OpenQuestions']??[],60) as $q) {
            $code=self::text($q['Code']??null,50);
            if(isset($codes[$code])||!in_array($q['Responsible']??null,['Owner','Analysis'],true)) throw new RuntimeException('Anlagendetails: offene Frage ungültig.');
            $codes[$code]=true;
            $out['OpenQuestions'][]=['Code'=>$code,'Responsible'=>$q['Responsible'],'Detail'=>self::text($q['Detail']??null,800)];
        }
        return $out;
    }

    public static function report(string $json,array $rooms=[],array $topology=[]): array
    {
        try {$d=self::config($json);} catch(Throwable $e) {return ['State'=>'InvalidConfiguration','Detail'=>$e->getMessage(),'WriteEnabled'=>false];}
        if(!$d) return ['State'=>'NotConfigured','Detail'=>'Private Anlagendetails in der Instanz einfügen.','WriteEnabled'=>false];
        $by=array_column($rooms,null,'Room');$total=0;$metres=0.0;$known=0;$roomGroups=[];$unknown=[];$missingChannels=0;
        foreach($d['Manifolds'] as &$m) {
            $length=0.0;$count=0;$channels=[];
            foreach($m['Circuits'] as $c) {
                $total++;if($c['LengthM']!==null){$length+=$c['LengthM'];$count++;}
                $room=$c['Room'];$row=$by[$room]??[];
                if($rooms&&!$row)$unknown[$room]=true;
                if($c['Channel']===null)$missingChannels++;
                else $channels[$c['Channel']][]=$c['Number'];
                if(!isset($roomGroups[$room])) $roomGroups[$room]=['Room'=>$room,'CircuitCount'=>0,'KnownLengthM'=>0.0,'LengthKnownCount'=>0,
                    'RoomDemandCandidateID'=>($row['DemandID']??0)>1?(int)$row['DemandID']:null,'PhysicalActuatorMappingConfirmed'=>false,'MeasuredFlowLh'=>null,'Circuits'=>[]];
                $g=&$roomGroups[$room];$g['CircuitCount']++;
                if($c['LengthM']!==null){$g['KnownLengthM']+=$c['LengthM'];$g['LengthKnownCount']++;}
                $g['Circuits'][]=['Manifold'=>$m['Name'],'Number'=>$c['Number'],'Channel'=>$c['Channel']];unset($g);
            }
            $m['CircuitCount']=count($m['Circuits']);$m['KnownLengthM']=$count?round($length,2):null;$m['LengthKnownCount']=$count;$m['Channels']=$channels;
            $metres+=$length;$known+=$count;
        }unset($m);
        foreach($roomGroups as &$g)if(!$g['LengthKnownCount'])$g['KnownLengthM']=null;unset($g);
        $volume=0.0;$area=0.0;$volumeRows=[];$unresolved=[];
        foreach($topology['RoomAreas']??[] as $a) {
            if(empty($a['Confirmed']))continue;
            $heights=[];foreach($a['Rooms'] as $r) if(isset($d['RoomHeights'][$r]))$heights[]=$d['RoomHeights'][$r];
            // Shared areas can be used only when all rooms have the same known height.
            if(!$heights||count($heights)!==count($a['Rooms'])||min($heights)!==max($heights)){$unresolved[]=$a['Rooms'];continue;}
            $v=(float)$a['AreaM2']*$heights[0];$volume+=$v;$area+=(float)$a['AreaM2'];
            $volumeRows[]=['Rooms'=>$a['Rooms'],'AreaM2'=>$a['AreaM2'],'HeightM'=>$heights[0],'ApproxVolumeM3'=>round($v,2)];
        }
        $d['State']='Configured';$d['Summary']=['CircuitCount'=>$total,'ManifoldCount'=>count($d['Manifolds']),'KnownLengthM'=>$known?round($metres,2):null,'LengthKnownCount'=>$known,'LengthUnknownCount'=>$total-$known,'ChannelUnknownCount'=>$missingChannels,'ZoneCount'=>count($roomGroups),'UnknownRoomMappings'=>array_keys($unknown)];
        $d['RoomGroups']=array_values($roomGroups);
        $d['Volume']=['ApproxVolumeM3'=>$volumeRows?round($volume,2):null,'AreaIncludedM2'=>$volumeRows?round($area,2):null,'Groups'=>$volumeRows,'UnresolvedGroups'=>$unresolved,'Detail'=>'Planfläche × angegebene Raumhöhe; keine Luftvolumenmessung oder Heizlast.'];
        $d['WriteEnabled']=false;
        $d['Detail']='Längen und Kanäle sind dokumentierter Bestand. Stellgrößen-ID ist nur Kandidat aus Raumzuordnung; keine Ventilstellung, Durchflussmessung oder Heizleistung je Kreis.';
        return $d;
    }

    public static function render(array $r): string
    {
        $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        if(($r['State']??'')!=='Configured')return '<div class="ha-note">'.$esc($r['Detail']??'Anlagendetails nicht konfiguriert.').'</div>';
        $s=$r['Summary'];$n=static fn($v)=>$v===null?'–':number_format((float)$v,0,',','.').' m';
        $html='<div class="ha-details"><h3>Fußbodenheizung · '.$s['CircuitCount'].' genutzte Kreise</h3><p>'.$n($s['KnownLengthM']).' dokumentierte Rohrlänge · '.$s['LengthUnknownCount'].' Kreise ohne Längenangabe. Keine Durchflussmessung je Kreis.</p><div class="ha-manifolds">';
        foreach($r['Manifolds'] as $m) {
            $html.='<article class="ha-manifold"><h4>'.$esc($m['Name']).'<small>'.$m['CircuitCount'].' Kreise · '.$n($m['KnownLengthM']).'</small></h4><div class="ha-rails"><div class="ha-rail hot"></div><div class="ha-loops">';
            foreach($m['Circuits'] as $c) {
                $html.='<div class="ha-loop"><span class="ha-loop-tube"></span><b>'.$esc($c['Number']).($c['Channel']!==null?' / '.$esc($c['Channel']):'').'</b><span>'.$esc($c['Room']).'</span><small>'.$n($c['LengthM']).'</small></div>';
            }
            $html.='</div><div class="ha-rail cold"></div></div>';
            foreach($m['Reserves'] as $res)$html.='<small class="ha-reserve">'.$esc($res['Position']).' · '.($res['State']==='UnusedConfirmed'?'Reserve (bestätigt)':'Reserve (vermutet)').'</small>';
            if($m['Note'])$html.='<p>'.$esc($m['Note']).'</p>';
            $html.='</article>';
        }
        $html.='</div><p>Gemeinsame Kanalbeschriftungen je Verteiler bleiben eine Regelzone; keine Kreisanimation ohne Messung. KG/EG/OG-Anbindung nur funktional, falls nicht bestätigt.</p>';
        if($r['OpenQuestions'])$html.='<details><summary>Offene Angaben und Analyseaufgaben ('.count($r['OpenQuestions']).')</summary><ul>'.implode('',array_map(static fn($q)=>'<li>'.$esc($q['Detail']).'</li>',$r['OpenQuestions'])).'</ul></details>';
        return $html.'</div>';
    }
}
