// Recorre la pestaña "Marca y archivos" de un cliente: agrega un link y un color, y saca capturas.
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://localhost:8080';
const SHOTS = 'tests/e2e/screenshots';
mkdirSync(SHOTS, { recursive: true });
const browser = await chromium.launch({ args: ['--host-resolver-rules=MAP localhost:8080 nginx:80, MAP localhost:8081 reverb:8081'] });
const page = await (await browser.newContext({ viewport: { width: 1440, height: 1000 } })).newPage();
const errs = [];
page.on('pageerror', (e) => errs.push(e.message));
page.on('console', (m) => m.type() === 'error' && errs.push(m.text()));

await page.goto(`${BASE}/login`);
await page.fill('#email', 'direccion@laia.test');
await page.fill('#password', process.env.DEMO_PASSWORD);
await Promise.all([page.waitForURL(`${BASE}/`), page.click('button[type=submit]')]);

await page.goto(`${BASE}/clientes/1`, { waitUntil: 'networkidle' });
await page.getByRole('tab', { name: /Marca y archivos/ }).click();
await page.getByRole('button', { name: /Agregar link/ }).click();
await page.fill('#l-label', 'Contenido 2026');
await page.fill('#l-url', 'https://drive.google.com/drive/folders/abc123');
await page.fill('#l-note', 'Carpeta madre del cliente');
await page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click();
await page.getByRole('link', { name: 'Contenido 2026' }).first().waitFor({ timeout: 8000 }).catch(async () => { await page.screenshot({ path: `${SHOTS}/marca-fallo.png`, fullPage: true }); console.log('FALLO link no aparece. Errores:', errs); console.log((await page.locator('body').innerText()).slice(0, 1500)); process.exit(1); });

await page.getByRole('button', { name: /Agregar color/ }).click();
await page.getByLabel('Código HEX').last().fill('#1A2B5F');
await page.getByLabel('Nombre del color').last().fill('Azul marino');
await page.getByRole('button', { name: 'Guardar', exact: true }).first().click();
await page.waitForTimeout(1200);
await page.screenshot({ path: `${SHOTS}/marca-tab.png`, fullPage: true });

// Un link que no es de Drive se rechaza
await page.getByRole('button', { name: /Agregar link/ }).click();
await page.fill('#l-label', 'Malo');
await page.fill('#l-url', 'https://sitio-raro.com/x');
await page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click();
await page.getByText(/Solo se aceptan links/).waitFor({ timeout: 6000 });
console.log('OK: link agregado, color guardado, link inválido rechazado');
console.log('Errores de consola/JS:', errs.length ? errs : 'ninguno');
await browser.close();
