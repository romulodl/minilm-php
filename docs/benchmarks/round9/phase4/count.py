"""Create isolated, unscored copies. Instrument neither checkout nor scored trees."""
from pathlib import Path
import shutil, sys

root = Path(sys.argv[1])
for side in ['base','norm','heap','queue','candidate']:
    dest = root / ('audit-'+side)
    shutil.copytree(root/side,dest,symlinks=True)
    vector = dest/'src/Tensor/Vector.php'
    code = vector.read_text()
    for signature,counter in [('norm(array $a)',"$a === $GLOBALS['query'] ? 'query' : 'documents'"),('dot(array $a, array $b)',"'dots'")]:
        token = signature+': float\n    {'
        assert code.count(token)==1
        code = code.replace(token,token+"\n        if (isset($GLOBALS['counts'])) ++$GLOBALS['counts']["+counter+"];")
    vector.write_text(code)
    task = dest/'src/Tasks/Similarity.php'
    code = task.read_text().replace('$hits[] = [',"++$GLOBALS['counts']['hitRows']; $hits[] = [").replace('$heap->insert(',"++$GLOBALS['counts']['inserts']; $heap->insert(")
    task.write_text(code)
