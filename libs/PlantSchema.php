<?php
declare(strict_types=1);
require_once __DIR__.'/PlantInventory.php';
require_once __DIR__.'/PlantDetails.php';
require_once __DIR__.'/CirculationProgram.php';
require_once __DIR__.'/PlantInteraction.php';
require_once __DIR__.'/PrivateInstallation.php';

/**
 * Read-only live diagram for the confirmed ECL P330.15 / UVR610 layout.
 * All geometry and animation are in an isolated HTML/CSS/SVG template.
 * Signal validity, control intention and measured flow are separate.
 */
final class IPSAHPlantSchema
{
    public const PUMPS = ['p1','p2','p5','p8','a1','a2'];

    public static function installation(int $root,array $data=[]): array
    {
        return IPSAHPrivateInstallation::scoped($root,$data)['PlantVisualization']??[];
    }

    /** Label, low/high, unit, decimals, binary, max age seconds. */
    public static function specs(): array
    {
        $t = static fn(string $name, float $lo, float $hi): array => [$name,$lo,$hi,'°C',1,false,300];
        $b = static fn(string $name,int $age=300): array => [$name,0,1,'',0,true,$age];
        return [
            'outside'=>$t('S1 Danfoss Außentemperatur',-60,60),
            's3'=>$t('S3 Führungsvorlauf',-10,120),
            's4'=>$t('S4 FBH-Vorlauf',-10,90),
            's4_target'=>$t('S4 FBH-Vorlauf Soll',0,90),
            's5'=>$t('S5 Rücklauf (nicht FBH)',-10,130),
            'ww'=>$t('S10 Warmwasser',0,95),
            'ww_target'=>$t('S10 Warmwasser Soll',0,95),
            's3_target'=>$t('S3 Führungsvorlauf Soll',0,120),
            's5_target'=>$t('S5 Rücklaufgrenze',0,130),
            'heating_mode'=>['Heizung Betriebsart',0,4,'',0,false,300],
            'heating_status'=>['Heizung Zeitprogrammstatus',0,3,'',0,false,300],
            'ww_mode'=>['Warmwasser Betriebsart',0,4,'',0,false,300],
            'ww_status'=>['Warmwasser Zeitprogrammstatus',0,3,'',0,false,300],
            'heating_curve'=>['Heizkurve',0,5,'',2,false,10830],
            'flow_min'=>['Vorlauf Soll Minimum',0,95,'°C',1,false,10830],
            'flow_max'=>['Vorlauf Soll Maximum',0,95,'°C',1,false,10830],
            'meter_volume'=>['Fernwärme Volumen gesamt',0,1000000000,'m³',1,false,600],
            'consumption_today'=>['Fernwärme heute',0,100000,'kWh',2,false,180],
            'consumption_yesterday'=>['Fernwärme gestern',0,100000,'kWh',2,false,180],
            'p8_output'=>$b('ECA32 Relais 2 – P8 Zuordnung prüfen'),
            'energy'=>['Fernwärmezähler Gesamtstation',0,1000000000,'kWh',0,false,600],
            'primary_vl'=>$t('Fernwärme Primär-Vorlauf',-20,150),
            'primary_rl'=>$t('Fernwärme Primär-Rücklauf',-20,150),
            'primary_flow'=>['Fernwärme Durchfluss',0,100000,'l/h',1,false,300],
            'primary_power'=>['Fernwärme Leistung',0,10000,'kW',1,false,300],
            'meter_address'=>['M-Bus Zähleradresse',0,255,'',0,false,300],
            'meter_type'=>['M-Bus Datensatztyp',0,4,'',0,false,300],
            'meter_status'=>['M-Bus Zählerstatus',0,65535,'',0,false,300],
            'm1_position'=>['M1 geschätzte Position',0,100,'%',0,false,300],
            'm2_position'=>['M2 geschätzte Position',0,100,'%',0,false,300],
            'east_temp'=>$t('Dach Ost Kollektor',-60,250),
            'west_temp'=>$t('Dach West Kollektor',-60,250),
            'balcony_temp'=>$t('Balkon Kollektor',-60,250),
            'store_top'=>$t('Solarspeicher oben',-5,110),
            'store_mid'=>$t('Solarspeicher Mitte',-5,110),
            'store_bottom'=>$t('Solarspeicher unten',-5,110),
            'solar_flow'=>['Solar Durchfluss gesamt',0,20000,'l/h',1,false,300],
            'solar_vl'=>$t('Solar Vorlauf gesamt',-40,200),
            'solar_rl'=>$t('Solar Rücklauf gesamt',-40,200),
            'bk_vl'=>$t('Solar Balkon Vorlauf',-40,200),
            'bk_rl'=>$t('Solar Balkon Rücklauf',-40,200),
            'dg_vl'=>$t('Solar Dach Vorlauf',-40,200),
            'dg_rl'=>$t('Solar Dach Rücklauf',-40,200),
            'solar_power'=>['Solar Leistung',0,1000,'kW',1,false,300],
            'p1'=>$b('P1 Hauptumwälzpumpe'),
            'p2'=>$b('P2 Fußbodenheizungspumpe',86400),
            'p5'=>$b('P5 Warmwasserladepumpe'),
            'p8'=>$b('Trinkwasserzirkulation – eigenständiges Programm (kein P8)'),
            'a1'=>$b('A1 Solarpumpe Balkon'),
            'a2'=>$b('A2 Solarpumpe Dach'),
            'v3'=>$b('A3 Ventil Dach Ost (Ausgang)'),
            'v4'=>$b('A4 Ventil Dach West (Ausgang)')
        ];
    }

