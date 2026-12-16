<?php
use MinilmPhp\Model\ModelLoader;
require 'vendor/autoload.php';
umask(0077);
$start=hrtime(true);
$dir=$argv[1];
if(is_dir($dir)||!mkdir($dir.'.new',0700)) throw new Exception('not fresh');
$model='models/all-minilm-l6-v2';
$l=ModelLoader::load($model,true);
$index=(require "$model/weights.php")['tensors'];
$meta=['version'=>1,'php'=>PHP_VERSION,'model'=>hash_file('sha256',"$model/weights.bin"),'index'=>hash_file('sha256',"$model/weights.php")];
$h=hash_init('sha256');$n=0;$bytes=0;$largest=0;
for($i=0;$i<6;$i++) foreach(['attention.self.query','attention.self.key','attention.self.value','attention.output.dense','intermediate.dense','output.dense'] as $stem){
    $name="encoder.layer.$i.$stem.weight";
    $entry=$index[$name];$offset=$entry['offset'];$p=$l->projectionBlocks($name);
    foreach($p->blocks as $g=>$m){
        if($p->offsets[$g]) continue;
        $file="$dir.new/$offset.php";
        $length=file_put_contents($file,"<?php\nreturn ".var_export($m->data,true).";\n");
        $bytes+=$length;$largest=max($largest,$length);
        $a=require $file;
        if($a!==$m->data || !array_is_list($a)||count($a)!==48) throw new Exception('representation');
        $raw='';
        for($k=0;$k<$m->cols;$k+=$p->cols) foreach($a as $row) $raw.=pack('g*',...array_slice($row,$k,$p->cols));
        if($raw!==file_get_contents("$model/weights.bin",false,null,$offset,strlen($raw))) throw new Exception('bits');
        hash_update($h,$raw);
        $meta['parts'][$offset]=[$name,$m->cols,hash_file('sha256',$file),$length];
        $offset+=strlen($raw);$n+=strlen($raw)/4;unset($a);
    }
    if($offset!==$entry['offset']+$entry['length']) throw new Exception('length');
}
$hash=hash_final($h);
if($hash!=='db15c65c649638790db8306aebdc865704ee8a2aaf4c1a16a5038aa88c7feabb') throw new Exception('projection');
$json=json_encode($meta,JSON_THROW_ON_ERROR);
file_put_contents("$dir.new/index.json",$json);rename("$dir.new",$dir);
echo json_encode([hash('sha256',$json),$hash,$n,count($meta['parts']),$bytes,$largest,strlen($json),(hrtime(true)-$start)/1e6,memory_get_peak_usage(),memory_get_peak_usage(true),getrusage()['ru_maxrss']]),"\n";
