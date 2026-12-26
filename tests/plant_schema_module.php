<?php
declare(strict_types=1);
/** Minimal mocked Symcon SDK, no KNX / Modbus devices or live installation. */
define('VARIABLE_PRESENTATION_WEB_CONTENT','html');
class IPSModuleStrict
{
    public int $InstanceID=99998;
    public array $properties=[],$values=[],$timers=[],$presentations=[],$writes=[],$attributes=[],$portalMessages=[];
    public int $visualizationType=0;
    public function SetVisualizationType(int $type): bool {$this->visualizationType=$type;return true;}
    public function UpdateVisualizationValue($value): bool {
        // Reproduce the native bridge: mixed does not imply nested PHP arrays are accepted.
        if(!is_string($value))throw new RuntimeException('Cannot auto-convert value for parameter Value (Type is not supported)');
        $this->portalMessages[]=json_decode($value,true,512,JSON_THROW_ON_ERROR);return true;
    }
    public function Create(): void {}
    public function ApplyChanges(): void {}
    public function RegisterPropertyInteger($n,$v): void {$this->properties[$n]=$v;}
    public function RegisterPropertyBoolean($n,$v): void {$this->properties[$n]=$v;}
    public function RegisterPropertyString($n,$v): void {$this->properties[$n]=$v;}
    public function RegisterAttributeString($n,$v): void {$this->attributes[$n]=$v;}
    public function ReadAttributeString($n): string {return $this->attributes[$n]??'';}
    public function WriteAttributeString($n,$v): void {$this->attributes[$n]=$v;}
    public function RegisterVariableString($n,$label,$presentation,$pos): void {$this->values[$n]='';$this->presentations[$n]=$presentation;}
    public function RegisterTimer($n,$v,$script): void {$this->timers[$n]=['Interval'=>$v,'Script'=>$script];}
    public function SetTimerInterval($n,$v): void {$this->timers[$n]['Interval']=$v;}
    public function ReadPropertyInteger($n): int {return $this->properties[$n];}
    public function ReadPropertyBoolean($n): bool {return $this->properties[$n];}
    public function ReadPropertyString($n): string {return $this->properties[$n];}
    public function SetValue($n,$v): void {if (!array_key_exists($n,$this->values)) throw new RuntimeException('Unexpected write '.$n);$this->values[$n]=$v;$this->writes[]=$n;}
    public function GetValue($n): string {return $this->values[$n];}
}
require_once __DIR__.'/../IPSAdaptiveHeating/module.php';
function schemaModuleCheck(bool $ok,string $why): void {if (!$ok) throw new RuntimeException($why);}
$schema=IPSAHPlantSchema::installation(91001,$private=json_decode(file_get_contents(__DIR__.'/fixtures/installation.json'),true,512,JSON_THROW_ON_ERROR));
$objects=[91001=>['ParentID'=>91000,'ObjectName'=>'Fixture Heating'],91000=>['ParentID'=>0,'ObjectName'=>'Settings'],91004=>['ParentID'=>91000,'ObjectName'=>'Fixture Solar'],91005=>['ParentID'=>0,'ObjectName'=>'Gateway'],99998=>['ParentID'=>0,'ObjectName'=>'Module']];
$vars=[];$instances=[91005=>['InstanceStatus'=>102,'ConnectionID'=>0]];$time=time();
foreach ($schema['Sources'] as $key=>$s) {
    $p=$s['ParentID']; $id=$s['ID'];
    $objects[$p]=['ParentID'=>$s['Solar']?91004:91000,'ObjectName'=>'Instance'];
    $objects[$id]=['ParentID'=>$p,'ObjectName'=>$s['Name']];
    $instances[$p]=['InstanceStatus'=>102,'ConnectionID'=>0];
    $binary=IPSAHPlantSchema::specs()[$key][5];
    $vars[$id]=['VariableType'=>$binary?0:2,'VariableUpdated'=>$time,'Value'=>$binary?false:21.5];
}
$vars[92007]['Value']=true;$vars[92022]['Value']=true;$vars[92014]['Value']=0;
function IPS_ObjectExists(int $id): bool {return isset($GLOBALS['objects'][$id]);}
function IPS_GetParent(int $id): int {return $GLOBALS['objects'][$id]['ParentID'];}
function IPS_GetName(int $id): string {return $GLOBALS['objects'][$id]['ObjectName'];}
function IPS_VariableExists(int $id): bool {return isset($GLOBALS['vars'][$id]);}
function IPS_InstanceExists(int $id): bool {return isset($GLOBALS['instances'][$id]);}
function IPS_GetInstance(int $id): array {return $GLOBALS['instances'][$id];}
function IPS_GetVariable(int $id): array {return $GLOBALS['vars'][$id];}
function GetValue(int $id) {return $GLOBALS['vars'][$id]['Value'];}
function IPS_GetInstanceListByModuleID(string $id): array {return $id==='{4EBCA7A1-4111-4288-95DD-95A854D1325D}'&&IPS_InstanceExists(77777)?[77777]:[];}
function IPS_GetConfiguration(int $id): string {return json_encode(['GatewayID'=>$GLOBALS['instances'][$id]['FixtureGateway']??0]);}
function IPS_GetChildrenIDs(int $id): array {return array_keys(array_filter($GLOBALS['objects'],static fn($o)=>($o['ParentID']??0)===$id));}
function IPS_GetObject(int $id): array {return $GLOBALS['objects'][$id];}
function IPS_SemaphoreEnter(string $n,int $delay): bool {return true;}
function IPS_SemaphoreLeave(string $n): void {}
// Deliberately fail if the new path tries any physical or other external writes.
function RequestAction(...$args): void {throw new RuntimeException('External action forbidden');}
function SetValue(...$args): void {throw new RuntimeException('External write forbidden');}
function IPS_SetProperty(...$args): void {throw new RuntimeException('External configuration forbidden');}

