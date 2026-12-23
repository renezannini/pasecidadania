'use strict';
let digisacData={configured:false,status:null,contacts:[],kanbanStatus:null,boards:[],columns:[],cards:[],internalCards:[],internalColumns:{}},digisacLoading=false,digisacSearch='',digisacView='kanban',digisacBoard='';
async function loadDigisac(silent=false){
 if(!isStaff()||digisacLoading)return;digisacLoading=true;
 try{digisacData=await request('digisac-data');if(!digisacBoard&&digisacData.boards?.length)digisacBoard=digisacData.boards[0].id;if(state.page==='leads')render();}
 catch(error){if(!silent)toast(error.message);}
 finally{digisacLoading=false;}
}
function digiTime(value){if(!value)return 'Sem data';const d=new Date(value);return Number.isNaN(d.getTime())?esc(value):d.toLocaleString('pt-BR',{dateStyle:'short',timeStyle:'short'});}
function digiStatus(){const s=digisacData.status||{};if(!digisacData.configured)return '<span class="model-status amber">Configuração pendente</span>';if(s.status==='ok')return '<span class="model-status blue">Conectado</span>';if(s.status==='error')return '<span class="model-status red">Erro na sincronização</span>';if(s.status==='running')return '<span class="model-status amber">Sincronizando</span>';return '<span class="model-status amber">Ainda não sincronizado</span>';}
function digiTabs(){return `<div class="digi-tabs" role="tablist">${[['contacts','Contatos DigiSac'],['kanban','Kanban DigiSac'],['internal','Quadro PASE']].map(([id,label])=>`<button role="tab" aria-selected="${digisacView===id}" class="${digisacView===id?'active':''}" data-action="digisac-tab" data-id="${id}">${label}</button>`).join('')}</div>`;}
function renderDigiContacts(){
 const rows=(digisacData.contacts||[]).filter(c=>`${c.name} ${c.phone} ${c.email} ${c.status} ${c.assigned_to}`.toLowerCase().includes(digisacSearch.toLowerCase()));
 return `<div class="toolbar digi-toolbar"><div class="search">${icon('search')}<input class="control" data-input="digisac-search" placeholder="Buscar nome, telefone, e-mail ou responsável" value="${esc(digisacSearch)}"></div><span class="small muted">Leitura: nenhum dado é enviado ou apagado no DigiSac.</span></div>`+
 `<section class="card model-cases"><div class="model-panel-head"><h2>Contatos do DigiSac</h2><span class="small muted">${rows.length} exibidos</span></div>${rows.length?`<div class="digi-table"><div class="digi-row digi-head"><span>Contato</span><span>Telefone / e-mail</span><span>Situação</span><span>Responsável</span><span>Última atividade</span><span>Vínculo PASE</span></div>${rows.map(c=>`<div class="digi-row"><span><b>${esc(c.name||'Contato sem nome')}</b><small>${esc(c.id)}</small></span><span><b>${esc(c.phone||'—')}</b><small>${esc(c.email||'')}</small></span><span>${c.status?`<span class="model-status blue">${esc(c.status)}</span>`:'—'}</span><span>${esc(c.assigned_to||'—')}</span><span><b>${esc(c.last_message||'Sem prévia de mensagem')}</b><small>${digiTime(c.remote_updated_at||c.synced_at)}</small></span><span>${c.linked_client_id?'<span class="model-status blue">Cliente vinculado</span>':btn('Cadastrar / vincular','digisac-link-form',c.id)}</span></div>`).join('')}</div>`:'<div class="empty-state"><div class="service-icon gold">'+icon('chat','lg')+'</div><h2>Nenhum contato sincronizado</h2><p>Use “Sincronizar contatos” para trazer os contatos disponíveis pela API.</p></div>'}</section>`;
}
function digiCardHtml(card){
 const copy=Number(card.copied)?'<span class="model-status blue">No quadro PASE</span>':btn('Copiar para PASE','digisac-copy',card.id,'ghost','arrow');
 return `<article class="digi-kanban-card"><div class="between"><strong>${esc(card.title||'Contato sem nome')}</strong>${copy}</div>${card.preview?`<p>${esc(card.preview)}</p>`:''}<div class="digi-card-meta"><span>${esc(card.department||'Sem departamento')}</span><span>${esc(card.assigned_to||'Sem responsável')}</span></div><small>${digiTime(card.remote_updated_at||card.synced_at)}</small></article>`;
}
function renderDigiKanban(){
 const s=digisacData.kanbanStatus||{},boards=digisacData.boards||[],board=boards.find(b=>b.id===digisacBoard)||boards[0],columns=(digisacData.columns||[]).filter(c=>c.board_id===board?.id),cards=digisacData.cards||[];
 if(!board)return `<div class="notice blue"><div><strong>Nenhum quadro sincronizado.</strong><br>Use “Atualizar quadros” para copiar a visão atual do DigiSac em modo somente leitura.</div></div>`;
 return `${boards.length>1?`<div class="digi-board-picker">${boards.map(b=>`<button class="${b.id===board.id?'active':''}" data-action="digisac-board" data-id="${esc(b.id)}">${esc(b.name)}</button>`).join('')}</div>`:''}<div class="notice blue"><div><strong>Espelho somente de leitura · ${esc(board.name)}</strong><br>Os cartões abaixo vêm do DigiSac. “Cadastrar na PASE” abre o cadastro pré-preenchido e não move, edita ou exclui nada no DigiSac.</div></div>${s.last_error?`<div class="notice red"><div>${esc(s.last_error)}</div></div>`:''}<div class="digi-kanban">${columns.map(column=>{const list=cards.filter(c=>c.column_id===column.id);return `<section class="digi-kanban-column"><header><h3>${esc(column.name)}</h3><span>${list.length}</span></header><div>${list.map(digiCardHtml).join('')||'<p class="small muted digi-column-empty">Nenhum cartão nesta coluna.</p>'}</div></section>`;}).join('')}</div>`;
}
function renderPaseKanban(){
 const columns=digisacData.internalColumns||{},cards=digisacData.internalCards||[];
 return `<div class="notice gold"><div><strong>Clientes em atendimento</strong><br>Este quadro é exclusivo do sistema PASE. Somente clientes com contrato ativo podem receber cartões copiados do DigiSac.</div></div><div class="digi-kanban digi-kanban-internal">${Object.entries(columns).map(([key,label])=>{const list=cards.filter(c=>c.column_key===key);return `<section class="digi-kanban-column"><header><h3>${esc(label)}</h3><span>${list.length}</span></header><div>${list.map(c=>`<article class="digi-kanban-card"><strong>${esc(c.client_name)}</strong><p>${esc(c.title)}</p><small>Origem: ${esc(c.source_board_name)} · ${esc(c.source_column_name)}</small>${btn('Mover etapa','digisac-move',c.id,'ghost','arrow')}</article>`).join('')||'<p class="small muted digi-column-empty">Nenhum cliente nesta etapa.</p>'}</div></section>`;}).join('')}</div>`;
}
function renderDigisacLeads(){
 const status=digisacData.status||{},kanban=digisacData.kanbanStatus||{},last=status.last_sync_at?`Contatos: ${digiTime(status.last_sync_at)}`:'Contatos ainda não sincronizados',kanbanLast=kanban.last_sync_at?`Quadros: ${digiTime(kanban.last_sync_at)}`:'Quadros ainda não sincronizados';
 const primary=digisacView==='contacts'?(isAdmin()?btn('Sincronizar contatos','digisac-sync','','primary','refresh'):''):(digisacView==='kanban'&&isAdmin()?btn('Atualizar quadros','digisac-kanban-sync','','primary','refresh'):'');
 return modelHeading('Leads e atendimento','Contatos e quadros do DigiSac integrados ao fluxo de clientes da PASE.',btn('Abrir DigiSac','digisac-open')+primary,'Integração DigiSac')+
 `<section class="card digi-summary"><div><b>Conexão</b>${digiStatus()}</div><div><b>Contatos importados</b><strong>${Number(status.contacts_count||0)}</strong></div><div><b>Quadros / cartões</b><strong>${Number(kanban.boards_count||0)} / ${Number(kanban.cards_count||0)}</strong></div><div><b>Atualização</b><span>${esc(last)}<br>${esc(kanbanLast)}</span></div></section>`+
 (!digisacData.configured?'<div class="notice blue"><div><strong>O conector está instalado.</strong><br>Falta gravar o token privado no servidor. A credencial nunca é enviada ao navegador.</div></div>':'')+digiTabs()+
 (digisacView==='contacts'?renderDigiContacts():digisacView==='kanban'?renderDigiKanban():renderPaseKanban());
}
function digiEligibleClients(){return clients.filter(c=>Number(c.contract)===2);}
function digisacCopyForm(id){
 const card=(digisacData.cards||[]).find(c=>c.id===id),eligible=digiEligibleClients();if(!card)return toast('Cartão não encontrado.');if(!eligible.length)return toast('Não há clientes com contrato ativo para receber este cartão.');
 const selected=eligible.some(c=>c.id===card.linked_client_id)?card.linked_client_id:eligible[0].id,columns=digisacData.internalColumns||{};
 openModal('Copiar para o quadro PASE',`<div class="notice blue"><div>O DigiSac continuará intacto. Será criada apenas uma cópia interna deste cartão.</div></div><p><strong>${esc(card.title)}</strong></p><label class="field">Cliente com contrato ativo<select name="client_id">${eligible.map(c=>`<option value="${esc(c.id)}" ${c.id===selected?'selected':''}>${esc(c.name)}</option>`).join('')}</select></label><label class="field">Etapa inicial<select name="column_key">${Object.entries(columns).map(([key,label])=>`<option value="${key}">${esc(label)}</option>`).join('')}</select></label>`,'Copiar para PASE',async form=>{setBusy(true);try{digisacData=await request('digisac-kanban-copy',{source_card_id:id,client_id:form.get('client_id'),column_key:form.get('column_key')});closeModal();digisacView='internal';render();toast('Cartão copiado para o quadro PASE.');}finally{setBusy(false);}},true);
}
function digisacMoveForm(id){
 const card=(digisacData.internalCards||[]).find(c=>c.id===id),columns=digisacData.internalColumns||{};if(!card)return;
 openModal('Mover etapa interna',`<p><strong>${esc(card.client_name)}</strong><br><span class="muted">${esc(card.title)}</span></p><label class="field">Nova etapa<select name="column_key">${Object.entries(columns).map(([key,label])=>`<option value="${key}" ${card.column_key===key?'selected':''}>${esc(label)}</option>`).join('')}</select></label>`,'Mover',async form=>{setBusy(true);try{digisacData=await request('digisac-kanban-move',{id,column_key:form.get('column_key')});closeModal();render();toast('Etapa atualizada no quadro PASE.');}finally{setBusy(false);}});
}
pageRenderers.leads=renderDigisacLeads;
const digisacNavBase=nav;
nav=async function(page){if(page==='leads')await loadDigisac(true);return digisacNavBase(page);};
Object.assign(actions,{
 'nav':nav,
 'digisac-tab':id=>{digisacView=id;digisacSearch='';render();},
 'digisac-board':id=>{digisacBoard=id;render();},
 'digisac-sync':async()=>{setBusy(true);try{digisacData=await request('digisac-sync',{});render();toast(`${Number(digisacData.status?.contacts_count||0)} contatos sincronizados.`);}finally{setBusy(false);}},
 'digisac-kanban-sync':async()=>{setBusy(true);try{digisacData=await request('digisac-kanban-sync',{});if(!digisacBoard&&digisacData.boards?.length)digisacBoard=digisacData.boards[0].id;render();toast(`${Number(digisacData.kanbanStatus?.cards_count||0)} cartões lidos do DigiSac.`);}finally{setBusy(false);}},
 'digisac-copy':digisacCopyForm,
 'digisac-move':digisacMoveForm,
 'digisac-open':()=>window.open('https://pasecidadania.digisac.me/kanban-boards','_blank','noopener'),
});
document.addEventListener('input',event=>{if(event.target.matches('[data-input="digisac-search"]')){digisacSearch=event.target.value;const pos=event.target.selectionStart;render();const input=document.querySelector('[data-input="digisac-search"]');input?.focus();input?.setSelectionRange(pos,pos);}});
