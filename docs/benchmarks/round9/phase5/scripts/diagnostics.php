<?php
// Called by run.php. Diagnostic samples only, never used for gates.
if ($task==='fallback') {
    mkdir("$d/readonly",0500);
    foreach (['opcache.enable_cli=0','opcache.jit=off','opcache.restrict_api=/nonmatching-private-path','disable_functions=opcache_get_status','opcache.file_cache=',"opcache.file_cache=$d/missing","opcache.file_cache=$d/readonly",'disable_functions=pcntl_fork'] as $option) {
        [$row,$out]=run($cli,$texts[0],['-d',$option]);record([$option,$row,substr($out,0,100)]);
    }
    foreach ([['',[]],[$texts[0],['--workers','1']],["Café 🚲\n東京\n",[]],["\"a\\nb\"\n\"\"\n",['--jsonl','--binary']],["null\n",['--jsonl']],["a\n\xff\n",[]],["a\nb\n",['--workers','2','--binary']]] as [$in,$args]) {
        foreach (['',"$d/warmA"] as $cache) {
            [$row]=run([...$cli,...$args],$in);record([$args,base64_encode($in),$cache,$row]);
        }
    }
    exit;
}
if ($task==='probe') {
    $cache="$d/change";mkdir($cache,0700);
    foreach(['one','two'] as $name) {
        file_put_contents("$d/$name.php","<?php return '$name';");
    }
    sleep(3);
    foreach(['one','one','two','one'] as $i=>$name) {
        if($i===3){file_put_contents("$d/one.php","<?php return 'new';");sleep(3);}
        record([$i,run(['-r','echo require $argv[1];',"$d/$name.php"],'',['-d','opcache.log_verbosity_level=4','-d','opcache.jit='.($i===0?'off':'tracing')]),inventory($cache)]);
    }
    exit;
}
$auto='require "vendor/autoload.php";';
$load='$m=MinilmPhp\\Model\\MiniLM::load("models/all-minilm-l6-v2");';
$tests=['empty'=>'','composer'=>$auto,'classes'=>$auto.'foreach(["Model/MiniLM","Model/ModelLoader","Cli/EmbeddingStream","Layers/Encoder","Layers/Attention","Layers/FeedForward","Tensor/Matrix"] as $c) require "src/$c.php";','load'=>$auto.$load,'embed'=>$auto.$load.'for($i=0;$i<3;$i++){ $a=hrtime(true);$v=$m->embed("Hello!");$r[]=[(hrtime(true)-$a)/1e6,opcache_get_status(false)["jit"],hash("sha256",serialize($v))];}'];
foreach(glob('src/Tensor/Dense*Kernel.php') as $file) $tests[basename($file)]='require "'.$file.'";';
$tests['W2']='';
foreach($tests as $name=>$code){
    $path="$d/diag-$name";mkdir($path,0700);
    $args=$name==='W2'?$cli:['-r',$name==='empty'?'':'$r=[];$t=hrtime(true);'.$code.'echo json_encode([(hrtime(true)-$t)/1e6,$r,opcache_get_status(false)["jit"],get_included_files()]);'];
    $input=$name==='W2'?implode('',$texts):'';
    for($i=-1;$i<($name==='W2'?2:5);$i++) foreach($i<0?[1]:[0,1] as $side){
        $cache=$side?$path:'';
        [$row,$out]=run($args,$input,$i<0?['-d','opcache.jit=off']:[]);
        record([$name,$i,$side,$row,$name==='W2'?null:json_decode($out,true),$i<0?inventory($cache):null]);
    }
}