    /** Existing Modbus Address instances only. PNU - 1 as in this installation. */
    public static function modbusSpecs(): array
    {
        // [read address, accepted datatypes, divisor]
        return [
            'primary_vl'=>[6005,[5],100], 'primary_rl'=>[6006,[5],100],
            'primary_flow'=>[6007,[3],10], 'primary_power'=>[6009,[3],10],
            'meter_address'=>[5999,[2,5],1], 'meter_type'=>[6000,[2,5],1],
            'meter_status'=>[6004,[2,5],1], 'm1_position'=>[3994,[5],100],
            'm2_position'=>[3995,[5],100], 'p1'=>[4005,[2,5],1],
            'p2'=>[4006,[2,5],1], 'p5'=>[4009,[2,5],1]
            // P8 not assigned: the ECA32 output wiring is unconfirmed.
        ];
    }

    /** Validate optional user overrides. Missing key => auto; ID 0 => intentionally disabled. */
    public static function overrides(string $encoded,int $excludedID=0): array
    {
        $rows=json_decode($encoded,true,512,JSON_THROW_ON_ERROR);
        if (!str_starts_with(ltrim($encoded),'[')||!is_array($rows)||!array_is_list($rows)) throw new RuntimeException('Anlagenschema: Quellenliste ungültig.');
        $out=[];$specs=self::specs();
        foreach ($rows as $row) {
            $key=$row['Signal']??null;$id=$row['VariableID']??null;
            if (!is_string($key)||!isset($specs[$key])||!is_int($id)||$id<0) throw new RuntimeException('Anlagenschema: ungültige Quelle.');
            if (array_key_exists($key,$out)) throw new RuntimeException('Anlagenschema: Quelle doppelt zugeordnet: '.$specs[$key][0]);
            if ($excludedID>1&&$id===$excludedID) throw new RuntimeException('Anlagenschema: ausgeschlossene Messquelle.');
            $out[$key]=$id;
        }
        // One explicit source cannot drive two different semantic roles.
        $ids=array_values(array_filter($out,static fn(int $id): bool=>$id>0));
        if (count($ids)!==count(array_unique($ids))) throw new RuntimeException('Anlagenschema: dieselbe Variable wurde mehreren Signalen zugeordnet.');
        return $out;
    }

