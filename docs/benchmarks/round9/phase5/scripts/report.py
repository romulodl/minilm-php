"""Recompute from retained samples: python3 scripts/report.py. Do not use -O."""
import json, math, statistics as st
from pathlib import Path

if not __debug__:
    raise RuntimeError('assertions required')
p = Path(__file__).resolve().parents[1]
med = st.median
seven = '3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57'
cli = 'cabac72fb4bca83bd6121f8ae76d797321f4e991b033668041e3af204766c118'
blockhash = json.loads((p/'generate.json').read_text())['hash']
assert blockhash[0] == blockhash[2] == '7f2ac3d36ef2fb3e482bbfca698d23ceb19eab07e799e4343a984ddfc5b9e959'
def rows(name):
    return [x if name=='full-cache/check.jsonl' and x==hashes[0] else json.loads(x) for x in (p/name).read_text().splitlines()]
def jit(j):
    assert j['on'] and j['enabled'] and j['kind']==5 and j['buffer_size']>130000000

def stats(a):
    return [med(a),sorted(a)[math.ceil(.95*len(a))-1]]

def verdict(b): return 'PASS' if b else 'INCOMPLETE'
threshold=0
hashes={}
results={}
for task in ['controls','source','warm','block','blockOff','block85','block85Off']:
    block=task.startswith('block')
    checks=not task.endswith('Off')
    labels='AB' if not block or task=='block' else 'A'
    version='8.5.13' if '85' in task else '8.4.28'
    r=iter(rows(task+'.jsonl'))
    for label in labels:
        order=[0,1] if label=='A' else [1,0]
        print(task,label)
        for side in [0,1]:
            tag,l,b,path,c=next(r)
            assert (tag,l,b)==('config',label,side) and c[1]==version and c[5:7]==['off','1G']
            assert bool(path)==bool(side and task!='controls') and c[7]['opcache.file_cache']==path
            assert c[7]['opcache.file_cache_consistency_checks']==str(int(checks))
            assert c[7]['opcache.validate_timestamps']=='1' and c[7]['opcache.file_cache_only']=='0'
            assert c[7]['opcache.enable_cli']=='1' and c[7]['opcache.jit']=='tracing'
            jit(c[9]['jit'])
        series=[[],[]];walls=[[],[]];details=[[],[]]
        for i in range(0 if task=='controls' else -1,11):
            sides=[1] if i<0 else order
            totals=[0,0]
            for k in range(1 if block else 7):
                for side in sides:
                    x=next(r);assert x[:5]==['process',label,i,side,k]
                    ms,h,exitcode,err=x[5];a=x[6];assert exitcode==0 and (not err or i<0)
                    totals[side]+=ms
                    if not block:
                        assert hashes.setdefault(k,h)==h
                    elif i<0:
                        assert a[4] and a[3]==(p/('fill85' if '85' in task else 'fill84')).read_text()
                        print('fill require/peak/RSS',a[:3])
                    else:
                        assert a['hash']==blockhash and a['php']==version and a['checks']==str(int(checks))
                        assert a['cached']==bool(side) and ('/candidate/' if side else '/base/') in a['source']
                        jit(a['jit']);jit(a['jitAfter'])
                        if i>0:details[side].append(a)
            for side in sides:
                x=next(r);assert x[:4]==['sum',label,i,side] and abs(x[4]-totals[side])<1e-7
                if not block:assert x[5]==cli
                if i>0:
                    walls[side].append(x[4]);series[side].append(details[side][-1]['ms'] if block else x[4])
            if i==-1:
                print('fill wall',totals[1])
                if task=='warm':
                    x=next(r);assert x[:2]==['kernels',label] and x[2][0][2:]==[0,''];print('kernel fill',x[2][0][0])
            if i==0: print('warmup',totals)
            if task!='controls' and i in (-1,10):
                x=next(r);assert x[:3]==['files',label,i];files=x[3]
                if task=='source':assert files==[]
                else:
                    assert any(f.endswith('weights-array.php.bin' if block else 'DenseKernel.php.bin') for f in files)
                    print('files/logical/allocated',len(files),*[sum(v[k] for v in files.values()) for k in [0,1]])
        x,y=series;assert len(x)==len(y)==10
        u,v=med(x),med(y);ratio=v/u
        print('ms median/p95',stats(x),stats(y),'saved',u-v,'ratio',ratio,'speedup',1/ratio,'improvement%',100*(1-ratio),'regression%',100*(ratio-1))
        if block:
            print('wall median/p95',*map(stats,walls))
            results[task,label]=(v,med(walls[1]))
            for group in details:
                print('after live/reserved/peaks/peakRSS/opcache',*[med(col) for col in zip(*(a['after'] for a in group))], 'delta live',med(a['after'][0]-a['before'][0] for a in group),'RSS KiB',med(a['rss'] for a in group),'assign/object ns',med(a['assignNs'] for a in group),med(a['objectNs'] for a in group))
            if task=='block':print('B6' if label=='A' else 'B7',verdict(ratio<=.70))
        else:
            d=[a-b for a,b in zip(x,y)];m=med(d);mad=med(abs(z-m) for z in d)
            print('texts/s',7000/u,7000/v,'paired',d,'median/MAD/relative MAD%/wins',m,mad,100*mad/u,sum(z>0 for z in d))
            if task=='controls':threshold=max(threshold,abs(u-v),abs(m)+1.96*1.253*1.4826*mad/math.sqrt(10))
            elif task=='warm':print('A5' if label=='A' else 'A6',verdict(min(u-v,m)>threshold))
            else: print('INCOMPLETE: no artifacts')
    assert list(r)==[]
    if task=='controls':
        print('threshold',threshold);assert math.isclose(threshold,float((p/'threshold').read_text().split()[0]),abs_tol=1e-9)
for name in ['block','block85']:
    for key,x,y in zip(['inner','wall'],results[name,'A'],results[name+'Off','A']):print(name,key,'checks off saved ms/%',x-y,100*(1-y/x))
for f in ['handoff/inference.log','full-cache/enabled.inference','full-cache/disabled.inference','full-cache/unavailable.inference']:
    r=rows(f);assert len(r)==10 and all(a[-1]==seven for a in r);print(f,stats([a[0] for a in r]),r[0][1],max(a[2] for a in r))
r=rows('steady.jsonl');print('A9 INCOMPLETE: interrupted, records',len(r))
for a in r:
    if a[0]=='process':
        assert len(a[6])==10 and all(v[-1]==seven for v in a[6]);print('steady process',a[2:4],med(v[0] for v in a[6]))
r=rows('diag.jsonl');assert len(r)==93
for name in sorted(set(a[0] for a in r)):
    for side in [0,1]:
        g=[a for a in r if a[0]==name and a[2]==side and a[1]>=0];assert len(g)==(2 if name=='W2' else 5)
        if name=='W2':assert all(a[3][1]==cli for a in g)
        print(name,side,'wall',med(a[3][0] for a in g),'inner',med(a[4][0] for a in g) if g[0][4] else '-',*[med(a[4][1][i][0] for a in g) for i in range(3 if name=='embed' else 0)])
r=rows('fallback.jsonl');assert len(r)==22 and all(a[1][1]==hashes[0] and not a[1][2] for a in r[:8])
for i in range(8,22,2):assert r[i][3][1:]==r[i+1][3][1:]
fill=rows('full-cache/fill.jsonl');assert len(fill)==61 and sum(a[2] for a in fill[:-1])==fill[-1][2]
print('Full capacity INCOMPLETE',[(a[10],a[8]['free_memory']) for a in rows('full-cache/check.jsonl') if isinstance(a,list) and a[0]=='projected'])
