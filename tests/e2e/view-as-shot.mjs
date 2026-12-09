// «Ver como»: el superadmin mira como una empleada (solo lectura) y vuelve a su vista.
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://localhost:8080';
const SHOTS = 'tests/e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });
const browser = await chromium.launch({ args: ['--host-resolver-rules=MAP localhost:8080 nginx:80, MAP localhost:8081 reverb:8081'] });
const page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
const errs = [];
page.on('pageerror', (e) => errs.push(e.message));

await page.goto(`${BASE}/login`);
await page.fill('#email', 'admin@laia.test');
await page.fill('#password', process.env.DEMO_PASSWORD);
await Promise.all([page.waitForURL(`${BASE}/`), page.click('button[type=submit]')]);

await page.getByRole('button', { name: 'Menú de perfil' }).click();
await page.screenshot({ path: `${SHOTS}/ver-como-menu.png` });
await page.getByRole('menuitem', { name: /Camila/ }).click();
await page.getByText(/Viendo como Camila/).waitFor({ timeout: 8000 });
await page.waitForTimeout(800);
await page.screenshot({ path: `${SHOTS}/ver-como-empleada.png` });

const finanzas = (await page.goto(`${BASE}/finanzas`)).status();
console.log('empleada /finanzas →', finanzas, '(esperado 403)');

await page.goto(`${BASE}/`);
await page.getByRole('button', { name: 'Volver a mi vista' }).click();
await page.waitForTimeout(800);
console.log('banner tras volver:', await page.getByText(/Viendo como/).count(), '(esperado 0)');
console.log('/admin/permisos →', (await page.goto(`${BASE}/admin/permisos`)).status(), '(esperado 200)');
console.log('Errores JS:', errs.length ? errs : 'ninguno');
await browser.close();
