import json, os, pathlib, statistics, subprocess, sys, time

base, out = [pathlib.Path(s).resolve() for s in sys.argv[1:]]
out.mkdir()
os.environ['XDEBUG_MODE'] = 'off'
php = ['php','-d','memory_limit=1G','-d','opcache.enable_cli=1','-d','opcache.jit=tracing','-d','opcache.jit_buffer_size=128M']
cli = base/'cli'
checks = cli/'docs/benchmarks/round9/hashes.json'
source = (cli/'tools/benchmark-cli.php').read_text()
# Keep the command, inputs, timer and all validation. Schedule one observation externally.
for old,new in [('foreach ($series as $name', '$series = [$argv[3] => $series[$argv[3]]];\nforeach ($series as $name'),('$i = 0; $i <= 10;', '$i = 1; $i <= 1;')]:
    assert source.count(old)==1
    source=source.replace(old,new)
driver=cli/'tools/paired.php'
with driver.open('x') as f: f.write(source)

def run(v,args):
    r=subprocess.run(php+args,cwd=base/v,capture_output=True)
    if r.stderr or r.returncode:
        (out/'error').write_bytes(r.stdout+r.stderr)
        raise RuntimeError((v,args,r.returncode,r.stderr))
    return r.stdout.decode()

probe=r'''require 'vendor/autoload.php'; $j=opcache_get_status(false)['jit'];
echo json_encode([PHP_VERSION,$j,realpath('models'),getenv('XDEBUG_MODE')]),PHP_EOL;
if(PHP_VERSION!=='8.4.28'||!$j['on']||$j['kind']!==5)exit(1);
$classes=[MinilmPhp\Model\MiniLM::class,MinilmPhp\Model\ModelLoader::class,MinilmPhp\Tensor\DenseKernel::class];
if($argv[1]==='cli')$classes[]=MinilmPhp\Cli\EmbeddingStream::class;
foreach($classes as $c){$p=(new ReflectionClass($c))->getFileName();echo $p,PHP_EOL;if(!str_starts_with($p,getcwd().'/src/'))exit(2);}'''
for v in ['r7','cli']:
    (out/(v+'.runtime')).write_text(run(v,['-r',probe,v]))
time.sleep(3)
sha='3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57'
with (out/'samples.jsonl').open('x',buffering=1) as log:
    for pair,order in [('C',['r7','cli']),('D',['cli','r7'])]:
        for task in ['startup','load','W1','W2','steady','W3']:
            for i in range(11):
                for v in order:
                    label=f'{pair}-{v}'
                    if task=='steady':
                        raw=run(v,['tools/benchmark-inference.php'])
                        (out/f'{label}-{i}.jsonl').write_text(raw)
                        rows=list(map(json.loads,raw.splitlines()))
                        assert len(rows)==10 and all(r[-1]==sha for r in rows)
                        row=[label+'-steady',statistics.median(r[0] for r in rows),7,1,sha]
                    else:
                        row=json.loads(run(v,[driver,label,checks,task]))
                        assert row[0]==label+'-'+task
                    if not i: row[0]='warmup-'+row[0]
                    print(json.dumps(row),file=log)
            print(pair,task,'complete',flush=True)
