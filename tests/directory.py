"""Run against disposable local SVN only, with the installable ZIP from package.sh."""
import subprocess
import sys
import tempfile
from pathlib import Path
import unittest

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'build'))
import directory as wp


class DirectoryTest(unittest.TestCase):
    def test_release(self):
        archive, = (wp.ROOT/'dist').glob('itc-abilities-mcp-*.zip')
        version = archive.stem.removeprefix(wp.SLUG+'-')
        payload = wp.package(archive, version)
        art = wp.files(wp.ROOT/'.wordpress-org')
        with tempfile.TemporaryDirectory() as tmp:
            repo = Path(tmp)/'repo'
            url = repo.as_uri()
            subprocess.run(['svnadmin','create',repo],check=True)
            subprocess.run(['svn','mkdir',url+'/trunk',url+'/assets',url+'/tags','-m','Init'],check=True)
            with self.assertRaisesRegex(ValueError,'existing release'):
                wp.publish(payload,art,version,url,True,preview_only=True)
            wp.publish(payload,art,version,url)
            self.assertEqual(subprocess.check_output(['svn','ls',url+'/tags']),b'')
            wp.publish(payload,art,version,url,True)
            subprocess.run(['svn','delete',url+'/assets/blueprints','-m','Simulate previous release'],check=True)
            for changed in [dict(payload,extra=b'changed'),dict(payload,**{'readme.txt':b'wrong'})]:
                with self.assertRaises(ValueError):
                    wp.publish(changed,art,version,url,True,preview_only=True)
            wp.publish(payload,art,version,url,False,preview_only=True)
            self.assertEqual(subprocess.check_output(['svnlook','youngest',repo]).strip(),b'3')
            for _ in range(2):
                wp.publish(payload,art,version,url,True,preview_only=True)
            with self.assertRaises(ValueError):
                wp.publish(payload,{**art,wp.PREVIEW:b'changed'},version,url,True,preview_only=True)
            self.assertEqual(subprocess.check_output(['svnlook','changed','-r','4',repo]).decode().splitlines(),
                             ['A   assets/blueprints/', 'A   assets/blueprints/blueprint.json'])
            wp.publish(payload,art,version,url,True)
            with self.assertRaises(ValueError):
                wp.publish(payload,art,'0.0.1',url,True)
            with self.assertRaises(ValueError):
                wp.publish(dict(payload,extra=b'changed'),art,version,url,True)
            if version == '1.5.0':
                import json
                previous = json.loads(art[wp.PREVIEW])
                steps = previous['steps']
                steps[1:3] = [dict(steps[3],pluginData=steps[1]['zipFile'])]
                wc = Path(tmp)/'old'
                subprocess.run(['svn','checkout',url+'/assets',wc],check=True)
                (wc/wp.PREVIEW).write_text(json.dumps(previous,indent=2,ensure_ascii=False)+'\n')
                subprocess.run(['svn','commit',wc,'-m','Original preview'],check=True)
                with self.assertRaises(ValueError):
                    wp.publish(payload,{**art,wp.PREVIEW:b'other'},version,url,True,preview_only=True)
                wp.publish(payload,art,version,url,False,preview_only=True)
                wp.publish(payload,art,version,url,True,preview_only=True)
                self.assertEqual(subprocess.check_output(['svnlook','changed','-r','6',repo]).decode().splitlines(),
                                 ['U   assets/blueprints/blueprint.json'])
            updated = payload.copy()
            del updated['uninstall.php']
            updated['includes/added.php'] = b'new'
            updated['readme.txt'] = b'Stable tag: 99.0.0'
            wp.publish(updated,art,'99.0.0',url,True)
            self.assertEqual(subprocess.check_output(['svnlook','youngest',repo]).strip(),b'7' if version == '1.5.0' else b'5')
            self.assertEqual(subprocess.check_output(['svn','cat',url+'/tags/'+version+'/uninstall.php']),
                             payload['uninstall.php'])
            broken=Path(tmp)/archive.name
            broken.write_bytes(archive.read_bytes())
            Path(str(broken)+'.sha256').write_text('0'*64+'  '+archive.name)
            with self.assertRaisesRegex(ValueError,'Checksum'):
                wp.package(broken,version)


if __name__ == '__main__':
    unittest.main()
