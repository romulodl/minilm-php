"""Diagnostic W3 only. Warm R7 and CLI, then R7 CLI CLI R7. No retries.
Instrument only fresh scratch trees. No changes to the inference path.
"""
import hashlib, json, os, pathlib, subprocess, sys, time

base = pathlib.Path(sys.argv[1]).resolve()
out = pathlib.Path(sys.argv[2]).resolve()
out.mkdir()
bench = pathlib.Path(__file__).resolve().parent.parent
os.environ['XDEBUG_MODE'] = 'off'
php = ['php', '-d', 'memory_limit=1G', '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=128M']
cli = base/'cli'
ref = base/'r7/reference.php'
stream = cli/'src/Cli/EmbeddingStream.php'
assert not ref.exists() and stream.read_bytes() == (base/'backup/src/Cli/EmbeddingStream.php').read_bytes()
init = '$read = $parse = $infer = $encode = $write = $n = 0;\n'
finish = '''$files = get_included_files();
$j = opcache_get_status(false)['jit'];
file_put_contents(getenv('PROFILE'), json_encode(compact('read','parse','infer','encode','write','n','files','j') + ['php'=>PHP_VERSION]));'''
source = (cli/'tools/cli-reference.php').read_text()
assert source.count('while (') == 1
ref.write_text(source.split('while (')[0] + init + r'''
while (true) {
    $t = hrtime(true);
    $line = fgets(STDIN);
    if ($line === false) break;
    $a = hrtime(true);
    $text = rtrim($line, "\r\n");
    $b = hrtime(true);
    $vector = $model->embed($text);
    $c = hrtime(true);
    $bytes = json_encode($vector, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    $d = hrtime(true);
    echo $bytes, "\n";
    $e = hrtime(true);
    $read += $a-$t; $parse += $b-$a; $infer += $c-$b; $encode += $d-$c; $write += $e-$d; ++$n;
}
''' + finish)
s = stream.read_text()
for token,insert in [('for ($number',init),('$line = fgets','$t = hrtime(true);'),('return;',finish),('$text = $jsonl','$a = hrtime(true);'),('$vector = $embed','$b = hrtime(true);'),('$bytes = $binary','$c = hrtime(true);'),('for ($offset','$d = hrtime(true);'),('} catch (Throwable','$e = hrtime(true); $read += $a-$t; $parse += $b-$a; $infer += $c-$b; $encode += $d-$c; $write += $e-$d; ++$n;')]:
    assert s.count(token) == 1
    s = s.replace(token,insert+'\n'+token)
stream.write_text(s)
# Use the original nonblocking runCommand and its process-to-exit timer.
driver = (cli/'tools/benchmark-cli.php').read_text().split('[, $label, $checks]')[0]
(base/'driver.php').write_text(driver + '''
[$ms,$bytes]=runCommand(array_slice($argv,2),file_get_contents($argv[1]));
echo json_encode([$ms,substr_count($bytes,"\\n"),hash('sha256',$bytes)]);
''')
corpus = bench/'corpus.txt'
assert hashlib.sha256(corpus.read_bytes()).hexdigest()==json.loads((bench/'corpus.json').read_text())['sha256']
time.sleep(3)
for i,v in enumerate(['r7','cli','r7','cli','cli','r7']):
    root = base/v
    data = out/f'{i}-{v}.json'
    os.environ['PROFILE'] = str(data)
    with (out/'stderr').open('ab') as err:
        raw = subprocess.check_output(php+[base/'driver.php',corpus]+php+['reference.php' if v=='r7' else 'bin/minilm-embed'],cwd=root,stderr=err)
    ms,count,digest = json.loads(raw)
    r = json.loads(data.read_text())
    assert count==r['n']==1000 and digest=='0e3b05785bbfaf5187117bb9818aac0e3dcd3f71fb9d3687c01ced7e8f9da539'
    assert r['php']=='8.4.28' and r['j']['on'] and r['j']['kind']==5
    assert all(pathlib.Path(f).is_relative_to(root) or pathlib.Path(f).is_relative_to((base/'models').resolve()) or f.removeprefix('phar://').startswith('/Applications/Herd.app/Contents/Resources/valet/') for f in r['files'])
    assert str(root/'src/Model/MiniLM.php') in r['files']
    times = [r[k]/1e6 for k in ['read','parse','infer','encode','write']]
    print(json.dumps([i,v,ms,*times,ms-sum(times),digest]),flush=True)
