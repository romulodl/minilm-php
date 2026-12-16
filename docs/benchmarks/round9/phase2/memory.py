from pathlib import Path
import hashlib,json,os,shutil,signal,subprocess as sp,threading,time
base=Path(__file__).resolve().parent
out=base/'out/memory';out.mkdir()
root=base/'diagnostic'
shutil.copytree(base/'dynamic',root,symlinks=True,ignore=shutil.ignore_patterns('vendor'))
os.environ['XDEBUG_MODE']='off'
sp.run(['composer','dump-autoload'],cwd=root,check=True)
php=['php','-d','memory_limit=1G','-d','opcache.enable_cli=1','-d','opcache.jit=tracing','-d','opcache.jit_buffer_size=128M']
f=root/'src/Cli/WorkerPool.php'
s=f.read_text().replace('    public function run(','''    private static function probe(string $label, int $elapsed = 0): void
    {
        $j = opcache_get_status(false)['jit'];
        $loaded = array_values(preg_grep('/Dense.*Kernel.php/', get_included_files()));
        file_put_contents(getenv('DEST') . '/' . getmypid() . '.jsonl', json_encode([$label,$elapsed,$j,$loaded])."\\n", FILE_APPEND);
    }

    public function run(''').replace("$model->embed('Hello!');", "self::probe('loaded'); posix_kill(getmypid(), SIGSTOP); $model->embed('Hello!'); self::probe('short');").replace('pcntl_async_signals(true);',"self::probe('warm-'.$model->tokenizer()->encode(str_repeat('the ',62))->length()); posix_kill(getmypid(), SIGSTOP); pcntl_async_signals(true);").replace('while (($line = fgets($socket))',"self::probe('inherited'); $n=0; while (($line = fgets($socket))").replace('$bytes = EmbeddingStream::record', '$start = hrtime(true); $bytes = EmbeddingStream::record').replace("$frame = pack", "if (++$n <= 5 || $n % 25 === 0) self::probe((string)$n,hrtime(true)-$start); $frame = pack").replace('self::serve($child, $model, $jsonl, $binary);',"self::serve($child, $model, $jsonl, $binary); self::probe('end');").replace('$this->dispatch($count);',"$this->dispatch($count); self::probe('parent-end');")
f.write_text(s)
corpus=(root/'docs/benchmarks/round9/corpus.txt').read_bytes()
time.sleep(3)
for n in range(1,11):
    folder=out/str(n);folder.mkdir();os.environ['DEST']=str(folder)
    def capture(name,*args):
        (folder/name).write_bytes(sp.check_output(args,timeout=20))
    with (folder/'stderr').open('wb') as err:
        p=sp.Popen(php+['bin/minilm-embed','--workers',str(n)],cwd=root,stdin=sp.PIPE,stdout=sp.PIPE,stderr=err,start_new_session=True)
        pid=str(p.pid)
        try:
            if n>1:
                for stage in ('loaded','warm'):
                    assert os.WIFSTOPPED(os.waitpid(p.pid,os.WUNTRACED)[1])
                    capture(stage,'ps','-o','pid,rss,command','-p',pid)
                    if n==10:capture(stage+'.map','vmmap','-w',pid)
                    p.send_signal(signal.SIGCONT)
            for cycle in range(1,1+(5 if n==10 else 1)):
                def send():
                    p.stdin.write(corpus);p.stdin.flush()
                t=threading.Thread(target=send);t.start()
                h=hashlib.sha256()
                for i in range(1000):
                    line=p.stdout.readline();assert line;h.update(line)
                t.join()
                with (folder/'hashes').open('a') as log:print(h.hexdigest(),file=log)
                assert h.hexdigest()=='0e3b05785bbfaf5187117bb9818aac0e3dcd3f71fb9d3687c01ced7e8f9da539'
                ids=[pid]+(sp.check_output(['pgrep','-P',pid]).decode().split() if n>1 else [])
                assert len(ids)==(n+1 if n>1 else 1)
                tag=str(cycle)
                capture(tag+'.rss','ps','-o','pid,ppid,rss','-p',','.join(ids))
                capture(tag+'.top','top','-l','1','-r','-stats','pid,mem,rprvt,cow',*[x for i in ids for x in ['-pid',i]])
                capture(tag+'.foot','footprint','-f','bytes',*ids)
                if n==10 and cycle==5:
                    for i in ids[:3]:capture(i+'.map','vmmap','-w',i)
                print(n,cycle,ids,flush=True)
            p.stdin.close();assert not p.stdout.read() and p.wait(timeout=10)==0
        finally:
            if p.poll() is None:
                p.send_signal(signal.SIGCONT);p.terminate();p.wait(timeout=10)
