from pathlib import Path
import zipfile,sys
root=Path(__file__).resolve().parent.parent
target=Path(sys.argv[1])
target.parent.mkdir(parents=True,exist_ok=True)
with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(root.rglob('*')):
        name=p.relative_to(root)
        if p.is_file() and (name.parts[0] in ('admin','assets','includes') or name.as_posix() in ('olama-registration.php','finance-roles-cli.php')):
            z.write(p,'olama-invoice/'+name.as_posix())