$m=new IPSAdaptiveHeating();$m->Create();$m->properties['RootID']=91001;$m->properties['PrivateInstallation']=json_encode($private);
$m->properties['PlantSchemaDirectionA1']='CCW';
$m->ApplyChanges();
$x=json_decode($m->values['PlantSchemaData'],true,512,JSON_THROW_ON_ERROR);
schemaModuleCheck($m->timers['PlantSchemaTimer']['Interval']===5000,'timer configured independently, legacy 30 s upgraded');
$m->properties['PlantSchemaLiveInterval']=10;$m->ApplyChanges();
schemaModuleCheck($m->timers['PlantSchemaTimer']['Interval']===10000,'explicit new interval respected');
$m->properties['PlantSchemaLiveInterval']=5;$m->ApplyChanges();
schemaModuleCheck($m->timers['MonitorTimer']['Interval']===0&&$m->timers['AnalysisTimer']['Interval']===0,'existing timers unchanged');
schemaModuleCheck($m->presentations['PlantSchema']['PRESENTATION']===VARIABLE_PRESENTATION_WEB_CONTENT,'real webcontent status variable');
schemaModuleCheck($x['Signals']['s4']['ID']===92002&&$x['Signals']['a1']['ID']===92022&&$x['Signals']['s4']['Fresh'],'known install identity verified');
schemaModuleCheck($x['Animation']['a1']==='running ccw'&&$x['Animation']['bal_flow']===''&&$x['Animation']['p2']==='running cw','symbolic reverse pump and measured zero behavior');
schemaModuleCheck($x['Signals']['p8']['State']==='IndependentProgram','independent recirculation never faked');
$instances[77777]=['InstanceStatus'=>102,'ConnectionID'=>0,'FixtureGateway'=>91005];
$objects[77777]=['ParentID'=>0,'ObjectName'=>'Fixture Danfoss'];
$objects[77778]=['ParentID'=>77777,'ObjectName'=>'Signals','ObjectIdent'=>'PlantSignals'];
$objects[77779]=['ParentID'=>77777,'ObjectName'=>'Consumption','ObjectIdent'=>'ConsumptionReport'];
$objects[77780]=['ParentID'=>77777,'ObjectName'=>'Test counter target'];
$objects[77781]=['ParentID'=>77777,'ObjectName'=>'Test consumption target'];
$vars[77780]=['VariableType'=>2,'VariableUpdated'=>$time,'Value'=>40.0];
$vars[77781]=['VariableType'=>2,'VariableUpdated'=>$time,'Value'=>5.0];
$vars[77778]=['VariableType'=>3,'VariableUpdated'=>$time,'Value'=>json_encode(['timestamp'=>date(DATE_ATOM,$time),'profileState'=>'matched','signals'=>['s10target'=>['pnu'=>12260,'variableId'=>77780,'quality'=>'ok','value'=>40,'updated'=>$time]]])];
$vars[77779]=['VariableType'=>3,'VariableUpdated'=>$time,'Value'=>json_encode(['at'=>date(DATE_ATOM,$time),'mode'=>'active','writtenIds'=>[77781],
    'targets'=>['today'=>['id'=>77781]],'periods'=>['today'=>['quality'=>'ok','valueKWh'=>5]]])];
