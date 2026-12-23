// Somente homologação local com Drive simulado. Nunca apontar para produção.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const stage=path.resolve(__dirname,'../../../tmp/homologacao');
assert.ok(fs.readFileSync(path.join(stage,'app/app/google-drive.php'),'utf8').includes('QA_TREE_DRIVE_SIMULATED'));
const fixture=JSON.parse(fs.readFileSync(path.join(stage,'fixture.json'))),base='http://127.0.0.1:8098/';
class Session{
 async call(action,body){const form=body instanceof FormData;const r=await fetch(base+'api.php?action='+action,{method:body?'POST':'GET',headers:{Cookie:this.cookie||'','X-CSRF-Token':this.csrf||'',...(!form?{'Content-Type':'application/json'}:{})},body:body?(form?body:JSON.stringify(body)):undefined});if(r.headers.get('set-cookie'))this.cookie=r.headers.get('set-cookie').split(';')[0];const raw=await r.text();let d;try{d=JSON.parse(raw);}catch{fs.writeFileSync(path.join(stage,"family-response-actual.private.json"),raw);throw new Error("Resposta incompleta em "+action+" ("+raw.length+" caracteres)");}if(d.csrf)this.csrf=d.csrf;if(d.versions)this.data=d;return {status:r.status,data:d};}
 async login(name){await this.call('session');const r=await this.call('login',{username:name,password:fixture.password});assert.equal(r.status,200);return this;}
 async ok(action,body){const r=await this.call(action,body);assert.equal(r.status,200,JSON.stringify(r.data));return r.data;}
}
(async()=>{
 const a=await new Session().login('qa_admin'),portal=await new Session().login(fixture.clientLogin);
 assert.equal(a.data.familyDirectory.unassignedClients,0);assert.deepEqual(portal.data.familyDirectory.groups,[]);assert.deepEqual(portal.data.familyDirectory.people,[]);
 const nonce=Date.now().toString(36),gid='qa_fg_'+nonce,gid2='qa_fg_other_'+nonce;
 assert.equal((await portal.call('save-family-group',{id:gid,name:'Sem acesso',notes:''})).status,403);
 await a.ok('save-family-group',{id:gid,name:'Família QA completa',notes:'Teste local'});await a.ok('save-family-group',{id:gid2,name:'Família QA outra',notes:''});
 const get=id=>a.data.familyDirectory.people.find(p=>p.id===id),group=id=>a.data.familyDirectory.groups.find(g=>g.id===id);
 const root='qa_fp_root_'+nonce,child='qa_fp_child_'+nonce,grand='qa_fp_grand_'+nonce,minorPay='qa_fp_minorpay_'+nonce;
 const person=(id,extra={})=>({id,familyId:gid,version:get(id)?.version||0,name:'Pessoa QA '+id,birthDate:'1960-01-01',ageClass:'minor',isApplicant:true,isPayer:true,email:'',phone:'',cpf:'',parentIds:[],partnerIds:[],confirmed:false,source:'',...extra});
 assert.equal((await portal.call('save-family-person',person(root))).status,403);
 await a.ok('save-family-person',person(root,{name:'Avó QA',email:'avo@example.invalid'}));assert.equal(get(root).ageClass,'adult','Nascimento prevalece sobre classificação enviada');
 await a.ok('save-family-person',person(child,{name:'Mãe QA',birthDate:'1985-01-01',parentIds:[root],isPayer:false}));
 await a.ok('save-family-person',person(grand,{name:'Neto QA',birthDate:'2015-01-01',parentIds:[child],isPayer:false}));
 await a.ok('save-family-person',person(minorPay,{name:'Neta pagante QA',birthDate:'2014-01-01',parentIds:[child]}));
 assert.equal(get(grand).ageClass,'minor');assert.equal(get(grand).isPayer,false);assert.equal(get(minorPay).isPayer,true);
 assert.deepEqual(get(child).parentIds,[root]);assert.deepEqual(get(grand).parentIds,[child]);
 assert.equal((await a.call('save-family-person',person(root,{parentIds:[grand]}))).status,422,'Ciclo de parentesco bloqueado');
 assert.equal((await a.call('save-family-person',person('qa_cross_'+nonce,{familyId:gid2,parentIds:[root]}))).status,422,'Parentesco entre famílias bloqueado');
 assert.equal((await a.call('save-family-person',person('qa_future_'+nonce,{birthDate:'2999-01-01'}))).status,422);
 const stale=get(child).version;await a.ok('save-family-person',person(child,{birthDate:'1985-01-01',parentIds:[root],isPayer:false}));assert.equal((await a.call('save-family-person',person(child,{version:stale}))).status,409);
 const cid='qa_family_client_'+nonce,c=structuredClone(a.data.clients.find(c=>c.id===fixture.cid));Object.assign(c,{id:cid,code:cid,name:'Avó QA',email:'avo@example.invalid',driveUrl:'https://drive.google.com/drive/folders/folder_root_00001',contract:0});
 const commit=d=>a.call('commit',{operations:[{entity:'clients',id:cid,action:'save',version:a.data.versions.clients[cid]||0,data:d}]});
 assert.equal((await commit(c)).status,422,'Cliente novo exige família');
 Object.assign(c,{familyId:gid,familyMemberId:root,familyMemberVersion:get(root).version,applicantAge:'adult',isApplicant:true,isPayer:true});c.profile.birthDate='1960-01-01';let r=await commit(c);assert.equal(r.status,200,JSON.stringify(r.data));assert.equal(get(root).clientId,cid);
 const before=structuredClone(a.data.clients.find(c=>c.id===cid));
 const f=new FormData();for(const[k,v]of Object.entries({client:cid,familyMemberId:grand,memberVersion:get(grand).version,clientVersion:a.data.versions.clients[cid]}))f.set(k,String(v));f.set('file',new Blob(['QA documento da pessoa'],{type:'text/plain'}),'neto.txt');
 await a.ok('upload-tree-document',f);const doc=a.data.documents.find(d=>d.familyMemberId===grand);assert.ok(doc?.fileId);assert.equal(doc.person,'Neto QA');
 const dest=JSON.parse(fs.readFileSync(path.join(stage,'app/storage/qa-tree-destination.json')));assert.equal(dest.person,'Neto QA');assert.equal(dest.parent,'folder_root_00001');
 const updated=a.data.clients.find(c=>c.id===cid);for(const k of ['value','paid','owner','profile','family','services'])assert.deepEqual(updated[k],before[k],'Preserva '+k);
 await a.ok('save-family-person',person(grand,{name:'Neto QA corrigido',birthDate:'2015-01-01',parentIds:[child],isPayer:false}));assert.ok(a.data.documents.some(d=>d.id===doc.id&&d.familyMemberId===grand));
 const oldFamilyVersion=group(gid).version;
 assert.equal((await portal.call('merge-families',{from:gid,to:gid2})).status,403);
 await a.ok('merge-families',{from:gid,to:gid2,fromVersion:oldFamilyVersion,toVersion:group(gid2).version});
 assert.equal(get(root).familyId,gid2);assert.equal(get(grand).familyId,gid2);assert.deepEqual(get(grand).parentIds,[child]);assert.ok(a.data.documents.some(d=>d.familyMemberId===grand));
 const current=structuredClone(a.data.clients.find(c=>c.id===cid));r=await commit(current);assert.equal(r.status,200,JSON.stringify(r.data));
 assert.equal((await a.call('commit',{operations:[{entity:'clients',id:cid,action:'delete',version:a.data.versions.clients[cid]}]})).status,409,'Preserva cliente vinculado à família');
 const p=get(root);await a.ok('save-family-person',{...person(root),familyId:gid2,version:p.version,clientVersion:a.data.versions.clients[cid],name:'Avó QA atualizada',email:'avo@example.invalid'});assert.equal(a.data.clients.find(c=>c.id===cid).name,'Avó QA atualizada');
 console.log('OK famílias obrigatórias, maior/menor por nascimento, pagante/não pagante, filhos/netos, ciclos, isolamento do portal, versões, documentos, reunião e preservação financeira.');
 fs.writeFileSync(path.join(stage,'family-ui.private.json'),JSON.stringify({familyId:gid2,memberId:root,clientId:cid}));
})().catch(e=>{console.error(e);process.exitCode=1;});
