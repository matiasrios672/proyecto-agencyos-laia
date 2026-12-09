// Correo a leads con HTML propio: vista previa, prueba a la casilla del usuario (Mailpit) y envío real.
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://localhost:8080';
const MAIL_API = process.env.MAIL_API ?? 'http://mailpit:8025';
const SHOTS = 'tests/e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });
const browser = await chromium.launch({ args: ['--host-resolver-rules=MAP localhost:8080 nginx:80, MAP localhost:8081 reverb:8081'] });
const page = await (await browser.newContext({ viewport: { width: 1440, height: 1000 } })).newPage();
const errs = [];
page.on('pageerror', (e) => errs.push(e.message));

await page.goto(`${BASE}/login`);
await page.fill('#email', 'direccion@laia.test');
await page.fill('#password', process.env.DEMO_PASSWORD);
await Promise.all([page.waitForURL(`${BASE}/`), page.click('button[type=submit]')]);

await page.goto(`${BASE}/leads`, { waitUntil: 'networkidle' });
await page.locator('li input[type=checkbox]').first().check();
await page.getByRole('button', { name: 'Enviar correo' }).click();
await page.getByRole('tab', { name: 'Pegar mi HTML' }).click();
await page.fill('#m-subject', 'Hola {nombre}, una propuesta');
await page.fill('#m-html', '<table width="100%" style="background:#f4f6fb"><tr><td align="center"><h1 style="font-family:Arial;color:#1a2b5f">Hola {nombre}</h1><p style="font-family:Arial">Somos {empresa}. Trabajamos con {rubro}.</p><a href="https://laiaestudiocreativo.com.ar" style="background:#1a2b5f;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none">Conocé más</a><script>alert(1)</script></td></tr></table>');
await page.waitForTimeout(1500);
await page.screenshot({ path: `${SHOTS}/leads-html.png` });
const frame = await page.locator('iframe[title="Vista previa del correo"]').getAttribute('srcdoc');
console.log('preview: personalizado=', !frame.includes('{nombre}'), '| sin script=', !frame.includes('<script'), '| pie de baja=', frame.includes('No deseo recibir'));

await page.getByRole('button', { name: 'Enviarme una prueba' }).click();
let msg = null;
for (let i = 0; i < 20 && !msg; i++) {
    const list = await (await fetch(`${MAIL_API}/api/v1/messages`)).json();
    msg = list.messages?.find((m) => m.Subject?.startsWith('[Prueba]'));
    if (!msg) await new Promise((r) => setTimeout(r, 1000));
}
console.log('prueba llegó a Mailpit:', !!msg, msg?.Subject);
if (msg) {
    const full = await (await fetch(`${MAIL_API}/api/v1/message/${msg.ID}`)).json();
    console.log('tiene HTML:', full.HTML?.includes('Conocé más'), '| tiene texto:', (full.Text ?? '').includes('Hola'), '| List-Unsubscribe:', !!full.Headers?.['List-Unsubscribe']);
}
console.log('Errores JS:', errs.length ? errs : 'ninguno');
await browser.close();
