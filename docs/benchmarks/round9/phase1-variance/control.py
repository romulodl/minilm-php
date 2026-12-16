"""Diagnostic only. One warmup process, then 20 identical R7 processes.
Compare blocks 1..10 vs 11..20 and odd vs even on those same processes.
Use each process's median of ten warm samples. Evidence for a schedule
correction requires a >2% slower block (either direction) and <=2% spread
between interleaved medians. No retries. Do not score this as Phase 1.
"""
from pathlib import Path
import os, json, subprocess, sys, time, statistics

root = Path(sys.argv[1]).resolve()
out = Path(sys.argv[2]).resolve()
out.mkdir()
os.environ['XDEBUG_MODE'] = 'off'
php = ['php','-d','memory_limit=1G','-d','opcache.enable_cli=1','-d','opcache.jit=tracing','-d','opcache.jit_buffer_size=128M']
def run(args, name):
    with (out/name).open('xb') as f, (out/'stderr').open('ab') as err:
        subprocess.run(php+args,cwd=root,check=True,stdout=f,stderr=err)
    assert not (out/'stderr').stat().st_size
    return (out/name).read_text()
run(['-r',r'''require 'vendor/autoload.php'; $j=opcache_get_status(false)['jit']; echo json_encode([PHP_VERSION,$j,realpath('models')]),PHP_EOL;
if(PHP_VERSION!=='8.4.28'||!$j['on']||$j['kind']!==5)exit(1);
foreach([MinilmPhp\Model\MiniLM::class,MinilmPhp\Model\ModelLoader::class,MinilmPhp\Tensor\DenseKernel::class] as $c){$p=(new ReflectionClass($c))->getFileName();echo $p,PHP_EOL;if(!str_starts_with($p,getcwd().'/src/'))exit(2);}'''],'runtime')
time.sleep(3)
a=[]
for i in range(21):
    start=time.time()
    rows=list(map(json.loads,run(['tools/benchmark-inference.php'],f'{i:02}.jsonl').splitlines()))
    assert len(rows)==10 and all(r[-1]=='3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57' for r in rows)
    m=statistics.median(r[0] for r in rows)
    print(i,start,m,flush=True)
    if i:a.append(m)
for label,x,y in [('blocked',a[:10],a[10:]),('interleaved',a[::2],a[1::2])]:
    u,v=map(statistics.median,[x,y]);print(label,u,v,100*(max(u,v)/min(u,v)-1))
