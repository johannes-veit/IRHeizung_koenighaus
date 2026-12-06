<?php
require_once __DIR__.'/../KoenighausSmartDual/CommandQueue.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$q=KSD_CommandQueue::EmptyState();
for($i=0;$i<10000;$i++) {
    $q=KSD_CommandQueue::Put($q,'Setpoint',5+$i%26,'s'.$i,100+$i/1000);
    $q=KSD_CommandQueue::Put($q,'Power',$i%2===0,'p'.$i,100+$i/1000);
    $q=KSD_CommandQueue::Put($q,'FrostMode',$i%2===1,'f'.$i,100+$i/1000);
    check(count($q['pending'])===3,'Queue grew');
}
check($q['pending']['Setpoint']['value']===5+9999%26,'Wrong last setpoint');
check($q['pending']['Power']['value']===false,'Wrong last power');
$q=KSD_CommandQueue::Take($q,111,0);
check($q['active']['ident']==='FrostMode','Mode priority');
$e=$q['active'];$q=KSD_CommandQueue::Finish($q,$e,'ok');
$q=KSD_CommandQueue::Take($q,111,110);
check($q['active']['ident']==='Setpoint','Power cooldown');
$e=$q['active'];
$q=KSD_CommandQueue::Put($q,'Setpoint',25,'new',111.1);
check(KSD_CommandQueue::Superseded($q,$e),'Supersession not detected');
$q=KSD_CommandQueue::Finish($q,$e,'superseded');
check($q['pending']['Setpoint']['value']===25,'Newer command lost');
$q=KSD_CommandQueue::Take($q,111.2,110);
check($q['active']===null,'Quiet interval ignored');
$q=KSD_CommandQueue::Take($q,111.4,110);
check($q['active']['value']===25,'Latest command not taken');
$q=KSD_CommandQueue::Take($q,112.1,110);
check($q['results']['Setpoint']['status']==='error','Interrupted command repeated');
check($q['active']['ident']==='Power','Power not recovered');
$e=$q['active'];$q=KSD_CommandQueue::Finish($q,$e,'ok');
check(!$q['pending']&&$q['active']===null,'Queue not drained');
$q=KSD_CommandQueue::Put($q,'Power',true,'stale',120);
$q=KSD_CommandQueue::Take($q,136,0);
check(!$q['pending']&&$q['active']===null&&$q['results']['Power']['status']==='expired','Stale command executed');
foreach ([['Power',1],['Setpoint',31],['FrostMode','true'],['Unknown',true]] as [$id,$value]){
    try{KSD_CommandQueue::Put($q,$id,$value,'bad',140);}catch(InvalidArgumentException $e){continue;}
    throw new RuntimeException('Invalid command accepted');
}
$q=KSD_CommandQueue::Put($q,'FrostMode',false,'disable',140);
$q=KSD_CommandQueue::Take($q,170,0);
check($q['active']['ident']==='FrostMode'&&$q['active']['value']===false,'Local disable lost while busy');
$e=$q['active'];$q=KSD_CommandQueue::Finish($q,$e,'ok');
$q=KSD_CommandQueue::Put($q,'FrostMode',true,'staleenable',180);
$q=KSD_CommandQueue::Take($q,196,0);
check($q['active']===null&&$q['results']['FrostMode']['status']==='expired','Stale enable not expired');
echo "OK: 30000 mixed inputs, bounded mailbox, latest-wins, mode priority, cooldown, supersession, quiet window, interrupted worker, expiration, offline-disable priority and invalid input.\n";
