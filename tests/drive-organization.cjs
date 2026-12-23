// Homologação local, sem acesso real ao Google Drive.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const stage=path.resolve(__dirname,'../../../tmp/homologacao');
assert.ok(fs.readFileSync(path.join(stage,'app/app/google-drive.php'),'utf8').includes('QA_DRIVE_ORGANIZATION_SIMULATED'));
const fixture=JSON.parse(fs.readFileSync(path.join(stage,'fixture.json')));
class Session{
 async call(action,body){const form=body instanceof FormData;const r=await fetch('http://127.0.0.1:8098/api.php?action='+action,{method:body?'POST':'GET',headers:{Cookie:this.cookie||'','X-CSRF-Token':this.csrf||'',...(!form?{'Content-Type':'application/json'}:{})},body:body?(form?body:JSON.stringify(body)):undefined});if(r.headers.get('set-cookie'))this.cookie=r.headers.get('set-cookie').split(';')[0];const raw=await r.text();let data;try{data=JSON.parse(raw);}catch(e){throw new Error('Resposta incompleta em '+action+' ('+raw.length+' caracteres)');}if(data.csrf)this.csrf=data.csrf;if(data.versions)this.data=data;return {status:r.status,data};}
 async login(name){await this.call('session');assert.equal((await this.call('login',{username:name,password:fixture.password})).status,200);return this;}
 async ok(action,body){const r=await this.call(action,body);assert.equal(r.status,200,JSON.stringify(r.data));return r.data;}
}
(async()=>{
 const a=await new Session().login('qa_admin'),portal=await new Session().login(fixture.clientLogin),nonce=Date.now().toString(36),gid='qa_drive_'+nonce,pid='qa_person_'+nonce;
 await a.ok('save-family-group',{id:gid,name:'Família QA Drive',notes:''});
 await a.ok('save-family-person',{id:pid,familyId:gid,name:'Familiar QA sem processo',birthDate:'2010-01-01',ageClass:'minor',isApplicant:false,isPayer:false,email:'',phone:'',cpf:'',parentIds:[],partnerIds:[],confirmed:false,source:''});
 const form=()=>{const f=new FormData();f.set('familyMemberId',pid);f.set('memberVersion',String(a.data.familyDirectory.people.find(p=>p.id===pid).version));f.set('client','');f.set('file',new Blob(['Documento sintético sem dados reais'],{type:'text/plain'}),'qa.txt');return f;};
 assert.equal((await portal.call('upload-tree-document',form())).status,403);
 await a.ok('upload-tree-document',form());
 const p=a.data.familyDirectory.people.find(p=>p.id===pid),g=a.data.familyDirectory.groups.find(g=>g.id===gid),doc=a.data.documents.find(d=>d.familyMemberId===pid);
 assert.ok(p.driveUrl&&g.driveUrl&&doc?.fileId);assert.equal(doc.client,'');
 const destination=JSON.parse(fs.readFileSync(path.join(stage,'app/storage/qa-drive-destination.json')));assert.equal(destination.memberId,pid);assert.equal(destination.clientId,null);assert.ok(p.driveUrl.endsWith(destination.folder));
 assert.equal((await portal.call('prepare-drive-folders',{})).status,403);
 assert.equal((await portal.call('drive-picker-config',{})).status,403);
 await portal.ok('bootstrap');assert.ok(!portal.data.documents.some(d=>d.id===doc.id),'Documento familiar não aparece no portal');assert.deepEqual(portal.data.familyDirectory.groups,[]);
 const person=a.data.familyDirectory.people.find(p=>p.id===pid),family=a.data.familyDirectory.groups.find(g=>g.id===gid);
 assert.equal((await a.call('save-family-drive',{familyId:gid,version:family.version-1,folderUrl:family.driveUrl})).status,409);
 console.log('OK upload multipart sem processo, destino pessoa/família, links no cadastro, isolamento do portal, permissões e concorrência. Drive simulado.');
})().catch(e=>{console.error(e);process.exitCode=1;});
