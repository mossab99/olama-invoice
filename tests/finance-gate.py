from pathlib import Path
import sys,os,subprocess as sp
root=Path(__file__).resolve().parent.parent
os.chdir(root)
if not os.environ.get('OLAMA_TEST_PORT'):sys.exit('Dedicated test port required')
def run(*cmd):
    return sp.run(cmd,check=True,stdout=sp.PIPE).stdout.decode('utf-8','replace')
from concurrent.futures import ThreadPoolExecutor
def lint(path):
    if '.git' not in path.parts:
        run('php','-l',str(path)) if path.suffix=='.php' else run('node','--check',str(path))
with ThreadPoolExecutor(4) as workers:
    list(workers.map(lint,(*root.rglob('*.php'),*root.rglob('*.js'))))
print('Syntax passed')
run('git','diff','--check')
for name in ('agreement-integrity','navigation','customer-audit','fiscal-year-mysql','finance-roles','blind'):
    output=run('php','tests/'+name+'.php')
    if not output.count('PASS') or any(word in output for word in ('Warning:','Fatal error','FAIL')):sys.exit(output)
    print(name,output.count('PASS'))
if len(sys.argv)>1:
    run(sys.executable,'tests/package.py',sys.argv[1])
    output=run('php','tests/install-gate.php',sys.argv[1])
    if output.count('PASS')<6 or 'Warning:' in output or 'database error' in output:sys.exit(output)
    print(output)
    import re
    folder=re.search(r'PASS PHP views 18 (.+)',output)
    if not folder:sys.exit('missing UI fixtures')
    print(run(sys.executable,'tests/screen-check.py',folder.group(1).strip()))
    print(run('php','tests/upgrade-chain.php',sys.argv[1]))
