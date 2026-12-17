(function () {
    'use strict';
    const box = document.getElementById('sbs-picker');
    if (!box) return;
    const button = document.getElementById('picker-open');
    const checkButton = document.getElementById('picker-check');
    const keyField = document.getElementById('picker-key');
    const status = document.getElementById('picker-status');
    let loading;
    function loadPicker() {
        if (window.google && google.picker) return Promise.resolve();
        if (!loading) loading = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://apis.google.com/js/api.js';
            script.async = true;
            script.onerror = () => reject(new Error('Google Picker did not load.'));
            script.onload = () => gapi.load('picker', {callback:resolve, onerror:()=>reject(new Error('Google Picker did not load.')), timeout:15000, ontimeout:()=>reject(new Error('Google Picker timed out.'))});
            document.head.appendChild(script);
        }).catch(error => { loading = null; throw error; });
        return loading;
    }
    async function request(url, method) {
        const response = await fetch(url, {method, credentials:'same-origin', cache:'no-store', headers:{'X-SBS-Request':'studio'}});
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Studio connection check failed.');
        return data;
    }
    function busy(value) { button.disabled = checkButton.disabled = value; }
    async function verify(retry) {
        let result;
        for (let attempt=0; attempt < (retry ? 3 : 1); attempt++) {
            if (attempt) await new Promise(resolve => setTimeout(resolve, attempt * 1200));
            result = await request(box.dataset.check, 'GET');
            if (result.intake_writable || !result.connected || !result.configured) break;
        }
        status.textContent = result.intake_writable
            ? 'Folder write access verified. Return to Studio and send a mock-up to confirm an actual upload.'
            : result.message || 'Google has not confirmed write access. Select the approved folder.';
        if (result.intake_writable) keyField.value = '';
    }
    checkButton.addEventListener('click', async function () {
        if (button.disabled) return;
        busy(true);
        status.textContent = 'Checking existing access…';
        try { await verify(false); }
        catch (error) { status.textContent = error.message || 'Folder verification failed.'; }
        finally { busy(false); }
    });
    button.addEventListener('click', async function () {
        if (button.disabled) return;
        const key = keyField.value.trim();
        if (!/^AIza[A-Za-z0-9_-]{20,100}$/.test(key)) { status.textContent = 'Enter the existing Picker browser API key, not the client secret.'; return; }
        busy(true);
        status.textContent = 'Opening Google folder selection…';
        try {
            await loadPicker();
            const session = await request(box.dataset.session, 'POST');
            const expected = session.folder_id;
            const view = new google.picker.DocsView(google.picker.ViewId.FOLDERS)
                .setIncludeFolders(true).setSelectFolderEnabled(true);
            // Present the known folder directly, without requiring a long Drive search.
            const approved = new google.picker.DocsView(google.picker.ViewId.FOLDERS)
                .setIncludeFolders(true).setSelectFolderEnabled(true).setFileIds(expected);
            const shared = new google.picker.DocsView(google.picker.ViewId.FOLDERS)
                .setIncludeFolders(true).setSelectFolderEnabled(true).setEnableDrives(true);
            const picker = new google.picker.PickerBuilder()
                .addView(approved).addView(view).addView(shared).setOAuthToken(session.access_token)
                .setDeveloperKey(key).setAppId(session.app_id)
                .setOrigin(window.location.origin)
                .setTitle('Select Product Mockups — Intake')
                .setCallback(async data => {
                    const action = data[google.picker.Response.ACTION];
                    if (action === google.picker.Action.CANCEL) {
                        status.textContent = 'Cancelled. The fixed destination is unchanged.';
                        busy(false);
                    } else if (action === google.picker.Action.PICKED) {
                        try {
                            const docs = data[google.picker.Response.DOCUMENTS] || [];
                            if (docs.length !== 1 || docs[0][google.picker.Document.ID] !== expected) {
                                status.textContent = 'Wrong folder. Select Product Mockups — Intake. The destination has not changed.';
                                return;
                            }
                            status.textContent = 'Checking access to the approved folder…';
                            await verify(true);
                        } catch (error) { status.textContent = error.message || 'Folder verification failed.'; }
                        finally { busy(false); }
                    } else if (action === 'error' || action === google.picker.Action.ERROR) {
                        status.textContent = 'Google Picker could not open the folder. In Google Cloud, the existing browser key must allow https://intranet.smuttybear.com/* and Google Picker API. Then retry.';
                        busy(false);
                    }
                }).build();
            // Do not retain a token or browser key in application storage.
            delete session.access_token;
            picker.setVisible(true);
        } catch (error) {
            status.textContent = error.message || 'Could not open Google Picker.';
            busy(false);
        }
    });
}());