    /** A duplicate Modbus register never wins by sort order. */
    public static function resolveModbus(array $candidates,int $gateway): array
    {
        $out=[];
        foreach (self::modbusSpecs() as $key=>[$addr,$types,$div]) {
            $s=['ID'=>0,'Multiplier'=>1.0,'State'=>'MissingSource','Kind'=>'Modbus','ReadAddress'=>$addr,'MaxAge'=>300];
            $found=array_values(array_filter($candidates,static fn(array $c): bool=>($c['Gateway']??0)===$gateway&&($c['Config']['ReadAddress']??null)===$addr&&in_array($c['Config']['ReadFunctionCode']??null,[3,4],true)));
            if ($gateway<=1) $found=[];
            if (count($found)>1) $s['State']='AmbiguousSource';
            elseif (count($found)===1) {
                $c=$found[0];$cfg=$c['Config'];$factor=$cfg['Factor']??null;
                $expected=1/$div;
                if (($c['Active']??false)!==true||($cfg['ReadFunctionCode']??null)!==4||($cfg['WriteFunctionCode']??null)!==0||($cfg['ByteOrder']??null)!==0
                    ||!in_array($cfg['DataType']??null,$types,true)||!is_numeric($factor)
                    ||!in_array((float)$factor,[0.0,1.0,$expected],true)) $s['State']='ConfigurationReview';
                elseif (($c['ID']??0)<=1) $s['State']='MissingVariable';
                else {$s['ID']=$c['ID'];$s['Multiplier']=in_array((float)$factor,[0.0,1.0],true)?$expected:1.0;$s['State']='Matched';}
            }
            $out[$key]=$s;
        }
        return $out;
    }

    /** Pure value validation: no substitute readings, never a fake zero. */
    public static function reading(string $key,array $source,$raw,?int $updated,int $now): array
    {
        [$name,$lo,$hi,$unit,$digits,$binary,$age]=self::specs()[$key];
        $s=$source+['ID'=>0,'Kind'=>'None','State'=>'MissingSource','Multiplier'=>1.0];
        $s['Label']=$name;$s['Value']=null;$s['Updated']=$updated;$s['Unit']=$unit;$s['Fresh']=false;
        $s['MaxAge']=min($age,(int)($s['MaxAge']??$age));
        if ($s['State']!=='Matched') return $s;
        if ($updated===null||$updated<=0||$updated>$now||$now-$updated>$s['MaxAge']) {$s['State']='Stale';return $s;}
        if (!is_int($raw)&&!is_float($raw)&&!($binary&&is_bool($raw))) {$s['State']='InvalidValue';return $s;}
        $v=(float)$raw*(float)$s['Multiplier'];
        if (!is_finite($v)||$v<$lo||$v>$hi||($binary&&$v!==0.0&&$v!==1.0)||(in_array($key,['meter_address','meter_type','meter_status'],true)&&floor($v)!==$v)) {
            $s['State']='InvalidValue';return $s;
        }
        $s['Value']=$v;$s['Fresh']=true;$s['State']='Available';
        return $s;
    }

