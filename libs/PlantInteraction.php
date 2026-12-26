<?php
declare(strict_types=1);

/** Native SVG links, hover previews and HTML details; no script or device action required. */
final class IPSAHPlantInteraction
{
    private static function e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}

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
            'a2'=>['A2 · Solarpumpe Dach','Ausgangsmeldung, nicht bestätigter Lauf.',['a2','solar_flow','v3','v4'],'A2'],
            'v3'=>['A3 · Dach Ost','Digitaler Ventilausgang; tatsächliche Stellung nicht gemessen.',['v3','east_temp'],'Dach Ost'],
            'v4'=>['A4 · Dach West','Digitaler Ventilausgang; tatsächliche Stellung nicht gemessen.',['v4','west_temp'],'Dach West'],
            'controller'=>['Heizkreis-Regler','Aktuelle Sollwerte und Reglerparameter, keine automatische Ansteuerung.',['s4_target','s3_target','heating_curve','flow_min','flow_max'],'Regler'],
            'outdoor'=>['Außen & Fernwärme','Außentemperatur und gemessene Leistung der gemeinsamen Fernwärmestation.',['outside','primary_power','primary_flow'],'Fernwärme'],
            'solar_common'=>['Solarmessung','Gemeinsame Messung; Einzelkreisdurchfluss nicht verfügbar.',['solar_flow','solar_power','solar_vl','solar_rl'],'Solar']
        ];
    }

    /** ViewBox coordinates shared by both legacy HTML and SDK navigation. */
    public static function regions(): array
    {
        return [
            ['outdoor',25,52,450,76],['meter',25,165,171,140],['hx',234,167,84,138],
            ['p1',348,190,54,76],['p5',465,190,54,76],['m2',428,374,60,37],
            ['p2',292,402,56,70],['floor',53,505,312,166],['controller',25,695,450,73],
            ['store',530,55,306,596],['ww',852,50,115,60],['tap',900,111,90,90],
            ['circ',859,543,125,124],['solar',900,312,76,182],
            ['balcony',1170,55,200,138],['east',1170,230,200,138],['west',1170,405,200,138],
            ['a1',983,204,54,70],['a2',1031,333,54,65],['v3',1105,302,42,38],['v4',1105,477,42,38],
            ['solar_common',990,610,415,158]
        ];
    }

    /** Format current validated snapshot only; no stale values are presented as measured. */
    public static function signals(array $state): array
    {
        $signals=[];
        foreach(IPSAHPlantSchema::specs() as $key=>$spec){
            $s=$state['Signals'][$key]??[];$v=$s['Value']??null;
            $ok=!empty($s['Fresh'])&&is_numeric($v);
            $signals[$key]=['label'=>$spec[0],'value'=>$ok?($spec[5]?((float)$v===1.0?'EIN-Meldung':'AUS-Meldung'):trim(number_format((float)$v,$spec[4],',','.').' '.$spec[3])):'—',
                'status'=>$ok?'Aktuell':(['MissingSource'=>'Keine Quelle','MissingVariable'=>'Variable fehlt','Stale'=>'Veraltet','InvalidValue'=>'Ungültiger Wert','IdentityReview'=>'Zuordnung prüfen','IndependentProgram'=>'Eigenes Programm'][$s['State']??'MissingSource']??$s['State']??'Keine Quelle'),'source'=>$ok?(int)($s['ID']??0):null];
        }
        return $signals;
    }
    private static function circulationText(array $state): string
    {
        $c=$state['CirculationProgram']??[];
        return ($c['WindowActive']??null)===true?'Zeitfreigabe aktiv':(($c['WindowActive']??null)===false?'Außerhalb Zeitfenster':'Zeitprogramm unbekannt');
    }
    public static function hotspots(array $state,string $prefix): string
    {
        $components=self::components();$signals=self::signals($state);$svg='';
        foreach(self::regions() as [$key,$x,$y,$w,$h]){
            [$title,$description,$roles]=$components[$key];
            $preview=$key==='circ'?self::circulationText($state):($signals[$roles[0]]['value']??'—');
            $tt=$title;
            foreach($roles as $role){$sig=$signals[$role]??null;if($sig)$tt.=" · ".$sig['label'].": ".$sig['value'];}
            if($key==='circ')$tt.=' · '.$preview.' · Lauf unbekannt';
            $tt.=" — Details öffnen";
            // Draw the preview clear of the hit area. Clamp it to the SVG extent.
            $tw=254;$th=52;$tx=min(1440-$tw-8,max(8,$x+min($w,100)));
            $ty=$y>685?max(8,$y-$th-6):min(795-$th-8,$y+min($h,70)+8);
            $svg.='<a class="ha-native-link" href="#'.self::e($prefix.'-'.$key).'" data-ha-component="'.$key.'" tabindex="0" aria-label="'.self::e($title.' – Details öffnen').'">'
                .'<title>'.self::e($tt).'</title><rect class="ha-hit" x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="9"/>'
                .'<g class="ha-hover-tip" aria-hidden="true" transform="translate('.$tx.' '.$ty.')"><rect width="'.$tw.'" height="'.$th.'" rx="8" fill="#ffffff" stroke="#27947f" stroke-width="1.5"/>'
                .'<text x="10" y="19" style="fill:#173646;font-size:12px;font-weight:700">'.self::e($title).'</text>'
                .'<text x="10" y="37" style="fill:#435966;font-size:11px">'.self::e($preview).' · Details öffnen</text></g></a>';
        }
        return $svg;
    }

    /** Fragment targets are inside native details so browsers can reveal them on navigation.
     * Each summary also works independently if a host strips SVG links. */
    public static function details(array $state,string $prefix): string
    {
        $components=self::components();$signals=self::signals($state);
        $html='<section class="ha-native-details" aria-label="Komponentendetails"><h3>Komponenten &amp; Messwerte</h3><div class="ha-native-grid">';
        foreach($components as $key=>[$title,$description,$roles]){
            $target=self::e($prefix.'-'.$key);
            $html.='<details class="ha-native-card"><summary>'.self::e($title).'</summary><div id="'.$target.'" tabindex="-1" class="ha-native-body"><p>'.self::e($description).'</p>';
            foreach($roles as $role){
                if(!isset($signals[$role]))continue;
                $sig=$signals[$role];$html.='<div class="ha-native-signal"><span>'.self::e($sig['label']).'<small>'.self::e($sig['status']).($sig['source']?' · #'.(int)$sig['source']:'').'</small></span><b>'.self::e($sig['value']).'</b></div>';
            }
            if($key==='circ'){
                $c=$state['CirculationProgram']??[];
                $html.='<p><b>'.self::e(self::circulationText($state)).'</b><br>'.self::e($c['ScheduleText']??'').' · Symcon-Uhr, tatsächlicher Pumpenlauf unbekannt</p>';
            }
            $html.='</div></details>';
        }
        return $html.'</div></section>';
    }
}
