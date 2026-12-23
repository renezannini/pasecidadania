// Apenas homologação local, com Drive simulado e fixtures QA privadas.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const stage=path.resolve(__dirname,'../../../tmp/homologacao');
assert.ok(fs.readFileSync(path.join(stage,'app/app/google-drive.php'),'utf8').includes('QA_TREE_DRIVE_SIMULATED'),'Exige adaptador local de Drive simulado');
const fixture=JSON.parse(fs.readFileSync(path.join(stage,'fixture.json')));
const base='http://127.0.0.1:8098/';
class Session{
 async call(action,body){const form=body instanceof FormData;const r=await fetch(base+'api.php?action='+action,{method:body?'POST':'GET',headers:{Cookie:this.cookie||'','X-CSRF-Token':this.csrf||'',...(!form?{'Content-Type':'application/json'}:{})},body:body?(form?body:JSON.stringify(body)):undefined});if(r.headers.get('set-cookie'))this.cookie=r.headers.get('set-cookie').split(';')[0];const raw=await r.text();let d;try{d=JSON.parse(raw);}catch{fs.writeFileSync(path.join(stage,'tree-response.private.txt'),raw);throw new Error('Resposta JSON incompleta em '+action+': '+raw.length+' caracteres');}if(d.csrf)this.csrf=d.csrf;if(d.versions)this.data=d;return {status:r.status,data:d};}
 async login(name){await this.call('session');assert.equal((await this.call('login',{username:name,password:fixture.password})).status,200);return this;}
 async save(entity,d){return this.call('commit',{operations:[{entity,id:d.id,action:'save',version:this.data.versions[entity]?.[d.id]||0,data:d}]});}
}
(async()=>{
 const a=await new Session().login('qa_admin'),portal=await new Session().login(fixture.clientLogin);
 const id='qa_tree_'+Date.now().toString(36),c=structuredClone(a.data.clients.find(c=>c.id===fixture.cid));
 Object.assign(c,{id,code:id,name:'Requerente QA documentos',email:id+'@example.invalid',driveUrl:'https://drive.google.com/drive/folders/folder_root_00001'});
 c.research={...c.research,stage:0,delivered:false,approvals:[]};c.contract=0;
 let result=await a.save('clients',c);assert.equal(result.status,200,JSON.stringify(result.data));
 const initial=structuredClone(a.data.clients.find(c=>c.id===id));
 const form=(overrides={})=>{const f=new FormData(),values={client:id,treeIndex:'1',name:'Maria D’Ávila',confirmed:'false',source:'Certidão QA',version:String(a.data.versions.families[id]||0),clientVersion:String(a.data.versions.clients[id]),...overrides};for(const [k,v]of Object.entries(values))f.set(k,v);f.set('file',new Blob(['Documento sintético QA'],{type:'text/plain'}),'certidao.txt');return f;};
 assert.equal((await portal.call('upload-tree-document',form())).status,403);
 for(const treeIndex of ['-1','15','foo'])assert.equal((await a.call('upload-tree-document',form({treeIndex}))).status,422);
 assert.equal((await a.call('upload-tree-document',form({name:'Não informado'}))).status,422);
 assert.equal((await a.call('upload-tree-document',form({confirmed:'true',source:''}))).status,422);
 const stale=form();result=await a.call('upload-tree-document',form());assert.equal(result.status,200,JSON.stringify(result.data));
 let docs=a.data.documents.filter(d=>d.client===id);assert.equal(docs.length,1);assert.equal(docs[0].treeIndex,1);assert.equal(docs[0].person,'Maria D’Ávila');assert.ok(docs[0].fileId);
 const destination=JSON.parse(fs.readFileSync(path.join(stage,'app/storage/qa-tree-destination.json')));assert.equal(destination.parent,'folder_root_00001');assert.equal(destination.person,'Maria D’Ávila');
 const after=a.data.clients.find(c=>c.id===id);for(const k of Object.keys(initial).filter(k=>k!=='research'))assert.deepEqual(after[k],initial[k],'Preserva '+k);assert.equal(after.research.delivered,false);
 assert.equal((await a.call('upload-tree-document',stale)).status,409);
 result=await a.call('upload-tree-document',form());assert.equal(result.status,200,JSON.stringify(result.data));assert.equal(a.data.documents.filter(d=>d.client===id).length,2);
 const d=structuredClone(docs[0]);result=await a.save('documents',{...d,status:'Conferido',treeIndex:14,person:'Outro nome'});assert.equal(result.status,200);assert.equal(a.data.documents.find(x=>x.id===d.id).treeIndex,1);assert.equal(a.data.documents.find(x=>x.id===d.id).person,d.person);
 const family=structuredClone(a.data.families.find(x=>x.id===id));family.people[1].name='Maria Nome Corrigido';assert.equal((await a.save('families',family)).status,200);assert.equal(a.data.documents.filter(d=>d.client===id&&d.treeIndex===1).length,2);
 const count=a.data.documents.length,version=a.data.versions.families[id];
 const bad=form();bad.set('file',new Blob(['<?php echo 1;'],{type:'text/plain'}),'arquivo.php');assert.equal((await a.call('upload-tree-document',bad)).status,422);
 for(const url of ['', 'https://drive.google.com/file/d/file_id_000000/view','https://drive.google.com/drive/folders/folder_denied_0001']){
  const updated={...a.data.clients.find(c=>c.id===id),driveUrl:url};assert.equal((await a.save('clients',updated)).status,200);
  const denied=await a.call('upload-tree-document',form());assert.equal(denied.status,url.includes('denied')?409:422,JSON.stringify(denied));
 }
 await a.call('bootstrap');assert.equal(a.data.documents.length,count);assert.equal(a.data.versions.families[id],version,'Falhas não modificam a árvore');
 console.log('OK upload multipart, destino do requerente/pessoa, permissões, vínculo estável, conferência, concorrência e rollback de falhas. Drive simulado, sem documentos reais.');
})().catch(e=>{console.error(e);process.exitCode=1;});