    /** Calculate CSS states exclusively from fresh readings. */
    public static function state(array $signals,array $directions,int $interval,int $now,string $animationMode='SVG',array $inventory=[],array $previous=[]): array
    {
        $evidence=IPSAHPlantInventory::evidence($inventory);
        $specs=self::specs();
        foreach ($specs as $key=>$spec) {
            if (!isset($signals[$key])) $signals[$key]=self::reading($key,[],null,null,$now);
        }
        // The independent circulation pump cannot be inferred from controller outputs.
        $signals['p8']=self::reading('p8',['State'=>'IndependentProgram'],null,null,$now);
        $meter=$signals['meter_status'];
        // Native meter values need a known active standard data layout; the
        // alternative layout (type 4) has different registers. Missing status
        // is not a verified OK status. Manual, pre-scaled overrides retain
        // their explicitly selected meaning.
        $address=$signals['meter_address'];$type=$signals['meter_type'];
        $layout=!empty($address['Fresh'])&&!empty($type['Fresh'])&&$address['Value']<255&&in_array((int)$type['Value'],[0,1,2,3],true);
        if (!$layout) {
            foreach (['primary_vl','primary_rl','primary_flow','primary_power'] as $key) {
                if (($signals[$key]['Kind']??'')==='Modbus'&&!empty($signals[$key]['Fresh'])) {
                    $signals[$key]['Fresh']=false;$signals[$key]['Value']=null;$signals[$key]['State']='MeterLayoutReview';
                }
            }
        }
        if (!empty($meter['Fresh'])&&$meter['Value']!==0.0) {
            foreach (['primary_vl','primary_rl','primary_flow','primary_power','energy'] as $key) {
                $signals[$key]['Fresh']=false;$signals[$key]['Value']=null;$signals[$key]['State']='MeterStatusReview';
            }
        }
        $v=static fn(string $key): ?float => !empty($signals[$key]['Fresh'])?(float)$signals[$key]['Value']:null;
        $on=static fn(string $key): bool=>$v($key)===1.0;
        $expected=static fn(bool $flag): string=>$flag?'expected':'';
        $tokens=[];$missing=[];$available=0;
        foreach ($specs as $key=>[$name,$lo,$hi,$unit,$decimals]) {
            $value=$v($key);
            if ($value===null) {if ($key!=='p8') $missing[]=$name;}
            else ++$available;
            $tokens[$key]=$value===null?'–':trim(number_format($value,$decimals,',','.').' '.$unit);
        }
        $tokens['s4_target']='Soll '.$tokens['s4_target'];
        $tokens['ww_target']='Soll '.$tokens['ww_target'];
        foreach (['heating_mode','ww_mode'] as $key) $tokens[$key]=$v($key)===null?'Unbekannt':(['Handbetrieb','Zeitprogramm','Komfort','Sparen','Frostschutz'][(int)$v($key)]??'Unbekannt');
        foreach (['heating_status','ww_status'] as $key) $tokens[$key]=$v($key)===null?'Unbekannt':(['Sparen','Vor-Komfort','Komfort','Vor-Sparen'][(int)$v($key)]??'Unbekannt');
        $tokens['p8_output']=$v('p8_output')===null?'Unbekannt':($v('p8_output')===1.0?'Ausgang EIN':'Ausgang AUS');
        $tokens['animation_mode']=$animationMode==='CSS'?'css-motion':($animationMode==='Static'?'no-motion':'svg-motion');
        $tokens['animation_hint']=$animationMode==='Static'?'Animation deaktiviert':($animationMode==='CSS'?'CSS-Animation':'SVG-Animation');
        foreach (['bk_vl','bk_rl','dg_vl','dg_rl'] as $key) $tokens[$key]=(str_ends_with($key,'vl')?'VL ':'RL ').$tokens[$key];
        foreach (self::PUMPS as $key) {
            $direction=($directions[$key]??'CW')==='CCW'?'ccw':'cw';
            $active=$on($key);
            $tokens[$key]=($v($key)===null?'unknown':($active?'running':'stopped')).' '.$direction;
            $tokens[$key.'_label']=$v($key)===null?($signals[$key]['State']==='Stale'?'Meldung alt':'Unbekannt'):($active?'EIN-Meldung':'AUS-Meldung');
            if (in_array($signals[$key]['Kind']??'',['Modbus','DanfossReport'],true)&&$v($key)!==null) $tokens[$key.'_label']=$active?'Ausgang EIN':'Ausgang AUS';
        }
        foreach (['v3','v4'] as $key) $tokens[$key]=$v($key)===null?'unknown':($on($key)?'open':'off-valve');
        $tokens['pri_flow']=$v('primary_flow')!==null&&$v('primary_flow')>0?'measured':'';
        $tokens['sec_flow']=$expected($on('p1')&&($on('p2')||$on('p5')));
        $tokens['fbh_flow']=$expected($on('p2'));
        $tokens['ww_flow']=$expected($on('p5'));
        $circulation=IPSAHCirculationProgram::evaluate($inventory['DHWCirculation']??[],$now);
        $tokens['circ_flow']=$circulation['WindowActive']===true?'scheduled':'';
        $tokens['circ_state']=$circulation['WindowActive']===true?'scheduled':($circulation['WindowActive']===false?'outside-window':'unknown');
        $tokens['p8_label']='Internes Programm · Lauf unbekannt';
        $solarNotZero=$v('solar_flow')===null||$v('solar_flow')>0;
        // A measured zero supersedes an ON command; a positive common flow cannot
        // prove any individual collector branch. Branches remain expected only.
        $tokens['bal_flow']=$expected($on('a1')&&$solarNotZero);
        $tokens['east_flow']=$expected($on('a2')&&$on('v3')&&$solarNotZero);
        $tokens['west_flow']=$expected($on('a2')&&$on('v4')&&$solarNotZero);
        $tokens['roof_flow']=$expected($on('a2')&&$solarNotZero&&($on('v3')||$on('v4')));
        $tokens['solar_common']=$v('solar_flow')!==null&&$v('solar_flow')>0?'measured':$expected($v('solar_flow')===null&&($on('a1')||$on('a2')));
        // Display positions, not physical movement. Animate indicators only between
        // two fresh readings of the same source; never fabricate movement on first load.
        $motion=[];$lastAt=isset($previous['At'])?strtotime($previous['At']):false;
        $canCompare=$lastAt!==false&&$lastAt<=$now&&$now-$lastAt<=120;
        foreach(['m1_position','m2_position'] as $key){
            $pos=$v($key);$old=$previous['Signals'][$key]??[];
            $angle=$pos===null?0.0:round(-120+2.4*$pos,2);
            $prevPos=$canCompare&&$pos!==null&&!empty($old['Fresh'])&&is_numeric($old['Value']??null)&&$old['Value']>=0&&$old['Value']<=100
                &&($old['ID']??0)>1&&($old['ID']??0)===($signals[$key]['ID']??0)?(float)$old['Value']:null;
            $changed=$prevPos!==null&&abs($pos-$prevPos)>=0.5;
            $motion[$key]=['PositionPercent'=>$pos,'PreviousPositionPercent'=>$prevPos,'Angle'=>$pos===null?null:$angle,'PreviousAngle'=>$changed?round(-120+2.4*$prevPos,2):null,'IndicatorChanged'=>$changed,'PhysicalMovementConfirmed'=>false];
            $tokens[$key.'_angle']=(string)$angle;
            $tokens[$key.'_state']=$pos===null?'position-unknown':($changed?'position-known position-changed':'position-known');
        }
        foreach(['v3','v4'] as $key){
            $tokens[$key.'_label']=$v($key)===null?'?':($on($key)?'EIN':'AUS');
        }
        // Color on a fixed scale from cold to warm. No inferred energy content or charging direction.
        foreach(['store_top','store_mid','store_bottom'] as $key){
            $temp=$v($key);
            $tokens[$key.'_color']=$temp===null?'#e4e9ec':($temp<30?'#dbeaf3':($temp<45?'#e6ecd6':($temp<60?'#f8e6c6':($temp<80?'#f5d2bd':'#eab3a4'))));
        }
        $tokens['meter_model']=(string)($evidence['Meter']['Model']??'Wärmezähler');
        $tokens['meter_dn']=isset($evidence['Meter']['DN'])?'Primär · DN '.(int)$evidence['Meter']['DN']:'Primär';
        $tokens['store_model']=(string)($evidence['Stores']['Model']??'Schichtspeicher');
        $tokens['store_volume']=isset($evidence['Stores']['VolumeLitres'])?'1 Speicher · '.(int)$evidence['Stores']['VolumeLitres'].' l dokumentiert':'Gemeinsamer Speicher · Volumen offen';
        $tokens['stb_label']=isset($evidence['FloorProtection']['LabelC'])?number_format((float)$evidence['FloorProtection']['LabelC'],0,',','.').' °C · Aufschrift':'Aufschrift nicht erfasst';
        $tokens['circulation_label']=$circulation['WindowActive']===true?'Zeitfenster aktiv':($circulation['WindowActive']===false?'Zeitfenster inaktiv':(($evidence['DHWCirculation']['Control']??null)==='IndependentProgram'?'internes Programm':'Ansteuerung offen'));
        $tokens['mode']='IP-Symcon · '.date('d.m.Y H:i:s',$now);
        $tokens['source']='Lesend · '.$available.'/'.(count($specs)-1).' gültige Quellen · alle '.$interval.' s. Zählerstatus: '
            .($v('meter_status')===null?'unbekannt':($v('meter_status')===0.0?'OK':'Prüfen'))
            .'. Zählerlayout: '.($layout?'Typ '.(int)$type['Value'].' / Adresse '.(int)$address['Value']:'nicht bestätigt').'. Fehlende, alte oder nicht plausible Quellen: '.($missing?implode(', ',$missing):'keine').'.';
        $tokens['controls']='';
        return ['At'=>date(DATE_ATOM,$now),'ValidSignals'=>$available,'TotalSignals'=>count($specs)-1,'Signals'=>$signals,
            'Animation'=>array_intersect_key($tokens,array_flip(array_merge(self::PUMPS,['pri_flow','sec_flow','fbh_flow','ww_flow','circ_flow','bal_flow','east_flow','west_flow','roof_flow','solar_common']))),
            'IndicatorMotion'=>$motion,'CirculationProgram'=>$circulation,'Tokens'=>$tokens,'InstallationEvidence'=>$evidence,'InstallationLive'=>IPSAHPlantInventory::live($signals,$inventory),'AnimationMode'=>$animationMode,'SeparateStores'=>false,'Storage'=>$evidence['Stores'],'WriteEnabled'=>false,'RotationMeasured'=>false,'ReadIntervalSeconds'=>$interval];
    }

