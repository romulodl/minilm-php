import os, signal, subprocess as sp, time, sys
os.environ['XDEBUG_MODE']='off'
php=['php','-d','memory_limit=1G','-d','opcache.enable_cli=1','-d','opcache.jit=tracing','-d','opcache.jit_buffer_size=128M']
for case in ('interrupt','terminate','kill-child','broken-pipe','backpressure'):
    p=sp.Popen(php+['bin/minilm-embed','--workers','2'],stdin=sp.PIPE,stdout=sp.PIPE,stderr=sp.PIPE,start_new_session=True)
    try:
        ids=[]
        for _ in range(200):
            ids=sp.run(['pgrep','-P',str(p.pid)],capture_output=True).stdout.split()
            if len(ids)==2:break
            time.sleep(.05)
        assert len(ids)==2
        if case=='kill-child':
            p.stdin.write(b'the '*300+b'\n'*2);p.stdin.flush();time.sleep(.05)
            os.kill(int(ids[0]),signal.SIGKILL)
        elif case=='broken-pipe':
            p.stdout.close(); p.stdin.write(b'hello\n');p.stdin.flush()
        elif case=='backpressure':
            os.set_blocking(p.stdin.fileno(),False)
            payload=(b'hello'+b' '*1018+b'\n')*4096
            sent=0
            for _ in range(150):
                try:sent+=os.write(p.stdin.fileno(),payload[sent:sent+16384])
                except BlockingIOError:pass
                time.sleep(.01)
            print('input accepted with stdout stalled',sent,flush=True)
            assert 0<sent<1024*1024
            p.terminate()
        else:
            p.send_signal(signal.SIGINT if case=='interrupt' else signal.SIGTERM)
        assert p.wait(timeout=8)!=0
        msg=p.stderr.read();print(case,p.returncode,ids,msg,flush=True)
        assert (b'line ' if case in ('kill-child','broken-pipe') else b'signal') in msg
        for pid in ids:
            try:os.kill(int(pid),0)
            except ProcessLookupError:continue
            raise AssertionError('unreaped child')
    finally:
        if p.poll() is None:
            p.terminate()
            try:p.wait(timeout=3)
            except sp.TimeoutExpired:os.killpg(p.pid,signal.SIGKILL);p.wait()
