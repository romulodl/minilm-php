from pathlib import Path
import json, statistics
root=Path(__file__).resolve().parent
samples=list(map(json.loads,(root/'raw/samples.jsonl').read_text().splitlines()))
assert len(samples)==264
hashes=json.loads((root.parent/'hashes.json').read_text())
print('label median_ms p95_ms texts/s sha256')
for pair in ['C','D']:
    med={}
    for task in ['startup','load','W1','W2','steady','W3']:
        for v in ['r7','cli']:
            key=f'{pair}-{v}-{task}'
            rows=[r for r in samples if r[0] in [key,'warmup-'+key]]
            assert len(rows)==11 and rows[0][0]=='warmup-'+key
            n={'W1':7,'W2':7,'steady':7,'W3':1000}.get(task,0)
            sha='3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57' if task=='steady' else hashes[str(n)]
            assert all(r[2:]==[n,1,sha] for r in rows)
            times=[r[1] for r in rows[1:]]
            m=med[v,task]=statistics.median(times)
            print(key,f'{m:.6f} {max(times):.6f} {1000*n/m:.3f}',sha)
        if task in ['steady','W3']:
            ratio=med['cli',task]/med['r7',task]
            print(pair,task,f'{ratio:.6%}','PASS' if ratio<=1.02 else 'INCOMPLETE')
    for v in ['r7','cli']:
        a=7*med[v,'startup']; b=7*med[v,'load']
        print(pair,v,'W1 startup/load increment/remainder',f"{a:.3f} {b-a:.3f} {med[v,'W1']-b:.3f}")