    public static function render(array $state): string
    {
        $template=file_get_contents(__DIR__.'/PlantSchema.html');
        if ($template===false) throw new RuntimeException('Anlagenschema-Vorlage fehlt.');
        $tokens=[];
        foreach ($state['Tokens'] as $key=>$value) $tokens['{{'.$key.'}}']=htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $prefix='ha-component-'.max(0,(int)($state['VisualizationInstance']??0));
        $tokens['{{interaction_prefix}}']=$prefix;
        $html=strtr($template,$tokens);
        $html=str_replace('<!--NATIVE_HOTSPOTS-->',IPSAHPlantInteraction::hotspots($state,$prefix),$html);
        $html=str_replace('<!--NATIVE_DETAILS-->',IPSAHPlantInteraction::details($state,$prefix),$html);
        $html=str_replace('<!--CIRCULATION_WINDOWS-->',IPSAHCirculationProgram::inlineWindows($state['CirculationProgram']??[]),$html);
        $html=str_replace('<!--CIRCULATION_PROGRAM-->',IPSAHCirculationProgram::render($state['CirculationProgram']??[]),$html);
        $html=str_replace('<!--PLANT_DETAILS-->',IPSAHPlantDetails::render($state['PlantDetails']??[]),$html);
        $html=str_replace('<div class="ha-legend">',IPSAHPlantInventory::render($state['InstallationEvidence']??[], $state['InstallationLive']??[]).'<div class="ha-legend">',$html);
        if (($state['AnimationMode']??'SVG')==='SVG') {
            $html=preg_replace_callback('/<g data-class="([a-z0-9_]+)" class="(measured|expected|scheduled)">((?:(?!<\/g>).)*?)<path([^>]*class="pulse"[^>]*)\/>/s',static function($m) {
                $duration=$m[2]==='measured'?'0.85s':'1.4s';
                return '<g data-class="'.$m[1].'" class="'.$m[2].'">'.$m[3].'<path'.$m[4].'><animate attributeName="stroke-dashoffset" from="0" to="-24" dur="'.$duration.'" repeatCount="indefinite"/></path>';
            },$html)??$html;
            $html=preg_replace_callback('/(<g transform="translate\([^"]+\)" data-class="[a-z0-9_]+" class="running (cw|ccw)">.*?)<g class="rotor">/s',static function($m) {
                $end=$m[2]==='ccw'?'-360':'360';
                return $m[1].'<g class="rotor"><animateTransform attributeName="transform" type="rotate" from="0 0 0" to="'.$end.' 0 0" dur="1.25s" repeatCount="indefinite"/>';
            },$html)??$html;
        }
        if (($state['AnimationMode']??'SVG')!=='Static') {
            foreach($state['IndicatorMotion']??[] as $key=>$m){
                if(empty($m['IndicatorChanged'])||$m['PreviousAngle']===null||$m['Angle']===null)continue;
                $from=(string)$m['PreviousAngle'];$to=(string)$m['Angle'];
                $marker='<!--position-'.$key.'-->';
                if(($state['AnimationMode']??'SVG')==='SVG'){
                    $html=str_replace($marker,'<animateTransform attributeName="transform" type="rotate" from="'.$from.' 0 0" to="'.$to.' 0 0" dur="0.65s" fill="freeze"/>',$html);
                } else {
                    // CSS alternative for web frontends that suppress SMIL.
                    $html=str_replace('data-dial="'.$key.'"','data-dial="'.$key.'" style="--ha-from:'.$from.'deg;--ha-to:'.$to.'deg"',$html);
                }
            }
        }
        if (preg_match('/\{\{[a-z0-9_]+\}\}/i',$html)) throw new RuntimeException('Anlagenschema enthält nicht aufgelöste Anzeigewerte.');
        return $html;
    }

