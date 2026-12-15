(function () {
    'use strict';
    const root=document.getElementById('sbs-v4-import'), app=document.getElementById('sbs-app');
    if(!root||!app)return;
    const input=document.getElementById('sbs-v4-files'), upload=document.getElementById('sbs-v4-upload'), refresh=document.getElementById('sbs-v4-refresh'), activate=document.getElementById('sbs-v4-activate'), status=document.getElementById('sbs-v4-import-status');
    let busy=false, files={};
    const message=s=>{status.textContent=s;};
    const controls=()=>{upload.disabled=busy;refresh.disabled=busy;input.disabled=busy;activate.disabled=busy||!Object.keys(files).length||!Object.values(files).every(x=>x.verified===true);};
    async function request(action,body){
        const response=await fetch(app.dataset.rest.replace(/\/?$/,'/')+'mockups-v4/'+action,{
            method:body?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{'X-SBS-Request':'studio'},body:body||undefined
        });
        let result;try{result=await response.json();}catch(e){throw Error('Studio returned an unreadable response. Check the session and server upload limits.');}
        if(!response.ok)throw Error(result.message||'The request was not accepted. Unlock software updates and retry.');
        return result;
    }
    async function inspect(){
        const result=await request('import-status');
        files=result.files||{};
        const verified=Object.values(files).filter(x=>x.verified===true).length;
        message(verified+' of '+Object.keys(files).length+' private assets verified. '+(result.active?'V4 is active.':verified===Object.keys(files).length?'Complete. Ready for activation after the deployment checks.':'Choose the remaining original extracted files.'));
    }
    async function run(fn){
        if(busy)return;busy=true;controls();
        try{await fn();}catch(e){message(e.message||'Import failed. Retry the remaining files.');}
        finally{busy=false;controls();}
    }
    refresh.onclick=()=>run(inspect);
    upload.onclick=()=>run(async()=>{
        if(!Object.keys(files).length)await inspect();
        const selections=Array.from(input.files);
        if(!selections.length)throw Error('Choose the extracted V4 files first.');
        const byName={};Object.keys(files).forEach(name=>{byName[name.split('/').pop()]=name;});
        const chosen=new Map();
        for(const file of selections){
            const name=byName[file.name];
            if(!name)throw Error('Unexpected file: '+file.name+'. Select only the supplied V4 assets.');
            if(chosen.has(name))throw Error('Duplicate selected file: '+file.name);
            if(file.size!==files[name].bytes)throw Error(file.name+' has the wrong size. Retrieve the verified original.');
            chosen.set(name,file);
        }
        let completed=0;
        for(const [name,file] of chosen){
            message('Verifying and importing '+(completed+1)+' of '+chosen.size+': '+file.name);
            if(!files[name].verified){
                const form=new FormData();form.append('asset_name',name);form.append('file',file,file.name);
                const result=await request('import-file',form);
                if(!result.verified)throw Error('The server did not confirm the file checksum.');
                files[name].verified=true;
            }
            completed++;
        }
        await inspect();
    });
    activate.onclick=()=>run(async()=>{
        if(!Object.values(files).every(x=>x.verified===true))throw Error('All files must be verified first.');
        const result=await request('activate',new FormData());
        if(!result.active)throw Error('Activation was not confirmed.');
        message('Verified V4 assets activated. Reload Studio to open Mock-ups.');
    });
    run(inspect);
})();