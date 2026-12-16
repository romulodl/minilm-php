# Run only inside a disposable copy.
from pathlib import Path
import sys
assert not Path('.git').exists() and Path('models').is_symlink()
def inject(file, anchor, code):
    p = Path('src/'+file+'.php')
    s = p.read_text()
    assert s.count(anchor) == 1 and code not in s
    p.write_text(s.replace(anchor, code))
anchor = '$encoding = $this->tokenizer->encode($text);'
body = "++$GLOBALS['calls'];\n"
if 'score' not in sys.argv:
    body += "$GLOBALS['inferred'][$text] ??= false;\n"
    hit = '// Move to the end: most recently used.'
    inject('Tasks/Embeddings',hit,"$GLOBALS['inferred'][$text] ??= true; "+hit)
    direct = '$result[] = $this->cache[$text];'
    if direct in Path('src/Tasks/Embeddings.php').read_text():
        inject('Tasks/Embeddings',direct,"$GLOBALS['inferred'][$text] ??= true; "+direct)
if 'policy' in sys.argv:
    body += 'return [(float) crc32($text), 1.0];\n'
inject('Model/MiniLM',anchor,body+anchor)
anchor = 'public function embedMany(array $texts): array\n    {'
inject('Tasks/Embeddings',anchor,anchor+"\n        $GLOBALS['boundary'] = $GLOBALS['calls'];")
anchor = 'unset($this->cache[array_key_first($this->cache)]);'
inject('Tasks/Embeddings',anchor,"++$GLOBALS['evictions']; "+anchor)
