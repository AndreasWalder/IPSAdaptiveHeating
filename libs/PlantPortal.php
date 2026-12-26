<?php
declare(strict_types=1);

/** Read-only HTML-SDK portal. Private documents stay instance-local; no raw HTML or remote resources are executed. */
final class IPSAHPlantPortal
{
    private static function e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    public static function document(string $encoded): array
    {
        if(trim($encoded)==='')return ['State'=>'NotUploaded','Sections'=>[],'Bytes'=>0];
        if(strlen($encoded)>700000) return ['State'=>'TooLarge','Sections'=>[],'Bytes'=>0];
        $text=base64_decode($encoded,true);
        if($text===false || strlen($text)>500000 || !preg_match('//u',$text) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$text))
            return ['State'=>'InvalidText','Sections'=>[],'Bytes'=>0];
        $text=preg_replace('/^\xEF\xBB\xBF/','',$text);
        $sections=[];$title='Dokumentation';$body=[];$fenced=false;
        $push=static function()use(&$sections,&$title,&$body){if($body||$title!=='Dokumentation')$sections[]=['Title'=>$title,'Lines'=>$body];$body=[];};
        foreach(preg_split('/\R/',$text) as $line){
            if(preg_match('/^\s*```/',$line)){$fenced=!$fenced;$body[]=$line;continue;}
            if(!$fenced&&preg_match('/^#{1,2}\s+(.+)$/u',$line,$m)){$push();$title=trim($m[1]);continue;}
            $body[]=$line;
        }
        $push();
        return ['State'=>'Available','Sections'=>$sections,'Bytes'=>strlen($text)];
    }
    private static function inline(string $line): string
    {
        $s=self::e($line);
        $s=preg_replace('/\*\*([^*]+)\*\*/u','<strong>$1</strong>',$s)??$s;
        return preg_replace('/`([^`]+)`/u','<code>$1</code>',$s)??$s;
    }
    /** Narrow, entirely escaped Markdown renderer, including tables and fenced source. */
    private static function body(array $lines): string
    {
        $html='';$code=false;$table=false;$list=false;
        $close=static function()use(&$html,&$table,&$list){if($table){$html.='</tbody></table></div>';$table=false;}if($list){$html.='</ul>';$list=false;}};
        foreach($lines as $line){
            if(preg_match('/^\s*```/',$line)){ $close();$html.=$code?'</pre>':'<pre>'; $code=!$code;continue; }
            if($code){$html.=self::e($line)."\n";continue;}
            if(preg_match('/^\s*\|.*\|\s*$/u',$line)){
                if($list){$html.='</ul>';$list=false;}
                if(preg_match('/^\s*\|[|\s:\-]+\|\s*$/',$line))continue;
                $tag=$table?'td':'th';
                if(!$table){$html.='<div class="hp-table"><table><tbody>';$table=true;}
                $html.='<tr>';foreach(explode('|',trim(trim($line),'|')) as $c)$html.='<'.$tag.'>'.self::inline(trim($c)).'</'.$tag.'>';$html.='</tr>';continue;
            }
            if($table){$html.='</tbody></table></div>';$table=false;}
            if(preg_match('/^\s*(?:[-*]|\d+\.)\s+(.+)$/u',$line,$m)){
                if(!$list){$html.='<ul>';$list=true;}$html.='<li>'.self::inline($m[1]).'</li>';continue;
            }
            $close();if(trim($line)==='')continue;
            if(preg_match('/^#{1,6}\s+(.+)$/u',$line,$m))$html.='<h4>'.self::inline($m[1]).'</h4>';
            else $html.='<p>'.self::inline($line).'</p>';
        }
        $close();if($code)$html.='</pre>';
        return $html;
    }
    public static function documentationHTML(array $doc): string
    {
        if($doc['State']!=='Available')return '<div class="hp-empty">'.self::e($doc['State']==='NotUploaded'?'Keine Markdown-Datei ausgewählt. Im Modul unter „Interaktive Anlagenvisu“ eine .md-Datei hochladen.':'Dokument nicht lesbar: UTF-8-Text bis 500 KB erforderlich.').'</div>';
        $html='';foreach($doc['Sections'] as $i=>$section)$html.='<details class="hp-doc-section" id="hp-doc-'.$i.'"><summary>'.self::e($section['Title']).'</summary><div class="hp-doc-body">'.self::body($section['Lines']).'</div></details>';
        return $html?:'<div class="hp-empty">Dokument ist leer.</div>';
    }

    /** Source roles are semantic. A displayed output never establishes actual pump/valve motion. */
    public static function components(): array
    {
        return [
            'meter'=>['Fernwärmezähler','Gemessene Gesamtstation; kein einzelner Heizkreisverbrauch.',['primary_vl','primary_rl','primary_flow','primary_power','energy'],'Wärmezähler'],
            'hx'=>['Fernwärme-Wärmetauscher','Primär- und Sekundärkreis hydraulisch getrennt; Einbaulage prüfen.',['s3','s5','primary_vl','primary_rl'],'Wärmetauscher'],
            'p1'=>['P1 · Führungskreis','Reglerausgang; physischer Pumpenlauf und genaue Position nicht bestätigt.',['p1','s3','s5'],'P1'],
            'p2'=>['P2 · Fußbodenheizung','Reglerausgang und Vorlauf. Keine Einzelkreismessung.',['p2','s4','s4_target'],'P2'],
            'p5'=>['P5 · Speicherladung','Reglerausgang; physische Zuordnung separat prüfen.',['p5','ww','store_top'],'P5'],
            'm1'=>['M1 · Stellventil','Positionswert ist eine Schätzung, keine Wegmessung.',['m1_position','s3','s3_target'],'M1'],
            'm2'=>['M2 · Mischer','Positionswert ist eine Schätzung, keine Wegmessung.',['m2_position','s4','s4_target'],'M2'],
            'floor'=>['Fußbodenheizung','Verteiler und Raumgruppen sind im Bestand dokumentiert.',['s4','s4_target','p2'],'FBH'],
            'store'=>['Schichtspeicher','Temperaturen an vorhandenen Messstellen; keine vollständige Energiebilanz.',['store_top','store_mid','store_bottom','ww'],'Speicher'],
            'ww'=>['Trinkwasser','Warmwasser-Messstelle; Zirkulationslauf nicht ohne Messung ableitbar.',['ww','ww_target'],'Warmwasser'],
            'tap'=>['Warmwasserentnahme','Wasserhahn am Trinkwasserausgang. Entnahme und Durchfluss ohne Messung unbekannt.',['ww'],'Warmwasser'],
            'circ'=>['Trinkwasserzirkulation','Eigenständiges Pumpenprogramm. Symcon berechnet nur die Zeitfreigabe; tatsächlicher Lauf unbekannt.',['ww'],'Zirkulation'],
            'solar'=>['Solar-Sphärentauscher','Gemeinsamer Solarfluss; keine getrennte Messung je Kollektorfeld.',['solar_flow','solar_power','solar_vl','solar_rl'],'Solar'],
            'balcony'=>['Solar · Balkon','Kollektor und Ausgang; Teilfluss nur erwartet.',['balcony_temp','a1','bk_vl','bk_rl'],'Balkon'],
            'east'=>['Solar · Dach Ost','Kollektor und Ventilausgang; tatsächliche Stellung nicht gemessen.',['east_temp','a2','v3','dg_vl','dg_rl'],'Dach Ost'],
            'west'=>['Solar · Dach West','Kollektor und Ventilausgang; tatsächliche Stellung nicht gemessen.',['west_temp','a2','v4','dg_vl','dg_rl'],'Dach West'],
            'a1'=>['A1 · Solarpumpe Balkon','Ausgangsmeldung, nicht bestätigter Lauf.',['a1','balcony_temp','solar_flow'],'A1'],
            'a2'=>['A2 · Solarpumpe Dach','Ausgangsmeldung, nicht bestätigter Lauf.',['a2','solar_flow','v3','v4'],'A2']
        ];
    }
    public static function payload(string $html,array $state,int $now): array
    {
        $at=strtotime($state['At']??'');$interval=max(5,min(60,(int)($state['ReadIntervalSeconds']??5)));
        $fresh=$at!==false&&$at<=$now&&$now-$at<=max(30,$interval*3)&&!empty($state['Signals'])&&($state['State']??'')!=='Unavailable';
        $signals=[];
        if($fresh)foreach(IPSAHPlantSchema::specs() as $key=>$spec){
            $s=$state['Signals'][$key]??[];$v=$s['Value']??null;
            $ok=!empty($s['Fresh'])&&is_numeric($v);
            $signals[$key]=['label'=>$spec[0],'value'=>$ok?($spec[5]?((float)$v===1.0?'EIN-Meldung':'AUS-Meldung'):trim(number_format((float)$v,$spec[4],',','.').' '.$spec[3])):'—',
                'status'=>$ok?'Aktuell':($s['State']??'Keine Quelle'),'source'=>$ok?(int)($s['ID']??0):null];
        }
        return ['type'=>'plant-live','html'=>$fresh?$html:'<div class="hp-empty">'.self::e($state['Detail']??'Keine aktuelle Anlagenmomentaufnahme. Live-Anlagenschema und private Zuordnung prüfen.').'</div>',
            'signals'=>$signals,'circulation'=>$fresh?($state['CirculationProgram']??[]):[],'at'=>$fresh?date('d.m.Y H:i:s',$at):'','fresh'=>$fresh,'interval'=>$interval];
    }
    public static function inventoryHTML(array $inventory,array $details,array $topology): string
    {
        $s=$details['Summary']??[];$fmt=static fn($v)=>$v===null?'–':self::e($v);
        $html='<div class="hp-stats"><div><small>Verteiler</small><strong>'.$fmt($s['ManifoldCount']??null).'</strong></div><div><small>Heizkreise</small><strong>'.$fmt($s['CircuitCount']??null).'</strong></div><div><small>Rohrlänge bekannt</small><strong>'.$fmt($s['KnownLengthM']??null).' m</strong></div></div>';
        foreach($details['Manifolds']??[] as $m){
            $html.='<section class="hp-block"><h3>'.self::e($m['Name']).'</h3><div class="hp-manifold"><div class="hp-rail hot"></div><div class="hp-circuits">';
            foreach($m['Circuits'] as $c)$html.='<details class="hp-circuit"><summary><span class="hp-loop"></span><strong>'.self::e($c['Room']).'</strong><small>Kreis '.self::e($c['Number']).' · '.($c['LengthM']===null?'Länge offen':self::e($c['LengthM']).' m').'</small></summary><p>Kanal: '.self::e($c['Channel']??'offen').'</p><p>'.self::e($c['Note']??'Keine Einzelmessung des Durchflusses.').'</p></details>';
            $html.='</div><div class="hp-rail cold"></div></div>';
            foreach($m['Reserves']??[] as $r)$html.='<p class="hp-muted">'.self::e($r['Position']).' · '.($r['State']==='UnusedConfirmed'?'unbenutzt (bestätigt)':'Reserve (vermutet)').'</p>';
            $html.='</section>';
        }
        $html.='<section class="hp-block"><h3>Wärmeverbund &amp; Gebäude</h3>';
        foreach($topology['Stoves']??[] as $g){$html.='<article class="hp-stove"><div><small>Raumwärmequelle</small><h3>'.self::e($g['Name']).'</h3></div><div class="hp-roomchips">';foreach($g['Rooms'] as $room)$html.='<span>'.self::e($room).'</span>';$html.='</div></article>';}
        foreach($topology['OpenConnections']??[] as $l)$html.='<div class="hp-link"><b>'.self::e($l['From']).'</b><span>↔</span><b>'.self::e($l['To']).'</b><small>Offener Wärmeverbund</small></div>';
        foreach($topology['ConditionalConnections']??[] as $l)$html.='<div class="hp-link conditional"><b>'.self::e($l['From']).'</b><span>↔</span><b>'.self::e($l['To']).'</b><small>Tür · Live-Zustand unbekannt</small></div>';
        foreach($topology['RoomAreas']??[] as $a){$rooms=$a['Rooms']??[];$html.='<div class="hp-row"><div><b>'.self::e(implode(' / ',$rooms)).'</b><small style="display:block">'.self::e($a['Note']??'').'</small></div><span>'.(!empty($a['Confirmed'])?'':'ca. ').$fmt($a['AreaM2']??null).' m²</span></div>';}
        foreach($topology['UnassignedAreas']??[] as $a)$html.='<div class="hp-row"><div><b>'.self::e($a['Name']).'</b><small style="display:block">Nicht zugeordnet · '.self::e($a['Note']??'').'</small></div><span>'.$fmt($a['AreaM2']??null).' m²</span></div>';
        foreach($details['Context']??[] as $c)$html.='<details class="hp-doc-section"><summary>'.self::e($c['Topic']).'</summary><p>'.self::e($c['Detail']).'</p></details>';
        $html.='</section><section class="hp-block"><h3>Komponentenregister</h3><div class="hp-assets">';
        foreach($inventory['Components']??[] as $c)if(is_array($c)&&count($c)===4)$html.='<article><small>'.self::e($c[0]).'</small><b>'.self::e($c[1]).'</b><p>'.self::e($c[2]).'</p><small>'.self::e($c[3]).'</small></article>';
        return $html.'</div></section>';
    }
    public static function questionsHTML(array $details,array $inventory): string
    {
        $h='';foreach(['Owner'=>'Offene Angaben','Analysis'=>'Passiv auszuwerten'] as $key=>$name){
            $h.='<section class="hp-block"><h3>'.$name.'</h3>';
            foreach($details['OpenQuestions']??[] as $q)if($q['Responsible']===$key)$h.='<div class="hp-question"><span aria-hidden="true">○</span><p>'.self::e($q['Detail']).'</p></div>';
            $h.='</section>';
        }
        $h.='<section class="hp-block"><h3>Hydraulische Prüfpunkte</h3>';foreach($inventory['OpenQuestions']??[] as $q)$h.='<div class="hp-question"><span aria-hidden="true">○</span><p>'.self::e($q).'</p></div>';
        return $h.'</section>';
    }
    private static function json($v): string {return json_encode($v,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE);}
    public static function render(array $payload,array $doc,array $inventory,array $details,array $topology): string
    {
        $template=file_get_contents(__DIR__.'/PlantPortal.html');
        return strtr($template,[
            '<!--LIVE-->'=>$payload['html'],
            '<!--DOCUMENTATION-->'=>self::documentationHTML($doc),
            '<!--INVENTORY-->'=>self::inventoryHTML($inventory,$details,$topology),
            '<!--QUESTIONS-->'=>self::questionsHTML($details,$inventory),
            '/*INITIAL_DATA*/null'=>self::json(['type'=>'plant-live','html'=>'','signals'=>$payload['signals'],'circulation'=>$payload['circulation']??[],'at'=>$payload['at'],'fresh'=>$payload['fresh'],'interval'=>$payload['interval']]),
            '/*COMPONENTS*/{}'=>self::json(self::components())
        ]);
    }
}
