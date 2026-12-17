const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const script=fs.readFileSync(require('node:path').join(__dirname,'../assets/js/mockups-v4-picker.js'),'utf8');
const folder='1TYZWbDSIGtYmjELVJWkKtZ96SybZ-8fz';
async function test(action, selected, allowed=true) {
    let click,check,callback,visible=false;
    const calls=[], options={};
    const button={disabled:false,addEventListener:(_,fn)=>{click=fn;}};
    const checker={disabled:false,addEventListener:(_,fn)=>{check=fn;}};
    const key={value:'AIza'+ 'x'.repeat(35)};
    const status={textContent:''};
    class View {setIncludeFolders(v){options.include=v;return this;}setSelectFolderEnabled(v){options.select=v;return this;}setFileIds(v){options.ids=v;return this;}setEnableDrives(v){options.shared=v;return this;}}
    class Builder {
        addView(v){return this;}setOAuthToken(v){options.token=v;return this;}
        setDeveloperKey(v){return this;}setAppId(v){options.app=v;return this;}
        setOrigin(v){options.origin=v;return this;}setTitle(v){return this;}
        setCallback(fn){callback=fn;return this;}build(){return {setVisible(v){visible=v;}};}
    }
    const google={picker:{DocsView:View,PickerBuilder:Builder,ViewId:{FOLDERS:'folders'},Response:{ACTION:'action',DOCUMENTS:'docs'},Action:{PICKED:'picked',CANCEL:'cancel'},Document:{ID:'id'}}};
    const els={'sbs-picker':{dataset:{session:'/session',check:'/check'}},'picker-open':button,'picker-check':checker,'picker-key':key,'picker-status':status};
    vm.runInNewContext(script,{setTimeout:fn=>fn(),window:{google,location:{origin:'https://studio.test'}},google,document:{getElementById:id=>els[id]},fetch:async(url,opts)=>{
        calls.push([url,opts]);
        return {ok:true,json:async()=>url==='/session'?{folder_id:folder,access_token:'short-lived',app_id:'1046651834062'}:{intake_writable:allowed,connected:true,configured:true}};
    }});
    if(action==='check'){await check();return {calls,status:status.textContent,key:key.value};}
    await click();
    assert.equal(visible,true);
    assert.equal(options.token,'short-lived');
    assert.equal(options.app,'1046651834062');
    assert.equal(options.origin,'https://studio.test');
    assert.equal(options.select,true);
    assert.equal(options.ids,folder);
    assert.equal(options.shared,true);
    assert.equal(calls[0][1].method,'POST');
    assert.equal(calls[0][1].cache,'no-store');
    assert.equal(calls[0][1].credentials,'same-origin');
    assert.equal(calls[0][1].headers['X-SBS-Request'],'studio');
    await callback({action,docs:[{id:selected}]});
    assert.equal(button.disabled,false);
    assert.equal(checker.disabled,false);
    return {calls,status:status.textContent,key:key.value};
}
(async()=>{
    let r=await test('picked',folder);
    assert.match(r.status,/Folder write access verified/);
    assert.equal(r.calls.length,2);
    assert.equal(r.key,'');
    r=await test('picked','wrong-folder');
    assert.match(r.status,/Wrong folder/);
    assert.equal(r.calls.length,1);
    r=await test('picked',folder,false);
    assert.match(r.status,/not confirmed write access/);
    assert.equal(r.calls.length,4);
    r=await test('check',folder);
    assert.equal(r.calls.length,1);
    assert.equal(r.calls[0][0],'/check');
    assert.match(r.status,/Folder write access verified/);
    r=await test('check',folder,false);
    assert.match(r.status,/not confirmed write access/);
    r=await test('cancel',folder);
    assert.match(r.status,/Cancelled/);
    assert.equal(r.calls.length,1);
    console.log('Fixed intake Picker interaction tests passed.');
})().catch(error=>{console.error(error);process.exitCode=1;});
