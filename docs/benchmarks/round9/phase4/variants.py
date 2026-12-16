from pathlib import Path
import sys

root = Path(sys.argv[1])
source = Path('src/Tasks/Similarity.php')
base = (root/'snapshot'/source).read_text()
start = base.index('        $hits = [];')
end = base.index('        // Stable sort', start)
for variant in ['norm', 'heap', 'queue']:
    body = '''        $hits = [];
        $i = 0;
'''
    if variant == 'norm':
        body += '''        $queryNorm = $corpus ? Vector::norm($query) : 0.0;
        foreach ($corpus as $vector) {
            $den = $queryNorm * Vector::norm($vector);
            $score = $den > 0.0 ? Vector::dot($query, $vector) / $den : 0.0;
            $hits[] = ['index' => $i++, 'score' => $score];
        }
'''
    else:
        body += '''        if ($topK > 0 && $topK < count($corpus)) {
'''
        if variant == 'heap':
            body += '''            $heap = new \\SplMinHeap();
            foreach ($corpus as $vector) {
                $score = Vector::cosine($query, $vector);
                if ($i < $topK || $score > $heap->top()[0]) {
                    if ($i >= $topK) $heap->extract();
                    $heap->insert([$score, -$i]);
                }
                ++$i;
            }
            foreach ($heap as [$score, $negative]) {
                $hits[] = ['index' => -$negative, 'score' => $score];
            }
            return array_reverse($hits);
'''
        else:
            body += '''            $cut = -INF;
            foreach ($corpus as $vector) {
                $score = Vector::cosine($query, $vector);
                if ($score > $cut) {
                    $hits[] = ['index' => $i, 'score' => $score];
                    if (count($hits) === 2 * $topK) {
                        usort($hits, static fn ($a, $b) => $b['score'] <=> $a['score']);
                        $hits = array_slice($hits, 0, $topK);
                        $cut = $hits[$topK - 1]['score'];
                    }
                }
                ++$i;
            }
            usort($hits, static fn ($a, $b) => $b['score'] <=> $a['score']);
            return array_slice($hits, 0, $topK);
'''
        body += '        }\n' + base[start:end]
    (root/variant/source).write_text(base[:start] + body + base[end:])
