# Notas para agentes

## Verificación rápida

- Lint del framework: `php antonella lint`
- Lint de un módulo generado: `php antonella lint --path=<ruta-del-modulo>`
- Regenerar proxy de hooks: `php antonella build --path=<ruta-del-modulo>`
- Crear paquete runtime: `php antonella makeup --path=<ruta-del-modulo>`
- Smoke test de seguridad actual: `php build/security-test/smoke.php` (los artefactos de `build/` son temporales e ignorados)

## Convenciones importantes

- La clave del módulo debe coincidir con `strtolower()` de la clase del módulo sin el prefijo `mod` (`CustomerPortal` -> `customerportal`). Dolibarr deriva de ahí `isModEnabled()`, la carpeta de hooks y la entrada en `$conf->modules`.
- Las rutas del front controller deniegan por defecto: configura `permission` o usa explícitamente `'public' => true` / `'permission' => false`.
- Los métodos distintos de GET/HEAD/OPTIONS validan token CSRF por defecto; usa `'csrf' => false` solo cuando sea imprescindible. Para GET sensibles se puede usar `'csrf' => true`.
- Las redirecciones externas están bloqueadas por defecto en `Response::redirect()`; requieren opt-in explícito.
- Los repositorios `path` de Composer deben usar `symlink=false`; no introducir symlinks/junctions en vendor ni en paquetes.
- Los paquetes runtime deben llamarse `module_<clave>-<version>.zip` (con guion antes de la versión), por ejemplo `module_chfestivos-1.0.4.zip`, para cumplir las reglas de subida de Dolibarr.
