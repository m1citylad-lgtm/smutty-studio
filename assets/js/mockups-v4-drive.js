(function () {
    'use strict';
    const box = document.getElementById('sbs-v4-drive-export');
    if (!box) return;
    const button = document.getElementById('sbs-v4-drive-button');
    const download = document.getElementById('sbs-v4-download-button');
    const design = document.getElementById('sbs-v4-design-name');
    const status = document.getElementById('sbs-v4-drive-status');
    async function capture() {
        const designName = design.value.trim().replace(/[^a-zA-Z0-9_-]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80);
        if (!designName) throw new Error('Enter an artwork name or code first.');
        const frame = document.querySelector('iframe[title="Smutty Bear layered mock-up studio"]');
        const doc = frame && frame.contentDocument;
        const canvas = doc && doc.getElementById('out');
        const save = doc && doc.getElementById('save');
        const garment = doc && doc.getElementById('garment');
        if (!canvas || !save || save.disabled || !garment) throw new Error('Wait until the mock-up preview is ready.');
        const selected = garment.value;
        const blob = await new Promise((resolve, reject) => canvas.toBlob(b => b ? resolve(b) : reject(new Error('Could not prepare the PNG.')), 'image/png'));
        if (save.disabled || garment.value !== selected) throw new Error('The preview changed. Wait for it to finish and try again.');
        return {blob, name:designName + '-V4-' + selected.replace(/[^a-zA-Z0-9_-]/g, '-') + '.png'};
    }
    download.addEventListener('click', async function () {
        if (download.disabled) return;
        download.disabled = true;
        try {
            const result = await capture();
            const href = URL.createObjectURL(result.blob);
            const link = document.createElement('a');
            link.href = href; link.download = result.name;
            document.body.appendChild(link); link.click(); link.remove();
            setTimeout(() => URL.revokeObjectURL(href), 30000);
            status.textContent = 'Download started. Check Downloads on this device.';
        } catch (error) { status.textContent = error.message || 'Could not prepare the download.'; }
        finally { download.disabled = false; }
    });
    button.addEventListener('click', async function () {
        if (button.disabled) return;
        button.disabled = true;
        status.textContent = 'Preparing the mock-up…';
        try {
            const {blob, name} = await capture();
            const form = new FormData();
            form.append('preview', blob, name);
            form.append('name', name);
            status.textContent = 'Sending to Google Drive…';
            const response = await fetch(box.dataset.endpoint, {method:'POST', credentials:'same-origin', headers:{'X-SBS-Request':'studio'}, body:form});
            const data = await response.json();
            if (!response.ok || !data.saved) throw new Error(data.message || 'Could not save the mock-up to Drive.');
            status.textContent = 'Saved and verified in Product Mockups — Intake: ' + data.name;
        } catch (error) {
            status.textContent = error.message || 'Could not save the mock-up. Please retry.';
        } finally { button.disabled = false; }
    });
}());
