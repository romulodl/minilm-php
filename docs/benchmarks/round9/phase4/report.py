import json
from pathlib import Path
from statistics import median

root = Path(__file__).resolve().parent

def read(name):
    return list(map(json.loads, (root / name).read_text().splitlines()))

def searches(name):
    data = read(name + '.jsonl')
    assert all(line[2]['on'] and line[2]['kind'] == 5 for line in [data[0], data[-1]])
    return [r for r in data if 'ms' in r]

real = [read(v+'-real.jsonl') for v in ('base','candidate')]
for records in real:
    assert len(records)==68
    for row in records:
        if isinstance(row,dict): del row['ms']
assert real[0] == real[1]
print('Exact real cases: 60 searches and ranks, 8 cache checks')
variants = ['base', 'norm', 'heap', 'queue', 'candidate']
for v in variants:
    audit = [r for r in read(v+'-audit.jsonl') if 'counts' in r]
    assert [r['sha'] for r in audit] == [r['sha'] for r in searches('base-screen')[:2]]
    print(v, audit[0]['counts'])
sweeps = [searches(v + '-sweep') for v in variants]
assert len(set(map(len, sweeps))) == 1
for rows in zip(*sweeps):
    assert len({(r['n'],r['d'],r['k'],r['sha']) for r in rows}) == 1
print('Exact sweep cases per variant:', len(sweeps[0]))
print('series side workload median_ms p95_ms speedup change_pct searches/s vectors/s live reserved peak peakReserved incremental held released')

def summarize(series, side, name, values, rows, ref):
    assert len(values) == 10
    m = median(values)
    b = ref.setdefault(name, m)
    stats = [m, max(values), b/m, 100*(m/b-1)]
    if rows:
        stats += [1000/m, 1e8/m]
        for key in ['live','reserved','peak','peakReserved','incremental','held','released']:
            stats.append(median(r[key] if key != 'incremental' else r['peak']-r['live'] for r in rows))
    print(series, side, name, *stats)
    return b/m if name == 'top10' else m/b

for series in ['screen','A','B']:
    ref = {}
    for side in variants if series == 'screen' else ['base','candidate']:
        if series == 'screen':
            data = searches(side + '-screen')
        else:
            data, steady = [], []
            for i in range(11):
                label = f'{series}-{i}-{side}'
                pair = searches(label)
                assert [r['k'] for r in pair] == [10,None]
                data.extend(pair)
                jit, path, model = read(label+'.paths')[0]
                assert jit['on'] and jit['kind']==5 and '/'+side+'/src/' in path
                inf = read(label+'.steady')
                assert len(inf)==10 and all(r[-1]=='3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57' for r in inf)
                steady.append(median(r[0] for r in inf))
            ratio = summarize(series,side,'steady',steady[1:],[],ref)
            if side=='candidate': print('steady', 'PASS' if ratio<=1.02 else 'INCOMPLETE')
        for k,name in [(10,'top10'),(None,'full')]:
            rows = [r for r in data if r['k']==k]
            assert len(rows)==11 and len({r['sha'] for r in rows})==1
            rows = rows[1:]
            ratio = summarize(series,side,name,[r['ms'] for r in rows],rows,ref)
            if series!='screen' and side=='candidate':
                print(name, 'PASS' if (ratio>=1.30 if k else ratio<=1.02) else 'INCOMPLETE')
print('8D sweep N K base norm heap buffer combined ms')
for rows in zip(*sweeps):
    n,d,k = (rows[0][key] for key in ('n','d','k'))
    if d==8 and k in [10,n//4,n//2,n-1,None]:
        print(n,k,*[r['ms'] for r in rows])
