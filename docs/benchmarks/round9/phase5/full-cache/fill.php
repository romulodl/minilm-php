<?php
umask(0077);
[, $root,$digest]=$argv;
$dir="$root/v1";$cache="$root/full";
$json=file_get_contents("$dir/index.json");
if(hash('sha256',$json)!==$digest||!mkdir($cache,0700)) throw new Exception('identity');
$start=hrtime(true);$total=0;
foreach(json_decode($json,true)['parts'] as $offset=>$part){
    $path="$dir/$offset.php";
    if(hash_file('sha256',$path)!==$part[2]) throw new Exception('integrity');
    $cmd=[PHP_BINARY,'-d','memory_limit=1G','-d','opcache.enable_cli=1','-d','opcache.jit=off','-d','opcache.jit_buffer_size=128M','-d',"opcache.file_cache=$cache",'-r','$a=require $argv[1];echo json_encode([opcache_is_script_cached($argv[1]),memory_get_peak_usage(),getrusage()["ru_maxrss"]]);',$path];
    $t=hrtime(true);$p=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);$exit=proc_close($p);$ms=(hrtime(true)-$t)/1e6;
    $bins=glob("$cache/*$path.bin"); if($exit||$err||count($bins)!==1)throw new Exception($err);
    $total+=$size=filesize($bins[0]);echo json_encode([$offset,$ms,$size,$bins[0],$exit,$err,json_decode($out)]),"\n";
}
echo json_encode(['total',(hrtime(true)-$start)/1e6,$total]),"\n";