    public static function formRows(array $state): array
    {
        $rows=[];
        foreach (self::specs() as $key=>[$label,$low,$high,$unit,$digits,$binary]) {
            $s=$state['Signals'][$key]??[];$value=$s['Value']??null;
            $rows[]=['Signal'=>$label,'ID'=>(int)($s['ID']??0),
                'Value'=>empty($s['Fresh'])||$value===null?'–':($binary?($value==1?'EIN':'AUS'):trim(number_format((float)$value,$digits,',','.').' '.$unit)),
                'State'=>$s['State']??'MissingSource','Kind'=>$s['Kind']??'None',
                'Updated'=>empty($s['Updated'])?'–':date('d.m. H:i:s',(int)$s['Updated'])];
        }
        return $rows;
    }

    /** Compact live-only context for the diagnostic export, not an archive analysis. */
    public static function export(array $state,int $now): array
    {
        $at=isset($state['At'])?strtotime($state['At']):false;
        if ($at===false||$at>$now||$now-$at>120||!isset($state['Signals'])) {
            return ['At'=>$state['At']??null,'State'=>'Unavailable','Detail'=>$state['Detail']??'Keine aktuelle Schema-Momentaufnahme.','WriteEnabled'=>false];
        }
        $signals=[];
        foreach ($state['Signals'] as $key=>$s) {
            $signals[$key]=array_intersect_key($s,array_fill_keys(['ID','Kind','Value','Unit','Updated','State','Fresh'],true));
        }
        return ['At'=>$state['At'],'State'=>'LiveSnapshot','SeparateStores'=>false,'Storage'=>$state['Storage']??[],'ValidSignals'=>$state['ValidSignals'],
            'TotalSignals'=>$state['TotalSignals'],'Signals'=>$signals,'Animation'=>$state['Animation'],
            'IndicatorMotion'=>$state['IndicatorMotion']??[],'CirculationProgram'=>$state['CirculationProgram']??[],'InstallationLive'=>$state['InstallationLive']??[],'ControlStudy'=>$state['ControlStudy']??[],
            'Detail'=>'Separat datierte Live-Momentaufnahme; keine Archivkorrelation und kein physischer Laufsensor.',
            'WriteEnabled'=>false];
    }
}
