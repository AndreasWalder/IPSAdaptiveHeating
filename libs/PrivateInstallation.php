<?php
declare(strict_types=1);

/** Optional local data. Never obtained from the network and never serialized to public fixtures. */
final class IPSAHPrivateInstallation
{
    public static function read(string $json=''): array
    {
        if(trim($json)==='') {
            $path=__DIR__.'/../config/Anlagenkonfiguration.private.json';
            if(!is_file($path))return [];
            if(filesize($path)>2000000)throw new RuntimeException('Private Anlagenkonfiguration zu groß.');
            $json=(string)file_get_contents($path);
        }
        if(strlen($json)>2000000)throw new RuntimeException('Private Anlagenkonfiguration zu groß.');
        $data=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($data)||array_is_list($data)||!is_int($data['RootID']??null)||$data['RootID']<=1)
            throw new RuntimeException('Private Anlagenkonfiguration: Heizungs-Elternobjekt fehlt oder ungültig.');
        foreach(['PlantKnowledge','PlantVisualization','InstallationEvidence','PlantDetails','HeatTopology','ControlSnapshot'] as $name)
            if(isset($data[$name])&&!is_array($data[$name]))throw new RuntimeException('Private Anlagenkonfiguration: '.$name.' ungültig.');
        return $data;
    }
    public static function scoped(int $root,array $data): array
    { return $root>1&&$root===($data['RootID']??0)?$data:[]; }
}
