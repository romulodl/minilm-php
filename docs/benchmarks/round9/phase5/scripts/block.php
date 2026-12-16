<?php
use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tensor\{Matrix,ProjectionBlocks};
require 'vendor/autoload.php';
[, $root,$mode]=$argv;
$file="$root/weights-array.php";
$dir='models/all-minilm-l6-v2';
$l=ModelLoader::load($dir);
$name='encoder.layer.0.intermediate.dense.weight';
$decode=new ReflectionMethod($l,'projectionBlock');
$offset=50042880; $size=1548288;
class_exists(Matrix::class);
function mem(){return [memory_get_usage(),memory_get_usage(true),memory_get_peak_usage(),memory_get_peak_usage(true),getrusage()['ru_maxrss'],opcache_get_status(false)['memory_usage']['used_memory']];}
function jit(){return opcache_get_status(false)['jit'];}
function rss(){return (int)shell_exec('ps -o rss= -p '.getmypid());}
$a=['mode'=>$mode,'php'=>PHP_VERSION,'source'=>(new ReflectionClass($l))->getFileName(),'before'=>mem(),'jit'=>jit(),'rss0'=>rss(),'checks'=>ini_get('opcache.file_cache_consistency_checks')];
$t=hrtime(true);
if ($mode==='require') {
    $data=require $file;
    $split=hrtime(true);
    $m=new Matrix($data,48,8064);
} else {
    $m=$decode->invoke($l,$offset,21,384);
}
$end=hrtime(true);
$a['ms']=($end-$t)/1e6;
$a['require']=isset($split)?($split-$t)/1e6:null;
$a['after']=mem(); $a['rss']=rss(); $a['jitAfter']=jit();
$a['cached']=is_file($file) && opcache_is_script_cached($file);
$t=hrtime(true); $copy=$m->data; $a['assignNs']=hrtime(true)-$t;
$t=hrtime(true); $p=new ProjectionBlocks([$m],384); $a['objectNs']=hrtime(true)-$t;
$a['owned']=mem();
if ($mode==='generate') {
    umask(0077);$t=hrtime(true);$fp=fopen($file,'x') ?: throw new Exception('exists');
    fwrite($fp,"<?php\nreturn ".var_export($copy,true).";\n"); fclose($fp);
    $a['generationMs']=(hrtime(true)-$t)/1e6;$a['generated']=mem();
    $a['file']=[filesize($file),hash_file('sha256',$file),ini_get('serialize_precision'),hash_file('sha256',"$dir/weights.bin")];
}
$copy[0][0]=42.; $a['cow']=mem();
$t=hrtime(true);$raw=file_get_contents("$dir/weights.bin",false,null,$offset,$size);$a['readMs']=(hrtime(true)-$t)/1e6;
$actual=$l->projectionBlocks($name);
if ($actual->blocks[0]->data!==$m->data || $m->shape()!==[48,8064] || !array_is_list($m->data) || count($m->data)!==48) throw new Exception('layout');
$bytes='';$h=hash_init('sha256');
foreach ($m->data as $i=>$row) {
    if (!array_is_list($row)||count($row)!==8064||pack('e*',...$row)!==pack('e*',...$actual->blocks[0]->data[$i])) throw new Exception('bits');
    hash_update($h,pack('e*',...$row));
}
for($s=0;$s<21;$s++) foreach($m->data as $row) $bytes.=pack('g*',...array_slice($row,$s*384,384));
if ($bytes!==$raw) throw new Exception('F32');
$a['hash']=[hash('sha256',$raw),hash_final($h),hash('sha256',$bytes)];
if($mode==='generate') {
    $pair=new ReflectionMethod($l,'decodePairs');$t=hrtime(true);
    for ($s=0;$s<48;$s++) {
        $stream='';for($j=$s*1536;$j<$size;$j+=48*1536) $stream.=substr($raw,$j,1536);
        $streams[]=$pair->invoke(null,$stream);
    }
    $a['reassembleDecodeMs']=(hrtime(true)-$t)/1e6;
    if ($streams!==$m->data) throw new Exception('streams');
}
echo json_encode($a,JSON_THROW_ON_ERROR),"\n";
