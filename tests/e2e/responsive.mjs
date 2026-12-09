// Revisa el modo móvil: desbordes horizontales y elementos tapados en las pantallas principales.
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://localhost:8080';
const SHOTS = 'tests/e2e/screenshots/mobile';
mkdirSync(SHOTS, { recursive: true });
const sizes = [{ n: 'movil', w: 390, h: 844 }, { n: 'tablet', w: 768, h: 1024 }];
const paths = ['/', '/clientes', '/clientes/1', '/leads', '/presupuestos', '/catalogo', '/equipo', '/finanzas', '/cobros?vista=avisos', '/egresos', '/comunicados', '/mensajes', '/tareas', '/contenido', '/admin/auditoria', '/admin/permisos', '/admin/configuracion', '/admin/correos', '/admin/sistema', '/perfil'];
const browser = await chromium.launch({ args: ['--host-resolver-rules=MAP localhost:8080 nginx:80, MAP localhost:8081 reverb:8081'] });
for (const s of sizes) {
    const page = await (await browser.newContext({ viewport: { width: s.w, height: s.h } })).newPage();
    await page.goto(`${BASE}/login`);
    await page.fill('#email', 'admin@laia.test');
    await page.fill('#password', process.env.DEMO_PASSWORD);
    await Promise.all([page.waitForURL(`${BASE}/`), page.click('button[type=submit]')]);
    for (const p of paths) {
        const res = await page.goto(`${BASE}${p}`);
        await page.waitForTimeout(700);
        const info = await page.evaluate(() => {
            const w = document.documentElement.clientWidth;
            const over = [...document.querySelectorAll('body *')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && (r.right > w + 1) && getComputedStyle(e).position !== 'fixed' && !e.closest('[class*="overflow-x-auto"], [class*="overflow-auto"], [class*="overflow-hidden"]'); })
                .slice(0, 3).map((e) => `${e.tagName.toLowerCase()}.${String(e.className).split(' ').slice(0, 3).join('.')}`);
            const h1 = document.querySelector('header h1'); const cut = h1 && h1.scrollWidth > h1.clientWidth ? h1.textContent : null;
            return { sw: document.documentElement.scrollWidth, w, over, cut };
        });
        const bad = info.sw > info.w + 1 || info.over.length;
        if (info.cut) console.log(`  título cortado: ${info.cut}`);
        console.log(`${s.n} ${p} [${res?.status()}] ${bad ? `DESBORDA sw=${info.sw} w=${info.w} ${info.over.join(' | ')}` : 'ok'}`);
        await page.screenshot({ path: `${SHOTS}/${s.n}${p.replace(/\//g, '_') || '_inicio'}.png` });
    }
}
await browser.close();
