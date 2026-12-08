// Disposable copy of the app with synthetic data (seed.php) behind PHP's built-in server.
// Never reads local accounts, quizzes or config.local.php.
const fs = require('fs'), path = require('path'), os = require('os'), net = require('net');
const {execFileSync, spawn} = require('child_process');

const root = path.resolve(__dirname, '../..');
const shots = path.join(__dirname, 'screenshots');

function shot(name) {
    fs.mkdirSync(shots, {recursive: true});
    return path.join(shots, name);
}

function freePort() {
    return new Promise(resolve => {
        const server = net.createServer().listen(0, '127.0.0.1', () => { const {port} = server.address(); server.close(() => resolve(port)); });
    });
}

function startFixture({phpOptions = [], env = {}} = {}) {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'quiz-browser-'));
    for (const d of ['admin', 'ai', 'api', 'assets', 'engine', 'includes', 'play', 'q', 'student']) fs.cpSync(path.join(root, d), path.join(dir, d), {recursive: true});
    for (const f of ['config.php', 'index.php', 'stats.php', 'super-admin.php']) fs.copyFileSync(path.join(root, f), path.join(dir, f));
    const schema = 'docs/larstig/schema/larstig.schema.json';
    fs.mkdirSync(path.dirname(path.join(dir,schema)),{recursive:true});
    fs.copyFileSync(path.join(root,schema),path.join(dir,schema));
    fs.mkdirSync(path.join(dir, 'data'), {recursive: true}); fs.mkdirSync(path.join(dir, 'sessions'));
    fs.copyFileSync(path.join(__dirname, 'seed.php'), path.join(dir, 'seed.php'));
    execFileSync('php', [path.join(dir, 'seed.php')]);
    let server = null;
    const fx = {
        dir, root, base: null,
        async ready() {
            const port = await freePort();
            fx.base = `http://127.0.0.1:${port}`;
            server = spawn('php', [...phpOptions, '-d', 'session.save_path=' + path.join(dir, 'sessions'), '-S', `127.0.0.1:${port}`, '-t', dir], {cwd: dir, stdio: 'ignore', env: {...process.env,...env}});
            for (let i = 0; i < 100; i++) {
                try { if ((await fetch(fx.base + '/student/')).ok) return fx; } catch {}
                await new Promise(r => setTimeout(r, 100));
            }
            throw new Error('PHP server did not start');
        },
        stop() {
            if (server) server.kill();
            setTimeout(() => { try { fs.rmSync(dir, {recursive: true, force: true}); } catch {} }, 300);
        }
    };
    return fx;
}

// Headless Chromium still reaches the OS voice, so every page gets a silent speechSynthesis.
// Tests that record speech add their own stub afterwards, which runs later and wins.
function silentSpeech() {
    if (!('speechSynthesis' in window)) return;
    const synth = window.speechSynthesis;
    synth.speak = () => {}; synth.cancel = () => {};
}
async function launch() {
    const {chromium} = require('playwright');
    const browser = await chromium.launch();
    const newContext = browser.newContext.bind(browser);
    browser.newContext = async options => { const context = await newContext(options); await context.addInitScript(silentSpeech); return context; };
    browser.newPage = async options => (await browser.newContext(options)).newPage();
    return browser;
}

module.exports = {startFixture, shot, root, launch};
