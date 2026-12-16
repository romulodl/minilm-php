from pathlib import Path
import os,sys,time,subprocess,json,statistics
base=Path(__file__).resolve().parent
mode=sys.argv[1]
out=base/'out'/mode
out.mkdir()
os.environ['XDEBUG_MODE']='off'
php=['php','-d','memory_limit=1G','-d','opcache.enable_cli=1','-d','opcache.jit=tracing','-d','opcache.jit_buffer_size=128M']
checks=base/'one/docs/benchmarks/round9/hashes.json'
def run(v,args):
    r=subprocess.run(php+args,cwd=base/v,capture_output=True)
    if r.stderr or r.returncode:
        with (out/'errors').open('ab') as e:e.write(r.stdout+r.stderr)
        raise RuntimeError((v,args,r.returncode,r.stderr))
    return r.stdout.decode()
probe=r'''require 'vendor/autoload.php'; $j=opcache_get_status(false)['jit'];
echo json_encode([PHP_VERSION,$j,realpath('models'),getenv('XDEBUG_MODE')]),PHP_EOL;
if(PHP_VERSION!=='8.4.28'||!$j['on']||$j['kind']!==5)exit(1);
$classes=[MinilmPhp\Model\MiniLM::class,MinilmPhp\Model\ModelLoader::class,MinilmPhp\Tensor\DenseKernel::class,MinilmPhp\Cli\EmbeddingStream::class];
if($argv[1]!=='one')$classes[]=MinilmPhp\Cli\WorkerPool::class;
foreach($classes as $c){$p=(new ReflectionClass($c))->getFileName();echo $p,PHP_EOL;if(!str_starts_with($p,getcwd().'/src/'))exit(2);}'''
for v in (['dynamic','fixed'] if mode=='schedule' else ['one','dynamic']):
    (out/(v+'.runtime')).write_text(run(v,['-r',probe,v]))
source=(base/'one/tools/benchmark-cli.php').read_text()
for old,new in [('foreach ($series as $name', '$series = [$argv[3] => $series[$argv[3]]];\nforeach ($series as $name'),('$i = 0; $i <= 10;', '$i = 1; $i <= 1;'),('$short = [',"if ((int)$argv[4]) array_push($embed, '--workers', $argv[4]);\n$short = [")]:
    assert source.count(old)==1
    source=source.replace(old,new)
driver=base/'one/tools'/('worker-'+mode+'.php')
with driver.open('x') as f:f.write(source)
time.sleep(3)
sha='3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57'
log=(out/'samples.jsonl').open('x',buffering=1)
def sample(label,v,n,task,i):
    if task=='steady':
        raw=run(v,['tools/benchmark-inference.php'])
        (out/f'{label}-{i}.jsonl').write_text(raw)
        rows=list(map(json.loads,raw.splitlines()))
        assert len(rows)==10 and all(r[-1]==sha for r in rows)
        row=[label+'-steady',statistics.median(r[0] for r in rows),7,1,sha]
    else:
        row=json.loads(run(v,[driver,label,checks,task,str(n)]))
        row[3]=n or 1
    if not i:row[0]='warmup-'+row[0]
    print(json.dumps(row),file=log)
if mode=='schedule':
    for i in range(11):
        for v in (['fixed','dynamic'] if i%2 else ['dynamic','fixed']):sample(v,v,8,'W3',i)
else:
    for pair in ['A','B']:
        for task in ['startup','load','steady','W1','W2','W3']:
            order=[('one',0)]+[('dynamic',n) for n in (range(1,11) if task.startswith('W') else [1])]
            if pair=='B':order.reverse()
            for i in range(11):
                for v,n in order:sample(f'{pair}-{n}',v,n,task,i)
            print(pair,task,flush=True)
