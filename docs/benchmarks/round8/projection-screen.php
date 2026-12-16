<?php
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\DenseKernel;
require 'vendor/autoload.php';
$m=MinilmPhp\Model\ModelLoader::load('models/all-minilm-l6-v2');
$ctx=hash_init('sha256');
foreach(['attention.self.query','intermediate.dense','output.dense'] as $d=>$stem){
 $p='encoder.layer.0.'.$stem;
 $b=$m->vector($p.'.bias');$w=method_exists($m,'packed')?$m->packed($p.'.weight'):$m->projection($p.'.weight');
 if(method_exists($m,'projectionBlocks')) $w=$m->projectionBlocks($p.'.weight');
 foreach([9,6] as $n){
 $x=$m->rowsMatrix('embeddings.word_embeddings.weight',range(200,199+$n));
 if($d==2)$x=new Matrix(array_map(fn($row)=>array_merge($row,$row,$row,$row),$x->data),$n,1536);
 $t=[];for($i=0;$i<21;$i++){$a=hrtime(true);$r=$w instanceof MinilmPhp\Tensor\ProjectionBlocks ? DenseKernel::project($x,$w,$b) : DenseKernel::multiply($x,$w,$b);if($i>0)$t[]=(hrtime(true)-$a)/1e6;}
 sort($t);echo "$d $n (($t[9]+$t[10])/2)\n";hash_update($ctx,serialize($r));
 }
}
echo hash_final($ctx),"\n";