$m->RefreshPlantSchema();$x=json_decode($m->values['PlantSchemaData'],true,512,JSON_THROW_ON_ERROR);
schemaModuleCheck($x['Signals']['ww_target']['Kind']==='DanfossReport'&&$x['Signals']['ww_target']['Value']===40&&$x['Signals']['consumption_today']['Value']===5,'automatic same-gateway Danfoss module data');
$instances[77777]['FixtureGateway']=9999;$m->RefreshPlantSchema();$x=json_decode($m->values['PlantSchemaData'],true,512,JSON_THROW_ON_ERROR);
schemaModuleCheck(!$x['Signals']['ww_target']['Fresh']&&!$x['Signals']['consumption_today']['Fresh'],'other gateway does not match');

$m->writes=[];$objects[92022]['ObjectName']='Changed identity';$m->RefreshPlantSchema();
$x=json_decode($m->values['PlantSchemaData'],true,512,JSON_THROW_ON_ERROR);
schemaModuleCheck($x['Signals']['a1']['State']==='IdentityReview'&&$x['Animation']['a1']==='unknown ccw','renamed source no longer trusted');
schemaModuleCheck(array_unique($m->writes)===['PlantSchema','PlantSchemaData'],'timer updates only own schema variables');
$m->properties['PlantSchemaOverrides']='[{"Signal":"a1","VariableID":92022}]';$m->RefreshPlantSchema();
$x=json_decode($m->values['PlantSchemaData'],true,512,JSON_THROW_ON_ERROR);
schemaModuleCheck($x['Signals']['a1']['Kind']==='Manual'&&$x['Animation']['a1']==='running ccw','explicit manual override works');
$m->properties['PlantSchemaEnabled']=false;$m->ApplyChanges();
schemaModuleCheck($m->timers['PlantSchemaTimer']['Interval']===0&&!str_contains($m->values['PlantSchema'],'class="running'),'disable clears old animated state and timer');
$m->properties['PlantSchemaEnabled']=true;
$m->properties['PlantPortalEnabled']=true;
$m->properties['CirculationSchedule']='00:00-24:00';
$m->properties['PlantDocumentationFile']=base64_encode("## Fixture\nPrivate documentation");
$m->ApplyChanges();
schemaModuleCheck(count($m->portalMessages)>0,'SDK transport accepts JSON string during ApplyChanges');
schemaModuleCheck($m->visualizationType===1&&str_contains($m->GetVisualizationTile(),'Private documentation')&&end($m->portalMessages)['type']==='plant-live','optional SDK tile and live payload');
schemaModuleCheck(str_contains($m->values['PlantSchema'],'ha-schema'),'original live variable remains');
schemaModuleCheck(str_contains($m->values['PlantSchema'],'href="#ha-component-99998-p2"')&&str_contains($m->values['PlantSchema'],'id="ha-component-99998-p2"'),'main schema has native interactive links');
schemaModuleCheck(end($m->portalMessages)['circulation']['WindowActive']===true&&end($m->portalMessages)['circulation']['ActualRun']===null,'schedule projection only');
$m->properties['RootID']=12345;$m->ApplyChanges();
schemaModuleCheck($m->timers['PlantSchemaTimer']['Interval']===0&&!str_contains($m->values['PlantSchema'],'class="running'),'different root never auto maps');
echo "OK: mocked module registration, timer, settings, scoped sources, reverse rotation, override and disable; no external writes\n";

schemaModuleCheck(!end($m->portalMessages)['fresh'],'root mismatch clears portal');
