const fs=require('node:fs'),crypto=require('node:crypto'),path=require('node:path');
const [installer,keyFile]=process.argv.slice(2);
const version=require('../package.json').version;
const key=crypto.createPrivateKey({key:fs.readFileSync(keyFile),passphrase:process.env.DL_LICENSE_KEY_PASSWORD});
const dest=path.join(path.dirname(installer),'Digital-Lab-Desktop-Setup-'+version+'.exe');
if(path.resolve(installer)!==path.resolve(dest))fs.copyFileSync(installer,dest,fs.constants.COPYFILE_EXCL);
const sha256=crypto.createHash('sha256').update(fs.readFileSync(dest)).digest('hex');
const b=Buffer.from(JSON.stringify({version,sha256}));
fs.writeFileSync(path.join(path.dirname(dest),'latest.json'),JSON.stringify({data:b.toString('base64'),signature:crypto.sign(null,b,key).toString('base64')}));