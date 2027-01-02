// node build.js <repoDir> <outDir>  -> <outDir>/consentaro
const fs=require('fs'),p=require('path'),c=require('crypto');const [r,o]=process.argv.slice(2);const d=p.join(o,'consentaro');
if(fs.existsSync(d)){console.error('output exists');process.exit(1)}
const files=[];const walk=x=>{const f=p.join(r,x);if(fs.statSync(f).isDirectory()){for(const n of fs.readdirSync(f).sort())walk(x+'/'+n)}else files.push(x)};
for(const x of ['assets/build','assets/css','assets/index.php','assets/js','consentaro.php','docs','index.php','languages','readme.txt','src','uninstall.php'])walk(x);
files.sort();const h=c.createHash('sha256');
for(const x of files){const b=fs.readFileSync(p.join(r,x));fs.mkdirSync(p.dirname(p.join(d,x)),{recursive:true});fs.writeFileSync(p.join(d,x),b);h.update(x+'\0'+c.createHash('sha256').update(b).digest('hex')+'\n')}
console.log(files.length+' files, digest '+h.digest('hex'));
