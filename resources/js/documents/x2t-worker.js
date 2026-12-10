// Pekerja konversi (x2t / ONLYOFFICE, AGPL-3.0): .docx/.xlsx/.xls/.csv/... <-> format internal editor, dan PDF.
// Seluruhnya berjalan di browser pengguna; tidak ada isi file yang dikirim ke layanan luar.
let base = '';
let version = '';
let ready = null;

// x2t.js memaksa lokasi wasm di folder skrip halaman, jadi binernya diambil di sini lalu diserahkan langsung
const load = () => (ready ??= fetch(base + 'x2t/x2t.wasm' + version, { credentials: 'same-origin' }).then((response) => {
    if (!response.ok) throw new Error('Mesin konversi tidak dapat dimuat (HTTP ' + response.status + ').');

    return response.arrayBuffer();
}).then((wasmBinary) => new Promise((resolve, reject) => {
    self.Module = {
        noInitialRun: true,
        wasmBinary,
        print: () => {}, printErr: () => {},
        onRuntimeInitialized: () => {
            const fs = self.Module.FS;
            ['/working', '/working/media', '/working/fonts', '/working/themes'].forEach((dir) => { try { fs.mkdir(dir); } catch (e) { /* sudah ada */ } });
            resolve(self.Module);
        },
        onAbort: (reason) => reject(new Error('x2t: ' + reason)),
    };
    importScripts(base + 'x2t/x2t.js' + version);
})).catch((error) => { ready = null; throw error; }));

const clear = (fs, dir) => fs.readdir(dir).forEach((name) => {
    if (name === '.' || name === '..') return;
    const path = dir + '/' + name;
    if (fs.isDir(fs.stat(path).mode)) { if (dir !== '/working' || !['media', 'fonts', 'themes'].includes(name)) { clear(fs, path); fs.rmdir(path); } else if (name === 'media') clear(fs, path); } else fs.unlink(path);
});
const escape = (text) => String(text).replace(/[<>&'"]/g, (c) => `&#${c.charCodeAt(0)};`);

async function convert({ data, from, to, media, pdf, fonts, extra }) {
    const { FS, ccall } = await load();
    clear(FS, '/working');
    Object.entries(media || {}).forEach(([name, bytes]) => FS.writeFile('/working/media/' + name, new Uint8Array(bytes)));
    Object.entries(fonts || {}).forEach(([name, bytes]) => FS.writeFile('/working/fonts/' + name, new Uint8Array(bytes)));
    const input = '/working/isi.' + from;
    const output = '/working/hasil.' + to;
    FS.writeFile(input, typeof data === 'string' ? data : new Uint8Array(data));
    if (pdf) FS.writeFile('/working/pdf.bin', new Uint8Array(pdf));
    const options = Object.entries(extra || {}).map(([key, value]) => `<${key}>${escape(value)}</${key}>`).join('');
    FS.writeFile('/working/params.xml', '<?xml version="1.0" encoding="utf-8"?><TaskQueueDataConvert xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
        + `<m_sFileFrom>${input}</m_sFileFrom><m_sThemeDir>/working/themes</m_sThemeDir><m_sFileTo>${output}</m_sFileTo>`
        + '<m_sFontDir>/working/fonts/</m_sFontDir>' + options + '<m_bIsNoBase64>false</m_bIsNoBase64></TaskQueueDataConvert>');
    const code = ccall('main1', 'number', ['string'], ['/working/params.xml']);
    let result = null;
    try { result = FS.readFile(output); } catch (e) { /* tidak ada hasil */ }
    if (!result?.length) throw Object.assign(new Error('Konversi gagal (kode ' + code + ').'), { code });
    const files = {};
    if (to === 'bin') FS.readdir('/working/media').forEach((name) => { if (name !== '.' && name !== '..') files[name] = FS.readFile('/working/media/' + name); });

    return { data: result, media: files };
}

self.onmessage = async ({ data: { id, job } }) => {
    base = job.base || base;
    version = job.version || version;
    try {
        const result = await convert(job);
        self.postMessage({ id, result }, [result.data.buffer, ...Object.values(result.media).map((bytes) => bytes.buffer)]);
    } catch (error) {
        self.postMessage({ id, error: error.message || String(error), code: error.code });
    }
};
