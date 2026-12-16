<?php
umask(0077);
$d = realpath($argv[1]);
$task = $argv[2];
$php = PHP_BINARY;
chdir("$d/base");
$dir = dirname(__DIR__);
$log = fopen("$dir/$task.jsonl", 'x') ?: throw new Exception('exists');
function record($a) { global $log; fwrite($log,json_encode($a,JSON_THROW_ON_ERROR)."\n"); fflush($log); }
function run($args,$input='',$extra=[]) {
    global $php,$cache,$checks;
    $cmd=[$php,'-d','memory_limit=1G','-d','opcache.enable_cli=1','-d','opcache.jit=tracing','-d','opcache.jit_buffer_size=128M','-d',"opcache.file_cache=$cache",...($checks ? [] : ['-d','opcache.file_cache_consistency_checks=0']),...$extra,...$args];
    $io=[['pipe','r'],['pipe','w'],['pipe','w']];
    $start=hrtime(true);
    $p=proc_open($cmd,$io,$pipes);
    if ($input!=='') fwrite($pipes[0],$input);
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]); fclose($pipes[2]); $exit=proc_close($p);
    $ms=(hrtime(true)-$start)/1e6;
    $row=[$ms,hash('sha256',$out),$exit,$err];
    if (($exit || ($err && !str_starts_with($err,'Warning: JIT off or status unavailable.')))  && !in_array($GLOBALS['task'],['fallback','probe'])) {record([$cmd,$row,$out]);throw new Exception($err);}
    return [$row,$out];
}
function inventory($cache) {
    $a=[]; foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cache,FilesystemIterator::SKIP_DOTS)) as $f) $a[substr($f,strlen($cache))]=[$f->getSize(),stat($f)['blocks']*512,$f->getMTime(),$f->getATime()];
    return $a;
}
function config($cache) {
    [, $json]=run(['-r','echo json_encode([PHP_BINARY,PHP_VERSION,php_ini_loaded_file(),php_ini_scanned_files(),get_loaded_extensions(),getenv("XDEBUG_MODE"),ini_get("memory_limit"),array_filter(ini_get_all(null,false),fn($k)=>str_starts_with($k,"opcache."),ARRAY_FILTER_USE_KEY),opcache_get_configuration(),opcache_get_status(false),php_uname()]);']);
    $r=json_decode($json,true,512,JSON_THROW_ON_ERROR); $j=$r[9]['jit'];
    record(['config',$GLOBALS['label'],$GLOBALS['side'],$cache,$r]);
    if (!$j['enabled'] || !$j['on'] || $j['kind']!==5 || $r[6]!=='1G' || $r[5]!=='off' || (string)$r[8]['directives']['opcache.file_cache']!==$cache) throw new Exception('runtime');
}
$checks=true;$cache='';$cli=['bin/minilm-embed'];
$src=file_get_contents('tools/benchmark-cli.php');
preg_match_all("/'([^']+)'/",explode('];',explode('$short = [',$src)[1])[0],$matches);
$texts=array_map(fn($s)=>"$s\n",$matches[1]);
if(count($texts)!=7) throw new Exception('texts');
if (in_array($task,['probe','fallback','diag'])) {require __DIR__.'/diagnostics.php';exit;}
$block=str_starts_with($task,'block');
foreach (in_array($task,['block85','blockOff','block85Off'])?['A']:['A','B'] as $label) {
    $checks=!str_ends_with($task,'Off'); $order=$label==='A'?[0,1]:[1,0];
    $path="$d/$task$label";
    if ($task!=='controls' && (!mkdir($path,0700) || !is_writable($path) || inventory($path))) throw new Exception('cache');
    foreach ([0,1] as $side) { $cache=$side && $task!=='controls'?$path:'';config($cache); }
    for ($i=$task==='controls'?0:-1;$i<=10;$i++) {
        $bytes=['','']; $times=[0,0];
        foreach ($block || $task==='steady'?['']:$texts as $k=>$text) foreach ($i<0?[1]:$order as $side) {
            $cache=$side && $task!=='controls'?$path:'';
            if ($block) chdir($d.($side?'/candidate':'/base'));
            $args=$block?[__DIR__.'/block.php',$d,$side?'require':'decode']:($task==='steady'?['tools/benchmark-inference.php']:$cli);
            if ($block && $i<0) $args=['-r','$t=hrtime(true);$v=require $argv[1]; $ms=(hrtime(true)-$t)/1e6;echo json_encode([$ms,memory_get_peak_usage(),getrusage()["ru_maxrss"],hash("sha256",serialize($v)),opcache_is_script_cached($argv[1])]);',"$d/weights-array.php"];
            [$row,$out]=run($args,$text,$i<0?['-d','opcache.jit=off']:[]); $times[$side]+=$row[0];$bytes[$side].=$out;
            $detail=$block?json_decode($out,true,512,JSON_THROW_ON_ERROR):($task==='steady'?array_map(fn($s)=>json_decode($s,true),explode("\n",trim($out))):null);
            record(['process',$label,$i,$side,$k,$row,$detail]);
        }
        foreach ($i<0?[1]:$order as $side) {
            $hash=hash('sha256',$bytes[$side]); record(['sum',$label,$i,$side,$times[$side],$hash]);
            if (!$block && $task!=='steady' && $hash!=='cabac72fb4bca83bd6121f8ae76d797321f4e991b033668041e3af204766c118') throw new Exception('hash');
        }
        if ($i<0) {
            if (!$block) record(['kernels',$label,run(['-r','foreach(glob("src/Tensor/Dense*Kernel.php") as $f) if(!opcache_is_script_cached($f)) opcache_compile_file($f);'],'',['-d','opcache.jit=off'])]);
            $files=inventory($path);
            if (!array_filter(array_keys($files),fn($s)=>str_ends_with($s,$block?'/weights-array.php.bin':'/DenseKernel.php.bin'))) throw new Exception('empty fill');
        }
        if ($task!=='controls' && in_array($i,[-1,10])) record(['files',$label,$i,inventory($path)]);
    }
}
