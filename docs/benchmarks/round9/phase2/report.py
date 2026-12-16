from pathlib import Path
import json,statistics,collections
root=Path(__file__).resolve().parent
rows=collections.defaultdict(list)
for label,ms,n,w,sha in map(json.loads,(root/'out/scored/samples.jsonl').open()):
    if not label.startswith('warmup'):rows[label].append(ms)
    hashes={0:'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',7:'cabac72fb4bca83bd6121f8ae76d797321f4e991b033668041e3af204766c118',1000:'0e3b05785bbfaf5187117bb9818aac0e3dcd3f71fb9d3687c01ced7e8f9da539'}
    if label.endswith('steady'):hashes[7]='3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57'
    assert sha==hashes[n]
assert len(rows)==78
print('label median_ms p95_ms texts/s speedup efficiency')
for key,a in rows.items():
    assert len(a)==10
    pair,num,task=key.split('-');n=int(num) or 1
    m=statistics.median(a);speed=statistics.median(rows[f'{pair}-0-{task}'])/m
    print(key,f'{m:.4f} {max(a):.4f} {1000*dict(W1=7,W2=7,W3=1000,steady=7).get(task,0)/m:.3f} {speed:.4f} {speed/n:.3%}')
