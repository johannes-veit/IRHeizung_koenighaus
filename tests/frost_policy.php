<?php
require_once __DIR__ . '/../KoenighausSmartDual/FrostPolicy.php';
$cases = [
    [-5,false,23,false,0,false,'start'],
    [0,false,23,false,0,false,'start'],
    [1,false,23,false,0,false,'start'],
    [2,false,23,false,0,false,'none'],
    [3,false,23,false,0,false,'none'],
    [1,true,23,false,0,false,'none'],
    [2,true,23,false,0,false,'none'],
    [3,true,23,false,0,false,'none'],
    [20,true,23,false,0,false,'none'],
    [1,true,23,true,23,true,'none'],
    [2,true,23,true,23,true,'none'],
    [3,true,23,true,23,true,'stop'],
    [4,true,23,true,23,true,'stop'],
    [2,false,23,true,23,false,'none'],
    [1,false,23,true,23,false,'start'],
    [3,false,23,true,23,false,'none'],
    [1,true,24,true,23,false,'none'],
    [3,true,24,true,23,false,'none'],
    [3,true,5,false,0,false,'none'],
    [3,true,30,false,0,false,'none'],
];
foreach ($cases as [$t,$power,$setpoint,$owned,$ownedSetpoint,$expectedOwned,$command]) {
    $actual = KSD_FrostPolicy::Plan($t,$power,$setpoint,$owned,$ownedSetpoint);
    if ($actual !== ['owned'=>$expectedOwned,'command'=>$command]) throw new RuntimeException('Einzeltest fehlgeschlagen: '.json_encode($actual));
}
$power=false; $owned=false; $setpoint=23;
$expected=['none','none','start','none','none','stop','none','start','none','stop'];
foreach ([5,2,1,0,2,3,2,1,2,3] as $i=>$t) {
    $plan=KSD_FrostPolicy::Plan($t,$power,$setpoint,$owned,$setpoint);
    if ($plan['command']!==$expected[$i]) throw new RuntimeException('Zyklus fehlgeschlagen.');
    $owned=$plan['owned'];
    if ($plan['command']==='start') {$power=true;$owned=true;}
    if ($plan['command']==='stop') {$power=false;$owned=false;}
}
$power=true;$owned=false;
foreach ([1,2,3,4,23] as $t) {
    if (KSD_FrostPolicy::Plan($t,$power,$setpoint,$owned,0)['command']!=='none') throw new RuntimeException('Manueller Heizbetrieb gestoert.');
}
foreach ([-31,81] as $t) {
    try { KSD_FrostPolicy::Plan($t,false,23,false,0); } catch (RuntimeException $e) { continue; }
    throw new RuntimeException('Ungueltige Temperatur nicht erkannt.');
}
echo "Frostschutz: 20 Einzeltests, 10 Zyklusschritte, 5 manuelle Schritte und 2 Plausibilitaetstests OK.\n";
