(function () {
    'use strict';
    const box = document.getElementById('sbs-picker');
    if (!box) return;
    const button = document.getElementById('picker-open');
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
    button.addEventListener('click', async function () {
        if (button.disabled) return;
        const key = keyField.value.trim();
        if (!/^AIza[A-Za-z0-9_-]{20,100}$/.test(key)) { status.textContent = 'Enter the existing Picker browser API key, not the client secret.'; return; }
        button.disabled = true;
        status.textContent = 'Opening Google folder selection…';
        try {
            await loadPicker();
            const session = await request(box.dataset.session, 'POST');
            const expected = session.folder_id;
            const view = new google.picker.DocsView(google.picker.ViewId.FOLDERS)
                .setIncludeFolders(true).setSelectFolderEnabled(true);
            const picker = new google.picker.PickerBuilder()
                .addView(view).setOAuthToken(session.access_token)
                .setDeveloperKey(key).setAppId(session.app_id)
                .setOrigin(window.location.origin)
                .setTitle('Select Product Mockups — Intake')
                .setCallback(async data => {
                    const action = data[google.picker.Response.ACTION];
                    if (action === google.picker.Action.CANCEL) {
                        status.textContent = 'Cancelled. The fixed destination is unchanged.';
                        button.disabled = false;
                    } else if (action === google.picker.Action.PICKED) {
                        try {
                            const docs = data[google.picker.Response.DOCUMENTS] || [];
                            if (docs.length !== 1 || docs[0][google.picker.Document.ID] !== expected) {
                                status.textContent = 'Wrong folder. Select Product Mockups — Intake. The destination has not changed.';
                                return;
                            }
                            status.textContent = 'Checking access to the approved folder…';
                            const result = await request(box.dataset.check, 'GET');
                            status.textContent = result.intake_writable
                                ? 'Folder authorised. Return to Studio and test an export. Future exports use this folder automatically.'
                                : 'Google has not confirmed write access. Check the selected account and folder permissions.';
                            if (result.intake_writable) keyField.value = '';
                        } catch (error) { status.textContent = error.message || 'Folder verification failed.'; }
                        finally { button.disabled = false; }
                    } else if (action === 'error') {
                        status.textContent = 'Google Picker reported an error. Check the existing browser key restrictions.';
                        button.disabled = false;
                    }
                }).build();
            // Do not retain a token or browser key in application storage.
            delete session.access_token;
            picker.setVisible(true);
        } catch (error) {
            status.textContent = error.message || 'Could not open Google Picker.';
            button.disabled = false;
        }
    });
}());
