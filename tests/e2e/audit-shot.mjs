// Auditoría: genera actividad (cambio de correo de un empleado) y muestra la pantalla con detalle abierto.
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://localhost:8080';
const SHOTS = 'tests/e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });
const browser = await chromium.launch({ args: ['--host-resolver-rules=MAP localhost:8080 nginx:80, MAP localhost:8081 reverb:8081'] });
const page = await (await browser.newContext({ viewport: { width: 1440, height: 1000 } })).newPage();
const errs = [];
page.on('pageerror', (e) => errs.push(e.message));

await page.goto(`${BASE}/login`);
await page.fill('#email', 'admin@laia.test');
await page.fill('#password', process.env.DEMO_PASSWORD);
await Promise.all([page.waitForURL(`${BASE}/`), page.click('button[type=submit]')]);

await page.goto(`${BASE}/admin/auditoria`);
await page.getByText('Registros hoy').waitFor({ timeout: 8000 });
await page.locator('ul.divide-y button').first().click();
await page.waitForTimeout(500);
await page.screenshot({ path: `${SHOTS}/auditoria.png` });
await page.getByPlaceholder(/Buscar en descripción/).fill('Ingresó');
await page.waitForTimeout(1200);
console.log('filas con "Ingresó":', await page.locator('ul.divide-y > li').count());
console.log('errores de página:', errs.length ? errs : 'ninguno');
await browser.close();
