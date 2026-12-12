# Chequeo de ciberseguridad – diciembre 2026

Alcance: revisión de código (rutas, controladores, policies, subidas, plantillas de correo, sesiones), dependencias
(`composer audit`, `npm audit`), suite de tests (803 pruebas en verde) y configuración de despliegue.

## Corregido en esta etapa

| Severidad | Hallazgo | Acción |
| --- | --- | --- |
| Media | `laravel/framework` 12.76.0 con el aviso GHSA-4829-mfp9-g3rr (inyección de operador en `whereRelation()`, `wherePivot()` y `whereNot()`). | Actualizado a la versión corregida (`composer update laravel/framework`). `composer audit` y `npm audit` quedan sin avisos. |

## Revisado y correcto

- **Autorización**: todos los controladores pasan por Policy/Gate o por middleware `can:`. Los recursos anidados
  (enlaces, credenciales, servicios, tarjetas) verifican que pertenezcan al cliente de la URL (no se pueden tocar ids ajenos).
- **Bóveda**: secretos y notas con cast `encrypted`, ocultos en la serialización, revelado con throttle y auditoría.
- **Login**: límite por cuenta y por IP, 2FA, passkeys, `AuthenticateSession` (al cambiar la contraseña se cierran las otras sesiones), contraseña mínima de 10.
- **Leads web**: token con `hash_equals`, validación estricta, throttle. Desactivado si no hay token.
- **Archivos**: privados en `storage/app`, adjuntos del chat con CSP `sandbox` y `nosniff`; imágenes validadas por extensión y MIME; PDF propio validado con `RealPdf`.
- **Plantillas de correo**: las variables de texto de personas se escapan; solo las variables marcadas `raw` pasan sin escapar.
- **React**: no hay `dangerouslySetInnerHTML` ni `innerHTML`.
- **SQL**: los `*Raw` no incluyen datos del usuario.
- **Canales de Reverb**: cada canal vuelve a comprobar acceso a la conversación.
- **Producción**: `APP_DEBUG=false`, cookie segura, contenedor con usuario no root, cabeceras de seguridad en nginx.

## Recomendaciones pendientes (decisión de operación, no se tocan sin tu OK)

1. **CSP en modo solo-reporte**: `Content-Security-Policy-Report-Only` en `docker/prod/security-headers.conf`. Cuando el navegador no reporte avisos, pasarla a `Content-Security-Policy`.
2. **Backups sin cifrar**: `docker/scripts/backup.sh` genera dumps en claro. Cifrarlos (por ejemplo `openssl enc -aes-256-cbc -pbkdf2` con una clave guardada fuera del VPS) y copiarlos fuera del servidor.
3. **`TRUSTED_PROXIES=*`**: aceptable detrás de Coolify, pero conviene fijar la IP/red del proxy.
4. **`SESSION_ENCRYPT`**: activarlo en producción (`SESSION_ENCRYPT=true`) para cifrar el contenido de las sesiones.
5. **HSTS**: agregar `includeSubDomains` si todos los subdominios usan HTTPS.
6. **Clave de la bóveda**: hoy es `APP_KEY`. Se separa en la Etapa 2 (`VAULT_KEY`).

## Detectado para las etapas siguientes

- La matriz de permisos, los roles y la configuración son solo de `sysadmin` (Etapa 1: el CEO accede a lo no técnico).
- El estado activo/inactivo, la última vez y la ubicación del equipo se envían a todos los usuarios con distintas reglas (Etapa 1: un único permiso).
- Los precios del catálogo y de los servicios del cliente dependen de permisos amplios (Etapa 1: permiso propio `pricing.view`).
