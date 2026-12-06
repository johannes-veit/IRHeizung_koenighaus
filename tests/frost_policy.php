<?php
require_once __DIR__ . '/../KoenighausSmartDual/FrostPolicy.php';
$cases = [[-5,false,true],[0,false,true],[1,false,true],[1,true,true],[2,false,false],[2,true,true],[3,false,false],[3,true,false],[4,true,false]];
foreach ($cases as [$temperature,$previous,$expected]) {
    if (KSD_FrostPolicy::Demand($temperature,$previous) !== $expected) {
        throw new RuntimeException('Hysterese-Test fehlgeschlagen.');
    }
}
$state=false;
foreach ([5,3,2,1,0,1,2,3,4,2,1,2,3] as $i=>$temperature) {
    $expected=[false,false,false,true,true,true,true,false,false,false,true,true,false][$i];
    $state=KSD_FrostPolicy::Demand($temperature,$state);
    if ($state!==$expected) throw new RuntimeException('Zyklus-Test fehlgeschlagen.');
}
foreach ([-31,81] as $invalid) {
    try { KSD_FrostPolicy::Demand($invalid,false); } catch (RuntimeException $e) { continue; }
    throw new RuntimeException('Ungueltige Temperatur nicht erkannt.');
}
echo "Frostschutz: 9 Einzeltests, 13 Zyklusschritte und 2 Plausibilitaetstests OK.\n";
