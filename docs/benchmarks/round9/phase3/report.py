import json, statistics as s
from pathlib import Path
root = Path(__file__).resolve().parent
def read(name):
    return list(map(json.loads, (root / (name+'.jsonl')).read_text().splitlines()))
def digest(rows):
    return [(r['sha'], r['binary']) for r in rows]
ref = read('probe')[-1]['sha']
print('rank A',ref)
for pair in 'AB':
    times, steady = [], []
    for v in ('base','new'):
        name = pair+'-'+v
        rows = read(name)
        assert len(rows)==12 and all(r['sha']==ref for r in rows)
        assert rows[1]['before']==0 and rows[1]['calls']==2001
        for r in rows:
            assert r['after']==1000 and r['calls']==r['miss']+r['qm'] and r['hits']+r['miss']==2000 and r['qh']+r['qm']==1
        repeat = rows[2:]
        if v=='new': assert min(r['hits'] for r in repeat)>=999
        t=[r['ms'] for r in repeat]
        times.append(s.median(t))
        print(name,'cold/median/p95/docs per second',rows[1]['ms'],times[-1],max(t),2000000/times[-1])
        print('doc hit/miss, query hit/miss, calls',[(r['hits'],r['miss'],r['qh'],r['qm'],r['calls']) for r in repeat])
        print('cold live/result/released/peak',*[rows[1][k] for k in ['live','withResult','released','peak']], 'max repeat peak', max(r['peak'] for r in repeat))
        med=[]
        for i in range(11):
            raw=read(name+'-steady-'+str(i))
            assert len(raw)==10 and all(r[6]=='3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57' for r in raw)
            med.append(s.median(r[0] for r in raw))
        steady.append(s.median(med[1:]))
        print('steady median/p95',steady[-1],max(med[1:]))
    print('speedup',times[0]/times[1],'steady ratio',steady[1]/steady[0])
    assert steady[1]<=steady[0]*1.02
for v in ('control','all','half','rotate'):
    rows=read(v)
    assert digest(rows)==digest(read('control'))
    assert all(r['after']<=r['capacity'] and r['calls']==r['miss']+r['qm'] for r in rows)
    tail=[r for r in rows if r['label']=='W10' and 100<=r['i']<1000]
    print(v,'retained range, peak',min(r['released'] for r in tail),max(r['released'] for r in tail),max(r['peak'] for r in tail))
    for label in ['W1hot','W2','W4a','W4b','W5','W5age','W6','W7']:
        group=[r for r in rows if r['label']==label]
        print(label,[r['hits'] for r in group],s.median(r['ms'] for r in group[2:]) if len(group)>2 else '')
assert digest(read('real-base'))==digest(read('real-new'))
for r in read('real-new'):print(r['label'],r['sha'],r['binary'],r['live'],r['withResult'],r['released'],r['peak'])
